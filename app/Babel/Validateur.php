<?php

declare(strict_types=1);

namespace App\Babel;

use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Moteur;

/**
 * F5 : valider(adresse).
 *
 * Ne lève jamais d'exception, renvoie toutes les erreurs en une fois, ne corrige rien
 * (w04, W4 ou un hexagone en majuscules sont refusés).
 */
final class Validateur
{
    private const DECOUPAGE = '/\A([^-]*)-w([^-]*)-s([^-]*)-v([^:]*)(?::(.*))?\z/s';

    public function valider(string $adresse): ResultatValidation
    {
        if (preg_match(self::DECOUPAGE, $adresse, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return ResultatValidation::echec([self::erreur(CodeErreur::AdresseMalEcrite, 'adresse')]);
        }

        $erreurs = [];
        $hexagone = $m[1] ?? '';

        if ($hexagone === '') {
            $erreurs[] = self::erreur(CodeErreur::AdresseMalEcrite, 'hexagone');
        } elseif (preg_match('/\A[0-9a-z]+\z/', $hexagone) !== 1) {
            $erreurs[] = self::erreur(CodeErreur::HexagoneInvalide, 'hexagone');
        } elseif (strlen($hexagone) > 1 && $hexagone[0] === '0') {
            $erreurs[] = self::erreur(CodeErreur::AdresseMalEcrite, 'hexagone');
        } elseif (strlen($hexagone) > Moteur::LONGUEUR_MAX_HEXAGONE
            || gmp_cmp(gmp_init($hexagone, 36), Bibliotheque::hexagoneMax()) > 0) {
            $erreurs[] = self::erreur(CodeErreur::HorsLimites, 'hexagone');
        }

        self::champ('mur', $m[2], Moteur::MURS, $erreurs);
        self::champ('etagere', $m[3], Moteur::ETAGERES, $erreurs);
        self::champ('volume', $m[4], Moteur::VOLUMES, $erreurs);

        // Pas de « : » du tout : c'est une adresse de livre. « : » suivi de rien : page mal écrite.
        $niveau = $m[5] === null ? 'livre' : 'page';
        if ($niveau === 'page') {
            self::champ('page', $m[5], Moteur::PAGES, $erreurs);
        }

        if ($erreurs !== []) {
            return ResultatValidation::echec($erreurs);
        }

        // Bien écrite, mais existe-t-elle ? Le dernier hexagone n'est pas complet.
        $adr = Adresse::depuisTexte($adresse);
        if (gmp_cmp($adr->numero(), Bibliotheque::nombrePages()) >= 0) {
            return ResultatValidation::echec([self::erreur(CodeErreur::HorsLimites, 'adresse')]);
        }

        return ResultatValidation::succes($niveau, $adr);
    }

    /**
     * @param  list<array{code: string, champ: string, message: string}>  $erreurs
     */
    private static function champ(string $nom, ?string $valeur, int $max, array &$erreurs): void
    {
        if ($valeur === null || preg_match('/\A(0|[1-9][0-9]*)\z/', $valeur) !== 1) {
            $erreurs[] = self::erreur(CodeErreur::AdresseMalEcrite, $nom);

            return;
        }
        if (strlen($valeur) > 3 || (int) $valeur < 1 || (int) $valeur > $max) {
            $erreurs[] = self::erreur(CodeErreur::HorsLimites, $nom);
        }
    }

    /**
     * @return array{code: string, champ: string, message: string}
     */
    private static function erreur(CodeErreur $code, string $champ): array
    {
        return ['code' => $code->value, 'champ' => $champ, 'message' => $code->message($champ)];
    }
}
