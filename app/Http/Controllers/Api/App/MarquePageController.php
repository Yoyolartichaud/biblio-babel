<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\ErreurApi;
use App\Babel\Validateur;
use App\Http\Controllers\Controller;
use App\Http\Lots;
use App\Http\Resources\MarquePageResource;
use App\Models\MarquePage;
use App\Services\Designation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Marque-pages (M2, M3, M13) : privés, une page d'ici ou d'ailleurs, une seule fois par membre. */
class MarquePageController extends Controller
{
    public function __construct(private readonly Designation $designation) {}

    /** Filtres : une bibliothèque, ou un livre (grâce à empreinte_livre, règle 3). */
    public function index(Request $request, Validateur $validateur): JsonResponse
    {
        $requete = $request->user()->marquePages()->with('adresse.bibliotheque')->orderByDesc('cree_le')->orderByDesc('id');

        if ($request->filled('bibliotheque')) {
            $b = $this->designation->bibliotheque($request->query('bibliotheque'));
            $requete->whereHas('adresse', fn ($q) => $q->where('bibliotheque_id', $b->id));
        }
        if ($request->filled('livre')) {
            $r = $validateur->valider((string) $request->query('livre'));
            if (! $r->valide || $r->niveau !== 'livre') {
                throw ErreurApi::parametre('livre', 'Le livre s\'écrit comme une adresse sans :<page>.');
            }
            $requete->whereHas('adresse', fn ($q) => $q->where('empreinte_livre', $r->adresse->empreinteLivre()));
        }

        return response()->json(Lots::reponse($request, $requete, fn ($m) => (new MarquePageResource($m))->resolve($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $titre = $this->titre($request, false);
        $adresse = $this->designation->enregistrer($request->input('adresse'), $request->input('bibliotheque'));

        if (MarquePage::where('utilisateur_id', $request->user()->id)->where('adresse_id', $adresse->id)->exists()) {
            throw ErreurApi::doublon('adresse', 'Cette page est déjà dans vos marque-pages.');
        }
        $mp = MarquePage::create(['utilisateur_id' => $request->user()->id, 'adresse_id' => $adresse->id, 'titre' => $titre]);

        return (new MarquePageResource($mp->fresh('adresse.bibliotheque')))->response()->setStatusCode(201);
    }

    /** Change le titre (null le retire). */
    public function update(Request $request, string $id): MarquePageResource
    {
        $mp = $this->trouver($request, $id);
        $mp->update(['titre' => $this->titre($request, true)]);

        return new MarquePageResource($mp);
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->trouver($request, $id)->delete();

        return response()->noContent();
    }

    /** La ressource d'un autre membre répond 404, pour ne rien laisser deviner. */
    private function trouver(Request $request, string $id): MarquePage
    {
        $mp = ctype_digit($id) ? MarquePage::with('adresse.bibliotheque')->find((int) $id) : null;

        return $this->autoriser($request->isMethod('DELETE') ? 'delete' : 'update', $mp);
    }

    private function titre(Request $request, bool $obligatoire): ?string
    {
        if ($obligatoire && ! $request->exists('titre')) {
            throw ErreurApi::parametre('titre', 'Le champ titre est obligatoire (null pour le retirer).');
        }
        $titre = $request->input('titre');
        if ($titre !== null && (! is_string($titre) || mb_strlen($titre) > 100)) {
            throw ErreurApi::parametre('titre', 'Le titre fait au plus 100 caractères.');
        }

        return $titre === '' ? null : $titre;
    }
}
