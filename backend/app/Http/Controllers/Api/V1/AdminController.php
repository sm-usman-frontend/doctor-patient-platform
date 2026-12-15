<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    use ApiResponses;

    // Phase 4 admin panel se pehle sirf role check ka chota endpoint hai.
    public function me(Request $request): JsonResponse
    {
        return $this->success(
            new UserResource($request->user()->load('doctor')),
            'Authenticated admin.'
        );
    }
}
