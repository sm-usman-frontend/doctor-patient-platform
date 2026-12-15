<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Province;
use App\Models\Specialization;
use Illuminate\Http\JsonResponse;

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

    public function cities(): JsonResponse
    {
        return $this->success(
            City::query()->orderBy('name_en')->get(['id', 'province_id', 'name_en', 'name_ur', 'slug']),
            'Cities.'
        );
    }

    public function specializations(): JsonResponse
    {
        return $this->success(
            Specialization::query()->orderBy('name_en')->get(['id', 'name_en', 'name_ur', 'name_roman', 'slug']),
            'Specializations.'
        );
    }
}
