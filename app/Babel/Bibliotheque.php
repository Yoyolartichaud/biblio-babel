<?php

declare(strict_types=1);

namespace App\Babel;

use Babel\Moteur\Moteur;

/**
 * Les grands nombres de la bibliothèque, calculés une seule fois.
 */
final class Bibliotheque
{
    public const PAGES_PAR_HEXAGONE = Moteur::MURS * Moteur::ETAGERES * Moteur::VOLUMES * Moteur::PAGES;

    private static ?\GMP $nombrePages = null;

    private static ?\GMP $hexagoneMax = null;

    /** N = 29^3200 : le nombre total de pages. */
    public static function nombrePages(): \GMP
    {
        return self::$nombrePages ??= gmp_pow(29, Moteur::LONGUEUR_PAGE);
    }

    /** Le dernier hexagone : (N − 1) div 262 400. */
    public static function hexagoneMax(): \GMP
    {
        return self::$hexagoneMax ??= gmp_div_q(gmp_sub(self::nombrePages(), 1), self::PAGES_PAR_HEXAGONE);
    }
}
