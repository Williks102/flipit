<?php

namespace App\Http\Requests;

use App\Services\CloudinaryService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Tags normalisés : minuscules, sans espaces superflus, sans doublons
        if (is_array($this->tags)) {
            $this->merge([
                'tags' => collect($this->tags)
                    ->filter(fn ($t) => is_string($t) && trim($t) !== '')
                    ->map(fn ($t) => mb_strtolower(trim($t)))
                    ->unique()->values()->all(),
            ]);
        }
    }

    public function rules(): array
    {
        $pattern = app(CloudinaryService::class)->publicIdPattern($this->user()->id);

        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'condition' => ['required', Rule::in(['new_with_tags', 'like_new', 'good', 'fair'])],
            'size' => ['nullable', 'string', 'max:30'],
            'brand' => ['nullable', 'string', 'max:80'],
            'city' => ['sometimes', 'string', 'max:80'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:80'],
            'tags' => ['sometimes', 'array', 'max:10'],
            'tags.*' => ['string', 'max:30'],
            'images' => ['required', 'array', 'min:1', 'max:8'],
            // Seules les photos envoyées dans le dossier Cloudinary du vendeur sont acceptées
            'images.*.public_id' => ['required', 'string', 'distinct', 'regex:'.$pattern],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.required' => 'La catégorie est obligatoire.',
            'category_id.exists' => "Cette catégorie n'existe pas.",
            'title.required' => 'Le titre est obligatoire.',
            'title.max' => 'Le titre ne peut pas dépasser 150 caractères.',
            'price.required' => 'Le prix est obligatoire.',
            'price.min' => 'Le prix doit être supérieur à 0.',
            'condition.required' => "L'état de l'article est obligatoire.",
            'condition.in' => "L'état doit être : neuf avec étiquette, très bon état, bon état ou état correct.",
            'tags.max' => 'Maximum 10 mots-clés.',
            'images.required' => 'Ajoutez au moins une photo.',
            'images.min' => 'Ajoutez au moins une photo.',
            'images.max' => 'Maximum 8 photos.',
            'images.*.public_id.regex' => 'Photo invalide : envoyez-la d\'abord avec la signature fournie par l\'application.',
            'images.*.public_id.distinct' => 'La même photo est envoyée deux fois.',
        ];
    }
}
