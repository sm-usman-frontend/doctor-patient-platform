<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\RegistrationPayment;
use App\Models\Specialization;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Localhost par image/video profile par show na honay ka fix:
 * storage symlink na ho to bhi /storage/... URL se file milni chahiye,
 * lekin private payment screenshot kabhi nahi milna chahiye.
 */
class PublicMediaServingTest extends TestCase
{
    use RefreshDatabase;

    private Province $province;

    private City $city;

    private Specialization $specialization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsSeeder::class);
        $this->province = Province::create(['name_en' => 'Punjab', 'name_ur' => 'پنجاب', 'slug' => 'punjab']);
        $this->city = City::create(['province_id' => $this->province->id, 'name_en' => 'Lahore', 'name_ur' => 'لاہور', 'slug' => 'lahore']);
        $this->specialization = Specialization::create([
            'name_en' => 'Dermatologist', 'name_ur' => 'جلد کے ماہر',
            'name_roman' => 'Skin specialist', 'slug' => 'dermatologist',
        ]);
    }

    private function makeVideo(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'clinic-video-').'.mp4';
        $command = sprintf(
            'ffmpeg -y -v error -f lavfi -i color=c=teal:s=64x64:r=5 -t 2 -c:v libx264 -pix_fmt yuv420p %s',
            escapeshellarg($path)
        );
        exec($command, $output, $exitCode);
        $this->assertSame(0, $exitCode, 'Test video ffmpeg se nahi bani.');

        return new UploadedFile($path, 'clinic.mp4', 'video/mp4', null, true);
    }

    private function registerDoctorWithMedia(): Doctor
    {
        Storage::fake('public');
        Storage::fake('private');

        $this->post('/api/v1/auth/register-doctor', [
            'name' => 'Dr Sara Khan',
            'email' => 'sara@example.com',
            'phone' => '0300-1234567',
            'password' => 'doctor-password',
            'password_confirmation' => 'doctor-password',
            'specialization_id' => $this->specialization->id,
            'qualifications' => 'MBBS, DDV',
            'experience_years' => 5,
            'clinic_name' => 'Sara Skin Clinic',
            'address' => 'Main Boulevard, Lahore',
            'city_id' => $this->city->id,
            'province_id' => $this->province->id,
            'fee' => 2000,
            'about' => 'Skin specialist with five years of experience.',
            'consultation_in_clinic' => '1',
            'consultation_online' => '0',
            'availability' => json_encode([
                ['day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '14:00'],
            ]),
            'profile_picture' => UploadedFile::fake()->image('profile.jpg', 200, 200),
            'clinic_image' => UploadedFile::fake()->image('clinic.png', 400, 300),
            'clinic_video' => $this->makeVideo(),
            'payment_method' => 'jazzcash',
            'payment_screenshot' => UploadedFile::fake()->image('screenshot.jpg', 300, 600),
        ], ['Accept' => 'application/json'])->assertCreated();

        $doctor = Doctor::firstOrFail();
        $doctor->update([
            'status' => 'approved',
            'subscription_status' => 'active',
            'subscription_started_at' => now(),
            'subscription_ends_at' => now()->addDays(30),
            'grace_ends_at' => now()->addDays(33),
        ]);

        return $doctor->fresh();
    }

    public function test_uploaded_image_and_video_are_saved_and_served_without_symlink(): void
    {
        $doctor = $this->registerDoctorWithMedia();

        // File asal mein disk par save hui hai.
        Storage::disk('public')->assertExists($doctor->profile_image);
        Storage::disk('public')->assertExists($doctor->clinic_image);
        Storage::disk('public')->assertExists($doctor->clinic_video);
        $this->assertGreaterThan(0, Storage::disk('public')->size($doctor->clinic_video));

        // Profile API mein media URL aata hai.
        $profile = $this->getJson('/api/v1/doctors/'.$doctor->slug)
            ->assertOk()
            ->json('data');
        $this->assertNotEmpty($profile['profile_image_url']);
        $this->assertNotEmpty($profile['clinic_image_url']);
        $this->assertNotEmpty($profile['clinic_video_url']);

        // Symlink ke baghair bhi wohi URL 200 aur sahi content type deta hai.
        $image = $this->get(parse_url($profile['profile_image_url'], PHP_URL_PATH));
        $image->assertOk();
        $this->assertStringStartsWith('image/', $image->headers->get('Content-Type'));

        $clinicImage = $this->get(parse_url($profile['clinic_image_url'], PHP_URL_PATH));
        $clinicImage->assertOk();
        $this->assertStringStartsWith('image/', $clinicImage->headers->get('Content-Type'));

        $video = $this->get(parse_url($profile['clinic_video_url'], PHP_URL_PATH));
        $video->assertOk();
        $this->assertStringStartsWith('video/', $video->headers->get('Content-Type'));
    }

    public function test_private_screenshot_and_traversal_never_served_publicly(): void
    {
        $doctor = $this->registerDoctorWithMedia();
        $payment = RegistrationPayment::firstOrFail();
        $this->assertNotEmpty($payment->screenshot_path);
        Storage::disk('private')->assertExists($payment->screenshot_path);

        // Private screenshot public route se nahi milna chahiye.
        $this->get('/storage/'.$payment->screenshot_path)->assertNotFound();
        $this->get('/storage/payment-screenshots/'.basename($payment->screenshot_path))->assertNotFound();

        // Path traversal band hai.
        $this->get('/storage/../private/'.$payment->screenshot_path)->assertNotFound();
        $this->get('/storage/..%2F..%2F.env')->assertNotFound();
        $this->get('/storage/doctors/profile/nonexistent.jpg')->assertNotFound();
    }

    public function test_doctor_media_edit_upload_is_saved_and_served(): void
    {
        $doctor = $this->registerDoctorWithMedia();
        $token = $doctor->user->createToken('test')->plainTextToken;

        $response = $this->withToken($token)
            ->post('/api/v1/doctor/media/profile_picture', [
                'file' => UploadedFile::fake()->image('new-profile.jpg', 300, 300),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $url = $response->json('data.profile_image_url');
        $this->assertNotEmpty($url);
        Storage::disk('public')->assertExists($doctor->fresh()->profile_image);
        $this->get(parse_url($url, PHP_URL_PATH))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }
}
