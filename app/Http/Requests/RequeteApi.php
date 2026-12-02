<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base des FormRequests de l'API : messages en français, partagés.
 * Une règle non respectée lève une ValidationException, rendue par bootstrap/app.php
 * au format du contrat : 422, une entrée ERR_INVALID_PARAMETER par champ fautif.
 */
abstract class RequeteApi extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // l'accès (connecté ou non) est réglé par les middlewares des routes
    }

    public function messages(): array
    {
        return [
            'required' => 'Ce champ est obligatoire.',
            'string' => 'Ce champ doit être une chaîne.',
            'boolean' => 'Ce champ vaut true ou false.',
            'email' => 'L\'email n\'est pas valide.',
            'min' => 'Ce champ est trop court.',
            'max' => 'Ce champ est trop long.',
        ];
    }

    /**
     * PATCH : au moins un des champs modifiables doit être envoyé (minProperties du contrat).
     * À appeler depuis after() ; l'erreur va sur le premier champ de la liste.
     *
     * @param  list<string>  $champs
     */
    protected function auMoinsUn(Validator $validator, array $champs): void
    {
        if ($validator->errors()->isEmpty() && ! array_intersect_key($this->all(), array_flip($champs))) {
            $validator->errors()->add($champs[0], 'Envoyez au moins un champ à modifier.');
        }
    }
}
