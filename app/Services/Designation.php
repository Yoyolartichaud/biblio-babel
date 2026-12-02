<?php

namespace App\Services;

use App\Babel\Adresse;
use App\Babel\ErreurApi;
use App\Babel\Erreurs;
use App\Babel\Validateur;
use App\Models\AdresseEnregistree;
use App\Models\Bibliotheque;
use Babel\Moteur\Erreur\CodeErreur;

/**
 * « Une page d'ici ou d'ailleurs » : une adresse ne veut rien dire sans sa bibliothèque.
 * Valide l'adresse (F5) avant tout appel réseau, et résout la bibliothèque (absente = locale).
 */
class Designation
{
    public function __construct(private readonly Validateur $validateur) {}

    /**
     * @param  bool  $livreAccepte  seul un lien court peut viser un livre (règle 4)
     * @return array{0: Adresse, 1: Bibliotheque}
     */
    public function resoudre(mixed $adresse, mixed $bibliotheque, bool $livreAccepte = false, string $champ = 'bibliotheque'): array
    {
        $resultat = $this->validateur->valider(is_string($adresse) ? $adresse : '');
        if (! $resultat->valide) {
            throw new ErreurApi($resultat->erreurs, Erreurs::statut($resultat->erreurs));
        }
        if ($resultat->niveau === 'livre' && ! $livreAccepte) {
            $code = CodeErreur::AdresseMalEcrite;
            throw new ErreurApi([Erreurs::une($code->value, $code->message('page'), 'page')], 422);
        }

        return [$resultat->adresse, $this->bibliotheque($bibliotheque, $champ)];
    }

    /** Absente ou égale à notre identifiant : la locale. Inconnue : 404 ERR_UNKNOWN_LIBRARY. */
    public function bibliotheque(mixed $identifiant, string $champ = 'bibliotheque'): Bibliotheque
    {
        if ($identifiant === null || $identifiant === '') {
            return Bibliotheque::locale();
        }
        $b = is_string($identifiant) ? Bibliotheque::where('identifiant', $identifiant)->first() : null;
        if (! $b) {
            throw ErreurApi::bibliothequeInconnue($champ);
        }

        return $b;
    }

    /** Résout et enregistre (une adresse n'est enregistrée qu'une fois, règle 2). */
    public function enregistrer(mixed $adresse, mixed $bibliotheque, bool $livreAccepte = false): AdresseEnregistree
    {
        [$a, $b] = $this->resoudre($adresse, $bibliotheque, $livreAccepte);

        return AdresseEnregistree::pour($a, $b);
    }
}
