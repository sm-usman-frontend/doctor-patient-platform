<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Province;
use App\Models\Specialization;
use App\Services\SmartSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    use ApiResponses;

    public function provinces(): JsonResponse
    {
        return $this->success(
            Province::query()->orderBy('name_en')->get(['id', 'name_en', 'name_ur', 'slug']),
            'Provinces.'
        );
    }

    /**
     * Shehar ki list ya typeahead suggestions.
     * ?q=Gujr likhne par milte julte shehar province/district ke sath
     * aate hain. Baghair q ke tamam shehar milte hain.
     */
    public function cities(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'province_id' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = City::query()->with('province:id,name_en,name_ur,slug');

        if (! empty($data['province_id'])) {
            $query->where('province_id', $data['province_id']);
        }

        $term = trim((string) ($data['q'] ?? ''));
        if ($term !== '') {
            $normalized = SmartSearchService::normalize($term);
            $like = '%'.addcslashes($term, '%_\\').'%';
            $normalizedLike = '%'.addcslashes($normalized, '%_\\').'%';
            $query->where(function ($q) use ($like, $normalizedLike) {
                $q->where('name_en', 'like', $like)
                    ->orWhere('name_ur', 'like', $like)
                    ->orWhere('district', 'like', $like)
                    ->orWhereHas('aliases', fn ($alias) => $alias
                        ->where('normalized_alias', 'like', $normalizedLike));
            })
                // Jo naam type kiye hue lafz se shuru ho woh pehle.
                ->orderByRaw('CASE WHEN LOWER(name_en) LIKE ? THEN 0 ELSE 1 END',
                    [addcslashes(mb_strtolower($term), '%_\\').'%'])
                ->orderBy('name_en')
                ->limit($data['limit'] ?? 15);
        } else {
            $query->orderBy('name_en');
            if (! empty($data['limit'])) {
                $query->limit($data['limit']);
            }
        }

        $cities = $query->get()->map(fn (City $city) => [
            'id' => $city->id,
            'province_id' => $city->province_id,
            'name_en' => $city->name_en,
            'name_ur' => $city->name_ur,
            'district' => $city->district,
            'slug' => $city->slug,
            'province_name' => $city->province?->name_en,
            'province_name_ur' => $city->province?->name_ur,
            'province_slug' => $city->province?->slug,
        ])->values();

        return $this->success($cities, 'Cities.');
    }

    public function specializations(): JsonResponse
    {
        return $this->success(
            Specialization::query()->orderBy('name_en')->get(['id', 'name_en', 'name_ur', 'name_roman', 'slug']),
            'Specializations.'
        );
    }
}
