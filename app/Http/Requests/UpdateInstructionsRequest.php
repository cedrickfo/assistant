<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateInstructionsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        Gate::authorize('manageInstructions', $this->user());

        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['instructions' => ['present', 'nullable', 'string', 'max:500']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'instructions.present' => 'Le champ des instructions est manquant.',
            'instructions.string' => 'Les instructions doivent être du texte.',
            'instructions.max' => 'Les instructions ne peuvent pas dépasser 500 caractères.',
        ];
    }
}
