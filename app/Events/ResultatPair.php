<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Événement « resultat » du canal public recherche-reseau.{identifiant} (schéma EvenementResultat) :
 * publié dès qu'un pair a répondu ou échoué, poussé par le serveur temps réel (Reverb).
 */
class ResultatPair implements ShouldBroadcastNow
{
    /**
     * @param  array{bibliotheque: string, statut: string, adresse: ?string, texte_normalise: ?string, recu_le: string}  $resultat
     */
    public function __construct(
        public string $identifiant,
        public array $resultat,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('recherche-reseau.'.$this->identifiant);
    }

    public function broadcastAs(): string
    {
        return 'resultat';
    }

    public function broadcastWith(): array
    {
        return ['identifiant' => $this->identifiant, 'resultat' => $this->resultat];
    }
}
