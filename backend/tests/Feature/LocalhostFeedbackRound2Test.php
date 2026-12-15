<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\Specialization;
use App\Models\User;
use App\Services\ImageSanitizer;
use Database\Seeders\LocationSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Hacker ki doosri localhost feedback:
 * GD na ho to image upload crash na ho, aur specialization
 * typeahead mein likha hua naam baghair Other select kiye chal jaye.
 */
class LocalhostFeedbackRound2Test extends TestCase
{
    use RefreshDatabase;

    private Province $province;

    private City $city;

    private Specialization $specialization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsSeeder::class);
        $this->seed(LocationSeeder::class);
        $this->province = Province::where('slug', 'punjab')->firstOrFail();
        $this->city = City::where('slug', 'lahore')->firstOrFail();
        $this->specialization = Specialization::create([
            'name_en' => 'Cardiologist', 'name_ur' => 'دل کے ماہر',
            'name_roman' => 'Dil ke Mahir', 'slug' => 'cardiologist',
        ]);
    }

    private function jpegBytes(): string
    {
        // 1x1 JPEG.
        return base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////'
            .'2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/'
            .'xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q=='
        );
    }

    private function fakeJpeg(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-');
        file_put_contents($path, $this->jpegBytes());

        return new UploadedFile($path, 'profile.jpg', 'image/jpeg', null, true);
    }

    public function test_image_upload_works_without_gd_extension(): void
    {
        Storage::fake('public');

        // GD band honay ki surat simulate karo (XAMPP wala error).
        $sanitizer = new ImageSanitizer(gdAvailable: false);

        $contents = $sanitizer->sanitize($this->fakeJpeg());
        $this->assertSame($this->jpegBytes(), $contents);

        $path = $sanitizer->store($this->fakeJpeg(), 'public', 'doctors/profile');
        Storage::disk('public')->assertExists($path);
        $this->assertStringEndsWith('.jpg', $path);
    }

    public function test_registration_with_typed_specialization_name(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        // Bilkul nayi specialization, koi id nahi, koi Other nahi.
        $this->post('/api/v1/auth/register-doctor', [
            'name' => 'Dr Typed Khan',
            'email' => 'typed@example.com',
            'phone' => '03001234567',
            'password' => 'doctor-password',
            'password_confirmation' => 'doctor-password',
            'specialization_name' => 'Hair Transplant Specialist',
            'qualifications' => 'MBBS',
            'experience_years' => 5,
            'address' => 'Main Road',
            'city_id' => $this->city->id,
            'province_id' => $this->province->id,
            'about' => 'Test doctor.',
            'consultation_in_clinic' => '1',
            'profile_picture' => $this->fakeJpeg(),
        ], ['Accept' => 'application/json'])->assertCreated();

        $doctor = Doctor::where('name', 'Dr Typed Khan')->firstOrFail();
        $this->assertSame('Hair Transplant Specialist', $doctor->specialization->name_en);
        $this->assertStringContainsString('hair transplant specialist', $doctor->search_text);

        // Maujooda naam likhne par wohi record istemal ho, duplicate na bane.
        $this->post('/api/v1/auth/register-doctor', [
            'name' => 'Dr Match Khan',
            'email' => 'match@example.com',
            'phone' => '03001234568',
            'password' => 'doctor-password',
            'password_confirmation' => 'doctor-password',
            'specialization_name' => 'cardiologist',
            'qualifications' => 'MBBS',
            'experience_years' => 5,
            'address' => 'Main Road',
            'city_id' => $this->city->id,
            'province_id' => $this->province->id,
            'about' => 'Test doctor.',
            'consultation_in_clinic' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $matched = Doctor::where('name', 'Dr Match Khan')->firstOrFail();
        $this->assertSame($this->specialization->id, $matched->specialization_id);
        $this->assertSame(1, Specialization::where('slug', 'cardiologist')->count());
    }

    public function test_profile_update_with_typed_specialization_name(): void
    {
        $user = User::create([
            'name' => 'Dr Ahmed Raza', 'email' => 'ahmed@example.com',
            'phone' => '03001234567', 'password' => 'doctor-password',
            'role' => 'doctor', 'status' => 'active',
        ]);
        $doctor = Doctor::create([
            'user_id' => $user->id, 'name' => 'Dr Ahmed Raza',
            'specialization_id' => $this->specialization->id,
            'qualifications' => 'MBBS, FCPS', 'experience_years' => 8,
            'address' => 'Jail Road, Lahore',
            'city_id' => $this->city->id, 'province_id' => $this->province->id,
            'about' => 'Heart specialist.', 'status' => 'approved',
            'subscription_status' => 'active',
            'subscription_started_at' => now()->subDays(10),
            'subscription_ends_at' => now()->addDays(20),
            'grace_ends_at' => now()->addDays(23),
            'slug' => 'dr-ahmed-'.$user->id,
        ]);

        Sanctum::actingAs($user);
        $this->putJson('/api/v1/doctor/profile', [
            'name' => 'Dr Ahmed Raza', 'phone' => '03001234567',
            'specialization_name' => 'Interventional Cardiologist',
            'qualifications' => 'MBBS, FCPS', 'experience_years' => 9,
            'address' => 'Jail Road, Lahore',
            'city_id' => $this->city->id, 'province_id' => $this->province->id,
            'about' => 'Heart specialist.',
            'consultation_in_clinic' => true, 'consultation_online' => false,
        ])->assertOk()
            ->assertJsonPath('data.specialization', 'Interventional Cardiologist');

        $this->assertSame(
            'Interventional Cardiologist',
            $doctor->fresh()->specialization->name_en
        );
    }
}
