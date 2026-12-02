<?php

namespace App\Http\Resources;

use App\Models\CollectionPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schémas ResumeMaCollection et MaCollection : une collection vue par son auteur,
 * toutes ses pages comprises (y compris celles que le public ne voit pas).
 */
class MaCollectionResource extends JsonResource
{
    private bool $avecPages = true;

    public static function resume($collection): self
    {
        $r = new self($collection);
        $r->avecPages = false;

        return $r;
    }

    public function toArray(Request $request): array
    {
        $donnees = [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'description' => (string) $this->description,
            'est_publique' => (bool) $this->est_publique,
            'masquee' => $this->masque_le !== null,
            'nombre_pages' => $this->pages_count ?? $this->pages->count(),
            'cree_le' => $this->cree_le->toIso8601String(),
            'maj_le' => $this->maj_le->toIso8601String(),
        ];

        if ($this->avecPages) {
            $donnees['pages'] = $this->pages->map(fn (CollectionPage $p) => [
                'position' => $p->position,
                'bibliotheque' => $p->adresse->bibliotheque->identifiant,
                'adresse' => $p->adresse->texte(),
                'masquee' => $p->adresse->texte_banni_id !== null,
                'a_convertir' => (bool) $p->a_convertir,
            ])->values()->all();
        }

        return $donnees;
    }
}
