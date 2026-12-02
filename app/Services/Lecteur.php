<?php

namespace App\Services;

use App\Babel\Adresse;
use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;

/**
 * Lit une page : ici avec le moteur, ailleurs par la porte réseau du pair (M13, V16).
 * L'application web ne contacte jamais un pair directement (livrable 4, choix 3).
 */
class Lecteur
{
    public function __construct(
        private readonly Moteur $moteur,
        private readonly Pairs $pairs,
    ) {}

    /** Lève ErreurApi 502/503 si le pair ne répond pas ou est occupé. */
    public function lire(Adresse $adresse, ?Bibliotheque $bibliotheque = null, bool $compter = true): string
    {
        $page = $adresse->estLivre() ? $adresse->pageUne() : $adresse;

        if ($bibliotheque === null || $bibliotheque->est_locale) {
            if ($compter) {
                ActiviteJour::compter('pages_lues'); // A11 : les vérifications internes ne comptent pas
            }

            return $this->moteur->lire($page->texte());
        }

        return $this->pairs->lirePage($bibliotheque, $page->texte());
    }

    /**
     * Plusieurs pages d'une même bibliothèque, en un minimum d'appels (POST /lectures chez un pair).
     *
     * @param  list<Adresse>  $adresses
     * @return array<string, string|null> adresse => texte
     */
    public function lirePlusieurs(array $adresses, Bibliotheque $bibliotheque): array
    {
        $textes = array_map(fn (Adresse $a) => $a->texte(), $adresses);
        if ($bibliotheque->est_locale) {
            return array_combine($textes, array_map(fn ($t) => $this->moteur->lire($t), $textes));
        }

        return $this->pairs->lirePages($bibliotheque, $textes);
    }
}
