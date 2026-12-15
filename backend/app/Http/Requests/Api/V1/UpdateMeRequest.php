<?php

namespace App\Http\Requests\Api\V1;

class UpdateMeRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => $this->phoneRules(),
            'preferred_locale' => ['sometimes', 'required', 'in:en,ur'],
        ];
    }
}
