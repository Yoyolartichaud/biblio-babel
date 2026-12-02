<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Annotation. masquee : masquée par un administrateur (A4) ou page qui contient
 * un texte banni appliqué (règle 18). Seul l'auteur voit une annotation masquée.
 */
class AnnotationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->texte(),
            'contenu' => $this->contenu,
            'est_publique' => (bool) $this->est_publique,
            'masquee' => $this->masque_le !== null || $this->adresse->texte_banni_id !== null,
            'a_convertir' => (bool) $this->a_convertir,
            'auteur' => ['pseudo' => $this->utilisateur->pseudo],
            'est_a_moi' => $request->user()?->id === $this->utilisateur_id,
            'cree_le' => $this->cree_le->toIso8601String(),
            'maj_le' => $this->maj_le->toIso8601String(),
        ];
    }
}
