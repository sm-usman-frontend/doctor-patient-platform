<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\Specialization;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    // Ek hi test mein kai requests hon to Sanctum guard purana user yaad
    // rakh leta hai, asal HTTP mein har request alag hoti hai.
    private function forgetAuth(): void
    {
        $this->app['auth']->forgetGuards();
        unset($this->defaultHeaders['Authorization']);
    }

    private function patientPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ali Patient',
            'email' => 'Ali@Example.com',
            'phone' => '03001234567',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'preferred_locale' => 'ur',
        ], $overrides);
    }

    private function doctorPayload(array $overrides = []): array
    {
        $province = Province::create(['name_en' => 'Khyber Pakhtunkhwa', 'name_ur' => 'خیبر پختونخوا', 'slug' => 'khyber-pakhtunkhwa']);
        $city = City::create(['province_id' => $province->id, 'name_en' => 'Peshawar', 'name_ur' => 'پشاور', 'slug' => 'peshawar']);
        $specialization = Specialization::create([
            'name_en' => 'Cardiologist', 'name_ur' => 'دل کے ماہر',
            'name_roman' => 'Dil ka doctor', 'slug' => 'cardiologist',
        ]);

        return array_merge([
            'name' => 'Dr Ahmed Khan',
            'email' => 'DrAhmed@Example.com',
            'phone' => '03007654321',
            'password' => 'doctor-password',
            'password_confirmation' => 'doctor-password',
            'specialization_id' => $specialization->id,
            'qualifications' => 'MBBS, FCPS',
            'experience_years' => 8,
            'address' => 'Main Road, Peshawar',
            'city_id' => $city->id,
            'province_id' => $province->id,
            'about' => 'Heart specialist with eight years of experience.',
        ], $overrides);
    }

    public function test_patient_can_register_and_email_is_saved_lowercase(): void
    {
        $response = $this->postJson('/api/v1/auth/register-user', $this->patientPayload());

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'ali@example.com')
            ->assertJsonPath('data.user.role', 'user')
            ->assertJsonPath('data.user.preferred_locale', 'ur')
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user']]);

        $user = User::first();
        $this->assertSame('ali@example.com', $user->email);
        $this->assertNotSame('secret-password', $user->password);
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertStringNotContainsString('secret-password', $response->getContent());
    }

    public function test_duplicate_email_with_capital_letters_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/register-user', $this->patientPayload())->assertCreated();

        $this->postJson('/api/v1/auth/register-user', $this->patientPayload([
            'email' => 'ALI@EXAMPLE.COM',
        ]))->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('email');

        $this->assertSame(1, User::count());
    }

    public function test_short_password_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/register-user', $this->patientPayload([
            'password' => 'short',
            'password_confirmation' => 'short',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_login_works_case_insensitive_and_wrong_password_is_generic(): void
    {
        $this->postJson('/api/v1/auth/register-user', $this->patientPayload())->assertCreated();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ALI@example.com',
            'password' => 'secret-password',
        ])->assertOk()->assertJsonPath('data.user.email', 'ali@example.com');

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => 'ali@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized();

        $unknownEmail = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized();

        // Dono ghaltiyon ka jawab ek jaisa ho, email ka pata na chale.
        $this->assertSame($wrongPassword->json('message'), $unknownEmail->json('message'));
    }

    public function test_logout_revokes_current_token(): void
    {
        $token = $this->postJson('/api/v1/auth/register-user', $this->patientPayload())
            ->assertCreated()->json('data.token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertSame(0, User::first()->tokens()->count());
        $this->forgetAuth();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_me_can_update_profile_but_not_email_or_role(): void
    {
        $token = $this->postJson('/api/v1/auth/register-user', $this->patientPayload())
            ->assertCreated()->json('data.token');

        $this->withToken($token)->putJson('/api/v1/me', [
            'name' => 'Ali Updated',
            'phone' => '03210000000',
            'preferred_locale' => 'en',
            'email' => 'changed@example.com',
            'role' => 'admin',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Ali Updated')
            ->assertJsonPath('data.email', 'ali@example.com')
            ->assertJsonPath('data.role', 'user');
    }

    public function test_doctor_registration_creates_pending_doctor(): void
    {
        $response = $this->postJson('/api/v1/auth/register-doctor', $this->doctorPayload());

        $response->assertCreated()
            ->assertJsonPath('data.user.role', 'doctor')
            ->assertJsonPath('data.user.email', 'drahmed@example.com')
            ->assertJsonPath('data.user.doctor.status', 'pending')
            ->assertJsonPath('data.user.doctor.subscription_status', 'pending');

        $doctor = Doctor::first();
        $this->assertSame('pending', $doctor->status);
        // Pending doctor patients ko nazar nahi aana chahiye: approved list khali hai.
        $this->assertSame(0, Doctor::where('status', 'approved')->count());
    }

    public function test_pending_doctor_can_login_and_sees_pending_status(): void
    {
        $this->postJson('/api/v1/auth/register-doctor', $this->doctorPayload())->assertCreated();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'DRAHMED@example.com',
            'password' => 'doctor-password',
        ])->assertOk()
            ->assertJsonPath('data.user.role', 'doctor')
            ->assertJsonPath('data.user.doctor.status', 'pending');
    }

    public function test_patient_cannot_access_admin_route_but_admin_can(): void
    {
        $patientToken = $this->postJson('/api/v1/auth/register-user', $this->patientPayload())
            ->assertCreated()->json('data.token');

        $this->withToken($patientToken)->getJson('/api/v1/admin/me')->assertForbidden();
        $this->forgetAuth();
        $this->getJson('/api/v1/admin/me')->assertUnauthorized();

        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@example.com',
            'password' => 'admin-password',
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->getJson('/api/v1/admin/me')
            ->assertOk()
            ->assertJsonPath('data.role', 'admin');
    }

    public function test_forgot_and_reset_password_flow(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/register-user', $this->patientPayload())->assertCreated();
        $user = User::first();

        // Unknown email par bhi wohi generic jawab.
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk();
        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ALI@example.com'])
            ->assertOk();
        $this->assertSame($unknown->json('message'), $known->json('message'));

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class,
            function ($notification, array $channels, $notifiable) use (&$token) {
                $token = $notification->token;

                // Email sirf registered user ko jaye aur reset link mein
                // sahi token + sahi email ho.
                $mail = $notification->toMail($notifiable);
                parse_str((string) parse_url($mail->actionUrl, PHP_URL_QUERY), $query);

                return $channels === ['mail']
                    && $notifiable->email === 'ali@example.com'
                    && str_contains($mail->actionUrl, '/reset-password?')
                    && ($query['token'] ?? null) === $token
                    && ($query['email'] ?? null) === 'ali@example.com';
            });
        $this->assertNotEmpty($token);
        // Token API response mein kabhi nahi aana chahiye.
        $this->assertStringNotContainsString($token, $known->getContent());

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'ali@example.com',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

        // Token dobara use nahi ho sakta.
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'ali@example.com',
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ali@example.com', 'password' => 'secret-password',
        ])->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ali@example.com', 'password' => 'new-password-123',
        ])->assertOk();
    }

    public function test_password_reset_token_expires_after_sixty_minutes(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/register-user', $this->patientPayload())->assertCreated();
        $user = User::first();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ali@example.com'])
            ->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class,
            function ($notification) use (&$token) {
                $token = $notification->token;

                return true;
            });
        $this->assertNotEmpty($token);

        $this->travel(61)->minutes();

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'ali@example.com',
            'password' => 'expired-password-123',
            'password_confirmation' => 'expired-password-123',
        ])->assertUnprocessable();

        // Purana password ab bhi chale, expire token ne kuch na badla ho.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'ali@example.com', 'password' => 'secret-password',
        ])->assertOk();
    }

    public function test_log_mail_driver_writes_clear_reset_link_for_local_test(): void
    {
        config(['mail.default' => 'log']);
        Notification::fake();
        Log::spy();
        $this->postJson('/api/v1/auth/register-user', $this->patientPayload())->assertCreated();
        $user = User::first();

        $response = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'ali@example.com',
        ])->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class,
            function ($notification) use (&$token) {
                $token = $notification->token;

                return true;
            });
        $this->assertNotEmpty($token);
        $this->assertStringNotContainsString($token, $response->getContent());

        Log::shouldHaveReceived('info')
            ->with(Mockery::on(fn ($message) => is_string($message)
                && str_contains($message, '/reset-password?')
                && str_contains($message, 'token='.$token)
                && str_contains($message, 'email=ali%40example.com')))
            ->once();
    }

    public function test_change_password_revokes_other_tokens(): void
    {
        $firstToken = $this->postJson('/api/v1/auth/register-user', $this->patientPayload())
            ->assertCreated()->json('data.token');
        $secondToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'ali@example.com', 'password' => 'secret-password',
        ])->assertOk()->json('data.token');

        $this->withToken($firstToken)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'wrong-password',
            'password' => 'changed-password',
            'password_confirmation' => 'changed-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->withToken($firstToken)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'secret-password',
            'password' => 'changed-password',
            'password_confirmation' => 'changed-password',
        ])->assertOk();

        // Mojooda token chale, doosra device logout ho jaye.
        $this->withToken($firstToken)->getJson('/api/v1/me')->assertOk();
        $this->forgetAuth();
        $this->withToken($secondToken)->getJson('/api/v1/me')->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ali@example.com', 'password' => 'changed-password',
        ])->assertOk();
    }

    public function test_public_lookup_endpoints(): void
    {
        $this->doctorPayload();

        $this->getJson('/api/v1/provinces')->assertOk()
            ->assertJsonPath('data.0.name_en', 'Khyber Pakhtunkhwa');
        $this->getJson('/api/v1/cities')->assertOk()
            ->assertJsonPath('data.0.name_en', 'Peshawar')
            ->assertJsonStructure(['data' => [['id', 'province_id', 'name_en', 'name_ur']]]);
        $this->getJson('/api/v1/specializations')->assertOk()
            ->assertJsonPath('data.0.name_en', 'Cardiologist')
            ->assertJsonPath('data.0.name_roman', 'Dil ka doctor');
    }

    public function test_super_admin_seeder_needs_env_values(): void
    {
        config(['auth.admin' => ['name' => null, 'email' => null, 'password' => null]]);
        $this->seed(SuperAdminSeeder::class);
        $this->assertSame(0, User::where('role', 'admin')->count());

        config(['auth.admin' => [
            'name' => 'Super Admin',
            'email' => 'Admin@Example.com',
            'password' => 'strong-admin-password',
        ]]);
        $this->seed(SuperAdminSeeder::class);

        $admin = User::where('role', 'admin')->first();
        $this->assertNotNull($admin);
        $this->assertSame('admin@example.com', $admin->email);
        $this->assertTrue(Hash::check('strong-admin-password', $admin->password));

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@example.com', 'password' => 'strong-admin-password',
        ])->assertOk()->assertJsonPath('data.user.role', 'admin');
    }

    public function test_super_admin_login_with_local_admin_email_and_special_password(): void
    {
        config(['auth.admin' => [
            'name' => 'Usman',
            'email' => 'admin@test.com',
            'password' => 'Pa$$ #word "x" 123',
        ]]);
        $this->seed(SuperAdminSeeder::class);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@test.com', 'password' => 'Pa$$ #word "x" 123',
        ])->assertOk()->assertJsonPath('data.user.role', 'admin');
    }
}
