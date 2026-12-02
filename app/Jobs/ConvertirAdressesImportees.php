<?php

namespace App\Jobs;

use App\Babel\Adresse;
use App\Babel\ErreurApi;
use App\Models\AdresseEnregistree;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Models\Utilisateur;
use App\Services\Lecteur;
use Babel\Moteur\Moteur;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Migration d'un compte, étape 4 : chaque adresse importée (a_convertir) est lue dans sa
 * bibliothèque d'origine (POST /lectures, par paquets), puis retrouvée ici avec chercher
 * en mode « page ». Tant que l'origine ne répond pas, l'adresse désigne encore l'origine (M13) ;
 * la tâche planifiée « babel:convertir-imports » retente plus tard.
 */
class ConvertirAdressesImportees implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $utilisateurId) {}

    public function handle(Moteur $moteur, Lecteur $lecteur): void
    {
        $membre = Utilisateur::find($this->utilisateurId);
        if (! $membre) {
            return;
        }
        $membre->forceFill(['import_tente_le' => now()])->save();
        $locale = Bibliotheque::locale();

        $marquePages = MarquePage::with('adresse.bibliotheque')->where('utilisateur_id', $membre->id)->where('a_convertir', true)->get();
        $annotations = Annotation::with('adresse.bibliotheque')->where('utilisateur_id', $membre->id)->where('a_convertir', true)->get();
        $pages = CollectionPage::with('adresse.bibliotheque')->where('a_convertir', true)
            ->whereIn('collection_id', Collection::where('utilisateur_id', $membre->id)->select('id'))->get();

        // Toutes les adresses à lire, regroupées par bibliothèque d'origine.
        $aLire = $marquePages->pluck('adresse')->merge($annotations->pluck('adresse'))->merge($pages->pluck('adresse'))
            ->unique('id')->groupBy('bibliotheque_id');

        $converties = []; // id de l'adresse d'origine => adresse locale
        foreach ($aLire as $groupe) {
            $origine = $groupe->first()->bibliotheque;
            try {
                $textes = $lecteur->lirePlusieurs($groupe->map(fn ($a) => $a->versAdresse())->values()->all(), $origine);
            } catch (ErreurApi) {
                continue; // l'origine ne répond pas : on retentera
            }
            foreach ($groupe as $a) {
                $texte = $textes[$a->texte()] ?? null;
                if ($texte !== null) {
                    $converties[$a->id] = AdresseEnregistree::pour(Adresse::depuisTexte($moteur->chercher($texte, 'page')), $locale);
                }
            }
        }

        foreach ($marquePages as $mp) {
            if (! isset($converties[$mp->adresse_id])) {
                continue;
            }
            $ici = $converties[$mp->adresse_id];
            $doublon = MarquePage::where('utilisateur_id', $mp->utilisateur_id)->where('adresse_id', $ici->id)->first();
            if ($doublon) {
                // Deux marque-pages sur la même page après conversion : fusionnés (règle 20).
                $doublon->titre ??= $mp->titre;
                $doublon->save();
                $mp->delete();
            } else {
                $mp->update(['adresse_id' => $ici->id, 'a_convertir' => false]);
            }
        }
        foreach ($annotations as $a) {
            if (isset($converties[$a->adresse_id])) {
                $a->update(['adresse_id' => $converties[$a->adresse_id]->id, 'a_convertir' => false]);
            }
        }
        foreach ($pages as $p) {
            if (isset($converties[$p->adresse_id])) {
                CollectionPage::where('collection_id', $p->collection_id)->where('position', $p->position)
                    ->update(['adresse_id' => $converties[$p->adresse_id]->id, 'a_convertir' => false]);
            }
        }
    }
}
