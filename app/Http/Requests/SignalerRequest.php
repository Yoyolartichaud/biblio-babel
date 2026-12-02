<?php

namespace App\Http\Requests;

/** V17 : signaler une annotation, une collection ou un lien court publiés (jamais une page). */
class SignalerRequest extends RequeteApi
{
    public function rules(): array
    {
        return [
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', 'in:annotation,collection,lien_court'],
            'cible.id' => ['required', 'string'],
            'motif' => ['required', 'string', 'min:1', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'cible.type.in' => 'Le type vaut annotation, collection ou lien_court.',
            'motif.max' => 'Le motif fait au plus 500 caractères.',
        ] + parent::messages();
    }
}
