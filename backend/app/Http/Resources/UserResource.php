<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $doctor = $this->relationLoaded('doctor') ? $this->doctor : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'preferred_locale' => $this->preferred_locale,
            'status' => $this->status,
            'must_change_password' => (bool) $this->must_change_password,
            'doctor' => $doctor ? [
                'id' => $doctor->id,
                'name' => $doctor->name,
                'slug' => $doctor->slug,
                'status' => $doctor->status,
                'subscription_status' => $doctor->subscription_status,
                'subscription_started_at' => $doctor->subscription_started_at?->toISOString(),
                'subscription_ends_at' => $doctor->subscription_ends_at?->toISOString(),
                'grace_ends_at' => $doctor->grace_ends_at?->toISOString(),
                'specialization_id' => $doctor->specialization_id,
                'city_id' => $doctor->city_id,
                'province_id' => $doctor->province_id,
            ] : null,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
