<?php

namespace App\Http\Requests;

/** M1 : se connecter. Le format de l'email n'est pas vérifié : un email mal formé donne 401, comme un inconnu. */
class ConnexionRequest extends RequeteApi
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'mot_de_passe' => ['required', 'string'],
        ];
    }
}
