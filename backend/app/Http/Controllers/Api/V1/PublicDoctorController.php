<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\City;
use App\Models\Doctor;
use App\Models\SearchLog;
use App\Models\Specialization;
use App\Services\SmartSearchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;

/**
 * Patient ke liye public doctor listing aur profile.
 *
 * Sirf approved doctor jin ki subscription active hai ya grace period
 * chal raha hai, wohi nazar aate hain (Doctor::scopePubliclyVisible).
 * Doctor ka email ya payment maloomat public jawab mein kabhi nahi jati.
 *
 * Search smart hai: ek hi box English, Urdu aur Roman Urdu samajhta
 * hai (SmartSearchService), masalan "Dil ka doctor in Peshawar" ya
 * "دل کا ڈاکٹر پشاور" dono Cardiologist + Peshawar ban jate hain.
 */
class PublicDoctorController extends Controller
{
    use ApiResponses;

    public function __construct(private SmartSearchService $smartSearch) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'locale' => ['nullable', 'in:en,ur'],
            'specialization_id' => ['nullable', 'integer', 'min:1'],
            'city_id' => ['nullable', 'integer', 'min:1'],
            'province_id' => ['nullable', 'integer', 'min:1'],
            'fee_min' => ['nullable', 'integer', 'min:0'],
            'fee_max' => ['nullable', 'integer', 'min:0'],
            'min_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'consultation' => ['nullable', 'in:online,in_clinic'],
            'available_today' => ['nullable', 'boolean'],
            'live_available_today' => ['nullable', 'boolean'],
            // Near Me: lat/lng dono sath, sirf Pakistan ki hudood.
            'lat' => ['nullable', 'numeric', 'required_with:lng', 'between:23,37.5'],
            'lng' => ['nullable', 'numeric', 'required_with:lat', 'between:60.5,77.5'],
            'radius_km' => ['nullable', 'numeric', 'in:10,25,50'],
            'sort' => ['nullable', 'in:rating,fee_asc,fee_desc,experience,latest'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $searchText = trim((string) ($data['q'] ?? ''));
        $parsed = $searchText !== '' ? $this->smartSearch->parse($searchText) : null;
        $hasCriteria = $parsed && ($parsed['specialization'] || $parsed['city']
            || $parsed['province'] || $parsed['name_tokens']);

        // Sakht match pehle. Na mile to naram tareeqa: pehle city hata
        // kar specialization ke doctors, phir specialization hata kar
        // city ke doctors, aakhir mein sirf specialization ya sirf city.
        // Har step par kam az kam ek pehchani cheez lazmi rehti hai,
        // warna tamam doctors similar ban kar aa jayenge.
        $attempts = [[true, true, true]];
        if ($hasCriteria) {
            $hasSpec = (bool) $parsed['specialization'];
            $hasLocation = (bool) ($parsed['city'] || $parsed['province']);
            $hasName = $parsed['name_tokens'] !== [];
            if ($hasLocation && ($hasSpec || $hasName)) {
                $attempts[] = [true, false, true];
            }
            if ($hasSpec && ($hasLocation || $hasName)) {
                $attempts[] = [false, true, true];
            }
            if ($hasSpec && $hasName) {
                $attempts[] = [true, false, false];
            }
            if ($hasLocation && $hasName) {
                $attempts[] = [false, true, false];
            }
        }

        $hasGeo = isset($data['lat'], $data['lng']);
        $page = null;
        $similar = false;

        if ($hasGeo) {
            // Near Me: specialization/name sakht, lekin parsed city ya
            // city_id sakht filter NAHI — warna nazdeek wala doctor
            // sheher ki sarhad ki wajah se ghayab ho jayega. City sirf
            // bina exact location walon ki fallback tartib ke liye hai.
            $query = $this->listingQuery($data, $parsed, true, false, true, nearMe: true);
            $page = $this->nearMePage($query->get(), $data, $parsed, $request);
        } else {
            foreach ($attempts as $index => [$useSpec, $useLocation, $useName]) {
                $query = $this->listingQuery($data, $parsed, $useSpec, $useLocation, $useName);
                if ($index < count($attempts) - 1 && ! (clone $query)->exists()) {
                    continue;
                }
                $page = $query->paginate($data['per_page'] ?? 12);
                $similar = $index > 0 && $page->total() > 0;
                break;
            }
            $page->getCollection()->transform(fn (Doctor $doctor) => $this->cardData($doctor));
        }

        if ($searchText !== '' && $parsed) {
            SearchLog::create([
                'query' => $searchText,
                'normalized_query' => $parsed['normalized'],
                'results_count' => $page->total(),
                'locale' => $data['locale'] ?? null,
                'specialization_id' => $parsed['specialization']?->id,
                'city_id' => $parsed['city']?->id,
                'province_id' => $parsed['province']?->id,
                'name_query' => $parsed['name'],
                'similar_results' => $similar,
            ]);
        }

        return $this->success(array_merge($page->toArray(), [
            'query' => $searchText !== '' ? $searchText : null,
            'interpreted' => $parsed ? $this->smartSearch->interpreted($parsed) : null,
            'similar_results' => $similar,
        ]), 'Doctors.');
    }

    /**
     * Near Me tartib aur manual pagination.
     *
     * Pehle exact location walay Haversine faaslay ke hisaab se
     * (radius ho to us se bahar exact exclude), phir bina exact
     * location walay jin ka sheher parsed city ya city_id filter se
     * match kare. City maloom na ho aur radius khali ho to bina
     * location walay aakhir mein aate hain; radius ho aur city na ho
     * to woh nahi aate (faasla maloom hi nahi).
     */
    private function nearMePage($doctors, array $data, ?array $parsed, Request $request): LengthAwarePaginator
    {
        $lat = (float) $data['lat'];
        $lng = (float) $data['lng'];
        $radius = isset($data['radius_km']) ? (float) $data['radius_km'] : null;
        $targetCityId = ! empty($data['city_id'])
            ? (int) $data['city_id']
            : ($parsed['city']?->id ?? null);

        $entries = $doctors->map(function (Doctor $doctor) use ($lat, $lng) {
            $exact = $doctor->hasExactLocation();

            return [
                'doctor' => $doctor,
                'exact' => $exact,
                'distance_km' => $exact
                    ? round($this->haversineKm($lat, $lng, (float) $doctor->latitude, (float) $doctor->longitude), 1)
                    : null,
            ];
        })->filter(function (array $entry) use ($radius, $targetCityId) {
            if ($entry['exact']) {
                return $radius === null || $entry['distance_km'] <= $radius;
            }
            if ($targetCityId !== null) {
                return (int) $entry['doctor']->city_id === $targetCityId;
            }

            return $radius === null;
        })->sortBy(fn (array $entry) => [
            $entry['exact'] ? 0 : 1,
            $entry['distance_km'] ?? PHP_FLOAT_MAX,
            -(float) $entry['doctor']->rating_avg,
            -(int) $entry['doctor']->rating_count,
            -$entry['doctor']->created_at->timestamp,
        ])->values();

        $perPage = $data['per_page'] ?? 12;
        $currentPage = max(1, (int) ($data['page'] ?? LengthAwarePaginator::resolveCurrentPage()));
        $items = $entries
            ->slice(($currentPage - 1) * $perPage, $perPage)
            ->map(fn (array $entry) => $this->cardData(
                $entry['doctor'],
                $entry['distance_km'],
                $entry['exact'] ? 'exact' : 'city',
            ))
            ->values();

        return new LengthAwarePaginator($items, $entries->count(), $perPage, $currentPage, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'query' => $request->query(),
        ]);
    }

    /** Do coordinates ke darmiyan faasla kilometer mein. */
    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Autocomplete: specialization, city aur public doctor naam. */
    public function suggestions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        return $this->success(
            $this->smartSearch->suggestions((string) ($data['q'] ?? ''), $data['limit'] ?? 10),
            'Search suggestions.'
        );
    }

    /**
     * Listing query filters aur pehchani gayi search ke sath.
     * Dropdown se chuna gaya filter hamesha pehle, pehchani gayi
     * specialization/city tabhi lagti hai jab dropdown khali ho.
     */
    private function listingQuery(array $data, ?array $parsed, bool $useSpec, bool $useLocation, bool $useName, bool $nearMe = false): Builder
    {
        $query = Doctor::query()
            ->publiclyVisible()
            ->with(['specialization:id,name_en,name_ur,name_roman,slug', 'city:id,name_en,name_ur,slug', 'province:id,name_en,name_ur,slug']);

        if (! empty($data['specialization_id'])) {
            $query->where('specialization_id', $data['specialization_id']);
        } elseif ($useSpec && $parsed && $parsed['specialization']) {
            $query->where('specialization_id', $parsed['specialization']->id);
        }
        if (! $nearMe && ! empty($data['city_id'])) {
            $query->where('city_id', $data['city_id']);
        } elseif (! $nearMe && $useLocation && $parsed && $parsed['city']) {
            $query->where('city_id', $parsed['city']->id);
        }
        if (! empty($data['province_id'])) {
            $query->where('province_id', $data['province_id']);
        } elseif ($useLocation && $parsed && $parsed['province']
            && empty($data['city_id']) && ! $parsed['city']) {
            $query->where('province_id', $parsed['province']->id);
        }
        if ($useName && $parsed && $parsed['name_tokens']) {
            $this->smartSearch->applyNameSearch($query, $parsed['name_tokens']);
        }
        if (isset($data['fee_min'])) {
            $query->whereNotNull('fee')->where('fee', '>=', $data['fee_min']);
        }
        if (isset($data['fee_max'])) {
            $query->whereNotNull('fee')->where('fee', '<=', $data['fee_max']);
        }
        if (isset($data['min_rating'])) {
            $query->where('rating_avg', '>=', $data['min_rating']);
        }
        if (($data['consultation'] ?? null) === 'online') {
            $query->where('consultation_online', true);
        }
        if (($data['consultation'] ?? null) === 'in_clinic') {
            $query->where('consultation_in_clinic', true);
        }
        if (! empty($data['live_available_today'])) {
            // Doctor ne aaj (Asia/Karachi) khud ko available mark kiya ho.
            $query->where('live_available', true)
                ->whereDate('live_available_date', now('Asia/Karachi')->toDateString());
        }
        if (! empty($data['available_today'])) {
            // Platform Pakistan ke liye hai, "aaj" Karachi ke din se ginna hai.
            $today = now('Asia/Karachi')->dayOfWeek; // 0=Sunday ... 6=Saturday
            $query->whereHas('availabilities', fn ($slot) => $slot
                ->where('day_of_week', $today)->where('is_active', true));
        }

        match ($data['sort'] ?? 'rating') {
            'fee_asc' => $query->orderByRaw('fee IS NULL')->orderBy('fee'),
            'fee_desc' => $query->orderByRaw('fee IS NULL')->orderByDesc('fee'),
            'experience' => $query->orderByDesc('experience_years')->orderByDesc('rating_avg'),
            'latest' => $query->latest(),
            default => $query->orderByDesc('rating_avg')->orderByDesc('rating_count')->latest(),
        };

        return $query;
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'reviews_per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'lat' => ['nullable', 'numeric', 'required_with:lng', 'between:23,37.5'],
            'lng' => ['nullable', 'numeric', 'required_with:lat', 'between:60.5,77.5'],
        ]);

        $doctor = Doctor::query()
            ->publiclyVisible()
            ->with([
                'user:id,phone',
                'specialization:id,name_en,name_ur,name_roman,slug',
                'city:id,name_en,name_ur,slug',
                'province:id,name_en,name_ur,slug',
                'availabilities' => fn ($slot) => $slot->where('is_active', true)
                    ->orderBy('day_of_week')->orderBy('start_time'),
            ])
            ->where('slug', $slug)
            ->first();

        if (! $doctor) {
            return $this->error('Doctor not found.', 404);
        }

        // Chupaye gaye reviews public profile par kabhi nahi dikhte.
        $reviews = $doctor->reviews()
            ->where('is_hidden', false)
            ->with('user:id,name')
            ->latest()
            ->paginate($data['reviews_per_page'] ?? 10);
        $reviews->getCollection()->transform(fn ($review) => $this->reviewData($review));

        // Login patient ka apna review, taake frontend edit/delete dikha sakay.
        $myReview = null;
        $viewer = $request->user('sanctum');
        if ($viewer && $viewer->role === 'user') {
            $own = $doctor->reviews()->where('user_id', $viewer->id)->with('user:id,name')->first();
            $myReview = $own ? $this->reviewData($own) : null;
        }

        // Verified review: login patient tabhi naya review likh sakta
        // hai jab accepted/completed appointment ho, ya purana review
        // pehle se maujood ho (woh update ho sakta hai).
        $canReview = false;
        if ($viewer && $viewer->role === 'user') {
            $canReview = $myReview !== null || Appointment::query()
                ->where('doctor_id', $doctor->id)
                ->where('patient_id', $viewer->id)
                ->whereIn('status', ['accepted', 'completed'])
                ->exists();
        }

        $distanceKm = null;
        $distanceBasis = null;
        if (isset($data['lat'], $data['lng'])) {
            if ($doctor->hasExactLocation()) {
                $distanceKm = round($this->haversineKm(
                    (float) $data['lat'], (float) $data['lng'],
                    (float) $doctor->latitude, (float) $doctor->longitude,
                ), 1);
                $distanceBasis = 'exact';
            } else {
                $distanceBasis = 'city';
            }
        }

        return $this->success(array_merge($this->profileData($doctor, $distanceKm, $distanceBasis), [
            'can_review' => $canReview,
            'reviews' => $reviews,
            'my_review' => $myReview,
        ]), 'Doctor profile.');
    }

    public function home(): JsonResponse
    {
        $featured = Doctor::query()
            ->publiclyVisible()
            ->with(['specialization:id,name_en,name_ur,name_roman,slug', 'city:id,name_en,name_ur,slug', 'province:id,name_en,name_ur,slug'])
            ->orderByDesc('rating_avg')
            ->orderByDesc('rating_count')
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (Doctor $doctor) => $this->cardData($doctor))
            ->values();

        // Sirf asal counts, jin specialization/city mein public doctor hi
        // nahi hai woh home par nahi aati, koi fake count nahi banta.
        $specializations = Specialization::query()
            ->whereHas('doctors', fn ($q) => $q->publiclyVisible())
            ->withCount(['doctors as doctors_count' => fn ($q) => $q->publiclyVisible()])
            ->orderByDesc('doctors_count')
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ur', 'name_roman', 'slug']);

        $cities = City::query()
            ->whereHas('doctors', fn ($q) => $q->publiclyVisible())
            ->withCount(['doctors as doctors_count' => fn ($q) => $q->publiclyVisible()])
            ->orderByDesc('doctors_count')
            ->orderBy('name_en')
            ->get(['id', 'province_id', 'name_en', 'name_ur', 'slug']);

        return $this->success([
            'featured_doctors' => $featured,
            'specializations' => $specializations,
            'cities' => $cities,
        ], 'Home data.');
    }

    private function cardData(Doctor $doctor, ?float $distanceKm = null, ?string $distanceBasis = null): array
    {
        return [
            'id' => $doctor->id,
            'slug' => $doctor->slug,
            'name' => $doctor->name,
            'name_ur' => $doctor->name_ur,
            'profile_image_url' => $this->mediaUrl($doctor->profile_image),
            'specialization' => $this->namedData($doctor->specialization),
            'city' => $this->namedData($doctor->city),
            'province' => $this->namedData($doctor->province),
            'fee' => $doctor->fee,
            'experience_years' => $doctor->experience_years,
            'rating_avg' => (float) $doctor->rating_avg,
            'rating_count' => $doctor->rating_count,
            'pmdc_verified' => (bool) $doctor->pmdc_verified,
            'consultation_in_clinic' => (bool) $doctor->consultation_in_clinic,
            'consultation_online' => (bool) $doctor->consultation_online,
            // Aaj ki live availability: available|unavailable|null.
            'live_status' => $doctor->liveStatus(),
            'distance_km' => $distanceKm !== null ? round($distanceKm, 1) : null,
            'distance_basis' => $distanceBasis,
        ];
    }

    private function profileData(Doctor $doctor, ?float $distanceKm = null, ?string $distanceBasis = null): array
    {
        return array_merge($this->cardData($doctor, $distanceKm, $distanceBasis), [
            // Call/WhatsApp ke liye phone public hai, email kabhi nahi jata.
            'phone' => $doctor->user?->phone,
            'qualifications' => $doctor->qualifications,
            'pmdc_number' => $doctor->pmdc_number,
            'clinic_name' => $doctor->clinic_name,
            'address' => $doctor->address,
            'about' => $doctor->about,
            'about_ur' => $doctor->about_ur,
            'clinic_image_url' => $this->mediaUrl($doctor->clinic_image),
            'clinic_video_url' => $this->mediaUrl($doctor->clinic_video),
            'availabilities' => $doctor->availabilities->map(fn ($slot) => [
                'id' => $slot->id,
                'day_of_week' => $slot->day_of_week,
                'start_time' => substr((string) $slot->start_time, 0, 5),
                'end_time' => substr((string) $slot->end_time, 0, 5),
            ])->values(),
        ]);
    }

    private function reviewData($review): array
    {
        return [
            'id' => $review->id,
            'doctor_id' => $review->doctor_id,
            'patient_name' => $review->user?->name,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'is_hidden' => (bool) $review->is_hidden,
            'is_verified' => (bool) $review->is_verified,
            'created_at' => $review->created_at?->toISOString(),
            'updated_at' => $review->updated_at?->toISOString(),
        ];
    }

    private function namedData($model): ?array
    {
        if (! $model) {
            return null;
        }

        return [
            'id' => $model->id,
            'name_en' => $model->name_en,
            'name_ur' => $model->name_ur,
            'name_roman' => $model->name_roman ?? null,
            'slug' => $model->slug,
        ];
    }

    private function mediaUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
