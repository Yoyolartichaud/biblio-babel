<?php

declare(strict_types=1);

namespace App\Babel;

use Babel\Moteur\Moteur;

/**
 * Une adresse déjà validée (F5), découpée en coordonnées.
 *
 * Page : <hexagone>-w<mur>-s<étagère>-v<volume>:<page>
 * Livre : la même chose sans « :<page> » (page = null).
 */
final readonly class Adresse
{
    public function __construct(
        public string $hexagone,
        public int $mur,
        public int $etagere,
        public int $volume,
        public ?int $page,
    ) {}

    /**
     * À n'appeler que sur une adresse que Validateur::valider() a acceptée.
     */
    public static function depuisTexte(string $adresse): self
    {
        if (preg_match('/\A([0-9a-z]+)-w(\d+)-s(\d+)-v(\d+)(?::(\d+))?\z/', $adresse, $m) !== 1) {
            throw new \InvalidArgumentException('Adresse non validée.');
        }

        return new self($m[1], (int) $m[2], (int) $m[3], (int) $m[4], isset($m[5]) ? (int) $m[5] : null);
    }

    /**
     * Numéro de page (0 à N − 1) vers adresse : même calcul que le moteur, dans l'autre sens.
     */
    public static function depuisNumero(\GMP $numero): self
    {
        [$reste, $page] = [gmp_div_q($numero, Moteur::PAGES), gmp_intval(gmp_div_r($numero, Moteur::PAGES))];
        [$reste, $volume] = [gmp_div_q($reste, Moteur::VOLUMES), gmp_intval(gmp_div_r($reste, Moteur::VOLUMES))];
        [$reste, $etagere] = [gmp_div_q($reste, Moteur::ETAGERES), gmp_intval(gmp_div_r($reste, Moteur::ETAGERES))];
        [$hexagone, $mur] = [gmp_div_q($reste, Moteur::MURS), gmp_intval(gmp_div_r($reste, Moteur::MURS))];

        return new self(gmp_strval($hexagone, 36), $mur + 1, $etagere + 1, $volume + 1, $page + 1);
    }

    public function numero(): \GMP
    {
        $n = gmp_add(gmp_mul(gmp_init($this->hexagone, 36), Moteur::MURS), $this->mur - 1);
        $n = gmp_add(gmp_mul($n, Moteur::ETAGERES), $this->etagere - 1);
        $n = gmp_add(gmp_mul($n, Moteur::VOLUMES), $this->volume - 1);

        return gmp_add(gmp_mul($n, Moteur::PAGES), ($this->page ?? 1) - 1);
    }

    public function estLivre(): bool
    {
        return $this->page === null;
    }

    /** L'adresse du livre qui contient cette page. */
    public function livre(): self
    {
        return new self($this->hexagone, $this->mur, $this->etagere, $this->volume, null);
    }

    /** Ouvrir un livre, c'est ouvrir sa page 1. */
    public function pageUne(): self
    {
        return new self($this->hexagone, $this->mur, $this->etagere, $this->volume, 1);
    }

    /** Forme canonique (la seule écriture valide). */
    public function texte(): string
    {
        $base = sprintf('%s-w%d-s%d-v%d', $this->hexagone, $this->mur, $this->etagere, $this->volume);

        return $this->page === null ? $base : $base.':'.$this->page;
    }

    /** Règle 2 du livrable 3 : SHA-256 de l'adresse sous sa forme valide. */
    public function empreinte(): string
    {
        return hash('sha256', $this->texte());
    }

    /** Règle 3 : SHA-256 de l'adresse sans la page. */
    public function empreinteLivre(): string
    {
        return hash('sha256', $this->livre()->texte());
    }

    public function __toString(): string
    {
        return $this->texte();
    }
}
