<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Événement « terminee » (schéma EvenementTerminee) : toutes les tâches sont finies.
 * De quoi afficher le bilan « 7 pairs sur 9 ont répondu ».
 */
class RechercheTerminee implements ShouldBroadcastNow
{
    /** @param list<string> $absents sans réponse, occupés ou hors ligne */
    public function __construct(
        public string $identifiant,
        public int $interroges,
        public int $ontRepondu,
        public array $absents,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('recherche-reseau.'.$this->identifiant);
    }

    public function broadcastAs(): string
    {
        return 'terminee';
    }

    public function broadcastWith(): array
    {
        return [
            'identifiant' => $this->identifiant,
            'interroges' => $this->interroges,
            'ont_repondu' => $this->ontRepondu,
            'absents' => $this->absents,
        ];
    }
}
