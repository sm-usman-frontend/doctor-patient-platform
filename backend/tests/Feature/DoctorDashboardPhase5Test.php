<?php

namespace Tests\Feature;

use App\Mail\DoctorRenewalApprovedMail;
use App\Mail\DoctorRenewalRejectedMail;
use App\Mail\DoctorRenewalSubmittedMail;
use App\Mail\DoctorSubscriptionMail;
use App\Models\AdminNotification;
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
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DoctorDashboardPhase5Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Province $province;
    private City $city;
    private Specialization $specialization;
    private int $counter = 0;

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
            'name_en' => 'Cardiologist', 'name_ur' => 'دل کے ماہر', 'name_roman' => 'Dil ka doctor', 'slug' => 'cardiologist',
        ]);
    }

    private function makeDoctor(array $overrides = []): Doctor
    {
        $this->counter++;
        $user = User::create([
            'name' => 'Dr Ahmed Raza', 'email' => 'doctor'.$this->counter.'@example.com',
            'phone' => '03001234567', 'password' => 'doctor-password',
            'role' => 'doctor', 'status' => 'active',
        ]);

        return Doctor::create(array_merge([
            'user_id' => $user->id, 'name' => 'Dr Ahmed Raza',
            'specialization_id' => $this->specialization->id,
            'qualifications' => 'MBBS, FCPS', 'experience_years' => 8,
            'clinic_name' => 'Heart Care Clinic', 'address' => 'Jail Road, Lahore',
            'city_id' => $this->city->id, 'province_id' => $this->province->id,
            'fee' => 2500, 'about' => 'Heart specialist.',
            'status' => 'approved', 'subscription_status' => 'active',
            'subscription_started_at' => now()->subDays(10),
            'subscription_ends_at' => now()->addDays(20),
            'grace_ends_at' => now()->addDays(23),
            'slug' => 'dr-ahmed-'.$user->id,
        ], $overrides))->fresh();
    }

    private function profilePayload(Doctor $doctor, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Dr Ahmed Raza Updated', 'name_ur' => 'ڈاکٹر احمد رضا',
            'phone' => '03219876543', 'specialization_id' => $this->specialization->id,
            'qualifications' => 'MBBS, FCPS, MRCP', 'pmdc_number' => '12345-P',
            'experience_years' => 9, 'clinic_name' => 'New Heart Clinic',
            'address' => 'Main Boulevard, Lahore', 'city_id' => $this->city->id,
            'province_id' => $this->province->id, 'fee' => 3000,
            'about' => 'Updated about.', 'about_ur' => 'اپ ڈیٹ شدہ تعارف۔',
            'consultation_in_clinic' => true, 'consultation_online' => true,
            'email' => 'hacker@example.com', 'role' => 'admin',
        ], $overrides);
    }

    private function renewalPayment(Doctor $doctor): RegistrationPayment
    {
        Storage::disk('private')->put('payment-screenshots/renewal-'.$doctor->id.'-'.uniqid().'.jpg', 'fake');

        return RegistrationPayment::create([
            'doctor_id' => $doctor->id, 'type' => 'renewal', 'method' => 'jazzcash',
            'amount' => 1000, 'screenshot_path' => 'payment-screenshots/renewal-'.$doctor->id.'.jpg',
            'status' => 'pending',
        ]);
    }

    public function test_doctor_edits_only_own_profile_and_email_role_do_not_change(): void
    {
        $doctor = $this->makeDoctor();
        $other = $this->makeDoctor();
        $patient = User::create(['name' => 'Patient', 'email' => 'p@example.com', 'password' => 'patient-password', 'role' => 'user']);

        Sanctum::actingAs($patient);
        $this->getJson('/api/v1/doctor/dashboard')->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/doctor/dashboard')->assertForbidden();

        Sanctum::actingAs($doctor->user);
        $this->getJson('/api/v1/doctor/dashboard')->assertOk()
            ->assertJsonPath('data.doctor.id', $doctor->id)
            ->assertJsonPath('data.subscription.remaining_days', 20)
            ->assertJsonPath('data.admin_contact_phone', '03205584403');
        $completeness = $this->getJson('/api/v1/doctor/dashboard')->json('data.profile_completeness');
        $this->assertGreaterThan(0, $completeness);
        $this->assertLessThanOrEqual(100, $completeness);

        $this->putJson('/api/v1/doctor/profile', $this->profilePayload($doctor))
            ->assertOk()
            ->assertJsonPath('data.name', 'Dr Ahmed Raza Updated')
            ->assertJsonPath('data.email', $doctor->user->email);

        $doctor->refresh();
        $this->assertSame('Dr Ahmed Raza Updated', $doctor->name);
        $this->assertSame('dr-ahmed-raza-updated-'.$doctor->id, $doctor->slug);
        $this->assertStringContainsString('dil ka doctor', $doctor->search_text);
        $this->assertSame('03219876543', $doctor->user->phone);
        $this->assertSame('doctor', $doctor->user->role);
        // Doosre doctor ka data bilkul nahi badla.
        $this->assertSame('Dr Ahmed Raza', $other->fresh()->name);
    }

    public function test_availability_replace_overlap_and_media_update_delete_old_file(): void
    {
        Storage::fake('public');
        $doctor = $this->makeDoctor();
        Storage::disk('public')->put('doctors/profile/old.jpg', 'old');
        $doctor->update(['profile_image' => 'doctors/profile/old.jpg']);
        Sanctum::actingAs($doctor->user);

        $this->putJson('/api/v1/doctor/availability', ['availability' => [
            ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
            ['day_of_week' => 1, 'start_time' => '12:00', 'end_time' => '15:00'],
        ]])->assertUnprocessable();

        $this->putJson('/api/v1/doctor/availability', ['availability' => [
            ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
            ['day_of_week' => 1, 'start_time' => '17:00', 'end_time' => '21:00'],
            ['day_of_week' => 3, 'start_time' => '10:00', 'end_time' => '14:00'],
        ]])->assertOk()->assertJsonCount(3, 'data.availabilities');
        $this->assertDatabaseCount('doctor_availabilities', 3);

        $this->post('/api/v1/doctor/media/profile_picture', [
            'file' => UploadedFile::fake()->image('new.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        $doctor->refresh();
        $this->assertNotSame('doctors/profile/old.jpg', $doctor->profile_image);
        Storage::disk('public')->assertMissing('doctors/profile/old.jpg');
        Storage::disk('public')->assertExists($doctor->profile_image);

        // Bari image reject.
        $this->post('/api/v1/doctor/media/profile_picture', [
            'file' => UploadedFile::fake()->create('big.jpg', 3000, 'image/jpeg'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $path = $doctor->profile_image;
        $this->deleteJson('/api/v1/doctor/media/profile_picture')->assertOk()
            ->assertJsonPath('data.profile_image_url', null);
        Storage::disk('public')->assertMissing($path);
        $this->deleteJson('/api/v1/doctor/media/unknown')->assertNotFound();
    }

    public function test_resubscription_submit_duplicate_blocked_and_admin_notified(): void
    {
        Storage::fake('private');
        Mail::fake();
        $doctor = $this->makeDoctor();
        Sanctum::actingAs($doctor->user);

        $this->getJson('/api/v1/doctor/resubscription')->assertOk()
            ->assertJsonPath('data.fee', 1000)
            ->assertJsonPath('data.pending_renewal', null);

        $response = $this->post('/api/v1/doctor/resubscription', [
            'payment_method' => 'easypaisa',
            'payment_screenshot' => UploadedFile::fake()->image('shot.jpg', 300, 300),
        ], ['Accept' => 'application/json']);
        $response->assertCreated()
            ->assertJsonPath('data.type', 'renewal')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.has_screenshot', true);

        $payment = RegistrationPayment::first();
        Storage::disk('private')->assertExists($payment->screenshot_path);
        $this->assertStringNotContainsString($payment->screenshot_path, $response->getContent());
        $this->assertSame('pending_renewal', $doctor->fresh()->subscription_status);
        $this->assertDatabaseHas('admin_notifications', [
            'doctor_id' => $doctor->id, 'type' => 'renewal_submitted',
        ]);
        Mail::assertQueued(DoctorRenewalSubmittedMail::class);

        // Doosra pending renewal rok do.
        $this->post('/api/v1/doctor/resubscription', [
            'payment_method' => 'jazzcash',
            'payment_screenshot' => UploadedFile::fake()->image('shot2.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('registration_payments', 1);

        // Admin pending payments list mein renewal aaye.
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/admin/payments?status=pending&type=renewal')->assertOk()
            ->assertJsonPath('data.data.0.type', 'renewal')
            ->assertJsonPath('data.data.0.doctor.id', $doctor->id)
            ->assertJsonPath('data.data.0.has_screenshot', true);
    }

    public function test_renewal_approve_before_expiry_extends_from_old_ending(): void
    {
        Storage::fake('private');
        Mail::fake();
        $doctor = $this->makeDoctor(); // ends +20 din
        $oldEnd = $doctor->subscription_ends_at->copy();
        $payment = $this->renewalPayment($doctor);
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/payments/{$payment->id}/approve-renewal")
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $doctor->refresh();
        $this->assertSame($oldEnd->copy()->addDays(30)->toDateString(), $doctor->subscription_ends_at->toDateString());
        $this->assertSame($oldEnd->copy()->addDays(33)->toDateString(), $doctor->grace_ends_at->toDateString());
        $this->assertSame('active', $doctor->subscription_status);
        $payment->refresh();
        $this->assertSame('verified', $payment->status);
        $this->assertSame($oldEnd->toDateString(), $payment->period_start->toDateString());
        Mail::assertQueued(DoctorRenewalApprovedMail::class);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'doctor.renewal_approved']);
    }

    public function test_renewal_approve_after_lock_unlocks_with_new_dates(): void
    {
        Storage::fake('private');
        Mail::fake();
        $doctor = $this->makeDoctor([
            'status' => 'expired', 'subscription_status' => 'locked',
            'subscription_started_at' => now()->subDays(40),
            'subscription_ends_at' => now()->subDays(10),
            'grace_ends_at' => now()->subDays(7),
        ]);
        $payment = $this->renewalPayment($doctor);
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/payments/{$payment->id}/approve-renewal")->assertOk();

        $doctor->refresh();
        $this->assertSame('approved', $doctor->status);
        $this->assertSame('active', $doctor->subscription_status);
        $this->assertFalse($doctor->isLocked());
        $this->assertSame(now()->toDateString(), $doctor->subscription_started_at->toDateString());
        $this->assertSame(now()->addDays(30)->toDateString(), $doctor->subscription_ends_at->toDateString());
        $this->assertSame(now()->addDays(33)->toDateString(), $doctor->grace_ends_at->toDateString());
    }

    public function test_renewal_reject_reason_message_and_resubmit(): void
    {
        Storage::fake('private');
        Mail::fake();
        $doctor = $this->makeDoctor(['subscription_status' => 'pending_renewal']);
        $payment = $this->renewalPayment($doctor);
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/payments/{$payment->id}/reject-renewal", [])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/payments/{$payment->id}/reject-renewal", [
            'reason' => 'Screenshot is not clear.',
        ])->assertOk();

        $this->assertSame('rejected', $payment->fresh()->status);
        $this->assertSame('active', $doctor->fresh()->subscription_status);
        $this->assertDatabaseHas('doctor_messages', [
            'doctor_id' => $doctor->id, 'type' => 'renewal_rejected',
        ]);
        Mail::assertQueued(DoctorRenewalRejectedMail::class);

        // Doctor dobara screenshot bhej sakta hai.
        Sanctum::actingAs($doctor->user);
        $this->post('/api/v1/doctor/resubscription', [
            'payment_method' => 'jazzcash',
            'payment_screenshot' => UploadedFile::fake()->image('again.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_scheduler_reminder_expiry_grace_lock_and_no_duplicates(): void
    {
        Mail::fake();
        $reminder = $this->makeDoctor([
            'subscription_started_at' => now()->subDays(27),
            'subscription_ends_at' => now()->addDays(3),
            'grace_ends_at' => now()->addDays(6),
        ]);
        $grace = $this->makeDoctor([
            'subscription_started_at' => now()->subDays(31),
            'subscription_ends_at' => now()->subDay(),
            'grace_ends_at' => now()->addDays(2),
        ]);
        $locked = $this->makeDoctor([
            'subscription_started_at' => now()->subDays(40),
            'subscription_ends_at' => now()->subDays(10),
            'grace_ends_at' => now()->subDays(7),
        ]);

        $this->artisan('subscriptions:check')->assertSuccessful();

        $this->assertDatabaseHas('doctor_messages', ['doctor_id' => $reminder->id, 'type' => 'system_reminder']);
        $this->assertSame('expiring_soon', $reminder->fresh()->subscription_status);

        $this->assertDatabaseHas('admin_notifications', ['doctor_id' => $grace->id, 'type' => 'subscription_expired']);
        $this->assertDatabaseHas('doctor_messages', ['doctor_id' => $grace->id, 'type' => 'system_grace']);
        $this->assertSame('approved', $grace->fresh()->status);
        $this->assertSame('grace_period', $grace->fresh()->subscription_status);

        $locked->refresh();
        $this->assertSame('expired', $locked->status);
        $this->assertSame('locked', $locked->subscription_status);
        $this->assertDatabaseHas('admin_notifications', ['doctor_id' => $locked->id, 'type' => 'subscription_locked']);
        $this->assertDatabaseHas('doctor_messages', ['doctor_id' => $locked->id, 'type' => 'system_locked']);
        Mail::assertQueued(DoctorSubscriptionMail::class);

        $messages = DoctorMessage::count();
        $notifications = AdminNotification::count();
        // Command dobara chalane par duplicate nahi banna chahiye.
        $this->artisan('subscriptions:check')->assertSuccessful();
        $this->assertSame($messages, DoctorMessage::count());
        $this->assertSame($notifications, AdminNotification::count());
    }

    public function test_locked_doctor_cannot_edit_but_can_resubscribe_and_read_messages(): void
    {
        Storage::fake('private');
        Mail::fake();
        $doctor = $this->makeDoctor([
            'status' => 'expired', 'subscription_status' => 'locked',
            'subscription_ends_at' => now()->subDays(10),
            'grace_ends_at' => now()->subDays(7),
        ]);
        $message = $doctor->messages()->create([
            'type' => 'admin', 'message_en' => 'Please renew.', 'message_ur' => 'تجدید کریں۔',
        ]);
        Sanctum::actingAs($doctor->user);

        $this->getJson('/api/v1/doctor/dashboard')->assertOk()
            ->assertJsonPath('data.subscription.is_locked', true)
            ->assertJsonPath('data.admin_contact_phone', '03205584403')
            ->assertJsonPath('data.banner_messages.0.message_en', 'Please renew.');
        $this->putJson('/api/v1/doctor/profile', $this->profilePayload($doctor))->assertForbidden();
        $this->putJson('/api/v1/doctor/availability', ['availability' => []])->assertForbidden();
        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'doctor-password',
            'password' => 'new-doctor-password',
            'password_confirmation' => 'new-doctor-password',
        ])->assertForbidden();

        $this->getJson('/api/v1/doctor/messages')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/doctor/messages/{$message->id}/read")->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->post('/api/v1/doctor/resubscription', [
            'payment_method' => 'easypaisa',
            'payment_screenshot' => UploadedFile::fake()->image('lock.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertCreated();
        // Lock halat pending renewal se chupni nahi chahiye.
        $this->assertSame('locked', $doctor->fresh()->subscription_status);
    }

    public function test_admin_banner_message_template_and_removal(): void
    {
        $doctor = $this->makeDoctor();
        Sanctum::actingAs($this->admin);

        $response = $this->postJson("/api/v1/admin/doctors/{$doctor->id}/message", [
            'template' => 'expiry_reminder',
        ])->assertCreated();
        $this->assertStringContainsString('continue your subscription', $response->json('data.message_en'));
        $this->assertNotEmpty($response->json('data.message_ur'));
        $messageId = $response->json('data.id');

        Sanctum::actingAs($doctor->user);
        $this->getJson('/api/v1/doctor/dashboard')->assertOk()
            ->assertJsonPath('data.unread_messages_count', 1)
            ->assertJsonPath('data.banner_messages.0.id', $messageId);

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/v1/admin/doctors/{$doctor->id}/messages/{$messageId}")->assertOk();

        Sanctum::actingAs($doctor->user);
        $this->getJson('/api/v1/doctor/dashboard')->assertOk()
            ->assertJsonPath('data.unread_messages_count', 0);
        $this->getJson('/api/v1/doctor/messages')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_doctor_reviews_hide_hidden_and_status_screens_data(): void
    {
        $doctor = $this->makeDoctor();
        $patient = User::create(['name' => 'Ali', 'email' => 'ali@example.com', 'password' => 'patient-password', 'role' => 'user']);
        $patient2 = User::create(['name' => 'Sara', 'email' => 'sara@example.com', 'password' => 'patient-password', 'role' => 'user']);
        Review::create(['doctor_id' => $doctor->id, 'user_id' => $patient->id, 'rating' => 5, 'comment' => 'Great']);
        Review::create(['doctor_id' => $doctor->id, 'user_id' => $patient2->id, 'rating' => 1, 'comment' => 'Hidden', 'is_hidden' => true]);

        Sanctum::actingAs($doctor->user);
        $this->getJson('/api/v1/doctor/reviews')->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.comment', 'Great');
        $this->getJson('/api/v1/doctor/dashboard')->assertOk()
            ->assertJsonPath('data.reviews_count', 1);

        $pending = $this->makeDoctor(['status' => 'pending', 'subscription_status' => 'pending',
            'subscription_started_at' => null, 'subscription_ends_at' => null, 'grace_ends_at' => null]);
        Sanctum::actingAs($pending->user);
        $this->getJson('/api/v1/doctor/dashboard')->assertOk()
            ->assertJsonPath('data.doctor.status', 'pending');
        $this->post('/api/v1/doctor/resubscription', [
            'payment_method' => 'easypaisa',
            'payment_screenshot' => UploadedFile::fake()->image('x.jpg'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $rejected = $this->makeDoctor(['status' => 'rejected', 'rejection_reason' => 'Documents incomplete.']);
        Sanctum::actingAs($rejected->user);
        $this->getJson('/api/v1/doctor/dashboard')->assertOk()
            ->assertJsonPath('data.doctor.status', 'rejected')
            ->assertJsonPath('data.subscription.rejection_reason', 'Documents incomplete.');
    }
}
