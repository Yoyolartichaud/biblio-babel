<?php

namespace App\Jobs;

use App\Models\Bibliotheque;
use App\Services\Pairs;
use App\Services\RechercheReseau;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Une tâche par pair pendant une recherche réseau (étapes 8 à 10 de la séquence) :
 * POST /recherches chez le pair (2 secondes au plus), réponse vérifiée contre le contrat,
 * résultat publié. Le moteur ne voyage pas dans la charge : seulement des chaînes et un id.
 */
class ChercherChezUnPair implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // un résultat en retard ne sert plus à rien

    public function __construct(
        public string $identifiant,
        public int $pairId,
        public string $texte,
        public string $mode,
    ) {}

    public function handle(Pairs $pairs, RechercheReseau $recherche): void
    {
        $pair = Bibliotheque::find($this->pairId);
        $reponse = $pair
            ? $pairs->chercher($pair, $this->texte, $this->mode)
            : ['statut' => 'sans_reponse', 'adresse' => null, 'texte_normalise' => null];

        $recherche->ajouter($this->identifiant, [
            'bibliotheque' => $pair?->identifiant ?? 'inconnue',
            'statut' => $reponse['statut'],
            'adresse' => $reponse['adresse'],
            'texte_normalise' => $reponse['texte_normalise'],
            'recu_le' => now()->toIso8601String(),
        ]);
    }
}
