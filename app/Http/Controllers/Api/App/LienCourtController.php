<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Lots;
use App\Http\Resources\LienCourtResource;
use App\Models\AdresseEnregistree;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Services\Decouverte;
use App\Services\Designation;
use App\Services\Lecteur;
use App\Services\Moderation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/** Liens courts (V11, V12) : tout le monde peut en créer, visiteurs compris. */
class LienCourtController extends Controller
{
    public function store(Request $request, Designation $designation, Lecteur $lecteur, Moderation $moderation): JsonResponse
    {
        $membre = $request->user();
        $cible = $request->input('cible');
        if (! is_array($cible) || ! in_array($cible['type'] ?? null, ['adresse', 'collection'], true)) {
            throw ErreurApi::parametre('cible', 'La cible est une adresse ou une collection.');
        }
        $lien = new LienCourt(['slug' => LienCourt::nouveauSlug(), 'utilisateur_id' => $membre?->id]);
        $passage = $request->input('passage');

        if ($cible['type'] === 'collection') {
            $collection = $this->collectionVisee($cible['id'] ?? null, $membre?->id);
            if ($passage !== null && $passage !== '') {
                throw ErreurApi::parametre('passage', 'Un passage ne va qu\'avec une page.');
            }
            $lien->collection_id = $collection->id;
        } else {
            [$adresse, $bibliotheque] = $designation->resoudre($cible['adresse'] ?? null, $cible['bibliotheque'] ?? null, livreAccepte: true);
            if ($passage !== null && $passage !== '') {
                if (! is_string($passage) || mb_strlen($passage) > 3200 || $adresse->estLivre()) {
                    throw ErreurApi::parametre('passage', 'Un passage ne va qu\'avec une page, 3 200 caractères au plus.');
                }
                // Le passage doit figurer dans la page (localiser, F4), repris tel quel.
                if (! str_contains($lecteur->lire($adresse, $bibliotheque, compter: false), $passage)) {
                    throw ErreurApi::parametre('passage', 'Ce passage ne figure pas dans la page.');
                }
                $lien->passage = $passage;
            }
            $enregistree = AdresseEnregistree::pour($adresse, $bibliotheque);
            $lien->adresse_id = $enregistree->id;
        }

        $lien->expire_le = $this->expiration($request, $membre !== null);
        $lien->save();

        // Comme tout ce qui est publié : si la page contient un texte banni, le lien ne s'ouvrira pas pour les autres.
        if ($lien->adresse_id) {
            $moderation->verifier($lien->adresse()->with('bibliotheque')->first());
        }

        return (new LienCourtResource($lien->load('adresse.bibliotheque')))->response()->setStatusCode(201);
    }

    /** V12 : résout le lien et compte une visite. */
    public function show(string $slug, Decouverte $decouverte): JsonResponse
    {
        $lien = LienCourt::where('slug', $slug)->with(['adresse.bibliotheque', 'collection'])->first();
        if (! $lien || $lien->masque_le !== null || $lien->adresse?->texte_banni_id !== null
            || ($lien->collection && ($lien->collection->masque_le !== null || ! $lien->collection->est_publique))) {
            throw ErreurApi::introuvable('slug');
        }
        if ($lien->estExpire()) {
            throw ErreurApi::une('ERR_SHORT_LINK_EXPIRED', 410, 'Ce lien a expiré.', 'slug');
        }
        $lien->increment('visites');

        if ($lien->collection_id) {
            $cible = ['type' => 'collection', 'collection' => $decouverte->collectionLocale((string) $lien->collection_id)];
        } else {
            $a = $lien->adresse->versAdresse();
            $cible = LienCourtResource::cible($lien) + ['adresse_a_ouvrir' => ($a->estLivre() ? $a->pageUne() : $a)->texte()];
        }

        return response()->json([
            'slug' => $lien->slug,
            'cible' => $cible,
            'passage' => $lien->passage,
            'expire_le' => $lien->expire_le?->toIso8601String(),
        ]);
    }

    public function mes(Request $request): JsonResponse
    {
        $requete = $request->user()->liensCourts()->with('adresse.bibliotheque')->orderByDesc('cree_le')->orderByDesc('id');

        return response()->json(Lots::reponse($request, $requete, fn ($l) => (new LienCourtResource($l))->resolve($request)));
    }

    /** Ses signalements partent avec lui (règle 13, clé étrangère en cascade). */
    public function destroy(Request $request, string $slug): Response
    {
        $lien = $this->autoriser('delete', LienCourt::where('slug', $slug)->first(), 'slug');
        $lien->delete();

        return response()->noContent();
    }

    /** Une collection publique de cette bibliothèque, ou une collection du membre. */
    private function collectionVisee(mixed $id, ?int $membreId): Collection
    {
        $collection = is_string($id) && ctype_digit($id) ? Collection::find((int) $id) : null;
        $visible = $collection && (($collection->est_publique && $collection->masque_le === null) || $collection->utilisateur_id === $membreId);

        return $visible ? $collection : throw ErreurApi::introuvable('id');
    }

    /** Sans compte, le lien expire obligatoirement (absent = durée maximale). */
    private function expiration(Request $request, bool $estMembre): ?Carbon
    {
        $max = now()->addDays((int) config('bibliotheque.duree_lien_visiteur_jours'));
        $valeur = $request->input('expire_le');

        if ($valeur === null) {
            return $estMembre ? null : $max;
        }
        try {
            $date = is_string($valeur) ? Carbon::parse($valeur) : null;
        } catch (\Throwable) {
            $date = null;
        }
        if (! $date || $date->isPast()) {
            throw ErreurApi::parametre('expire_le', 'La date d\'expiration doit être une date future (ISO 8601).');
        }
        if (! $estMembre && $date->greaterThan($max)) {
            throw ErreurApi::parametre('expire_le', 'Sans compte, un lien expire dans '.config('bibliotheque.duree_lien_visiteur_jours').' jours au plus.');
        }

        return $date;
    }
}
