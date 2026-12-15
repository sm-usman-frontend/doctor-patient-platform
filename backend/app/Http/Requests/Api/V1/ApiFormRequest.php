<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;

abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'The given data was invalid.',
            'data' => null,
            'errors' => $validator->errors()->toArray(),
        ], 422));
    }

    protected function passwordRules(bool $confirmed = true): array
    {
        $rules = ['required', 'string', 'min:8', 'max:255'];
        if ($confirmed) {
            $rules[] = 'confirmed';
        }

        return $rules;
    }

    protected function phoneRules(bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'string',
            'max:30',
            'regex:/^[+0-9][0-9\s\-()]*$/',
        ];
    }
}
