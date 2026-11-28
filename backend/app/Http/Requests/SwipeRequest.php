<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SwipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'item_id' => ['required', 'uuid', 'exists:items,id'],
            'action' => ['required', Rule::in(['like', 'pass', 'super_like'])],
        ];
    }

    public function messages(): array
    {
        return [
            'item_id.required' => "L'article est obligatoire.",
            'item_id.exists' => "Cet article n'existe pas.",
            'action.required' => "L'action est obligatoire.",
            'action.in' => "L'action doit être like, pass ou super_like.",
        ];
    }
}
