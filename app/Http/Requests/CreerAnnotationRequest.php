<?php

namespace App\Http\Requests;

use App\Models\Annotation;

/** M6 : 2 000 caractères au plus, publique ou privée au choix (l'adresse est vérifiée par Designation). */
class CreerAnnotationRequest extends RequeteApi
{
    public function rules(): array
    {
        return [
            'contenu' => ['required', 'string', 'min:1', 'max:'.Annotation::LONGUEUR_MAX],
            'est_publique' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['contenu.max' => 'Une annotation fait au plus 2 000 caractères.'] + parent::messages();
    }
}
