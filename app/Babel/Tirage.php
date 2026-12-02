<?php

declare(strict_types=1);

namespace App\Babel;

/**
 * F7 : auHasard(). Un vrai tirage, sans graine, uniforme sur toutes les pages.
 *
 * Le piège : un entier de 64 bits ne couvre que les tout premiers hexagones. On tire donc
 * un numéro de page entre 0 et N − 1 (N = 29^3200, environ 15 546 bits) avec random_bytes,
 * par rejet : on retire tant que le nombre dépasse N − 1. Chaque page a la même chance.
 */
final class Tirage
{
    public function auHasard(): Adresse
    {
        $n = Bibliotheque::nombrePages();
        $bits = strlen(gmp_strval($n, 2));             // 15 546
        $octets = intdiv($bits + 7, 8);
        $masque = gmp_sub(gmp_pow(2, $bits), 1);       // on garde exactement $bits bits

        do {
            $x = gmp_and(gmp_import(random_bytes($octets)), $masque);
        } while (gmp_cmp($x, $n) >= 0);                // rejet : au moins 1 chance sur 2 d'accepter

        return Adresse::depuisNumero($x);
    }
}
