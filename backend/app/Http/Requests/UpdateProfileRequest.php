<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['sometimes', 'string', 'regex:/^\+?[0-9]{8,15}$/', 'max:30', Rule::unique('users', 'phone')->ignore($this->user()->id)],
            'city' => ['sometimes', 'string', 'max:80'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => "Le numéro de téléphone n'est pas valide.",
            'phone.unique' => 'Ce numéro de téléphone est déjà utilisé.',
        ];
    }
}
