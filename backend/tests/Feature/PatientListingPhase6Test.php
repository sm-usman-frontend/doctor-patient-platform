<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\City;
use App\Models\Doctor;
use App\Models\DoctorAvailability;
use App\Models\Province;
use App\Models\Review;
use App\Models\Specialization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PatientListingPhase6Test extends TestCase
{
    use RefreshDatabase;

    private Province $punjab;
    private Province $sindh;
    private City $lahore;
    private City $karachi;
    private Specialization $cardiologist;
    private Specialization $dermatologist;
    private int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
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
            'phone' => '0300123456'.$this->counter,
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
            'pmdc_number' => '12345-P',
            'pmdc_verified' => false,
            'experience_years' => 8,
            'clinic_name' => 'Heart Care Clinic',
            'address' => 'Jail Road, Lahore',
            'city_id' => $this->lahore->id,
            'province_id' => $this->punjab->id,
            'fee' => 2500,
            'about' => 'Heart specialist.',
            'about_ur' => 'دل کے ماہر ہیں۔',
            'consultation_in_clinic' => true,
            'consultation_online' => false,
            'status' => 'approved',
            'subscription_status' => 'active',
            'subscription_started_at' => now()->subDays(10),
            'subscription_ends_at' => now()->addDays(20),
            'grace_ends_at' => now()->addDays(23),
            'rating_avg' => 0,
            'rating_count' => 0,
        ], $overrides))->fresh();
    }

    private function makePatient(string $email = 'patient@example.com'): User
    {
        return User::create([
            'name' => 'Patient One', 'email' => $email,
            'phone' => '03211234567', 'password' => 'patient-password',
            'role' => 'user', 'status' => 'active',
        ]);
    }

    /** Accepted appointment sirf Verified Patient badge ke liye hai. */
    private function makeAcceptedAppointment(Doctor $doctor, User $patient): Appointment
    {
        return Appointment::create([
            'doctor_id' => $doctor->id,
            'patient_id' => $patient->id,
            'appointment_date' => now('Asia/Karachi')->toDateString(),
            'preferred_time' => '10:00',
            'consultation_type' => 'in_clinic',
            'patient_phone' => '03211234567',
            'status' => 'accepted',
        ]);
    }

    private function slugs($response): array
    {
        return collect($response->json('data.data'))->pluck('slug')->all();
    }

    public function test_only_approved_active_or_grace_doctors_are_listed(): void
    {
        $active = $this->makeDoctor(['slug' => 'active-doctor']);
        $grace = $this->makeDoctor([
            'slug' => 'grace-doctor', 'subscription_status' => 'grace_period',
            'subscription_ends_at' => now()->subDay(), 'grace_ends_at' => now()->addDays(2),
        ]);
        $this->makeDoctor(['slug' => 'pending-doctor', 'status' => 'pending', 'subscription_status' => 'pending']);
        $this->makeDoctor(['slug' => 'rejected-doctor', 'status' => 'rejected', 'subscription_status' => 'pending']);
        $this->makeDoctor(['slug' => 'suspended-doctor', 'status' => 'suspended']);
        $this->makeDoctor([
            'slug' => 'expired-doctor', 'status' => 'expired', 'subscription_status' => 'locked',
            'subscription_ends_at' => now()->subDays(10), 'grace_ends_at' => now()->subDays(7),
        ]);
        // Scheduler abhi nahi chala lekin grace bhi guzar gaya, phir bhi na dikhe.
        $this->makeDoctor([
            'slug' => 'stale-expired-doctor', 'subscription_status' => 'grace_period',
            'subscription_ends_at' => now()->subDays(10), 'grace_ends_at' => now()->subDays(7),
        ]);

        $response = $this->getJson('/api/v1/doctors')->assertOk();
        $this->assertEqualsCanonicalizing(['active-doctor', 'grace-doctor'], $this->slugs($response));
        $this->assertSame(2, $response->json('data.total'));

        // Public jawab mein email ya payment maloomat kabhi nahi.
        $body = $response->getContent();
        $this->assertStringNotContainsString('@example.com', $body);
        $this->assertStringNotContainsString('screenshot', $body);
        $this->assertStringNotContainsString('easypaisa', strtolower($body));

        $this->getJson('/api/v1/doctors/'.$active->slug)->assertOk();
        $this->getJson('/api/v1/doctors/'.$grace->slug)->assertOk();
        foreach (['pending-doctor', 'rejected-doctor', 'suspended-doctor', 'expired-doctor', 'stale-expired-doctor'] as $slug) {
            $this->getJson('/api/v1/doctors/'.$slug)->assertNotFound();
        }
    }

    public function test_filters_sort_and_simple_search(): void
    {
        $cheap = $this->makeDoctor([
            'slug' => 'cheap-online', 'name' => 'Dr Bilal', 'fee' => 1000,
            'experience_years' => 5, 'rating_avg' => 4.50, 'rating_count' => 10,
            'consultation_online' => true, 'consultation_in_clinic' => false,
        ]);
        $expensive = $this->makeDoctor([
            'slug' => 'expensive-clinic', 'name' => 'Dr Sara', 'fee' => 5000,
            'experience_years' => 15, 'rating_avg' => 3.50, 'rating_count' => 4,
            'specialization_id' => $this->dermatologist->id,
            'city_id' => $this->karachi->id, 'province_id' => $this->sindh->id,
        ]);
        $middle = $this->makeDoctor([
            'slug' => 'middle-doctor', 'name' => 'Dr Usman', 'fee' => 3000,
            'experience_years' => 10, 'rating_avg' => 5.00, 'rating_count' => 2,
            'consultation_online' => true,
        ]);

        $this->assertSame(['cheap-online'], $this->slugs(
            $this->getJson('/api/v1/doctors?specialization_id='.$this->cardiologist->id.'&fee_max=1500')->assertOk()));
        $this->assertSame(['expensive-clinic'], $this->slugs(
            $this->getJson('/api/v1/doctors?city_id='.$this->karachi->id)->assertOk()));
        $this->assertSame(['expensive-clinic'], $this->slugs(
            $this->getJson('/api/v1/doctors?province_id='.$this->sindh->id)->assertOk()));
        $this->assertEqualsCanonicalizing(['expensive-clinic', 'middle-doctor'], $this->slugs(
            $this->getJson('/api/v1/doctors?fee_min=3000')->assertOk()));
        $this->assertEqualsCanonicalizing(['cheap-online', 'middle-doctor'], $this->slugs(
            $this->getJson('/api/v1/doctors?min_rating=4.5')->assertOk()));
        $this->assertEqualsCanonicalizing(['cheap-online', 'middle-doctor'], $this->slugs(
            $this->getJson('/api/v1/doctors?consultation=online')->assertOk()));
        $this->assertEqualsCanonicalizing(['expensive-clinic', 'middle-doctor'], $this->slugs(
            $this->getJson('/api/v1/doctors?consultation=in_clinic')->assertOk()));

        // Sorts.
        $this->assertSame(['middle-doctor', 'cheap-online', 'expensive-clinic'], $this->slugs(
            $this->getJson('/api/v1/doctors?sort=rating')->assertOk()));
        $this->assertSame(['cheap-online', 'middle-doctor', 'expensive-clinic'], $this->slugs(
            $this->getJson('/api/v1/doctors?sort=fee_asc')->assertOk()));
        $this->assertSame(['expensive-clinic', 'middle-doctor', 'cheap-online'], $this->slugs(
            $this->getJson('/api/v1/doctors?sort=fee_desc')->assertOk()));
        $this->assertSame(['expensive-clinic', 'middle-doctor', 'cheap-online'], $this->slugs(
            $this->getJson('/api/v1/doctors?sort=experience')->assertOk()));

        // Simple q search naam, specialization aur city par.
        $this->assertSame(['cheap-online'], $this->slugs(
            $this->getJson('/api/v1/doctors?q=Bilal')->assertOk()));
        $this->assertSame(['expensive-clinic'], $this->slugs(
            $this->getJson('/api/v1/doctors?q=Dermatologist')->assertOk()));
        $this->assertSame(['expensive-clinic'], $this->slugs(
            $this->getJson('/api/v1/doctors?q=Karachi')->assertOk()));

        // Card data, PMDC badge sirf admin ke on karne par.
        $cheap->update(['pmdc_verified' => true]);
        $card = collect($this->getJson('/api/v1/doctors?q=Bilal')->json('data.data'))->first();
        $this->assertTrue($card['pmdc_verified']);
        $this->assertSame('Cardiologist', $card['specialization']['name_en']);
        $this->assertSame('Lahore', $card['city']['name_en']);
        $this->assertSame(4.5, $card['rating_avg']);
        $this->assertArrayNotHasKey('phone', $card);
        $this->assertArrayNotHasKey('email', $card);
    }

    public function test_available_today_uses_karachi_day_and_active_slots(): void
    {
        $today = now('Asia/Karachi')->dayOfWeek;
        $otherDay = ($today + 1) % 7;

        $available = $this->makeDoctor(['slug' => 'available-today']);
        $notAvailable = $this->makeDoctor(['slug' => 'not-available-today']);
        $inactive = $this->makeDoctor(['slug' => 'inactive-slot-today']);

        DoctorAvailability::create([
            'doctor_id' => $available->id, 'day_of_week' => $today,
            'start_time' => '09:00', 'end_time' => '13:00', 'is_active' => true,
        ]);
        DoctorAvailability::create([
            'doctor_id' => $notAvailable->id, 'day_of_week' => $otherDay,
            'start_time' => '09:00', 'end_time' => '13:00', 'is_active' => true,
        ]);
        DoctorAvailability::create([
            'doctor_id' => $inactive->id, 'day_of_week' => $today,
            'start_time' => '09:00', 'end_time' => '13:00', 'is_active' => false,
        ]);

        $this->assertSame(['available-today'], $this->slugs(
            $this->getJson('/api/v1/doctors?available_today=1')->assertOk()));
    }

    public function test_profile_detail_and_hidden_reviews(): void
    {
        $doctor = $this->makeDoctor(['slug' => 'profile-doctor', 'pmdc_verified' => true]);
        $patient = $this->makePatient();
        $other = $this->makePatient('other@example.com');
        DoctorAvailability::create([
            'doctor_id' => $doctor->id, 'day_of_week' => 1,
            'start_time' => '09:00', 'end_time' => '13:00', 'is_active' => true,
        ]);
        Review::create(['doctor_id' => $doctor->id, 'user_id' => $patient->id, 'rating' => 5, 'comment' => 'Bohat achay doctor.']);
        Review::create(['doctor_id' => $doctor->id, 'user_id' => $other->id, 'rating' => 1, 'comment' => 'Chupaya gaya.', 'is_hidden' => true]);
        $doctor->recalculateRating();

        $response = $this->getJson('/api/v1/doctors/profile-doctor')->assertOk()
            ->assertJsonPath('data.name', $doctor->name)
            ->assertJsonPath('data.phone', $doctor->user->phone)
            ->assertJsonPath('data.pmdc_verified', true)
            ->assertJsonPath('data.rating_count', 1)
            ->assertJsonCount(1, 'data.availabilities')
            ->assertJsonCount(1, 'data.reviews.data')
            ->assertJsonPath('data.reviews.data.0.comment', 'Bohat achay doctor.');
        $this->assertStringNotContainsString('Chupaya gaya', $response->getContent());
        $this->assertStringNotContainsString('@example.com', $response->getContent());
        $this->assertNull($response->json('data.my_review'));

        Sanctum::actingAs($patient);
        $this->getJson('/api/v1/doctors/profile-doctor')->assertOk()
            ->assertJsonPath('data.my_review.rating', 5);
    }

    public function test_registered_patient_can_rate_once_publicly_without_appointment(): void
    {
        $doctor = $this->makeDoctor(['slug' => 'review-doctor']);
        $patient = $this->makePatient();
        $second = $this->makePatient('second@example.com');

        // Guest review nahi de sakta.
        $this->postJson('/api/v1/doctors/review-doctor/reviews', ['rating' => 5])->assertUnauthorized();
        $this->getJson('/api/v1/doctors/review-doctor')->assertOk()
            ->assertJsonPath('data.can_review', false);

        // Registered patient baghair appointment rating/review de sakta hai.
        Sanctum::actingAs($patient);
        $this->getJson('/api/v1/doctors/review-doctor')->assertOk()
            ->assertJsonPath('data.can_review', true)
            ->assertJsonPath('data.my_review', null);
        $created = $this->postJson('/api/v1/doctors/review-doctor/reviews', [
            'rating' => 4, 'comment' => 'Acha tajurba.',
        ])->assertCreated()
            ->assertJsonPath('data.is_verified', false)
            ->assertJsonPath('data.doctor_rating_avg', 4)
            ->assertJsonPath('data.doctor_rating_count', 1);
        $reviewId = $created->json('data.id');

        // Rating profile aur listing card dono par publicly nazar aati hai.
        $this->getJson('/api/v1/doctors/review-doctor')->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.my_review.id', $reviewId)
            ->assertJsonPath('data.my_review.rating', 4)
            ->assertJsonPath('data.reviews.data.0.comment', 'Acha tajurba.')
            ->assertJsonPath('data.rating_avg', 4)
            ->assertJsonPath('data.rating_count', 1);
        $card = collect($this->getJson('/api/v1/doctors')->assertOk()->json('data.data'))
            ->firstWhere('slug', 'review-doctor');
        $this->assertSame(4.0, (float) $card['rating_avg']);
        $this->assertSame(1, $card['rating_count']);

        // Usi Gmail/account se dusri rating block hai aur pehli nahi badalti.
        $this->postJson('/api/v1/doctors/review-doctor/reviews', [
            'rating' => 2, 'comment' => 'Badla hua review.',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'You have already rated this doctor. One account can rate a doctor only once.')
            ->assertJsonPath('errors.code.0', 'already_rated');
        $this->assertDatabaseCount('reviews', 1);
        $this->assertDatabaseHas('reviews', [
            'id' => $reviewId, 'rating' => 4, 'comment' => 'Acha tajurba.',
        ]);

        // Edit/delete bhi band hai, profile aur dashboard dono routes par.
        $this->putJson('/api/v1/doctors/review-doctor/reviews/'.$reviewId, ['rating' => 1])
            ->assertForbidden()->assertJsonPath('errors.code.0', 'review_locked');
        $this->deleteJson('/api/v1/doctors/review-doctor/reviews/'.$reviewId)
            ->assertForbidden()->assertJsonPath('errors.code.0', 'review_locked');
        $this->putJson('/api/v1/patient/reviews/'.$reviewId, ['rating' => 1])
            ->assertForbidden()->assertJsonPath('errors.code.0', 'review_locked');
        $this->deleteJson('/api/v1/patient/reviews/'.$reviewId)
            ->assertForbidden()->assertJsonPath('errors.code.0', 'review_locked');
        $this->assertDatabaseHas('reviews', ['id' => $reviewId, 'rating' => 4]);

        // Dusra registered patient apni ek rating de sakta hai.
        Sanctum::actingAs($second);
        $this->postJson('/api/v1/doctors/review-doctor/reviews', ['rating' => 5])
            ->assertCreated()
            ->assertJsonPath('data.doctor_rating_avg', 4.5)
            ->assertJsonPath('data.doctor_rating_count', 2);

        // Patient dashboard mein apni rating nazar aati hai.
        Sanctum::actingAs($patient);
        $this->getJson('/api/v1/patient/reviews')->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.rating', 4)
            ->assertJsonPath('data.data.0.doctor.slug', 'review-doctor');

        // Validation: rating 1-5, comment max 1000.
        $third = $this->makePatient('third@example.com');
        Sanctum::actingAs($third);
        $this->postJson('/api/v1/doctors/review-doctor/reviews', ['rating' => 6])->assertUnprocessable();
        $this->postJson('/api/v1/doctors/review-doctor/reviews', [
            'rating' => 5, 'comment' => str_repeat('a', 1001),
        ])->assertUnprocessable();
    }

    public function test_doctor_and_admin_cannot_review_and_hidden_review_stays_hidden(): void
    {
        $doctor = $this->makeDoctor(['slug' => 'guarded-doctor']);
        $patient = $this->makePatient();
        $admin = User::create([
            'name' => 'Super Admin', 'email' => 'admin@example.com',
            'password' => 'admin-password', 'role' => 'admin', 'status' => 'active',
        ]);

        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/v1/doctors/guarded-doctor/reviews', ['rating' => 5])->assertForbidden();
        $this->getJson('/api/v1/patient/reviews')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/doctors/guarded-doctor/reviews', ['rating' => 5])->assertForbidden();

        // Admin ka chupaya review patient dobara rating/edit karke
        // wapas visible nahi kar sakta, purana review delete nahi hota.
        $review = Review::create([
            'doctor_id' => $doctor->id, 'user_id' => $patient->id,
            'rating' => 1, 'comment' => 'Bura review.', 'is_hidden' => true,
        ]);
        $doctor->recalculateRating();
        $this->assertSame(0, $doctor->fresh()->rating_count);

        Sanctum::actingAs($patient);
        $this->postJson('/api/v1/doctors/guarded-doctor/reviews', ['rating' => 5, 'comment' => 'Edit kiya.'])
            ->assertStatus(409)->assertJsonPath('errors.code.0', 'already_rated');
        $this->putJson('/api/v1/patient/reviews/'.$review->id, ['rating' => 5])
            ->assertForbidden()->assertJsonPath('errors.code.0', 'review_locked');
        $this->deleteJson('/api/v1/patient/reviews/'.$review->id)
            ->assertForbidden()->assertJsonPath('errors.code.0', 'review_locked');
        $this->assertTrue($review->fresh()->is_hidden);
        $this->assertSame(1, $review->fresh()->rating);
        $this->getJson('/api/v1/doctors/guarded-doctor')->assertOk()
            ->assertJsonCount(0, 'data.reviews.data');

        // Super Admin abusive review hide kare to woh public se ghayab
        // ho jata hai aur average/count dobara calculate hota hai.
        $visibleDoctor = $this->makeDoctor(['slug' => 'admin-hide-doctor']);
        $first = $this->makePatient('hide-first@example.com');
        $second = $this->makePatient('hide-second@example.com');
        Sanctum::actingAs($first);
        $abusive = $this->postJson('/api/v1/doctors/admin-hide-doctor/reviews', [
            'rating' => 5, 'comment' => 'Abusive review.',
        ])->assertCreated();
        Sanctum::actingAs($second);
        $this->postJson('/api/v1/doctors/admin-hide-doctor/reviews', [
            'rating' => 1, 'comment' => 'Aam review.',
        ])->assertCreated()->assertJsonPath('data.doctor_rating_avg', 3);

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/reviews/'.$abusive->json('data.id').'/hide')
            ->assertOk()->assertJsonPath('data.is_hidden', true);
        $this->assertSame(1, $visibleDoctor->fresh()->rating_count);
        $this->assertSame('1.00', (string) $visibleDoctor->fresh()->rating_avg);
        $profile = $this->getJson('/api/v1/doctors/admin-hide-doctor')->assertOk()
            ->assertJsonPath('data.rating_avg', 1)
            ->assertJsonPath('data.rating_count', 1)
            ->assertJsonCount(1, 'data.reviews.data')
            ->assertJsonPath('data.reviews.data.0.comment', 'Aam review.');
        $this->assertStringNotContainsString('Abusive review.', $profile->getContent());
    }

    public function test_home_has_only_real_featured_and_counts(): void
    {
        // Doctor na hon to khali lists, fake data nahi.
        $this->getJson('/api/v1/home')->assertOk()
            ->assertJsonCount(0, 'data.featured_doctors')
            ->assertJsonCount(0, 'data.specializations')
            ->assertJsonCount(0, 'data.cities');

        $this->makeDoctor(['slug' => 'top-doctor', 'rating_avg' => 5, 'rating_count' => 3]);
        $this->makeDoctor(['slug' => 'second-doctor', 'rating_avg' => 4, 'rating_count' => 9]);
        $this->makeDoctor([
            'slug' => 'hidden-doctor', 'status' => 'pending', 'subscription_status' => 'pending',
            'specialization_id' => $this->dermatologist->id,
            'city_id' => $this->karachi->id, 'province_id' => $this->sindh->id,
            'rating_avg' => 5, 'rating_count' => 99,
        ]);

        $response = $this->getJson('/api/v1/home')->assertOk();
        $this->assertSame(['top-doctor', 'second-doctor'],
            collect($response->json('data.featured_doctors'))->pluck('slug')->all());
        $this->assertCount(1, $response->json('data.specializations'));
        $this->assertSame(2, $response->json('data.specializations.0.doctors_count'));
        $this->assertCount(1, $response->json('data.cities'));
        $this->assertSame(2, $response->json('data.cities.0.doctors_count'));
    }
}
