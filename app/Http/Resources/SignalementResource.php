<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma Signalement. Pour un lien court, l'identifiant de la cible est son slug. */
class SignalementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $cible = match (true) {
            $this->annotation_id !== null => ['type' => 'annotation', 'id' => (string) $this->annotation_id],
            $this->collection_id !== null => ['type' => 'collection', 'id' => (string) $this->collection_id],
            default => ['type' => 'lien_court', 'id' => (string) $this->lienCourt?->slug],
        };

        return [
            'id' => (string) $this->id,
            'cible' => $cible,
            'motif' => (string) $this->motif,
            'statut' => $this->statut,
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }
}
