<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\RegistrationPayment;
use App\Models\Specialization;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DoctorRegistrationPhase3Test extends TestCase
{
    use RefreshDatabase;

    private Province $province;

    private City $city;

    private Specialization $specialization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsSeeder::class);
        $this->province = Province::create(['name_en' => 'Khyber Pakhtunkhwa', 'name_ur' => 'خیبر پختونخوا', 'slug' => 'khyber-pakhtunkhwa']);
        $this->city = City::create(['province_id' => $this->province->id, 'name_en' => 'Peshawar', 'name_ur' => 'پشاور', 'slug' => 'peshawar']);
        $this->specialization = Specialization::create([
            'name_en' => 'Cardiologist', 'name_ur' => 'دل کے ماہر',
            'name_roman' => 'Dil ka doctor', 'slug' => 'cardiologist',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Dr Ahmed Khan',
            'name_ur' => 'ڈاکٹر احمد خان',
            'email' => 'DrAhmed@Example.com',
            'phone' => '0300-7654321',
            'password' => 'doctor-password',
            'password_confirmation' => 'doctor-password',
            'specialization_id' => $this->specialization->id,
            'qualifications' => 'MBBS, FCPS',
            'pmdc_number' => '12345-P',
            'experience_years' => 8,
            'clinic_name' => 'Ahmed Heart Clinic',
            'address' => 'Main Road, Peshawar',
            'city_id' => $this->city->id,
            'province_id' => $this->province->id,
            'fee' => 1500,
            'about' => 'Heart specialist with eight years of experience.',
            'about_ur' => 'دل کے ماہر ہیں۔',
            'consultation_in_clinic' => '1',
            'consultation_online' => '1',
            'availability' => json_encode([
                ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
                ['day_of_week' => 1, 'start_time' => '17:00', 'end_time' => '21:00'],
                ['day_of_week' => 3, 'start_time' => '10:00', 'end_time' => '14:00'],
            ]),
        ], $overrides);
    }

    private function makeVideo(int $seconds): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'clinic-video-').'.mp4';
        $command = sprintf(
            'ffmpeg -y -v error -f lavfi -i color=c=teal:s=64x64:r=5 -t %d -c:v libx264 -pix_fmt yuv420p %s',
            $seconds,
            escapeshellarg($path)
        );
        exec($command, $output, $exitCode);
        $this->assertSame(0, $exitCode, 'Test video ffmpeg se nahi bani.');

        return new UploadedFile($path, 'clinic.mp4', 'video/mp4', null, true);
    }

    public function test_payment_methods_come_from_settings_table(): void
    {
        // Seed ke baad hacker ke diye hue asal account aate hain.
        $this->getJson('/api/v1/settings/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.fee', 1000)
            ->assertJsonPath('data.methods.0.key', 'easypaisa')
            ->assertJsonPath('data.methods.0.account_number', '03148009273')
            ->assertJsonPath('data.methods.0.account_title', 'USMAN ABBAS QURESHI')
            ->assertJsonPath('data.methods.1.key', 'jazzcash')
            ->assertJsonPath('data.methods.1.account_number', '03205584403');

        DB::table('settings')->where('key', 'easypaisa_account_number')->update(['value' => '03001234567']);
        DB::table('settings')->where('key', 'easypaisa_account_title')->update(['value' => 'Test Title']);
        DB::table('settings')->where('key', 'subscription_fee')->update(['value' => '1200']);

        $this->getJson('/api/v1/settings/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.fee', 1200)
            ->assertJsonPath('data.methods.0.account_number', '03001234567')
            ->assertJsonPath('data.methods.0.account_title', 'Test Title');
    }

    public function test_full_doctor_registration_with_files_and_payment(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $response = $this->post('/api/v1/auth/register-doctor', $this->payload([
            'profile_picture' => UploadedFile::fake()->image('profile.jpg', 200, 200),
            'clinic_image' => UploadedFile::fake()->image('clinic.png', 400, 300),
            'clinic_video' => $this->makeVideo(2),
            'payment_method' => 'easypaisa',
            'payment_screenshot' => UploadedFile::fake()->image('screenshot.jpg', 300, 600),
        ]), ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.user.role', 'doctor')
            ->assertJsonPath('data.user.doctor.status', 'pending');

        $doctor = Doctor::first();
        $this->assertSame('pending', $doctor->status);
        $this->assertSame('03007654321', User::first()->phone);
        $this->assertSame('dr-ahmed-khan-'.$doctor->id, $doctor->slug);
        $this->assertStringContainsString('cardiologist', $doctor->search_text);
        $this->assertStringContainsString('dil ka doctor', $doctor->search_text);
        $this->assertStringContainsString('peshawar', $doctor->search_text);
        $this->assertTrue($doctor->consultation_online);
        $this->assertSame(1500, $doctor->fee);

        // Public media public disk par, random naam ke sath.
        foreach ([$doctor->profile_image, $doctor->clinic_image, $doctor->clinic_video] as $path) {
            $this->assertNotNull($path);
            Storage::disk('public')->assertExists($path);
        }

        // Availability ke 3 slots save hue, ek din mein 2 slots samait.
        $this->assertSame(3, $doctor->availabilities()->count());
        $this->assertSame(2, $doctor->availabilities()->where('day_of_week', 1)->count());

        // Payment record pending, screenshot sirf private disk par.
        $payment = RegistrationPayment::first();
        $this->assertNotNull($payment);
        $this->assertSame('first_registration', $payment->type);
        $this->assertSame('easypaisa', $payment->method);
        $this->assertSame(1000, $payment->amount);
        $this->assertSame('pending', $payment->status);
        $this->assertNotNull($payment->screenshot_path);
        Storage::disk('private')->assertExists($payment->screenshot_path);
        Storage::disk('public')->assertMissing($payment->screenshot_path);

        // Response mein screenshot ka path ya naam kahin nahi aana chahiye.
        $this->assertStringNotContainsString($payment->screenshot_path, $response->getContent());
        $this->assertStringNotContainsString(basename($payment->screenshot_path), $response->getContent());
        $this->assertStringNotContainsString('screenshot', $response->getContent());
    }

    public function test_doctor_can_register_without_screenshot_and_no_payment_record_is_made(): void
    {
        $this->postJson('/api/v1/auth/register-doctor', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.user.doctor.status', 'pending');

        $this->assertSame(0, RegistrationPayment::count());
    }

    public function test_screenshot_without_payment_method_is_rejected(): void
    {
        Storage::fake('private');

        $this->post('/api/v1/auth/register-doctor', $this->payload([
            'payment_screenshot' => UploadedFile::fake()->image('screenshot.jpg'),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_method');

        $this->assertSame(0, User::count());
    }

    public function test_oversized_and_wrong_type_images_are_rejected(): void
    {
        Storage::fake('public');

        // Profile picture 2MB se bari.
        $this->post('/api/v1/auth/register-doctor', $this->payload([
            'profile_picture' => UploadedFile::fake()->image('big.jpg')->size(3000),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile_picture');

        // Clinic image ki jagah text file, asal MIME check se reject hogi.
        $this->post('/api/v1/auth/register-doctor', $this->payload([
            'clinic_image' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('clinic_image');

        $this->assertSame(0, User::count());
    }

    public function test_video_longer_than_15_seconds_is_rejected_by_server(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $this->post('/api/v1/auth/register-doctor', $this->payload([
            'clinic_video' => $this->makeVideo(16),
            'profile_picture' => UploadedFile::fake()->image('profile.jpg'),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('clinic_video');

        // Aadha record ya orphan file nahi bachni chahiye.
        $this->assertSame(0, User::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_invalid_availability_times_are_rejected(): void
    {
        // End time start se pehle.
        $this->postJson('/api/v1/auth/register-doctor', $this->payload([
            'availability' => [
                ['day_of_week' => 1, 'start_time' => '13:00', 'end_time' => '09:00'],
            ],
        ]))->assertUnprocessable()->assertJsonValidationErrors('availability.0.end_time');

        // Ek hi din mein overlap walay slots.
        $this->postJson('/api/v1/auth/register-doctor', $this->payload([
            'availability' => [
                ['day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '13:00'],
                ['day_of_week' => 2, 'start_time' => '12:00', 'end_time' => '15:00'],
            ],
        ]))->assertUnprocessable()->assertJsonValidationErrors('availability.1.start_time');

        $this->assertSame(0, User::count());
    }

    public function test_invalid_pakistani_phone_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/register-doctor', $this->payload([
            'phone' => '12345',
        ]))->assertUnprocessable()->assertJsonValidationErrors('phone');
    }
}
