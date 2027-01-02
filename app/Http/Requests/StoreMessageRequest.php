<?php

namespace App\Http\Requests;

use App\Models\Message;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class StoreMessageRequest extends StoreConversationRequest
{
    public function authorize(): bool
    {
        if ($conversation = $this->route('conversation')) {
            Gate::authorize('create', [Message::class, $conversation]);

            return true;
        }

        return parent::authorize();
    }

    /** @return array<string, list<string|In>> */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:10000'],
            'model' => ['sometimes', 'required', 'string', Rule::in(array_keys(config('ai.chat_models')))],
        ];
    }

    public function messages(): array
    {
        return [
            'model.required' => 'Choisissez un modèle.',
            'model.string' => 'Choisissez un modèle de la liste.',
            'model.in' => 'Ce modèle n’est pas disponible.',
            'content.required' => 'Écrivez un message avant de l’envoyer.',
            'content.string' => 'Le message doit être du texte.',
            'content.max' => 'Le message ne peut pas dépasser 10 000 caractères.',
        ];
    }
}
