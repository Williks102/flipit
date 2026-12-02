<?php

namespace App\Http\Requests;

use App\Services\CloudinaryService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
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
            'category_id' => ['sometimes', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'title' => ['sometimes', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'price' => ['sometimes', 'numeric', 'min:1', 'max:99999999'],
            'condition' => ['sometimes', Rule::in(['new_with_tags', 'like_new', 'good', 'fair'])],
            'size' => ['sometimes', 'nullable', 'string', 'max:30'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:80'],
            'city' => ['sometimes', 'string', 'max:80'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:80'],
            'tags' => ['sometimes', 'array', 'max:10'],
            'tags.*' => ['string', 'max:30'],
            'images' => ['sometimes', 'array', 'min:1', 'max:8'],
            'images.*.public_id' => ['required', 'string', 'distinct', 'regex:'.$pattern],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.exists' => "Cette catégorie n'existe pas.",
            'price.min' => 'Le prix doit être supérieur à 0.',
            'condition.in' => "L'état doit être : neuf avec étiquette, très bon état, bon état ou état correct.",
            'images.min' => 'Ajoutez au moins une photo.',
            'images.max' => 'Maximum 8 photos.',
            'images.*.public_id.regex' => 'Photo invalide : envoyez-la d\'abord avec la signature fournie par l\'application.',
            'images.*.public_id.distinct' => 'La même photo est envoyée deux fois.',
        ];
    }
}
