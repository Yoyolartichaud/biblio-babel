<?php

namespace App\Services;

/** Réponse brute d'un pair : statut HTTP (null si injoignable), JSON décodé, Retry-After éventuel. */
final readonly class ReponsePair
{
    public function __construct(
        public ?int $statut,
        public ?array $json,
        public ?int $retryAfter = null,
    ) {}

    public function ok(): bool
    {
        return $this->statut !== null && $this->statut >= 200 && $this->statut < 300 && $this->json !== null;
    }
}
