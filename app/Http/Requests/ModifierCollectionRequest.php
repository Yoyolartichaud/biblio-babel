<?php

namespace App\Http\Requests;

use App\Models\Collection;
use Illuminate\Contracts\Validation\Validator;

/**
 * Renommer, décrire, publier ou dépublier une de mes collections : seuls les champs envoyés changent.
 *
 * @extends RequeteSurRessource<Collection>
 */
class ModifierCollectionRequest extends RequeteSurRessource
{
    protected function modele(): string
    {
        return Collection::class;
    }

    public function rules(): array
    {
        return [
            'nom' => ['sometimes', 'string', 'min:1', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'est_publique' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [fn (Validator $v) => $this->auMoinsUn($v, ['nom', 'description', 'est_publique'])];
    }

    public function messages(): array
    {
        return (new CreerCollectionRequest)->messages();
    }
}
