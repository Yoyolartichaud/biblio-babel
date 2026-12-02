<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma LienCourt : exactement une cible, une adresse (page ou livre) ou une collection. */
class LienCourtResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'cible' => self::cible($this->resource),
            'passage' => $this->passage,
            'visites' => (int) $this->visites,
            'expire_le' => $this->expire_le?->toIso8601String(),
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }

    public static function cible($lien): array
    {
        if ($lien->collection_id !== null) {
            return ['type' => 'collection', 'id' => (string) $lien->collection_id];
        }

        return [
            'type' => 'adresse',
            'bibliotheque' => $lien->adresse->bibliotheque->identifiant,
            'adresse' => $lien->adresse->texte(),
            'niveau' => $lien->adresse->page === null ? 'livre' : 'page',
        ];
    }
}
