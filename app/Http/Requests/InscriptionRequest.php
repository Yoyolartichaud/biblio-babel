<?php

namespace App\Http\Requests;

use App\Babel\ErreurApi;
use App\Models\Reglage;

/** V19 : créer un compte. Inscriptions fermées (A6) : 403, avant toute validation. */
class InscriptionRequest extends RequeteApi
{
    public function authorize(): bool
    {
        return Reglage::inscriptionsOuvertes();
    }

    protected function failedAuthorization()
    {
        throw ErreurApi::une('ERR_REGISTRATION_CLOSED', 403, 'Les inscriptions sont fermées.');
    }

    public function rules(): array
    {
        return [
            'pseudo' => ['required', 'string', 'min:1', 'max:30'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['required', 'string', 'min:8'],
        ];
    }

    public function messages(): array
    {
        return [
            'pseudo.max' => 'Le pseudo fait au plus 30 caractères.',
            'mot_de_passe.min' => 'Le mot de passe doit faire au moins 8 caractères.',
        ] + parent::messages();
    }
}
