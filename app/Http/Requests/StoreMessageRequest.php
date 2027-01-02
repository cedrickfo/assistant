<?php

namespace App\Http\Requests;

use App\Models\Message;
use Illuminate\Support\Facades\Gate;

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

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['content' => ['required', 'string', 'max:10000']];
    }

    public function messages(): array
    {
        return [
            'content.required' => 'Écrivez un message avant de l’envoyer.',
            'content.string' => 'Le message doit être du texte.',
            'content.max' => 'Le message ne peut pas dépasser 10 000 caractères.',
        ];
    }
}
