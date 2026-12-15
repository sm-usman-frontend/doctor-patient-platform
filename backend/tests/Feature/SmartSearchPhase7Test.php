<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Doctor;
use App\Models\SearchLog;
use App\Models\Specialization;
use App\Models\User;
use App\Services\SmartSearchService;
use Database\Seeders\LocationSeeder;
use Database\Seeders\SpecializationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SmartSearchPhase7Test extends TestCase
{
    use RefreshDatabase;

    private int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LocationSeeder::class);
        $this->seed(SpecializationSeeder::class);

        // Asal alias data ke sath mukhtalif specialization/city ke doctors.
        $this->makeDoctor('Dr Hassan Khan', 'ڈاکٹر حسن خان', 'cardiologist', 'peshawar', 'hassan-peshawar', 2000);
        $this->makeDoctor('Dr Ahmed Khan', 'ڈاکٹر احمد خان', 'cardiologist', 'lahore', 'ahmed-lahore', 3000);
        $this->makeDoctor('Dr Sana Tariq', 'ڈاکٹر ثنا طارق', 'dermatologist', 'islamabad', 'sana-islamabad', 2500);
        $this->makeDoctor('Dr Bilal Aslam', 'ڈاکٹر بلال اسلم', 'pediatrician', 'lahore', 'bilal-lahore', 1500);
        $this->makeDoctor('Dr Fatima Noor', 'ڈاکٹر فاطمہ نور', 'gynecologist', 'karachi', 'fatima-karachi', 2800);
        $this->makeDoctor('Dr Usman Ali', 'ڈاکٹر عثمان علی', 'ophthalmologist', 'lahore', 'usman-lahore', 2200);
        $this->makeDoctor('Dr Imran Shahid', 'ڈاکٹر عمران شاہد', 'dentist', 'lahore', 'imran-lahore', 1800);
        $this->makeDoctor('Dr Tariq Aziz', 'ڈاکٹر طارق عزیز', 'ent-specialist', 'peshawar', 'tariq-peshawar', 1600);
        // Ghair public doctor search mein kabhi na aye.
        $this->makeDoctor('Dr Hidden Dil', 'ڈاکٹر چھپا', 'cardiologist', 'peshawar', 'hidden-peshawar', 1000, [
            'status' => 'pending', 'subscription_status' => 'pending',
            'subscription_started_at' => null, 'subscription_ends_at' => null, 'grace_ends_at' => null,
        ]);
    }

    private function makeDoctor(
        string $name, string $nameUr, string $specSlug, string $citySlug,
        string $slug, int $fee, array $overrides = []
    ): Doctor {
        $this->counter++;
        $user = User::create([
            'name' => $name,
            'email' => 'doctor'.$this->counter.'@example.com',
            'phone' => '0300123456'.$this->counter,
            'password' => 'doctor-password',
            'role' => 'doctor', 'status' => 'active',
        ]);
        $specialization = Specialization::where('slug', $specSlug)->firstOrFail();
        $city = City::where('slug', $citySlug)->firstOrFail();

        return Doctor::create(array_merge([
            'user_id' => $user->id,
            'name' => $name,
            'name_ur' => $nameUr,
            'slug' => $slug,
            'specialization_id' => $specialization->id,
            'qualifications' => 'MBBS, FCPS',
            'experience_years' => 8,
            'clinic_name' => 'Care Clinic',
            'address' => 'Main Road',
            'city_id' => $city->id,
            'province_id' => $city->province_id,
            'fee' => $fee,
            'about' => 'Experienced doctor.',
            'consultation_in_clinic' => true,
            'consultation_online' => true,
            'status' => 'approved',
            'subscription_status' => 'active',
            'subscription_started_at' => now()->subDays(5),
            'subscription_ends_at' => now()->addDays(25),
            'grace_ends_at' => now()->addDays(28),
            'rating_avg' => 4.5,
            'rating_count' => 10,
            'search_text' => SmartSearchService::buildDoctorSearchText(
                $name, $nameUr, 'MBBS, FCPS', 'Care Clinic',
                $specialization, $city, $city->province
            ),
        ], $overrides))->fresh();
    }

    private function search(string $query, array $extra = [])
    {
        return $this->getJson('/api/v1/doctors?'.http_build_query(array_merge(['q' => $query], $extra)))
            ->assertOk();
    }

    private function slugs($response): array
    {
        return collect($response->json('data.data'))->pluck('slug')->all();
    }

    public function test_five_required_examples_are_understood(): void
    {
        // 1. Dil ka doctor in Peshawar -> Cardiologist + Peshawar
        $response = $this->search('Dil ka doctor in Peshawar');
        $this->assertSame('Cardiologist', $response->json('data.interpreted.specialization.name_en'));
        $this->assertSame('Peshawar', $response->json('data.interpreted.city.name_en'));
        $this->assertNull($response->json('data.interpreted.name'));
        $this->assertFalse($response->json('data.similar_results'));
        $this->assertSame(['hassan-peshawar'], $this->slugs($response));

        // 2. Skin Specialist in Islamabad -> Dermatologist + Islamabad
        $response = $this->search('Skin Specialist in Islamabad');
        $this->assertSame('Dermatologist', $response->json('data.interpreted.specialization.name_en'));
        $this->assertSame('Islamabad', $response->json('data.interpreted.city.name_en'));
        $this->assertSame(['sana-islamabad'], $this->slugs($response));

        // 3. Bachon ka doctor -> Pediatrician
        $response = $this->search('Bachon ka doctor');
        $this->assertSame('Pediatrician', $response->json('data.interpreted.specialization.name_en'));
        $this->assertNull($response->json('data.interpreted.city'));
        $this->assertSame(['bilal-lahore'], $this->slugs($response));

        // 4. Dr Ahmed in Lahore -> naam Ahmed + Lahore
        $response = $this->search('Dr Ahmed in Lahore');
        $this->assertSame('ahmed', $response->json('data.interpreted.name'));
        $this->assertSame('Lahore', $response->json('data.interpreted.city.name_en'));
        $this->assertNull($response->json('data.interpreted.specialization'));
        $this->assertFalse($response->json('data.similar_results'));
        $this->assertSame(['ahmed-lahore'], $this->slugs($response));

        // 5. Urdu: دل کا ڈاکٹر پشاور -> Cardiologist + Peshawar
        $response = $this->search('دل کا ڈاکٹر پشاور');
        $this->assertSame('Cardiologist', $response->json('data.interpreted.specialization.name_en'));
        $this->assertSame('Peshawar', $response->json('data.interpreted.city.name_en'));
        $this->assertSame(['hassan-peshawar'], $this->slugs($response));
    }

    public function test_more_roman_urdu_and_urdu_queries(): void
    {
        $cases = [
            // [query, expected specialization, expected city, expected slug]
            ['zanana doctor Karachi', 'Gynecologist', 'Karachi', 'fatima-karachi'],
            ['aankh ka doctor', 'Ophthalmologist', null, 'usman-lahore'],
            ['dant wala doctor Lahore mein', 'Dentist', 'Lahore', 'imran-lahore'],
            ['naak kaan gala specialist', 'ENT Specialist', null, 'tariq-peshawar'],
            ['زنانہ ڈاکٹر کراچی', 'Gynecologist', 'Karachi', 'fatima-karachi'],
            ['jild ka doctor islamabad', 'Dermatologist', 'Islamabad', 'sana-islamabad'],
            ['heart specialist Pishawar', 'Cardiologist', 'Peshawar', 'hassan-peshawar'],
            ['بچوں کا ڈاکٹر', 'Pediatrician', null, 'bilal-lahore'],
        ];

        foreach ($cases as [$query, $spec, $city, $slug]) {
            $response = $this->search($query);
            $this->assertSame($spec, $response->json('data.interpreted.specialization.name_en'), $query);
            $this->assertSame($city, $response->json('data.interpreted.city.name_en'), $query);
            $this->assertContains($slug, $this->slugs($response), $query);
            $this->assertFalse($response->json('data.similar_results'), $query);
        }

        // Province pehchan: Punjab mein dil ka doctor -> sirf Lahore wala.
        $response = $this->search('Punjab mein dil ka doctor');
        $this->assertSame('Cardiologist', $response->json('data.interpreted.specialization.name_en'));
        $this->assertSame('Punjab', $response->json('data.interpreted.province.name_en'));
        $this->assertSame(['ahmed-lahore'], $this->slugs($response));
    }

    public function test_name_spelling_variants_city_only_name_only_and_empty(): void
    {
        // Ahmed/Ahmad/احمد ek hi doctor.
        foreach (['Ahmad Lahore', 'احمد لاہور', 'Dr Ahmad'] as $query) {
            $response = $this->search($query);
            $this->assertContains('ahmed-lahore', $this->slugs($response), $query);
        }

        // Sirf city: Lahore ke tamam public doctors.
        $response = $this->search('Lahore');
        $this->assertSame('Lahore', $response->json('data.interpreted.city.name_en'));
        $this->assertEqualsCanonicalizing(
            ['ahmed-lahore', 'bilal-lahore', 'usman-lahore', 'imran-lahore'],
            $this->slugs($response)
        );

        // Sirf naam.
        $response = $this->search('Sana');
        $this->assertSame('sana', $response->json('data.interpreted.name'));
        $this->assertSame(['sana-islamabad'], $this->slugs($response));

        // Khali search: tamam public doctors, ghair public nahi.
        $response = $this->getJson('/api/v1/doctors')->assertOk();
        $this->assertSame(8, $response->json('data.total'));
        $this->assertNotContains('hidden-peshawar', $this->slugs($response));
        $this->assertNull($response->json('data.interpreted'));
    }

    public function test_similar_results_and_zero_results_with_search_logs(): void
    {
        // Karachi mein cardiologist nahi hai: city hata kar similar aayein.
        $response = $this->search('Dil ka doctor in Karachi');
        $this->assertTrue($response->json('data.similar_results'));
        $this->assertEqualsCanonicalizing(
            ['hassan-peshawar', 'ahmed-lahore'],
            $this->slugs($response)
        );

        // Naam kahin nahi milta lekin city hai: city ke doctors similar.
        $response = $this->search('Dr Zzzqqq in Lahore');
        $this->assertTrue($response->json('data.similar_results'));
        $this->assertNotEmpty($this->slugs($response));

        // Bilkul zero result.
        $response = $this->search('Zzzqqq');
        $this->assertSame(0, $response->json('data.total'));
        $this->assertFalse($response->json('data.similar_results'));

        // Search logs bane, pehchani maloomat aur count ke sath.
        $log = SearchLog::where('query', 'Dil ka doctor in Karachi')->first();
        $this->assertNotNull($log);
        $this->assertSame(
            Specialization::where('slug', 'cardiologist')->value('id'),
            $log->specialization_id
        );
        $this->assertSame(City::where('slug', 'karachi')->value('id'), $log->city_id);
        $this->assertSame(2, $log->results_count);
        $this->assertTrue((bool) $log->similar_results);

        $zero = SearchLog::where('query', 'Zzzqqq')->first();
        $this->assertNotNull($zero);
        $this->assertSame(0, $zero->results_count);
        $this->assertSame('zzzqqq', $zero->name_query);
    }

    public function test_admin_search_logs_page_data_and_access(): void
    {
        $this->search('Dil ka doctor in Peshawar');
        $this->search('Zzzqqq');
        $this->search('Zzzqqq');

        $patient = User::create([
            'name' => 'Patient', 'email' => 'patient@example.com', 'phone' => '03211234567',
            'password' => 'patient-password', 'role' => 'user', 'status' => 'active',
        ]);
        Sanctum::actingAs($patient);
        $this->getJson('/api/v1/admin/search-logs')->assertForbidden();

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '03211234568',
            'password' => 'admin-password', 'role' => 'admin', 'status' => 'active',
        ]);
        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/admin/search-logs')->assertOk();
        $this->assertSame(3, $response->json('data.summary.total'));
        $this->assertSame(2, $response->json('data.summary.zero_results'));
        $this->assertSame('Zzzqqq', $response->json('data.summary.top_zero_queries.0.query'));
        $this->assertSame(2, $response->json('data.summary.top_zero_queries.0.searches'));

        $zeroOnly = $this->getJson('/api/v1/admin/search-logs?zero_only=1')->assertOk();
        $this->assertSame(2, $zeroOnly->json('data.logs.total'));
        foreach ($zeroOnly->json('data.logs.data') as $log) {
            $this->assertSame(0, $log['results_count']);
        }

        $first = collect($response->json('data.logs.data'))
            ->firstWhere('query', 'Dil ka doctor in Peshawar');
        $this->assertSame('Cardiologist', $first['specialization']);
        $this->assertSame('Peshawar', $first['city']);
        $this->assertSame(1, $first['results_count']);
    }

    public function test_suggestions_in_english_urdu_and_roman(): void
    {
        $suggest = fn (string $q) => $this->getJson(
            '/api/v1/search/suggestions?'.http_build_query(['q' => $q])
        )->assertOk()->json('data');

        // Roman: dil -> Cardiologist
        $items = $suggest('dil');
        $this->assertContains('Cardiologist', collect($items)->pluck('label')->all());
        $this->assertSame('specialization', collect($items)->firstWhere('label', 'Cardiologist')['type']);

        // Urdu: دل -> Cardiologist, پشا -> Peshawar
        $this->assertContains('Cardiologist', collect($suggest('دل'))->pluck('label')->all());
        $cityItems = $suggest('پشا');
        $this->assertContains('Peshawar', collect($cityItems)->pluck('label')->all());
        $this->assertSame('city', collect($cityItems)->firstWhere('label', 'Peshawar')['type']);

        // English city aur doctor naam spelling variant ke sath.
        $this->assertContains('Peshawar', collect($suggest('pesha'))->pluck('label')->all());
        $doctorItems = $suggest('ahmad');
        $doctor = collect($doctorItems)->firstWhere('type', 'doctor');
        $this->assertNotNull($doctor);
        $this->assertSame('Dr Ahmed Khan', $doctor['label']);
        $this->assertContains('Dr Ahmed Khan', collect($suggest('احم'))->pluck('label')->all());

        // Had se zyada results nahi, ghair public doctor nahi.
        $items = $suggest('doctor');
        $this->assertLessThanOrEqual(10, count($items));
        $this->assertNotContains('Dr Hidden Dil', collect($suggest('hidden'))->pluck('label')->all());
        $this->assertSame([], $suggest('d'));
        $this->assertSame([], $suggest(''));
    }

    public function test_smart_search_works_with_filters_and_sort(): void
    {
        // Fee filter smart search ke sath.
        $response = $this->search('dil ka doctor', ['fee_max' => 2500]);
        $this->assertSame(['hassan-peshawar'], $this->slugs($response));

        // Sort fee kam se zyada.
        $response = $this->search('dil ka doctor', ['sort' => 'fee_asc']);
        $this->assertSame(['hassan-peshawar', 'ahmed-lahore'], $this->slugs($response));

        // Dropdown filter pehchani city par bhari: q Peshawar kahe
        // lekin dropdown Lahore ho to Lahore wala cardiologist aaye.
        $lahore = City::where('slug', 'lahore')->firstOrFail();
        $response = $this->search('Dil ka doctor in Peshawar', ['city_id' => $lahore->id]);
        $this->assertSame(['ahmed-lahore'], $this->slugs($response));
    }
}
