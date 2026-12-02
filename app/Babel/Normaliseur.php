<?php

declare(strict_types=1);

namespace App\Babel;

/**
 * F3 : normaliser(texte). Règle commune à toutes les bibliothèques.
 *
 * 1. minuscules ; 2. accents et cédille retirés, lettres liées développées (œ → oe, æ → ae) ;
 * 3. tout caractère hors alphabet devient une espace ; 4. espaces consécutives réduites ;
 * 5. espaces du début et de la fin retirées.
 */
final class Normaliseur
{
    public function normaliser(string $texte): string
    {
        $texte = $this->etapesUnATrois($texte);
        $texte = preg_replace('/ {2,}/', ' ', $texte) ?? $texte;   // 4

        return trim($texte, ' ');                                    // 5
    }

    /**
     * Mode « page » : seulement les étapes 1 à 3, qui laissent une page intacte.
     */
    public function normaliserPage(string $texte): string
    {
        return $this->etapesUnATrois($texte);
    }

    private function etapesUnATrois(string $texte): string
    {
        if (! mb_check_encoding($texte, 'UTF-8')) {
            $texte = mb_convert_encoding($texte, 'UTF-8', 'UTF-8');
        }

        // 1. minuscules
        $texte = mb_strtolower($texte, 'UTF-8');

        // 2. lettres liées, puis accents : « é » se décompose en « e » + accent, on retire l'accent
        $texte = strtr($texte, ['œ' => 'oe', 'æ' => 'ae']);
        $texte = \Normalizer::normalize($texte, \Normalizer::FORM_D) ?: $texte;
        $texte = preg_replace('/\p{Mn}+/u', '', $texte) ?? $texte;

        // 3. tout ce qui n'est pas dans les 29 symboles devient une espace (sauts de ligne compris)
        return preg_replace('/[^a-z ,.]/u', ' ', $texte) ?? $texte;
    }
}
