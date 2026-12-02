<?php

declare(strict_types=1);

namespace App\Babel;

/**
 * Sortie de F5 : « valide » avec son niveau (page ou livre), ou la liste de toutes les erreurs.
 */
final readonly class ResultatValidation
{
    /**
     * @param  list<array{code: string, champ: string, message: string}>  $erreurs
     */
    private function __construct(
        public bool $valide,
        public ?string $niveau,
        public ?Adresse $adresse,
        public array $erreurs,
    ) {}

    public static function succes(string $niveau, Adresse $adresse): self
    {
        return new self(true, $niveau, $adresse, []);
    }

    /**
     * @param  list<array{code: string, champ: string, message: string}>  $erreurs
     */
    public static function echec(array $erreurs): self
    {
        return new self(false, null, null, $erreurs);
    }

    public function estUnePage(): bool
    {
        return $this->valide && $this->niveau === 'page';
    }
}
