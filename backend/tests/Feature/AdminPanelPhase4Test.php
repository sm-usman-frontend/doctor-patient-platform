<?php

namespace Tests\Feature;

use App\Mail\DoctorApprovedMail;
use App\Mail\DoctorRegistrationSubmittedMail;
use App\Mail\DoctorRejectedMail;
use App\Models\AdminAuditLog;
use App\Models\AdminNotification;
use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\RegistrationPayment;
use App\Models\Review;
use App\Models\Specialization;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPanelPhase4Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Province $province;
    private City $city;
    private Specialization $specialization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsSeeder::class);
        $this->admin = User::create([
            'name' => 'Super Admin', 'email' => 'admin@example.com',
            'password' => 'admin-secret-password', 'role' => 'admin', 'status' => 'active',
        ]);
        $this->province = Province::create(['name_en' => 'Punjab', 'name_ur' => 'پنجاب', 'slug' => 'punjab']);
        $this->city = City::create(['province_id' => $this->province->id, 'name_en' => 'Lahore', 'name_ur' => 'لاہور', 'slug' => 'lahore']);
        $this->specialization = Specialization::create([
            'name_en' => 'Dermatologist', 'name_ur' => 'جلد کے ماہر', 'name_roman' => 'Skin specialist', 'slug' => 'dermatologist',
        ]);
    }

    private function makeDoctor(array $overrides = [], bool $withScreenshot = true): Doctor
    {
        $user = User::create([
            'name' => 'Dr Sara Khan', 'email' => 'sara'.uniqid().'@example.com',
            'phone' => '03001234567', 'password' => 'doctor-password',
            'role' => 'doctor', 'status' => 'active',
        ]);
        $doctor = Doctor::create(array_merge([
            'user_id' => $user->id, 'name' => 'Dr Sara Khan',
            'specialization_id' => $this->specialization->id,
            'qualifications' => 'MBBS, FCPS', 'experience_years' => 6,
            'clinic_name' => 'Skin Care Clinic', 'address' => 'Main Boulevard, Lahore',
            'city_id' => $this->city->id, 'province_id' => $this->province->id,
            'fee' => 2000, 'about' => 'Skin specialist.',
            'status' => 'pending', 'subscription_status' => 'pending',
            'slug' => 'dr-sara-'.$user->id,
        ], $overrides));

        if ($withScreenshot) {
            Storage::disk('private')->put('payment-screenshots/test-'.$doctor->id.'.jpg', 'fake-image-bytes');
            RegistrationPayment::create([
                'doctor_id' => $doctor->id, 'type' => 'first_registration',
                'method' => 'easypaisa', 'amount' => 1000,
                'screenshot_path' => 'payment-screenshots/test-'.$doctor->id.'.jpg',
                'status' => 'pending',
            ]);
        }

        return $doctor->fresh();
    }

    public function test_patient_and_doctor_cannot_access_admin_routes(): void
    {
        $patient = User::create(['name' => 'Patient', 'email' => 'p@example.com', 'password' => 'patient-password', 'role' => 'user']);
        $doctor = $this->makeDoctor();

        foreach ([$patient, $doctor->user] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/stats')->assertForbidden();
            $this->getJson('/api/v1/admin/doctors')->assertForbidden();
            $this->postJson("/api/v1/admin/doctors/{$doctor->id}/approve")->assertForbidden();
            $this->getJson('/api/v1/admin/settings')->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/stats')->assertUnauthorized();
    }

    public function test_approve_without_screenshot_is_rejected(): void
    {
        Mail::fake();
        $doctor = $this->makeDoctor(withScreenshot: false);
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/doctors/{$doctor->id}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame('pending', $doctor->fresh()->status);
        Mail::assertNothingQueued();
    }

    public function test_approve_with_screenshot_sets_dates_and_sends_email_without_password(): void
    {
        Storage::fake('private');
        Mail::fake();
        $doctor = $this->makeDoctor();
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/doctors/{$doctor->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.subscription_status', 'active');

        $doctor->refresh();
        $this->assertSame(now()->toDateString(), $doctor->subscription_started_at->toDateString());
        $this->assertSame(now()->addDays(30)->toDateString(), $doctor->subscription_ends_at->toDateString());
        $this->assertSame(now()->addDays(33)->toDateString(), $doctor->grace_ends_at->toDateString());
        $this->assertSame($this->admin->id, $doctor->approved_by);

        $payment = RegistrationPayment::first();
        $this->assertSame('verified', $payment->status);
        $this->assertSame(now()->toDateString(), $payment->period_start->toDateString());
        $this->assertSame(now()->addDays(30)->toDateString(), $payment->period_end->toDateString());

        Mail::assertQueued(DoctorApprovedMail::class, function (DoctorApprovedMail $mail) use ($doctor) {
            $html = $mail->render();
            return $mail->hasTo($doctor->user->email)
                && str_contains($html, $doctor->user->email)
                && str_contains($html, '/doctor/login')
                && ! str_contains($html, 'doctor-password');
        });
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'doctor.approved', 'entity_id' => $doctor->id]);
    }

    public function test_reject_requires_reason_and_sends_email(): void
    {
        Storage::fake('private');
        Mail::fake();
        $doctor = $this->makeDoctor();
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/doctors/{$doctor->id}/reject", [])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->postJson("/api/v1/admin/doctors/{$doctor->id}/reject", ['reason' => 'Payment screenshot is not clear.'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertSame('Payment screenshot is not clear.', $doctor->fresh()->rejection_reason);
        $this->assertSame('rejected', RegistrationPayment::first()->status);
        Mail::assertQueued(DoctorRejectedMail::class);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'doctor.rejected', 'entity_id' => $doctor->id]);
    }

    public function test_screenshot_only_for_admin(): void
    {
        Storage::fake('private');
        $doctor = $this->makeDoctor();
        $payment = RegistrationPayment::first();

        $this->getJson("/api/v1/admin/payments/{$payment->id}/screenshot")->assertUnauthorized();

        $patient = User::create(['name' => 'Patient', 'email' => 'p2@example.com', 'password' => 'patient-password', 'role' => 'user']);
        Sanctum::actingAs($patient);
        $this->get("/api/v1/admin/payments/{$payment->id}/screenshot")->assertForbidden();

        Sanctum::actingAs($doctor->user);
        $this->get("/api/v1/admin/payments/{$payment->id}/screenshot")->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->get("/api/v1/admin/payments/{$payment->id}/screenshot")
            ->assertOk()
            ->assertDownload('payment-screenshot-'.$payment->id.'.jpg');

        // Detail jawab mein screenshot path kabhi nahi aana chahiye.
        $detail = $this->getJson("/api/v1/admin/doctors/{$doctor->id}")->assertOk();
        $this->assertStringNotContainsString($payment->screenshot_path, $detail->getContent());
        $detail->assertJsonPath('data.payments.0.has_screenshot', true)
            ->assertJsonPath('data.can_approve', true);
    }

    public function test_settings_change_appears_on_public_payment_methods(): void
    {
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/v1/admin/settings', [
            'easypaisa_account_number' => '03001234567',
            'easypaisa_account_title' => 'Usman Qureshi',
            'jazzcash_account_number' => '03205584403',
            'jazzcash_account_title' => 'Usman Qureshi',
            'subscription_fee' => 1000, 'subscription_days' => 30, 'grace_days' => 3,
            'admin_contact_phone' => '03205584403',
        ])->assertOk()->assertJsonPath('data.easypaisa_account_number', '03001234567');

        $this->getJson('/api/v1/settings/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.methods.0.account_number', '03001234567')
            ->assertJsonPath('data.methods.1.account_number', '03205584403');

        $this->putJson('/api/v1/admin/settings', ['admin_contact_phone' => '12345'])
            ->assertUnprocessable()->assertJsonValidationErrors('admin_contact_phone');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'settings.updated']);
    }

    public function test_new_doctor_registration_creates_admin_notification_and_email(): void
    {
        Mail::fake();
        $this->postJson('/api/v1/auth/register-doctor', [
            'name' => 'Dr Ali Raza', 'email' => 'ali@example.com', 'phone' => '03007654321',
            'password' => 'doctor-password', 'password_confirmation' => 'doctor-password',
            'specialization_id' => $this->specialization->id, 'qualifications' => 'MBBS',
            'experience_years' => 4, 'address' => 'Lahore', 'city_id' => $this->city->id,
            'province_id' => $this->province->id, 'about' => 'Doctor.',
            'consultation_in_clinic' => true,
        ])->assertCreated();

        $this->assertSame(1, AdminNotification::where('type', 'doctor_registered')->count());
        Mail::assertQueued(DoctorRegistrationSubmittedMail::class);
    }

    public function test_suspend_activate_request_info_and_pmdc(): void
    {
        Storage::fake('private');
        Mail::fake();
        $doctor = $this->makeDoctor(['status' => 'approved', 'subscription_status' => 'active',
            'subscription_started_at' => now(), 'subscription_ends_at' => now()->addDays(30),
            'grace_ends_at' => now()->addDays(33)]);
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/doctors/{$doctor->id}/suspend")
            ->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->postJson("/api/v1/admin/doctors/{$doctor->id}/activate")
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame(now()->addDays(30)->toDateString(), $doctor->fresh()->subscription_ends_at->toDateString());

        $this->postJson("/api/v1/admin/doctors/{$doctor->id}/pmdc-verified", ['pmdc_verified' => true])
            ->assertOk()->assertJsonPath('data.pmdc_verified', true);

        $pending = $this->makeDoctor();
        $this->postJson("/api/v1/admin/doctors/{$pending->id}/request-info", [
            'message' => 'Please upload a clear PMDC certificate.',
        ])->assertOk();
        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertDatabaseHas('doctor_messages', ['doctor_id' => $pending->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'doctor.suspended']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'doctor.pmdc_verified_changed']);
    }

    public function test_stats_users_reviews_and_catalog_guards(): void
    {
        Storage::fake('private');
        $doctor = $this->makeDoctor();
        $patient = User::create(['name' => 'Patient', 'email' => 'patient@example.com', 'password' => 'patient-password', 'role' => 'user']);
        $review = Review::create(['doctor_id' => $doctor->id, 'user_id' => $patient->id, 'rating' => 5, 'comment' => 'Great']);
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/stats')->assertOk()
            ->assertJsonPath('data.pending_doctors', 1)
            ->assertJsonPath('data.total_patients', 1)
            ->assertJsonPath('data.reviews_today', 1)
            ->assertJsonPath('data.pending_payments', 1);

        $this->getJson('/api/v1/admin/doctors?status=pending&search=Sara')
            ->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/v1/admin/users?search=patient@example.com')
            ->assertOk()->assertJsonPath('data.total', 1);

        $this->postJson("/api/v1/admin/reviews/{$review->id}/hide")->assertOk()
            ->assertJsonPath('data.is_hidden', true);
        $this->assertSame(0, $doctor->fresh()->rating_count);
        $this->postJson("/api/v1/admin/reviews/{$review->id}/unhide")->assertOk();
        $this->assertSame(1, $doctor->fresh()->rating_count);
        $this->assertSame('5.00', (string) $doctor->fresh()->rating_avg);

        // Doctor use kar raha ho to specialization/city delete nahi hoga.
        $this->deleteJson("/api/v1/admin/specializations/{$this->specialization->id}")->assertUnprocessable();
        $this->deleteJson("/api/v1/admin/cities/{$this->city->id}")->assertUnprocessable();

        $this->postJson('/api/v1/admin/specializations', ['name_en' => 'Cardiologist', 'name_roman' => 'Dil ka doctor'])
            ->assertCreated();
        $this->postJson('/api/v1/admin/city-aliases', ['city_id' => $this->city->id, 'alias' => 'Lahor'])
            ->assertCreated()->assertJsonPath('data.normalized_alias', 'lahor');
    }
}
