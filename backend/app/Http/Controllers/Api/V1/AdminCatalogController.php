<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\City;
use App\Models\CityAlias;
use App\Models\Specialization;
use App\Models\SpecializationAlias;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Services\SmartSearchService;
use Illuminate\Validation\Rule;

class AdminCatalogController extends Controller
{
    use ApiResponses;

    // ---- Specializations ----
    public function specializations(): JsonResponse
    {
        return $this->success(
            Specialization::withCount(['doctors', 'aliases'])->orderBy('name_en')->get(),
            'Specializations.'
        );
    }

    public function storeSpecialization(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:100', 'unique:specializations,name_en'],
            'name_ur' => ['nullable', 'string', 'max:100'],
            'name_roman' => ['nullable', 'string', 'max:100'],
        ]);
        $item = Specialization::create($data + ['slug' => $this->uniqueSlug(Specialization::class, $data['name_en'])]);
        AdminAuditLog::record($request->user(), 'specialization.created', 'specialization', $item->id);
        return $this->success($item, 'Specialization created.', 201);
    }

    public function updateSpecialization(Request $request, Specialization $specialization): JsonResponse
    {
        $data = $request->validate([
            'name_en' => ['sometimes', 'string', 'max:100', Rule::unique('specializations', 'name_en')->ignore($specialization->id)],
            'name_ur' => ['nullable', 'string', 'max:100'],
            'name_roman' => ['nullable', 'string', 'max:100'],
        ]);
        $specialization->update($data);
        AdminAuditLog::record($request->user(), 'specialization.updated', 'specialization', $specialization->id);
        return $this->success($specialization->fresh(), 'Specialization updated.');
    }

    public function destroySpecialization(Request $request, Specialization $specialization): JsonResponse
    {
        if ($specialization->doctors()->exists()) {
            return $this->error('This specialization is used by doctors and cannot be deleted.', 422);
        }
        $specialization->aliases()->delete();
        $specialization->delete();
        AdminAuditLog::record($request->user(), 'specialization.deleted', 'specialization', $specialization->id);
        return $this->success(null, 'Specialization deleted.');
    }

    // ---- Cities ----
    public function cities(): JsonResponse
    {
        return $this->success(
            City::with('province:id,name_en')->withCount(['doctors', 'aliases'])->orderBy('name_en')->get(),
            'Cities.'
        );
    }

    public function storeCity(Request $request): JsonResponse
    {
        $data = $request->validate([
            'province_id' => ['required', 'exists:provinces,id'],
            'name_en' => ['required', 'string', 'max:100'],
            'name_ur' => ['nullable', 'string', 'max:100'],
        ]);
        $item = City::create($data + ['slug' => $this->uniqueSlug(City::class, $data['name_en'])]);
        AdminAuditLog::record($request->user(), 'city.created', 'city', $item->id);
        return $this->success($item->load('province:id,name_en'), 'City created.', 201);
    }

    public function updateCity(Request $request, City $city): JsonResponse
    {
        $data = $request->validate([
            'province_id' => ['sometimes', 'exists:provinces,id'],
            'name_en' => ['sometimes', 'string', 'max:100'],
            'name_ur' => ['nullable', 'string', 'max:100'],
        ]);
        $city->update($data);
        AdminAuditLog::record($request->user(), 'city.updated', 'city', $city->id);
        return $this->success($city->fresh()->load('province:id,name_en'), 'City updated.');
    }

    public function destroyCity(Request $request, City $city): JsonResponse
    {
        if ($city->doctors()->exists()) {
            return $this->error('This city is used by doctors and cannot be deleted.', 422);
        }
        $city->aliases()->delete();
        $city->delete();
        AdminAuditLog::record($request->user(), 'city.deleted', 'city', $city->id);
        return $this->success(null, 'City deleted.');
    }

    // ---- Aliases ----
    public function specializationAliases(): JsonResponse
    {
        return $this->success(
            SpecializationAlias::with('specialization:id,name_en')->orderBy('alias')->get(),
            'Specialization aliases.'
        );
    }

    public function storeSpecializationAlias(Request $request): JsonResponse
    {
        $data = $request->validate([
            'specialization_id' => ['required', 'exists:specializations,id'],
            'alias' => ['required', 'string', 'max:100'],
            'language' => ['nullable', 'string', 'max:10'],
        ]);
        $normalized = $this->normalize($data['alias']);
        if (SpecializationAlias::where('specialization_id', $data['specialization_id'])
            ->where('normalized_alias', $normalized)->exists()) {
            return $this->error('This alias already exists for the specialization.', 422);
        }
        $item = SpecializationAlias::create($data + ['normalized_alias' => $normalized]);
        AdminAuditLog::record($request->user(), 'specialization_alias.created', 'specialization_alias', $item->id);
        return $this->success($item->load('specialization:id,name_en'), 'Alias created.', 201);
    }

    public function updateSpecializationAlias(Request $request, SpecializationAlias $alias): JsonResponse
    {
        $data = $request->validate([
            'alias' => ['sometimes', 'string', 'max:100'],
            'language' => ['nullable', 'string', 'max:10'],
        ]);
        if (isset($data['alias'])) {
            $data['normalized_alias'] = $this->normalize($data['alias']);
        }
        $alias->update($data);
        AdminAuditLog::record($request->user(), 'specialization_alias.updated', 'specialization_alias', $alias->id);
        return $this->success($alias->fresh()->load('specialization:id,name_en'), 'Alias updated.');
    }

    public function destroySpecializationAlias(Request $request, SpecializationAlias $alias): JsonResponse
    {
        $alias->delete();
        AdminAuditLog::record($request->user(), 'specialization_alias.deleted', 'specialization_alias', $alias->id);
        return $this->success(null, 'Alias deleted.');
    }

    public function cityAliases(): JsonResponse
    {
        return $this->success(CityAlias::with('city:id,name_en')->orderBy('alias')->get(), 'City aliases.');
    }

    public function storeCityAlias(Request $request): JsonResponse
    {
        $data = $request->validate([
            'city_id' => ['required', 'exists:cities,id'],
            'alias' => ['required', 'string', 'max:100'],
        ]);
        $normalized = $this->normalize($data['alias']);
        if (CityAlias::where('city_id', $data['city_id'])->where('normalized_alias', $normalized)->exists()) {
            return $this->error('This alias already exists for the city.', 422);
        }
        $item = CityAlias::create($data + ['normalized_alias' => $normalized]);
        AdminAuditLog::record($request->user(), 'city_alias.created', 'city_alias', $item->id);
        return $this->success($item->load('city:id,name_en'), 'Alias created.', 201);
    }

    public function updateCityAlias(Request $request, CityAlias $alias): JsonResponse
    {
        $data = $request->validate(['alias' => ['sometimes', 'string', 'max:100']]);
        if (isset($data['alias'])) {
            $data['normalized_alias'] = $this->normalize($data['alias']);
        }
        $alias->update($data);
        AdminAuditLog::record($request->user(), 'city_alias.updated', 'city_alias', $alias->id);
        return $this->success($alias->fresh()->load('city:id,name_en'), 'Alias updated.');
    }

    public function destroyCityAlias(Request $request, CityAlias $alias): JsonResponse
    {
        $alias->delete();
        AdminAuditLog::record($request->user(), 'city_alias.deleted', 'city_alias', $alias->id);
        return $this->success(null, 'Alias deleted.');
    }

    private function normalize(string $alias): string
    {
        // Alias wohi normalization se save ho jo smart search query par lagti hai.
        return SmartSearchService::normalize($alias);
    }

    private function uniqueSlug(string $model, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        $i = 2;
        while ($model::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }
        return $slug;
    }
}
