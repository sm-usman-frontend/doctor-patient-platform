<?php

namespace App\Services;

use App\Models\City;
use App\Models\Specialization;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Doctor ki city aur specialization resolve karta hai.
 *
 * Doctor list se select bhi kar sakta hai aur apni marzi ka naam
 * khud likh bhi sakta hai. Naam pehle se maujood ho to wohi record
 * istemal hota hai, na ho to naya ban jata hai taake registration
 * ya profile edit kabhi is wajah se rukay nahi.
 */
class CatalogResolver
{
    public function resolveCity(?int $cityId, ?string $cityName, int $provinceId): City
    {
        if ($cityId) {
            $city = City::find($cityId);
            if (! $city) {
                throw ValidationException::withMessages([
                    'city_id' => ['The selected city is invalid.'],
                ]);
            }
            if ((int) $city->province_id !== $provinceId) {
                throw ValidationException::withMessages([
                    'city_id' => ['The selected city does not belong to the selected province.'],
                ]);
            }

            return $city;
        }

        $name = trim((string) $cityName);
        if ($name === '') {
            throw ValidationException::withMessages([
                'city_id' => ['Please select or type your city.'],
            ]);
        }

        $existing = City::query()
            ->where('province_id', $provinceId)
            ->whereRaw('LOWER(name_en) = ?', [mb_strtolower($name)])
            ->first();
        if ($existing) {
            return $existing;
        }

        // Urdu naam se bhi dhoondo.
        $existing = City::query()
            ->where('province_id', $provinceId)
            ->where('name_ur', $name)
            ->first();
        if ($existing) {
            return $existing;
        }

        $city = City::create([
            'province_id' => $provinceId,
            'name_en' => Str::title($name),
            'name_ur' => preg_match('/\p{Arabic}/u', $name) ? $name : null,
            'district' => Str::title($name),
            'slug' => $this->uniqueSlug(City::class, $name),
        ]);
        $city->aliases()->create([
            'alias' => mb_strtolower($name),
            'normalized_alias' => SmartSearchService::normalize($name),
        ]);

        return $city;
    }

    public function resolveSpecialization(?int $specializationId, ?string $customName): Specialization
    {
        if ($specializationId) {
            $specialization = Specialization::find($specializationId);
            if (! $specialization) {
                throw ValidationException::withMessages([
                    'specialization_id' => ['The selected specialization is invalid.'],
                ]);
            }

            return $specialization;
        }

        $name = trim((string) $customName);
        if ($name === '') {
            throw ValidationException::withMessages([
                'specialization_id' => ['Please select or type your specialization.'],
            ]);
        }

        $existing = Specialization::query()
            ->whereRaw('LOWER(name_en) = ?', [mb_strtolower($name)])
            ->orWhere('name_ur', $name)
            ->orWhereRaw('LOWER(name_roman) = ?', [mb_strtolower($name)])
            ->first();
        if ($existing) {
            return $existing;
        }

        $isUrdu = (bool) preg_match('/\p{Arabic}/u', $name);
        $specialization = Specialization::create([
            'name_en' => $isUrdu ? $name : Str::title($name),
            'name_ur' => $isUrdu ? $name : null,
            'name_roman' => $isUrdu ? null : Str::title($name),
            'slug' => $this->uniqueSlug(Specialization::class, $name),
        ]);
        $specialization->aliases()->create([
            'alias' => mb_strtolower($name),
            'normalized_alias' => SmartSearchService::normalize($name),
        ]);

        return $specialization;
    }

    private function uniqueSlug(string $modelClass, string $name): string
    {
        $base = Str::slug($name) ?: 'item-'.Str::lower(Str::random(6));
        $slug = $base;
        $suffix = 2;
        while ($modelClass::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
