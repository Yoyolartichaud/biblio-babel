<?php

namespace App\Http\Requests;

/** M7 : +1 (pour) ou -1 (contre). */
class VoterRequest extends RequeteApi
{
    public function rules(): array
    {
        return ['valeur' => ['required', 'integer', 'in:1,-1']];
    }

    public function messages(): array
    {
        return ['valeur.*' => 'La valeur vaut 1 (pour) ou -1 (contre).'];
    }
}
