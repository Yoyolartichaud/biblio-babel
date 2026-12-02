<?php

namespace App\Services;

use App\Babel\Adresse;
use App\Babel\ErreurApi;
use App\Babel\Normaliseur;
use App\Models\AdresseEnregistree;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Babel\Moteur\Moteur;

/**
 * Comment un texte banni masque ce qui est publié (livrable 3).
 * On ne masque jamais une page : on marque les adresses enregistrées dont la page contient
 * un texte banni appliqué ; ce qui est publié vers elles n'est plus montré au public.
 */
class Moderation
{
    public function __construct(
        private readonly Moteur $moteur,
        private readonly Normaliseur $normaliseur,
        private readonly Lecteur $lecteur,
    ) {}

    /** A5 : déclarer un texte banni ici. Il est appliqué tout de suite. */
    public function declarer(string $brut, ?string $motif): TexteBanni
    {
        $texte = $this->normaliseur->normaliser($brut);
        $this->moteur->chercher($texte, 'exact'); // lève ErreurMoteur si vide ou trop long

        $banni = TexteBanni::firstOrCreate(
            ['empreinte' => hash('sha256', $texte)],
            ['texte' => $texte, 'motif' => $motif, 'origine_id' => Bibliotheque::locale()->id, 'statut' => 'propose'],
        );
        $this->appliquer($banni);

        return $banni;
    }

    /** Étape 1 : chercher en modes exact et bruit ; étape 2 : revérifier ce qui est déjà publié. */
    public function appliquer(TexteBanni $banni): void
    {
        $banni->update(['statut' => 'applique', 'decide_le' => now()]);

        $locale = Bibliotheque::locale();
        foreach (['exact', 'bruit'] as $mode) {
            $adresse = Adresse::depuisTexte($this->moteur->chercher($banni->texte, $mode));
            AdresseEnregistree::where('bibliotheque_id', $locale->id)
                ->where('empreinte', $adresse->empreinte())
                ->whereNull('texte_banni_id')
                ->update(['texte_banni_id' => $banni->id]);
        }

        $this->revoirPublications([$banni]);
    }

    /** Étape 5 : lever un bannissement retire ses marques et revérifie contre les autres textes. */
    public function lever(TexteBanni $banni): void
    {
        $banni->update(['statut' => 'rejete', 'decide_le' => now()]);

        $ids = AdresseEnregistree::where('texte_banni_id', $banni->id)->pluck('id');
        AdresseEnregistree::whereIn('id', $ids)->update(['texte_banni_id' => null]);

        $autres = TexteBanni::appliques()->get()->all();
        AdresseEnregistree::whereIn('id', $ids)->with('bibliotheque')->each(fn ($a) => $this->verifier($a, $autres));
    }

    /**
     * Étape 2, en tâche de fond : relire les pages désignées par ce qui est publié et marquer celles
     * qui contiennent un texte appliqué. Une page d'ailleurs qui ne répond pas est revue au passage suivant.
     *
     * @param  list<TexteBanni>|null  $textes
     */
    public function revoirPublications(?array $textes = null): int
    {
        $textes ??= TexteBanni::appliques()->get()->all();
        $marquees = 0;
        AdresseEnregistree::whereNull('texte_banni_id')->with('bibliotheque')
            ->where(fn ($q) => $q
                ->whereIn('id', fn ($s) => $s->select('adresse_id')->from('annotations')->where('est_publique', true))
                ->orWhereIn('id', fn ($s) => $s->select('adresse_id')->from('collection_pages')
                    ->whereIn('collection_id', fn ($c) => $c->select('id')->from('collections')->where('est_publique', true)))
                ->orWhereIn('id', fn ($s) => $s->select('adresse_id')->from('liens_courts')->whereNotNull('adresse_id')))
            ->each(function (AdresseEnregistree $a) use ($textes, &$marquees) {
                $marquees += $this->verifier($a, $textes) ? 1 : 0;
            });

        return $marquees;
    }

    /**
     * Étapes 3 et 4 : à chaque publication, on lit la page visée et on y cherche les textes appliqués.
     * Pour un livre, ses 410 pages sont vérifiées (par paquets de 50 chez un pair) et c'est
     * l'adresse du livre qui est marquée.
     *
     * @param  list<TexteBanni>|null  $textes
     * @return bool vrai si l'adresse vient d'être marquée
     */
    public function verifier(AdresseEnregistree $enregistree, ?array $textes = null): bool
    {
        $textes ??= TexteBanni::appliques()->get()->all();
        if ($textes === []) {
            return false;
        }

        $adresse = $enregistree->versAdresse();
        $pages = $adresse->estLivre()
            ? array_map(fn (int $p) => new Adresse($adresse->hexagone, $adresse->mur, $adresse->etagere, $adresse->volume, $p), range(1, 410))
            : [$adresse];

        try {
            $contenus = $this->lecteur->lirePlusieurs($pages, $enregistree->bibliotheque);
        } catch (ErreurApi) {
            return false; // pair injoignable ou occupé : revu au passage suivant
        }

        foreach ($contenus as $contenu) {
            if ($contenu !== null && ($trouve = $this->premierTexteDans($contenu, $textes))) {
                $enregistree->update(['texte_banni_id' => $trouve->id]);

                return true;
            }
        }

        return false;
    }

    /** Étape 6 (V21) : une page d'ailleurs contient-elle un texte banni appliqué ici ? Rien n'est enregistré. */
    public function contientUnTexteBanni(string $contenu): bool
    {
        return $this->premierTexteDans($contenu, TexteBanni::appliques()->get()->all()) !== null;
    }

    /** @param list<TexteBanni> $textes */
    private function premierTexteDans(string $contenu, array $textes): ?TexteBanni
    {
        foreach ($textes as $t) {
            if (str_contains($contenu, $t->texte)) {
                return $t;
            }
        }

        return null;
    }
}
