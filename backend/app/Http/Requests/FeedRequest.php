<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FeedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'collection_slug' => ['sometimes', 'string', 'max:100'],
            'category_slug' => ['sometimes', 'string', 'max:100'],
            'city' => ['sometimes', 'string', 'max:80'],
            'commune' => ['sometimes', 'string', 'max:80'],
            'max_price' => ['sometimes', 'numeric', 'min:0'],
            'size' => ['sometimes', 'string', 'max:30'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            // cartes déjà présentes dans le deck local : évite les doublons au rechargement
            'exclude' => ['sometimes', 'array', 'max:100'],
            'exclude.*' => ['uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'limit.max' => 'Le lot ne peut pas dépasser 50 articles.',
            'max_price.numeric' => 'Le prix maximum doit être un nombre.',
            'exclude.*.uuid' => 'Identifiant d\'article invalide.',
        ];
    }
}
