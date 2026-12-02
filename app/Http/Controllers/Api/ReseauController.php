<?php

namespace App\Http\Controllers\Api;

use App\Babel\ErreurApi;
use App\Babel\Erreurs;
use App\Babel\Validateur;
use App\Http\Controllers\Controller;
use App\Http\Lots;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\TexteBanni;
use App\Services\Decouverte;
use App\Services\Lecteur;
use App\Services\Recherches;
use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La porte réseau (/api/v1) : ce que les autres bibliothèques, la plateforme et le testeur
 * appellent chez nous. Ouverte en lecture, sans compte. Seule GET /textes-bannis exige le jeton réseau.
 * Le réseau ne transporte aucune écriture.
 */
class ReseauController extends Controller
{
    /** B6 : identité, avec l'empreinte de la clé (jamais la clé). */
    public function identite(Moteur $moteur): JsonResponse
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
        ]);
    }

    /** B1 : lire une page. Une adresse de livre est refusée (champ page). */
    public function page(string $adresse, Validateur $validateur, Lecteur $lecteur): JsonResponse
    {
        $resultat = $validateur->valider($adresse);
        if (! $resultat->valide) {
            return Erreurs::reponse($resultat->erreurs);
        }
        if (! $resultat->estUnePage()) {
            return $this->adresseDeLivre();
        }

        return response()->json([
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'adresse' => $adresse,
            'texte' => $lecteur->lire($resultat->adresse),
        ]);
    }

    /** B1 : jusqu'à 50 pages en un appel ; une adresse refusée n'empêche pas les autres. */
    public function lectures(Request $request, Validateur $validateur, Lecteur $lecteur): JsonResponse
    {
        $adresses = $request->input('adresses');
        if (! is_array($adresses) || ! array_is_list($adresses) || count($adresses) < 1 || count($adresses) > 50) {
            throw ErreurApi::parametre('adresses', 'Il faut une liste de 1 à 50 adresses.');
        }

        $elements = [];
        foreach ($adresses as $adresse) {
            $resultat = is_string($adresse) ? $validateur->valider($adresse) : null;
            if ($resultat === null || ! $resultat->valide) {
                $erreurs = $resultat?->erreurs ?? [Erreurs::une('ERR_INVALID_ADDRESS_SYNTAX', 'L\'adresse doit être une chaîne.', 'adresse')];
            } elseif (! $resultat->estUnePage()) {
                $erreurs = $this->adresseDeLivre()->getData(true)['erreurs'];
            } else {
                $elements[] = ['adresse' => $adresse, 'texte' => $lecteur->lire($resultat->adresse), 'erreurs' => null];

                continue;
            }
            $elements[] = ['adresse' => is_string($adresse) ? $adresse : '', 'texte' => null, 'erreurs' => $erreurs];
        }

        return response()->json(['bibliotheque' => Bibliotheque::locale()->identifiant, 'elements' => $elements]);
    }

    /** B2 : chercher un texte. Rien n'est enregistré. */
    public function recherches(Request $request, Recherches $recherches): JsonResponse
    {
        return response()->json($recherches->chercher($request->input('texte'), $request->input('mode')));
    }

    /** B3 : les collections publiques et non masquées, sans l'auteur. */
    public function collections(Request $request, Decouverte $decouverte): JsonResponse
    {
        return response()->json($decouverte->collectionsLocales($request));
    }

    /** B3 : une collection publique ; les pages marquées par un texte banni sont retirées. */
    public function collection(string $id, Decouverte $decouverte): JsonResponse
    {
        return response()->json($decouverte->collectionLocale($id));
    }

    /** B4 : pages populaires (total anonyme). */
    public function pagesPopulaires(Request $request, Decouverte $decouverte): JsonResponse
    {
        return response()->json(['elements' => $decouverte->populairesLocales(Lots::taille($request))]);
    }

    /** B5, A6 : nos textes bannis appliqués, réservés au réseau (jeton réseau). */
    public function textesBannis(Request $request): JsonResponse
    {
        $jeton = (string) config('bibliotheque.jeton_reseau');
        if ($jeton === '' || ! hash_equals($jeton, (string) $request->bearerToken())) {
            return Erreurs::reponse(
                [Erreurs::une('ERR_INVALID_NETWORK_TOKEN', 'Cette route est réservée aux bibliothèques du réseau.')],
                401,
                ['WWW-Authenticate' => 'Bearer'],
            );
        }

        $elements = TexteBanni::appliques()->where('origine_id', Bibliotheque::locale()->id)
            ->orderBy('decide_le')->get()
            ->map(fn (TexteBanni $t) => [
                'texte' => $t->texte,
                'empreinte' => $t->empreinte,
                'motif' => $t->motif,
                'banni_le' => ($t->decide_le ?? $t->cree_le)->toIso8601String(),
            ]);

        return response()->json(['elements' => $elements])->header('Cache-Control', 'no-store');
    }

    private function adresseDeLivre(): JsonResponse
    {
        $code = CodeErreur::AdresseMalEcrite;

        return Erreurs::reponse([Erreurs::une($code->value, $code->message('page'), 'page')], 422);
    }
}
