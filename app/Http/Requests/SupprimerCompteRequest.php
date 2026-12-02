<?php

namespace App\Http\Requests;

/** M10 : supprimer son compte, mot de passe à l'appui (vérifié dans le contrôleur). */
class SupprimerCompteRequest extends RequeteApi
{
    public function rules(): array
    {
        return ['mot_de_passe' => ['required', 'string']];
    }
}
