<?php

namespace App\Http\Requests;

/** M5 : une collection vide, privée par défaut. */
class CreerCollectionRequest extends RequeteApi
{
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'min:1', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'est_publique' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nom.max' => 'Le nom fait au plus 100 caractères.',
            'description.max' => 'La description fait au plus 1 000 caractères.',
        ] + parent::messages();
    }
}
