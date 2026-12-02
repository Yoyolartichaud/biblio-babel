<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\Adresse;
use App\Babel\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Lots;
use App\Jobs\ConvertirAdressesImportees;
use App\Models\AdresseEnregistree;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\Vote;
use App\Services\FichierExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Historique et données (M7, M8, M11, M12). */
class HistoriqueController extends Controller
{
    /** M8 : l'adresse n'est pas gardée (règle 12), la même recherche la redonne. */
    public function recherches(Request $request): JsonResponse
    {
        $requete = $request->user()->recherches()->orderByDesc('cree_le')->orderByDesc('id');

        return response()->json(Lots::reponse($request, $requete, fn ($r) => [
            'id' => (string) $r->id,
            'texte' => $r->texte,
            'mode' => $r->mode,
            'portee' => $r->portee,
            'cree_le' => $r->cree_le->toIso8601String(),
        ]));
    }

    public function viderRecherches(Request $request): Response
    {
        $request->user()->recherches()->delete();

        return response()->noContent();
    }

    public function supprimerRecherche(Request $request, string $id): Response
    {
        $r = ctype_digit($id) ? Recherche::find((int) $id) : null;
        $this->autoriser('delete', $r)->delete();

        return response()->noContent();
    }

    /** M7 : mes votes, du plus récent au plus ancien. */
    public function votes(Request $request): JsonResponse
    {
        $requete = Vote::with('adresse.bibliotheque')->where('utilisateur_id', $request->user()->id)
            ->orderByDesc('cree_le')->orderByDesc('adresse_id');

        return response()->json(Lots::reponse($request, $requete, fn (Vote $v) => [
            'bibliotheque' => $v->adresse->bibliotheque->identifiant,
            'adresse' => $v->adresse->texte(),
            'valeur' => (int) $v->valeur,
            'cree_le' => $v->cree_le->toIso8601String(),
        ]));
    }

    /** M11 : le fichier commun, téléchargé par le navigateur. */
    public function export(Request $request, FichierExport $fichier): JsonResponse
    {
        $nom = sprintf('babel-export-%s-%s.json', Bibliotheque::locale()->identifiant, now()->format('Y-m-d'));

        return response()->json($fichier->exporter($request->user()), 200, [
            'Content-Disposition' => 'attachment; filename="'.$nom.'"',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * M12 : le fichier est vérifié en entier avant tout ; hors contrat, rien n'est importé.
     * Marque-pages, collections et annotations sont recréés (collections et annotations privées).
     * Les adresses d'une autre bibliothèque sont converties ensuite, en tâche de fond.
     */
    public function import(Request $request, FichierExport $fichier): JsonResponse
    {
        if (strlen($request->getContent()) > 10485760) {
            throw ErreurApi::une('ERR_INVALID_IMPORT', 422, 'Le fichier dépasse 10 Mo.', 'fichier');
        }
        $donnees = json_decode($request->getContent(), true);
        if ($erreurs = $fichier->verifier($donnees)) {
            throw new ErreurApi($erreurs, 422);
        }

        $membre = $request->user();
        $locale = Bibliotheque::locale();
        $bilan = ['marque_pages' => 0, 'collections' => 0, 'annotations' => 0, 'fusionnes' => 0, 'a_convertir' => 0];

        DB::transaction(function () use ($donnees, $membre, $locale, &$bilan) {
            $enregistrer = function (array $e) use ($locale): AdresseEnregistree {
                $b = $e['bibliotheque'] === $locale->identifiant
                    ? $locale
                    : Bibliotheque::firstOrCreate(['identifiant' => $e['bibliotheque']], ['nom' => $e['bibliotheque'], 'est_locale' => false]);

                return AdresseEnregistree::pour(Adresse::depuisTexte($e['adresse']), $b);
            };

            foreach ($donnees['marque_pages'] as $m) {
                $a = $enregistrer($m);
                if (MarquePage::where('utilisateur_id', $membre->id)->where('adresse_id', $a->id)->exists()) {
                    $bilan['fusionnes']++; // déjà gardée : fusion (règle 20)

                    continue;
                }
                MarquePage::create(['utilisateur_id' => $membre->id, 'adresse_id' => $a->id,
                    'titre' => $m['titre'] === null ? null : mb_substr($m['titre'], 0, 100), 'a_convertir' => ! $a->estLocale()]);
                $bilan['marque_pages']++;
                $bilan['a_convertir'] += $a->estLocale() ? 0 : 1;
            }

            foreach ($donnees['collections'] as $c) {
                $collection = Collection::create(['utilisateur_id' => $membre->id, 'nom' => mb_substr($c['nom'], 0, 100),
                    'description' => mb_substr($c['description'], 0, 1000), 'est_publique' => false]);
                $pages = collect($c['pages'])->sortBy('position')->values();
                foreach ($pages as $i => $p) {
                    $a = $enregistrer($p);
                    CollectionPage::create(['collection_id' => $collection->id, 'position' => $i + 1,
                        'adresse_id' => $a->id, 'a_convertir' => ! $a->estLocale()]);
                    $bilan['a_convertir'] += $a->estLocale() ? 0 : 1;
                }
                $bilan['collections']++;
            }

            foreach ($donnees['annotations'] as $an) {
                $a = $enregistrer($an);
                Annotation::create(['utilisateur_id' => $membre->id, 'adresse_id' => $a->id, 'contenu' => $an['contenu'],
                    'est_publique' => false, 'a_convertir' => ! $a->estLocale()]);
                $bilan['annotations']++;
                $bilan['a_convertir'] += $a->estLocale() ? 0 : 1;
            }
        });

        if ($bilan['a_convertir'] > 0) {
            ConvertirAdressesImportees::dispatch($membre->id);
        }

        return response()->json([
            'importes' => ['marque_pages' => $bilan['marque_pages'], 'collections' => $bilan['collections'], 'annotations' => $bilan['annotations']],
            'fusionnes' => $bilan['fusionnes'],
            'a_convertir' => $bilan['a_convertir'],
        ], 202);
    }

    /** Combien d'adresses importées restent à convertir. */
    public function etatImport(Request $request): JsonResponse
    {
        $id = $request->user()->id;

        return response()->json([
            'a_convertir' => MarquePage::where('utilisateur_id', $id)->where('a_convertir', true)->count()
                + Annotation::where('utilisateur_id', $id)->where('a_convertir', true)->count()
                + CollectionPage::where('a_convertir', true)
                    ->whereIn('collection_id', Collection::where('utilisateur_id', $id)->select('id'))->count(),
            'derniere_tentative_le' => $request->user()->import_tente_le?->toIso8601String(),
        ]);
    }
}
