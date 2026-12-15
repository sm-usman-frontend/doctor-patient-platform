<?php

namespace App\Http\Requests\Api\V1;

use App\Models\City;
use Illuminate\Contracts\Validation\Validator;

class RegisterDoctorRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => $this->phoneRules(required: true),
            'password' => $this->passwordRules(),
            'password_confirmation' => ['required', 'string'],
            'preferred_locale' => ['nullable', 'in:en,ur'],
            'specialization_id' => ['required', 'integer', 'exists:specializations,id'],
            'qualifications' => ['required', 'string', 'max:255'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:70'],
            'address' => ['required', 'string', 'max:1000'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'about' => ['required', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['city_id', 'province_id'])) {
                return;
            }
            $city = City::find($this->integer('city_id'));
            if ($city && $city->province_id !== $this->integer('province_id')) {
                $validator->errors()->add('city_id', 'The selected city does not belong to the selected province.');
            }
        });
    }
}
