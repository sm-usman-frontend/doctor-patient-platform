<?php

namespace App\Http\Requests\Api\V1;

class RegisterUserRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => $this->phoneRules(),
            'password' => $this->passwordRules(),
            'password_confirmation' => ['required', 'string'],
            'preferred_locale' => ['nullable', 'in:en,ur'],
        ];
    }
}
