<?php

namespace App\Services;

use App\Babel\Normaliseur;
use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use App\Models\Recherche;
use App\Models\Utilisateur;
use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Erreur\Erreur;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;

/**
 * F2 + F3 : le serveur normalise toujours avant d'appeler le moteur, et renvoie le texte
 * normalisé avec l'adresse (V6). Contrôles dans l'ordre : mode, texte vide, longueur.
 */
class Recherches
{
    public function __construct(
        private readonly Moteur $moteur,
        private readonly Normaliseur $normaliseur,
    ) {}

    /**
     * @return array{bibliotheque: string, texte_normalise: string, mode: string, adresse: string}
     *
     * @throws ErreurMoteur une seule erreur, la première rencontrée
     */
    public function chercher(mixed $brut, mixed $mode): array
    {
        if (! is_string($mode) || ! in_array($mode, Moteur::MODES, true)) {
            throw new ErreurMoteur([new Erreur(CodeErreur::ModeInconnu, 'mode')]);
        }
        $brut = is_string($brut) ? $brut : '';

        // En mode page, on s'arrête à l'étape 3 : réduire les espaces ferait un autre texte.
        $texte = $mode === 'page' ? $this->normaliseur->normaliserPage($brut) : $this->normaliseur->normaliser($brut);
        if ($texte === '') {
            throw new ErreurMoteur([new Erreur(CodeErreur::RechercheVide, 'texte')]);
        }

        $adresse = $this->moteur->chercher($texte, $mode); // longueur contrôlée par le moteur
        ActiviteJour::compter('recherches');

        return [
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'texte_normalise' => $texte,
            'mode' => $mode,
            'adresse' => $adresse,
        ];
    }

    /** M8 : on ne garde que les recherches des membres (règle 12). */
    public function memoriser(?Utilisateur $membre, string $texte, string $mode, string $portee = 'locale'): void
    {
        if ($membre !== null) {
            Recherche::create(['utilisateur_id' => $membre->id, 'texte' => $texte, 'mode' => $mode, 'portee' => $portee]);
        }
    }
}
