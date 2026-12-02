<?php

namespace App\Http;

use App\Babel\ErreurApi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;

/**
 * Règle commune 9 : les listes sont découpées en lots, paramètres `lot` (à partir de 1)
 * et `taille` (1 à 50, 20 par défaut), réponse { lot, taille, total, elements }.
 */
final class Lots
{
    /** @return array{0: int, 1: int} [lot, taille] */
    public static function lire(Request $request): array
    {
        return [self::entier($request, 'lot', 1, 1, PHP_INT_MAX), self::entier($request, 'taille', 20, 1, 50)];
    }

    public static function taille(Request $request): int
    {
        return self::entier($request, 'taille', 20, 1, 50);
    }

    /**
     * @param  Builder|Relation  $requete  déjà triée
     */
    public static function reponse(Request $request, $requete, callable $transformer): array
    {
        [$lot, $taille] = self::lire($request);
        $total = (clone $requete)->count();
        $elements = $requete->forPage($lot, $taille)->get()->map($transformer)->values();

        return ['lot' => $lot, 'taille' => $taille, 'total' => $total, 'elements' => $elements];
    }

    private static function entier(Request $request, string $nom, int $defaut, int $min, int $max): int
    {
        if (! $request->query->has($nom)) {
            return $defaut;
        }
        $valeur = (string) $request->query($nom);
        if (preg_match('/\A[0-9]{1,9}\z/', $valeur) !== 1 || (int) $valeur < $min || (int) $valeur > $max) {
            throw ErreurApi::parametre($nom, $nom === 'taille'
                ? 'La taille doit être comprise entre 1 et 50.'
                : 'Le lot doit être un entier à partir de 1.');
        }

        return (int) $valeur;
    }
}
