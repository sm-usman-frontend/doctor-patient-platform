<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Doctor;
use App\Models\DoctorMessage;
use App\Models\Province;
use App\Models\RegistrationPayment;
use App\Models\Review;
use App\Models\Specialization;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeoSecurityPhase9Test extends TestCase
{
    use RefreshDatabase;

    private Province $province;
    private City $city;
    private Specialization $specialization;
    private int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.frontend_url' => 'https://example.com']);
        $this->province = Province::create(['name_en' => 'Khyber Pakhtunkhwa', 'name_ur' => 'خیبر پختونخوا', 'slug' => 'khyber-pakhtunkhwa']);
        $this->city = City::create(['province_id' => $this->province->id, 'name_en' => 'Peshawar', 'name_ur' => 'پشاور', 'slug' => 'peshawar']);
        $this->specialization = Specialization::create([
            'name_en' => 'Cardiologist', 'name_ur' => 'دل کے ماہر',
            'name_roman' => 'Dil ka doctor', 'slug' => 'cardiologist',
        ]);
    }

    private function makeUser(string $role = 'user', array $overrides = []): User
    {
        $this->counter++;

        return User::create(array_merge([
            'name' => ucfirst($role).' '.$this->counter,
            'email' => $role.$this->counter.'@example.com',
            'phone' => '03001234567',
            'password' => 'correct-password',
            'role' => $role,
            'status' => 'active',
        ], $overrides));
    }

    private function makeDoctor(array $overrides = []): Doctor
    {
        $user = $this->makeUser('doctor');

        return Doctor::create(array_merge([
            'user_id' => $user->id,
            'name' => 'Dr Ahmed Khan',
            'name_ur' => 'ڈاکٹر احمد خان',
            'slug' => 'dr-ahmed-khan-'.$user->id,
            'specialization_id' => $this->specialization->id,
            'qualifications' => 'MBBS, FCPS',
            'experience_years' => 8,
            'clinic_name' => 'Heart Care Clinic',
            'address' => 'Main Road, Peshawar',
            'city_id' => $this->city->id,
            'province_id' => $this->province->id,
            'fee' => 2000,
            'about' => 'Heart specialist.',
            'consultation_in_clinic' => true,
            'consultation_online' => false,
            'status' => 'approved',
            'subscription_status' => 'active',
            'subscription_started_at' => now()->subDays(5),
            'subscription_ends_at' => now()->addDays(25),
            'grace_ends_at' => now()->addDays(28),
            'rating_avg' => 0,
            'rating_count' => 0,
        ], $overrides))->fresh();
    }

    public function test_sitemap_has_public_pages_and_only_public_doctors(): void
    {
        $public = $this->makeDoctor(['slug' => 'public-doctor']);
        $this->makeDoctor(['slug' => 'pending-doctor', 'status' => 'pending', 'subscription_status' => 'pending']);
        $this->makeDoctor(['slug' => 'expired-doctor', 'status' => 'expired', 'subscription_status' => 'locked',
            'subscription_ends_at' => now()->subDays(10), 'grace_ends_at' => now()->subDays(7)]);

        $response = $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = $response->getContent();

        $this->assertStringContainsString('<loc>https://example.com/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/doctors</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/doctors/'.$public->slug.'</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/doctors/city/peshawar</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/doctors/specialization/cardiologist</loc>', $xml);
        $this->assertStringContainsString('<lastmod>', $xml);
        $this->assertStringNotContainsString('pending-doctor', $xml);
        $this->assertStringNotContainsString('expired-doctor', $xml);
    }

    public function test_robots_allows_public_and_blocks_private_areas(): void
    {
        $robots = $this->get('/robots.txt')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->getContent();

        $this->assertStringContainsString("Allow: /\n", $robots);
        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Disallow: /patient/dashboard', $robots);
        $this->assertStringContainsString('Disallow: /doctor/dashboard', $robots);
        $this->assertStringContainsString('Disallow: /api/', $robots);
        $this->assertStringContainsString('Sitemap: https://example.com/sitemap.xml', $robots);
    }

    public function test_security_headers_and_csp_report_only(): void
    {
        $response = $this->getJson('/api/v1/health')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertNull($response->headers->get('Strict-Transport-Security'));

        config(['app.csp_report_only' => false]);
        $this->getJson('/api/v1/health')->assertOk()
            ->assertHeader('Content-Security-Policy');
    }

    public function test_hsts_only_on_production_https(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->get('https://localhost/api/v1/health')->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->get('http://localhost/api/v1/health')->assertOk()
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_cors_only_allows_configured_frontend_origin(): void
    {
        config(['cors.allowed_origins' => ['https://example.com']]);

        $allowed = $this->call('OPTIONS', '/api/v1/health', [], [], [], [
            'HTTP_ORIGIN' => 'https://example.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $allowed->assertSuccessful();
        $this->assertSame('https://example.com', $allowed->headers->get('Access-Control-Allow-Origin'));

        $blocked = $this->call('OPTIONS', '/api/v1/health', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $this->assertNotSame('https://evil.example', $blocked->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $blocked->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_login_rate_limit_blocks_repeated_wrong_attempts(): void
    {
        $patient = $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $patient->email,
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $patient->email,
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }

    public function test_suspended_patient_cannot_login_and_idor_checks_hold(): void
    {
        $suspended = $this->makeUser('user', ['status' => 'suspended']);
        $this->postJson('/api/v1/auth/login', [
            'email' => $suspended->email,
            'password' => 'correct-password',
        ])->assertForbidden();

        $doctor = $this->makeDoctor();
        $otherDoctor = $this->makeDoctor();
        $message = DoctorMessage::create([
            'doctor_id' => $otherDoctor->id,
            'message_en' => 'Private admin message',
            'message_ur' => 'نجی پیغام',
        ]);
        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctor/messages/'.$message->id.'/read')->assertNotFound();

        $patient = $this->makeUser();
        $otherPatient = $this->makeUser();
        $review = Review::create([
            'doctor_id' => $doctor->id, 'user_id' => $otherPatient->id,
            'rating' => 5, 'comment' => 'Good', 'is_hidden' => false,
        ]);
        Sanctum::actingAs($patient);
        $this->putJson('/api/v1/patient/reviews/'.$review->id, ['rating' => 1])->assertForbidden();
        $this->deleteJson('/api/v1/patient/reviews/'.$review->id)->assertForbidden();
    }

    public function test_patient_account_deletion_requires_password_and_removes_reviews(): void
    {
        $doctor = $this->makeDoctor();
        $patient = $this->makeUser();
        $otherPatient = $this->makeUser();
        Review::create(['doctor_id' => $doctor->id, 'user_id' => $patient->id, 'rating' => 1, 'comment' => 'Bad']);
        Review::create(['doctor_id' => $doctor->id, 'user_id' => $otherPatient->id, 'rating' => 5, 'comment' => 'Great']);
        $doctor->recalculateRating();
        $token = $patient->createToken('api')->plainTextToken;
        $email = $patient->email;

        $this->withToken($token)->deleteJson('/api/v1/me', [
            'current_password' => 'wrong-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->assertNotNull(User::find($patient->id));

        $this->withToken($token)->deleteJson('/api/v1/me', [
            'current_password' => 'correct-password',
        ])->assertOk();

        $this->assertNull(User::find($patient->id));
        $deleted = User::withTrashed()->find($patient->id);
        $this->assertNotNull($deleted->deleted_at);
        $this->assertStringStartsWith('deleted-', $deleted->email);
        $this->assertSame(0, Review::where('user_id', $patient->id)->count());
        $doctor->refresh();
        $this->assertSame(1, $doctor->rating_count);
        $this->assertSame('5.00', (string) $doctor->rating_avg);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'correct-password',
        ])->assertUnauthorized();
    }

    public function test_doctor_account_deletion_hides_profile_and_removes_files(): void
    {
        Storage::fake('public');
        Storage::fake('private');
        Storage::disk('public')->put('doctors/profile/photo.jpg', 'photo');
        Storage::disk('private')->put('payment-screenshots/secret.jpg', 'screenshot');

        $doctor = $this->makeDoctor(['profile_image' => 'doctors/profile/photo.jpg']);
        $payment = RegistrationPayment::create([
            'doctor_id' => $doctor->id, 'type' => 'first_registration',
            'method' => 'easypaisa', 'amount' => 1000,
            'screenshot_path' => 'payment-screenshots/secret.jpg', 'status' => 'verified',
        ]);
        $token = $doctor->user->createToken('api')->plainTextToken;
        $email = $doctor->user->email;
        $slug = $doctor->slug;

        $this->withToken($token)->deleteJson('/api/v1/me', [
            'current_password' => 'correct-password',
        ])->assertOk();

        $this->getJson('/api/v1/doctors/'.$slug)->assertNotFound();
        $this->assertStringNotContainsString($slug, $this->get('/sitemap.xml')->getContent());
        Storage::disk('public')->assertMissing('doctors/profile/photo.jpg');
        Storage::disk('private')->assertMissing('payment-screenshots/secret.jpg');
        $this->assertNull($payment->fresh()->screenshot_path);
        $this->assertSame(1000, $payment->fresh()->amount);
        $deletedDoctor = Doctor::withTrashed()->find($doctor->id);
        $this->assertNotNull($deletedDoctor->deleted_at);
        $this->assertSame('Deleted doctor', $deletedDoctor->name);
        $this->assertNull($deletedDoctor->search_text);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'correct-password',
        ])->assertUnauthorized();
    }

    public function test_admin_cannot_delete_account_here(): void
    {
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);

        $this->deleteJson('/api/v1/me', [
            'current_password' => 'correct-password',
        ])->assertForbidden();
        $this->assertNotNull(User::find($admin->id));
    }

    public function test_uploaded_image_exif_metadata_is_stripped(): void
    {
        $this->seed(SettingsSeeder::class);
        Storage::fake('public');
        Storage::fake('private');

        $path = tempnam(sys_get_temp_dir(), 'exif-photo-').'.jpg';
        $image = imagecreatetruecolor(40, 40);
        imagejpeg($image, $path, 90);
        imagedestroy($image);
        $jpeg = file_get_contents($path);
        $exifPayload = "Exif\0\0GPS-SECRET-LOCATION-31.5204-74.3587";
        $segment = "\xFF\xE1".pack('n', strlen($exifPayload) + 2).$exifPayload;
        file_put_contents($path, substr($jpeg, 0, 2).$segment.substr($jpeg, 2));
        $this->assertStringContainsString('GPS-SECRET-LOCATION', file_get_contents($path));

        $response = $this->post('/api/v1/auth/register-doctor', [
            'name' => 'Dr Exif Test',
            'email' => 'exif@example.com',
            'phone' => '03007654321',
            'password' => 'doctor-password',
            'password_confirmation' => 'doctor-password',
            'specialization_id' => $this->specialization->id,
            'qualifications' => 'MBBS',
            'experience_years' => 5,
            'address' => 'Main Road, Peshawar',
            'city_id' => $this->city->id,
            'province_id' => $this->province->id,
            'about' => 'Heart specialist.',
            'profile_picture' => new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true),
        ], ['Accept' => 'application/json']);

        $response->assertCreated();
        $doctor = Doctor::first();
        $this->assertNotNull($doctor->profile_image);
        Storage::disk('public')->assertExists($doctor->profile_image);
        $stored = Storage::disk('public')->get($doctor->profile_image);
        $this->assertStringNotContainsString('GPS-SECRET-LOCATION', $stored);
        $this->assertStringNotContainsString('Exif', $stored);
    }
}
