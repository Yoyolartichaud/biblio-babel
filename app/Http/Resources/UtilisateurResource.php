<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma Utilisateur. Jamais le mot de passe, même haché. */
class UtilisateurResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'pseudo' => $this->pseudo,
            'email' => $this->email,
            'role' => $this->role,
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }
}
