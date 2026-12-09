<?php

namespace App\Http\Requests\Admin;

use App\Enums\SocialNetwork;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Un post de la file : réseau, texte, lien facultatif, date d'envoi (vide = au plus tôt) et
 * validation (approved : un brouillon d'agent passe dans la file).
 */
class SocialPublicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isCreating = $this->isMethod('post');

        return [
            'network' => [$isCreating ? 'required' : 'prohibited', Rule::enum(SocialNetwork::class)],
            'locale' => ['nullable', Rule::in(['fr', 'en'])],
            'body' => [$isCreating ? 'required' : 'sometimes', 'string', 'max:3000'],
            'link' => ['nullable', 'url', 'max:500'],
            'scheduled_at' => ['nullable', 'date'],
            'approved' => ['nullable', 'boolean'],
        ];
    }
}
