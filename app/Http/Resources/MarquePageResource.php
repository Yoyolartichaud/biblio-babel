<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma MarquePage. a_convertir : adresse importée qui désigne encore l'ancienne bibliothèque (M12). */
class MarquePageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->texte(),
            'titre' => $this->titre,
            'a_convertir' => (bool) $this->a_convertir,
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }
}
