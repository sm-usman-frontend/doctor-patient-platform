<?php

namespace Tests\Feature;

use App\Mail\AppointmentMail;
use App\Models\Appointment;
use App\Models\AppNotification;
use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Specialization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Phase A: appointment requests, one-time public reviews with
 * verified badge, live availability,
 * Near Me faasla tartib, notifications aur support settings.
 */
class PhaseANearMeTest extends TestCase
{
    use RefreshDatabase;

    private Province $punjab;
    private Province $sindh;
    private City $lahore;
    private City $karachi;
    private Specialization $cardiologist;
    private Specialization $dermatologist;
    private int $counter = 0;

    // Lahore ke coordinates, Near Me tests ke liye.
    private const LAHORE_LAT = 31.5204;
    private const LAHORE_LNG = 74.3587;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->punjab = Province::create(['name_en' => 'Punjab', 'name_ur' => 'پنجاب', 'slug' => 'punjab']);
        $this->sindh = Province::create(['name_en' => 'Sindh', 'name_ur' => 'سندھ', 'slug' => 'sindh']);
        $this->lahore = City::create(['province_id' => $this->punjab->id, 'name_en' => 'Lahore', 'name_ur' => 'لاہور', 'slug' => 'lahore']);
        $this->karachi = City::create(['province_id' => $this->sindh->id, 'name_en' => 'Karachi', 'name_ur' => 'کراچی', 'slug' => 'karachi']);
        $this->cardiologist = Specialization::create([
            'name_en' => 'Cardiologist', 'name_ur' => 'دل کے ماہر', 'name_roman' => 'Dil ka doctor', 'slug' => 'cardiologist',
        ]);
        $this->dermatologist = Specialization::create([
            'name_en' => 'Dermatologist', 'name_ur' => 'جلد کے ماہر', 'name_roman' => 'Skin specialist', 'slug' => 'dermatologist',
        ]);
    }

    private function makeDoctor(array $overrides = []): Doctor
    {
        $this->counter++;
        $user = User::create([
            'name' => 'Doctor '.$this->counter,
            'email' => 'doctor'.$this->counter.'@example.com',
            'phone' => '0300123456'.$this->counter % 10,
            'password' => 'doctor-password',
            'role' => 'doctor', 'status' => 'active',
        ]);

        return Doctor::create(array_merge([
            'user_id' => $user->id,
            'name' => 'Dr Ahmed '.$this->counter,
            'name_ur' => 'ڈاکٹر احمد',
            'slug' => 'dr-ahmed-'.$this->counter,
            'specialization_id' => $this->cardiologist->id,
            'qualifications' => 'MBBS, FCPS',
            'experience_years' => 8,
            'clinic_name' => 'Heart Care Clinic',
            'address' => 'Jail Road, Lahore',
            'city_id' => $this->lahore->id,
            'province_id' => $this->punjab->id,
            'fee' => 2500,
            'about' => 'Heart specialist.',
            'consultation_in_clinic' => true,
            'consultation_online' => true,
            'status' => 'approved',
            'subscription_status' => 'active',
            'subscription_started_at' => now()->subDays(10),
            'subscription_ends_at' => now()->addDays(20),
            'grace_ends_at' => now()->addDays(23),
            'rating_avg' => 0,
            'rating_count' => 0,
        ], $overrides))->fresh();
    }

    private function makePatient(string $email = 'patient@example.com', array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'Patient One', 'email' => $email,
            'phone' => '03211234567', 'password' => 'patient-password',
            'role' => 'user', 'status' => 'active',
        ], $overrides));
    }

    private function makeAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin', 'email' => 'admin@example.com',
            'password' => 'admin-password', 'role' => 'admin', 'status' => 'active',
        ]);
    }

    private function futureDate(int $days = 1): string
    {
        return now('Asia/Karachi')->addDays($days)->toDateString();
    }

    private function appointmentPayload(array $overrides = []): array
    {
        return array_merge([
            'appointment_date' => $this->futureDate(),
            'preferred_time' => '10:30',
            'consultation_type' => 'in_clinic',
            'patient_phone' => '0300 1234567',
            'note' => 'Seene mein dard hai.',
        ], $overrides);
    }

    private function requestAppointment(Doctor $doctor, User $patient, array $overrides = []): int
    {
        Sanctum::actingAs($patient);

        return $this->postJson('/api/v1/doctors/'.$doctor->slug.'/appointments',
            $this->appointmentPayload($overrides))->assertCreated()->json('data.id');
    }

    private function slugs($response): array
    {
        return collect($response->json('data.data'))->pluck('slug')->all();
    }

    public function test_appointment_request_accept_complete_notifications_and_email(): void
    {
        $doctor = $this->makeDoctor(['slug' => 'appt-doctor']);
        $patient = $this->makePatient();
        $otherPatient = $this->makePatient('other@example.com');
        $admin = $this->makeAdmin();

        Sanctum::actingAs($patient);
        $created = $this->postJson('/api/v1/doctors/appt-doctor/appointments', $this->appointmentPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.patient_phone', '03001234567') // spaces saaf
            ->assertJsonPath('data.doctor.slug', 'appt-doctor')
            ->assertJsonPath('data.appointment_date', $this->futureDate())
            ->assertJsonPath('data.preferred_time', '10:30');
        $id = $created->json('data.id');
        $this->assertStringNotContainsString('@example.com', $created->getContent());

        // Patient ki apni list, doosray patient ko kuch nahi.
        $this->getJson('/api/v1/patient/appointments')->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $id);
        Sanctum::actingAs($otherPatient);
        $this->getJson('/api/v1/patient/appointments')->assertOk()->assertJsonCount(0, 'data.data');

        // Doctor ki list mein patient phone dikhta hai.
        Sanctum::actingAs($doctor->user);
        $this->getJson('/api/v1/doctor/appointments')->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.patient_phone', '03001234567')
            ->assertJsonPath('data.data.0.patient_name', 'Patient One');

        // Admin list + status filter.
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/appointments')->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson('/api/v1/admin/appointments?status=pending')->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson('/api/v1/admin/appointments?status=accepted')->assertOk()->assertJsonCount(0, 'data.data');

        // Accept, dobara accept 422, phir complete.
        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctor/appointments/'.$id.'/accept')->assertOk()
            ->assertJsonPath('data.status', 'accepted');
        $this->postJson('/api/v1/doctor/appointments/'.$id.'/accept')->assertUnprocessable();
        $this->postJson('/api/v1/doctor/appointments/'.$id.'/complete')->assertOk()
            ->assertJsonPath('data.status', 'completed');
        $this->postJson('/api/v1/doctor/appointments/'.$id.'/cancel', ['reason' => 'Late'])
            ->assertUnprocessable();

        // Har event par dono parties ko notification: request+accept+complete.
        $this->assertSame(3, AppNotification::where('user_id', $patient->id)->count());
        $this->assertSame(3, AppNotification::where('user_id', $doctor->user->id)->count());
        Sanctum::actingAs($patient);
        $notifications = $this->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.unread_count', 3);
        $this->assertCount(3, $notifications->json('data.notifications'));
        $first = $notifications->json('data.notifications.0');
        $this->assertSame('appointment_completed', $first['type']);
        $this->assertNotEmpty($first['title_ur']);
        $this->assertNotEmpty($first['body_ur']);

        // Ek parho, phir sab parho. Doosray ki notification 404.
        $this->postJson('/api/v1/notifications/'.$first['id'].'/read')->assertOk()
            ->assertJsonPath('data.is_read', true);
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.unread_count', 2);
        $doctorNotification = AppNotification::where('user_id', $doctor->user->id)->first();
        $this->postJson('/api/v1/notifications/'.$doctorNotification->id.'/read')->assertNotFound();
        $this->postJson('/api/v1/notifications/read-all')->assertOk()
            ->assertJsonPath('data.unread_count', 0);
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.unread_count', 0);

        // Har event par dono ko email: 3 events x 2 = 6.
        Mail::assertQueued(AppointmentMail::class, 6);
        // Doctor ki email mein patient phone, patient ki email mein
        // doctor ki email kabhi nahi.
        Mail::assertQueued(AppointmentMail::class, function (AppointmentMail $mail) use ($doctor) {
            return $mail->recipient->id === $doctor->user->id
                && collect($mail->content['lines_en'])->contains(
                    fn ($line) => str_contains($line, '03001234567'));
        });
        Mail::assertQueued(AppointmentMail::class, function (AppointmentMail $mail) use ($patient, $doctor) {
            return $mail->recipient->id === $patient->id
                && ! collect($mail->content['lines_en'])->contains(
                    fn ($line) => str_contains($line, $doctor->user->email));
        });
    }

    public function test_reject_and_cancel_flows_with_reasons_and_guards(): void
    {
        $doctor = $this->makeDoctor(['slug' => 'flow-doctor']);
        $otherDoctor = $this->makeDoctor(['slug' => 'other-doctor']);
        $patient = $this->makePatient();
        $otherPatient = $this->makePatient('other@example.com');

        // Reject: wajah lazmi.
        $id = $this->requestAppointment($doctor, $patient);
        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctor/appointments/'.$id.'/reject', [])->assertUnprocessable();
        // Pending ko complete nahi kar sakte.
        $this->postJson('/api/v1/doctor/appointments/'.$id.'/complete')->assertUnprocessable();
        // Doosra doctor is appointment ko haath nahi laga sakta.
        Sanctum::actingAs($otherDoctor->user);
        $this->postJson('/api/v1/doctor/appointments/'.$id.'/accept')->assertNotFound();
        $this->getJson('/api/v1/doctor/appointments')->assertOk()->assertJsonCount(0, 'data.data');

        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctor/appointments/'.$id.'/reject', ['reason' => 'Clinic band hai us din.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.status_reason', 'Clinic band hai us din.');
        // Patient ko wajah notification mein mili.
        $patientNotification = AppNotification::where('user_id', $patient->id)
            ->where('type', 'appointment_rejected')->first();
        $this->assertStringContainsString('Clinic band hai us din.', $patientNotification->body_en);

        // Patient cancel (wajah optional), doosra patient cancel nahi kar sakta.
        $id2 = $this->requestAppointment($doctor, $patient, ['appointment_date' => $this->futureDate(2)]);
        Sanctum::actingAs($otherPatient);
        $this->postJson('/api/v1/patient/appointments/'.$id2.'/cancel', [])->assertNotFound();
        Sanctum::actingAs($patient);
        $this->postJson('/api/v1/patient/appointments/'.$id2.'/cancel', ['reason' => 'Plan badal gaya.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_by', 'patient')
            ->assertJsonPath('data.status_reason', 'Plan badal gaya.');
        $this->postJson('/api/v1/patient/appointments/'.$id2.'/cancel', [])->assertUnprocessable();

        // Doctor cancel accepted appointment par, wajah lazmi.
        $id3 = $this->requestAppointment($doctor, $patient, ['appointment_date' => $this->futureDate(3)]);
        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctor/appointments/'.$id3.'/accept')->assertOk();
        $this->postJson('/api/v1/doctor/appointments/'.$id3.'/cancel', [])->assertUnprocessable();
        $this->postJson('/api/v1/doctor/appointments/'.$id3.'/cancel', ['reason' => 'Emergency aa gayi.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_by', 'doctor');
        $this->assertDatabaseHas('appointments', ['id' => $id3, 'status' => 'cancelled']);
    }

    public function test_appointment_validation_and_role_guards(): void
    {
        $doctor = $this->makeDoctor(['slug' => 'guard-doctor', 'consultation_online' => false]);
        $hidden = $this->makeDoctor([
            'slug' => 'hidden-doctor', 'status' => 'pending', 'subscription_status' => 'pending',
        ]);
        $patient = $this->makePatient();
        $admin = $this->makeAdmin();

        // Guest 401, doctor/admin patient ban kar request nahi bhej sakte.
        $this->postJson('/api/v1/doctors/guard-doctor/appointments', $this->appointmentPayload())
            ->assertUnauthorized();
        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctors/guard-doctor/appointments', $this->appointmentPayload())
            ->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/doctors/guard-doctor/appointments', $this->appointmentPayload())
            ->assertForbidden();

        Sanctum::actingAs($patient);
        // Guzri date 422.
        $this->postJson('/api/v1/doctors/guard-doctor/appointments',
            $this->appointmentPayload(['appointment_date' => $this->futureDate(-1)]))
            ->assertUnprocessable()->assertJsonValidationErrors('appointment_date');
        // Doctor online nahi deta, online request 422.
        $this->postJson('/api/v1/doctors/guard-doctor/appointments',
            $this->appointmentPayload(['consultation_type' => 'online']))
            ->assertUnprocessable()->assertJsonValidationErrors('consultation_type');
        // Ghalat phone 422.
        $this->postJson('/api/v1/doctors/guard-doctor/appointments',
            $this->appointmentPayload(['patient_phone' => '12345']))
            ->assertUnprocessable()->assertJsonValidationErrors('patient_phone');
        // Publicly visible na ho to 404.
        $this->postJson('/api/v1/doctors/'.$hidden->slug.'/appointments', $this->appointmentPayload())
            ->assertNotFound();
        $this->postJson('/api/v1/doctors/koi-doctor-nahi/appointments', $this->appointmentPayload())
            ->assertNotFound();

        // Duplicate pending: ek patient+doctor+date par doosri pending 422.
        $this->postJson('/api/v1/doctors/guard-doctor/appointments', $this->appointmentPayload())
            ->assertCreated();
        $duplicate = $this->postJson('/api/v1/doctors/guard-doctor/appointments',
            $this->appointmentPayload(['preferred_time' => '12:00']))->assertUnprocessable();
        $this->assertStringContainsString('pending', strtolower($duplicate->json('message')));
        // Doosri date par request ja sakti hai.
        $this->postJson('/api/v1/doctors/guard-doctor/appointments',
            $this->appointmentPayload(['appointment_date' => $this->futureDate(5)]))
            ->assertCreated();
        $this->assertSame(2, Appointment::count());
    }

    public function test_public_review_once_and_verified_badge_only_after_confirmed_appointment(): void
    {
        $doctor = $this->makeDoctor(['slug' => 'verified-doctor']);
        $patient = $this->makePatient();
        $pendingPatient = $this->makePatient('pending@example.com');
        $oldPatient = $this->makePatient('old@example.com');
        $urduPatient = $this->makePatient('urdu@example.com', ['preferred_locale' => 'ur']);

        // Baghair appointment registered patient rating de sakta hai,
        // lekin Verified Patient badge nahi milta.
        Sanctum::actingAs($patient);
        $this->getJson('/api/v1/doctors/verified-doctor')->assertOk()
            ->assertJsonPath('data.can_review', true);
        $this->postJson('/api/v1/doctors/verified-doctor/reviews', [
            'rating' => 4, 'comment' => 'Baghair appointment review.',
        ])->assertCreated()->assertJsonPath('data.is_verified', false);
        $this->getJson('/api/v1/doctors/verified-doctor')->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.my_review.is_verified', false)
            ->assertJsonPath('data.reviews.data.0.is_verified', false);

        // Sirf pending appointment par bhi badge nahi milta.
        $this->requestAppointment($doctor, $pendingPatient);
        Sanctum::actingAs($pendingPatient);
        $this->postJson('/api/v1/doctors/verified-doctor/reviews', ['rating' => 3])
            ->assertCreated()->assertJsonPath('data.is_verified', false);

        // Accepted appointment walay patient ko verified badge milta hai.
        $acceptedPatient = $this->makePatient('accepted@example.com');
        $id = $this->requestAppointment($doctor, $acceptedPatient);
        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctor/appointments/'.$id.'/accept')->assertOk();
        Sanctum::actingAs($acceptedPatient);
        $this->postJson('/api/v1/doctors/verified-doctor/reviews', [
            'rating' => 5, 'comment' => 'Bohat achay doctor.',
        ])->assertCreated()->assertJsonPath('data.is_verified', true);
        $this->getJson('/api/v1/doctors/verified-doctor')->assertOk()
            ->assertJsonPath('data.my_review.is_verified', true);
        $verified = collect($this->getJson('/api/v1/doctors/verified-doctor')->json('data.reviews.data'))
            ->firstWhere('comment', 'Bohat achay doctor.');
        $this->assertTrue($verified['is_verified']);

        // Completed appointment par bhi badge milta hai.
        $completedPatient = $this->makePatient('completed@example.com');
        $completedId = $this->requestAppointment($doctor, $completedPatient);
        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctor/appointments/'.$completedId.'/accept')->assertOk();
        $this->postJson('/api/v1/doctor/appointments/'.$completedId.'/complete')->assertOk();
        Sanctum::actingAs($completedPatient);
        $this->postJson('/api/v1/doctors/verified-doctor/reviews', ['rating' => 5])
            ->assertCreated()->assertJsonPath('data.is_verified', true);

        // Guest can_review false hai.
        auth()->forgetGuards();
        $this->getJson('/api/v1/doctors/verified-doctor')->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.my_review', null);

        // Purana review delete nahi hota aur dusri rating se badalta nahi.
        $oldReview = Review::create([
            'doctor_id' => $doctor->id, 'user_id' => $oldPatient->id,
            'rating' => 3, 'comment' => 'Purana review.',
        ]);
        $doctor->recalculateRating();
        Sanctum::actingAs($oldPatient);
        $this->getJson('/api/v1/doctors/verified-doctor')->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.my_review.id', $oldReview->id);
        $this->postJson('/api/v1/doctors/verified-doctor/reviews', [
            'rating' => 1, 'comment' => 'Badalna hai.',
        ])->assertStatus(409)->assertJsonPath('errors.code.0', 'already_rated');
        $this->assertDatabaseHas('reviews', [
            'id' => $oldReview->id, 'rating' => 3, 'comment' => 'Purana review.',
        ]);

        // Urdu preferred locale walay patient ko dusri rating par Urdu
        // message milta hai.
        Sanctum::actingAs($urduPatient);
        $this->postJson('/api/v1/doctors/verified-doctor/reviews', ['rating' => 5])
            ->assertCreated();
        $this->postJson('/api/v1/doctors/verified-doctor/reviews', ['rating' => 1])
            ->assertStatus(409)
            ->assertJsonPath('message', 'آپ اس ڈاکٹر کو پہلے ہی ریٹنگ دے چکے ہیں۔ ایک اکاؤنٹ سے ایک ڈاکٹر کو صرف ایک بار ریٹنگ دی جا سکتی ہے۔');
    }

    public function test_live_availability_badge_filter_and_next_day_reset(): void
    {
        $doctor = $this->makeDoctor(['slug' => 'live-doctor']);
        $other = $this->makeDoctor(['slug' => 'quiet-doctor']);
        $pending = $this->makeDoctor([
            'slug' => 'pending-live', 'status' => 'pending', 'subscription_status' => 'pending',
        ]);
        $patient = $this->makePatient();

        // Set karne se pehle live_status null.
        $card = collect($this->getJson('/api/v1/doctors')->json('data.data'))
            ->firstWhere('slug', 'live-doctor');
        $this->assertNull($card['live_status']);
        $profile = $this->getJson('/api/v1/doctors/live-doctor')->assertOk();
        $this->assertNull($profile->json('data.live_status'));

        // Patient live availability set nahi kar sakta, pending doctor bhi nahi.
        Sanctum::actingAs($patient);
        $this->postJson('/api/v1/doctor/live-availability', ['available' => true])->assertForbidden();
        Sanctum::actingAs($pending->user);
        $this->postJson('/api/v1/doctor/live-availability', ['available' => true])->assertForbidden();

        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctor/live-availability', ['available' => true])->assertOk()
            ->assertJsonPath('data.live_status', 'available')
            ->assertJsonPath('data.live_available_date', now('Asia/Karachi')->toDateString());

        // Listing badge + filter.
        $this->assertSame(['live-doctor'], $this->slugs(
            $this->getJson('/api/v1/doctors?live_available_today=1')->assertOk()));
        $card = collect($this->getJson('/api/v1/doctors')->json('data.data'))
            ->firstWhere('slug', 'live-doctor');
        $this->assertSame('available', $card['live_status']);
        $this->getJson('/api/v1/doctors/live-doctor')->assertOk()
            ->assertJsonPath('data.live_status', 'available');
        // Doctor apni profile mein bhi dekhta hai.
        Sanctum::actingAs($doctor->user);
        $this->getJson('/api/v1/doctor/profile')->assertOk()
            ->assertJsonPath('data.live_status', 'available')
            ->assertJsonPath('data.live_available_date', now('Asia/Karachi')->toDateString());

        // Unavailable mark karne par badge unavailable, filter se bahar.
        $this->postJson('/api/v1/doctor/live-availability', ['available' => false])->assertOk()
            ->assertJsonPath('data.live_status', 'unavailable');
        $this->assertSame([], $this->slugs(
            $this->getJson('/api/v1/doctors?live_available_today=1')->assertOk()));
        $card = collect($this->getJson('/api/v1/doctors')->json('data.data'))
            ->firstWhere('slug', 'live-doctor');
        $this->assertSame('unavailable', $card['live_status']);

        // Kal ki setting aaj null (aglay din reset).
        $doctor->update([
            'live_available' => true,
            'live_available_date' => now('Asia/Karachi')->subDay()->toDateString(),
        ]);
        $card = collect($this->getJson('/api/v1/doctors')->json('data.data'))
            ->firstWhere('slug', 'live-doctor');
        $this->assertNull($card['live_status']);
        $this->assertSame([], $this->slugs(
            $this->getJson('/api/v1/doctors?live_available_today=1')->assertOk()));
        $this->assertNotNull($other);
    }

    public function test_near_me_distance_order_radius_and_city_fallback(): void
    {
        // Exact location walay: near ~1.1km, derma ~2.2km, mid ~11.1km
        // (sheher Karachi likha hai lekin location Lahore ke qareeb hai),
        // far Karachi ~1030km.
        $near = $this->makeDoctor([
            'slug' => 'near-doctor', 'latitude' => self::LAHORE_LAT + 0.01, 'longitude' => self::LAHORE_LNG,
        ]);
        $derma = $this->makeDoctor([
            'slug' => 'derma-near', 'specialization_id' => $this->dermatologist->id,
            'latitude' => self::LAHORE_LAT + 0.02, 'longitude' => self::LAHORE_LNG,
        ]);
        $mid = $this->makeDoctor([
            'slug' => 'mid-doctor', 'city_id' => $this->karachi->id, 'province_id' => $this->sindh->id,
            'latitude' => self::LAHORE_LAT + 0.10, 'longitude' => self::LAHORE_LNG,
        ]);
        $far = $this->makeDoctor([
            'slug' => 'far-doctor', 'city_id' => $this->karachi->id, 'province_id' => $this->sindh->id,
            'latitude' => 24.8608, 'longitude' => 67.0011,
        ]);
        // Bina exact location: Lahore wala fallback, Karachi wala aakhir mein.
        $fallback = $this->makeDoctor(['slug' => 'city-fallback']);
        $otherCity = $this->makeDoctor([
            'slug' => 'other-city', 'city_id' => $this->karachi->id, 'province_id' => $this->sindh->id,
        ]);

        $geo = 'lat='.self::LAHORE_LAT.'&lng='.self::LAHORE_LNG;

        // Bina radius: exact faaslay se, phir bina location walay aakhir mein.
        $response = $this->getJson('/api/v1/doctors?'.$geo)->assertOk();
        $this->assertSame(
            ['near-doctor', 'derma-near', 'mid-doctor', 'far-doctor', 'city-fallback', 'other-city'],
            $this->slugs($response),
        );
        $this->assertSame(6, $response->json('data.total'));
        $cards = collect($response->json('data.data'))->keyBy('slug');
        $this->assertEqualsWithDelta(1.1, $cards['near-doctor']['distance_km'], 0.2);
        $this->assertSame('exact', $cards['near-doctor']['distance_basis']);
        $this->assertGreaterThan(900, $cards['far-doctor']['distance_km']);
        $this->assertNull($cards['city-fallback']['distance_km']);
        $this->assertSame('city', $cards['city-fallback']['distance_basis']);

        // Pagination manual lekin total sahi.
        $page2 = $this->getJson('/api/v1/doctors?'.$geo.'&per_page=2&page=2')->assertOk();
        $this->assertSame(['mid-doctor', 'far-doctor'], $this->slugs($page2));
        $this->assertSame(6, $page2->json('data.total'));
        $this->assertSame(3, $page2->json('data.last_page'));

        // Radius 10, city maloom nahi: sirf radius ke andar exact.
        $this->assertSame(['near-doctor', 'derma-near'], $this->slugs(
            $this->getJson('/api/v1/doctors?'.$geo.'&radius_km=10')->assertOk()));

        // Radius 25 + city_id Lahore: exact radius ke andar (mid ka
        // sheher Karachi hai phir bhi aata hai), phir Lahore fallback.
        // Far exact radius se bahar exclude, other-city fallback nahi.
        $this->assertSame(['near-doctor', 'derma-near', 'mid-doctor', 'city-fallback'], $this->slugs(
            $this->getJson('/api/v1/doctors?'.$geo.'&radius_km=25&city_id='.$this->lahore->id)->assertOk()));

        // Smart search q ke sath: specialization sakht (derma bahar),
        // parsed city sakht filter nahi (mid phir bhi aata hai),
        // city sirf fallback tartib ke liye.
        $this->assertSame(['near-doctor', 'mid-doctor', 'city-fallback'], $this->slugs(
            $this->getJson('/api/v1/doctors?'.$geo.'&radius_km=25&q='.urlencode('Cardiologist in Lahore'))->assertOk()));

        // Bina lat/lng distance fields null.
        $card = collect($this->getJson('/api/v1/doctors')->json('data.data'))->first();
        $this->assertNull($card['distance_km']);
        $this->assertNull($card['distance_basis']);

        // Pakistan se bahar coordinates 422, akela lat 422, ghalat radius 422.
        $this->getJson('/api/v1/doctors?lat=51.5074&lng=-0.1278')->assertUnprocessable();
        $this->getJson('/api/v1/doctors?lat='.self::LAHORE_LAT)->assertUnprocessable();
        $this->getJson('/api/v1/doctors?'.$geo.'&radius_km=15')->assertUnprocessable();

        $this->assertNotNull($near);
        $this->assertNotNull($derma);
        $this->assertNotNull($mid);
        $this->assertNotNull($far);
        $this->assertNotNull($fallback);
        $this->assertNotNull($otherCity);
    }

    public function test_patient_phone_never_public_and_support_settings(): void
    {
        $doctor = $this->makeDoctor(['slug' => 'privacy-doctor']);
        $patient = $this->makePatient();
        $this->requestAppointment($doctor, $patient, ['patient_phone' => '03009998877']);

        $listing = $this->getJson('/api/v1/doctors')->assertOk()->getContent();
        $profile = $this->getJson('/api/v1/doctors/privacy-doctor')->assertOk()->getContent();
        foreach ([$listing, $profile] as $body) {
            $this->assertStringNotContainsString('03009998877', $body);
            $this->assertStringNotContainsString($doctor->user->email, $body);
            $this->assertStringNotContainsString($patient->email, $body);
        }

        // Support endpoint settings se.
        Setting::updateOrCreate(['key' => 'admin_contact_phone'], ['value' => '03205584403']);
        Setting::updateOrCreate(['key' => 'support_hours'], ['value' => '9 AM - 9 PM']);
        $this->getJson('/api/v1/settings/support')->assertOk()
            ->assertJsonPath('data.whatsapp_number', '03205584403')
            ->assertJsonPath('data.support_hours', '9 AM - 9 PM');

        // Admin support_hours edit kar sakta hai.
        Sanctum::actingAs($this->makeAdmin());
        $this->putJson('/api/v1/admin/settings', ['support_hours' => '10 AM - 10 PM'])->assertOk()
            ->assertJsonPath('data.support_hours', '10 AM - 10 PM');
        $this->getJson('/api/v1/settings/support')->assertOk()
            ->assertJsonPath('data.support_hours', '10 AM - 10 PM');
    }

    public function test_doctor_registration_and_profile_latitude_longitude(): void
    {
        $payload = [
            'name' => 'Dr Location', 'email' => 'location@example.com',
            'phone' => '03007654321', 'password' => 'doctor-password-1',
            'password_confirmation' => 'doctor-password-1',
            'specialization_id' => $this->cardiologist->id,
            'qualifications' => 'MBBS', 'experience_years' => 5,
            'address' => 'Main Boulevard, Lahore',
            'city_id' => $this->lahore->id, 'province_id' => $this->punjab->id,
            'about' => 'Doctor about.',
            'consultation_in_clinic' => true, 'consultation_online' => false,
        ];

        // Lat/lng ke sath registration.
        $this->postJson('/api/v1/auth/register-doctor', array_merge($payload, [
            'latitude' => 31.5204, 'longitude' => 74.3587,
        ]))->assertCreated();
        $doctor = Doctor::whereHas('user', fn ($q) => $q->where('email', 'location@example.com'))->first();
        $this->assertEqualsWithDelta(31.5204, (float) $doctor->latitude, 0.0001);
        $this->assertEqualsWithDelta(74.3587, (float) $doctor->longitude, 0.0001);

        // Sirf latitude 422, Pakistan se bahar 422.
        $this->postJson('/api/v1/auth/register-doctor', array_merge($payload, [
            'email' => 'only-lat@example.com', 'latitude' => 31.5204,
        ]))->assertUnprocessable()->assertJsonValidationErrors('longitude');
        $this->postJson('/api/v1/auth/register-doctor', array_merge($payload, [
            'email' => 'london@example.com', 'latitude' => 51.5074, 'longitude' => -0.1278,
        ]))->assertUnprocessable();

        // Khali string dono null ban jati hai.
        $this->postJson('/api/v1/auth/register-doctor', array_merge($payload, [
            'email' => 'empty-loc@example.com', 'latitude' => '', 'longitude' => '',
        ]))->assertCreated();
        $emptyDoctor = Doctor::whereHas('user', fn ($q) => $q->where('email', 'empty-loc@example.com'))->first();
        $this->assertNull($emptyDoctor->latitude);
        $this->assertNull($emptyDoctor->longitude);

        // Approved doctor profile update mein lat/lng.
        $approved = $this->makeDoctor(['slug' => 'profile-loc']);
        Sanctum::actingAs($approved->user);
        $update = [
            'name' => $approved->name, 'phone' => '03001234567',
            'specialization_id' => $this->cardiologist->id,
            'qualifications' => 'MBBS, FCPS', 'experience_years' => 8,
            'address' => 'Jail Road, Lahore',
            'city_id' => $this->lahore->id, 'province_id' => $this->punjab->id,
            'about' => 'Heart specialist.',
            'consultation_in_clinic' => true, 'consultation_online' => true,
        ];
        $this->putJson('/api/v1/doctor/profile', array_merge($update, [
            'latitude' => 31.5304, 'longitude' => 74.3687,
        ]))->assertOk()
            ->assertJsonPath('data.latitude', 31.5304)
            ->assertJsonPath('data.longitude', 74.3687);
        // Sirf ek coordinate 422.
        $this->putJson('/api/v1/doctor/profile', array_merge($update, [
            'latitude' => 31.5304,
        ]))->assertUnprocessable()->assertJsonValidationErrors('longitude');
        // Dono khali string se location saaf.
        $this->putJson('/api/v1/doctor/profile', array_merge($update, [
            'latitude' => '', 'longitude' => '',
        ]))->assertOk()
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null);
    }
}
