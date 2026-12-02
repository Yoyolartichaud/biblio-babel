<?php

namespace App\Http\Requests;

use App\Models\Annotation;
use Illuminate\Contracts\Validation\Validator;

/**
 * Modifier le contenu ou la visibilité d'une de mes annotations.
 *
 * @extends RequeteSurRessource<Annotation>
 */
class ModifierAnnotationRequest extends RequeteSurRessource
{
    protected function modele(): string
    {
        return Annotation::class;
    }

    protected function relations(): array
    {
        return ['utilisateur', 'adresse.bibliotheque'];
    }

    public function rules(): array
    {
        return [
            'contenu' => ['sometimes', 'string', 'min:1', 'max:'.Annotation::LONGUEUR_MAX],
            'est_publique' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [fn (Validator $v) => $this->auMoinsUn($v, ['contenu', 'est_publique'])];
    }

    public function messages(): array
    {
        return (new CreerAnnotationRequest)->messages();
    }
}
