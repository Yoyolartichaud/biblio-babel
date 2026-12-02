<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\Bibliotheque as Constantes;
use App\Http\Controllers\Controller;
use App\Http\Lots;
use App\Models\Bibliotheque;
use App\Models\Reglage;
use App\Services\Decouverte;
use App\Services\Designation;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Bibliothèque et réseau (V13, V20, V21, A8, A9). */
class BibliothequeController extends Controller
{
    /** Tout ce dont l'application web a besoin au démarrage. */
    public function infos(Moteur $moteur): JsonResponse
    {
        $ici = Bibliotheque::locale();

        return response()->json([
            'identifiant' => $ici->identifiant,
            'nom' => $ici->nom,
            'description' => (string) $ici->description,
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => config('bibliotheque.contrat'),
            'application_web' => config('bibliotheque.application_web'),
            'inscriptions_ouvertes' => Reglage::inscriptionsOuvertes(),
            'constantes' => [
                'alphabet' => Moteur::ALPHABET,
                'longueur_page' => Moteur::LONGUEUR_PAGE,
                'murs' => Moteur::MURS,
                'etageres' => Moteur::ETAGERES,
                'volumes' => Moteur::VOLUMES,
                'pages' => Moteur::PAGES,
                'longueur_max_hexagone' => Moteur::LONGUEUR_MAX_HEXAGONE,
                'dernier_hexagone' => gmp_strval(Constantes::hexagoneMax(), 36),
            ],
            'limites' => [
                'taille_lot_max' => 50,
                'annotation_max' => 2000,
                'motif_signalement_max' => 500,
                'nom_collection_max' => 100,
                'description_collection_max' => 1000,
                'pseudo_max' => 30,
                'mot_de_passe_min' => 8,
                'duree_lien_visiteur_jours' => (int) config('bibliotheque.duree_lien_visiteur_jours'),
                'import_max_octets' => 10485760,
            ],
            'reseau' => ['delai_pair_ms' => (int) config('bibliotheque.delai_pair_ms')],
            'temps_reel' => $this->tempsReel(),
        ]);
    }

    /** Les bibliothèques connues, la locale en premier (A9, vue publique). Aucun appel réseau. */
    public function index(): JsonResponse
    {
        $elements = Bibliotheque::orderByDesc('est_locale')->orderBy('nom')->get()->map(fn (Bibliotheque $b) => [
            'identifiant' => $b->identifiant,
            'nom' => $b->nom,
            'description' => (string) $b->description,
            'est_locale' => (bool) $b->est_locale,
            'etat' => $b->est_locale ? 'en_ligne' : $b->etat,
            'dernier_contact_le' => $b->est_locale ? null : $b->dernier_contact_le?->toIso8601String(),
            'cle_changee_le' => $b->cle_changee_le?->toIso8601String(),
            'application_web' => $b->est_locale ? config('bibliotheque.application_web') : $b->application_web,
        ]);

        return response()->json(['elements' => $elements]);
    }

    /** V13 (ici) ou V21 (chez un pair, réponse vérifiée contre le contrat). */
    public function collections(Request $request, string $identifiant, Designation $designation, Decouverte $decouverte): JsonResponse
    {
        $b = $designation->bibliotheque($identifiant, 'identifiant');

        return response()->json($b->est_locale
            ? $decouverte->collectionsLocales($request)
            : $decouverte->collectionsDistantes($b, $request));
    }

    public function collection(string $identifiant, string $id, Designation $designation, Decouverte $decouverte): JsonResponse
    {
        $b = $designation->bibliotheque($identifiant, 'identifiant');

        return response()->json($b->est_locale ? $decouverte->collectionLocale($id) : $decouverte->collectionDistante($b, $id));
    }

    public function pagesPopulaires(Request $request, string $identifiant, Designation $designation, Decouverte $decouverte): JsonResponse
    {
        $b = $designation->bibliotheque($identifiant, 'identifiant');
        $taille = Lots::taille($request);

        return response()->json(['elements' => $b->est_locale
            ? $decouverte->populairesLocales($taille)
            : $decouverte->populairesDistantes($b, $taille)]);
    }

    /** Paramètres Reverb vus depuis le navigateur ; null sans temps réel. */
    private function tempsReel(): ?array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return null;
        }
        $options = config('broadcasting.connections.reverb.options', []);

        return [
            'protocole' => 'pusher',
            'cle' => (string) config('broadcasting.connections.reverb.key'),
            'hote' => (string) ($options['host'] ?? 'localhost'),
            'port' => (int) ($options['port'] ?? 8080),
            'tls' => ($options['scheme'] ?? 'http') === 'https',
        ];
    }
}
