<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isOffer = $this->input('type') === 'offer';

        return [
            // les messages "system" sont réservés au serveur
            'type' => ['sometimes', Rule::in(['text', 'offer'])],
            'content' => $isOffer ? ['nullable', 'string', 'max:500'] : ['required', 'string', 'max:2000'],
            'offer_amount' => $isOffer ? ['required', 'numeric', 'min:1', 'max:99999999'] : ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => 'Le type de message doit être text ou offer.',
            'content.required' => 'Le message ne peut pas être vide.',
            'content.max' => 'Le message est trop long.',
            'offer_amount.required' => "Le montant de l'offre est obligatoire.",
            'offer_amount.min' => "Le montant de l'offre doit être supérieur à 0.",
            'offer_amount.prohibited' => "Le montant n'est autorisé que pour une offre.",
        ];
    }
}
