<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

/** M9 : seuls les champs envoyés changent (le mot de passe actuel est vérifié dans le contrôleur). */
class ModifierCompteRequest extends RequeteApi
{
    public function rules(): array
    {
        return [
            'pseudo' => ['sometimes', 'string', 'min:1', 'max:30'],
            'email' => ['sometimes', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['sometimes', 'string', 'min:8'],
            'mot_de_passe_actuel' => ['sometimes', 'string'],
        ];
    }

    public function after(): array
    {
        return [fn (Validator $v) => $this->auMoinsUn($v, ['pseudo', 'email', 'mot_de_passe'])];
    }

    public function messages(): array
    {
        return [
            'pseudo.max' => 'Le pseudo fait au plus 30 caractères.',
            'mot_de_passe.min' => 'Le mot de passe doit faire au moins 8 caractères.',
        ] + parent::messages();
    }
}
