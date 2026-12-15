<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\Specialization;
use App\Support\PakistanLocations;
use Database\Seeders\LocationSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Hacker ki localhost testing feedback ke fixes:
 * tamam image/video formats, payment account defaults, poore
 * Pakistan ke shehar, custom city aur custom specialization.
 */
class LocalhostFeedbackFixesTest extends TestCase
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Dr Test Khan',
            'email' => 'drtest@example.com',
            'phone' => '03001234567',
            'password' => 'doctor-password',
            'password_confirmation' => 'doctor-password',
            'specialization_id' => $this->specialization->id,
            'qualifications' => 'MBBS',
            'experience_years' => 5,
            'address' => 'Main Road',
            'city_id' => $this->city->id,
            'province_id' => $this->province->id,
            'about' => 'Test doctor.',
            'consultation_in_clinic' => '1',
        ], $overrides);
    }

    private function fakeFile(string $name, string $mime, string $contents = 'test-content'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    public function test_payment_methods_have_default_accounts(): void
    {
        $this->getJson('/api/v1/settings/payment-methods')
            ->assertOk()
            ->assertJsonPath('data.methods.0.key', 'easypaisa')
            ->assertJsonPath('data.methods.0.account_title', 'USMAN ABBAS QURESHI')
            ->assertJsonPath('data.methods.0.account_number', '03148009273')
            ->assertJsonPath('data.methods.1.key', 'jazzcash')
            ->assertJsonPath('data.methods.1.account_title', 'USMAN ABBAS QURESHI')
            ->assertJsonPath('data.methods.1.account_number', '03205584403');
    }

    public function test_pakistan_locations_dataset_is_large_and_suggestions_work(): void
    {
        $this->assertGreaterThanOrEqual(300, PakistanLocations::count());
        $this->seed(LocationSeeder::class);
        $this->assertGreaterThanOrEqual(300, DB::table('cities')->count());

        foreach (['Gujr' => 'Gujranwala', 'Sial' => 'Sialkot', 'Mardan' => 'Mardan',
            'Khuzdar' => 'Khuzdar', 'Turbat' => 'Turbat'] as $query => $expected) {
            $names = collect($this->getJson('/api/v1/cities/suggestions?q='.$query)
                ->assertOk()->json('data'))->pluck('name_en');
            $this->assertContains($expected, $names, "q={$query} par {$expected} nahi mila");
        }

        $first = $this->getJson('/api/v1/cities/suggestions?q=Turbat')->json('data.0');
        $this->assertSame('Balochistan', $first['province_name']);
        $this->assertNotEmpty($first['district']);
    }

    public function test_new_image_and_video_formats_are_accepted(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">'
            .'<script>alert(1)</script><rect width="10" height="10" fill="teal"/></svg>';

        $response = $this->post('/api/v1/auth/register-doctor', $this->payload([
            'profile_picture' => $this->fakeFile('profile.gif', 'image/gif', $gif),
            'clinic_image' => $this->fakeFile('clinic.svg', 'image/svg+xml', $svg),
            // ffprobe is fake video ki duration nahi parh sakega,
            // phir bhi format ki wajah se reject nahi hona chahiye.
            'clinic_video' => $this->fakeFile('clinic.webm', 'video/webm'),
            'payment_method' => 'jazzcash',
            'payment_screenshot' => $this->fakeFile('shot.heic', 'image/heic'),
        ]), ['Accept' => 'application/json']);

        $response->assertCreated();
        $doctor = Doctor::first();
        $this->assertStringEndsWith('.gif', $doctor->profile_image);
        $this->assertStringEndsWith('.svg', $doctor->clinic_image);
        $this->assertStringEndsWith('.webm', $doctor->clinic_video);
        // SVG mein script saaf ho gaya hoga.
        $this->assertStringNotContainsString('<script', Storage::disk('public')->get($doctor->clinic_image));
        $payment = $doctor->registrationPayments()->first();
        $this->assertStringEndsWith('.heic', $payment->screenshot_path);
        Storage::disk('private')->assertExists($payment->screenshot_path);
    }

    public function test_executable_and_script_files_are_still_rejected(): void
    {
        Storage::fake('public');
        $this->post('/api/v1/auth/register-doctor', $this->payload([
            'profile_picture' => $this->fakeFile('shell.php', 'application/x-php', '<?php echo 1;'),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile_picture');
        $this->assertSame(0, Doctor::count());
    }

    public function test_custom_city_and_custom_specialization_registration(): void
    {
        $payload = $this->payload([
            'city_id' => null,
            'city_name' => 'Choti Basti',
            'specialization_id' => null,
            'custom_specialization' => 'Hair Transplant Specialist',
        ]);

        $this->postJson('/api/v1/auth/register-doctor', $payload)->assertCreated();

        $doctor = Doctor::with(['city', 'specialization'])->first();
        $this->assertSame('Choti Basti', $doctor->city->name_en);
        $this->assertSame($this->province->id, $doctor->city->province_id);
        $this->assertSame('Hair Transplant Specialist', $doctor->specialization->name_en);
        $this->assertStringContainsString('choti basti', $doctor->search_text);
        $this->assertStringContainsString('hair transplant specialist', $doctor->search_text);

        // Doosra doctor wohi custom naam likhe to wohi record reuse ho.
        $this->postJson('/api/v1/auth/register-doctor', $this->payload([
            'email' => 'drtest2@example.com',
            'city_id' => null,
            'city_name' => 'choti basti',
            'specialization_id' => null,
            'custom_specialization' => 'hair transplant specialist',
        ]))->assertCreated();
        $this->assertSame(1, City::where('name_en', 'Choti Basti')->count());
        $this->assertSame(1, Specialization::where('name_en', 'Hair Transplant Specialist')->count());
    }
}
