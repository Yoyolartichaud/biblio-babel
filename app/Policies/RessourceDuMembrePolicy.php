<?php

namespace App\Policies;

use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Model;

/**
 * Règle commune aux ressources d'un membre (collection, annotation, marque-page, lien court,
 * recherche) : seul son auteur la voit dans son espace, la modifie ou la supprime.
 * Un refus se traduit en 404 dans l'API, pour ne rien laisser deviner (contrat).
 */
abstract class RessourceDuMembrePolicy
{
    public function view(Utilisateur $membre, Model $ressource): bool
    {
        return $this->estAuteur($membre, $ressource);
    }

    public function update(Utilisateur $membre, Model $ressource): bool
    {
        return $this->estAuteur($membre, $ressource) && ! $membre->estSuspendu();
    }

    public function delete(Utilisateur $membre, Model $ressource): bool
    {
        return $this->estAuteur($membre, $ressource);
    }

    protected function estAuteur(Utilisateur $membre, Model $ressource): bool
    {
        return (int) $ressource->utilisateur_id === (int) $membre->id;
    }
}
