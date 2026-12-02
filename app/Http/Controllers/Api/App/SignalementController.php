<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Lots;
use App\Http\Requests\SignalerRequest;
use App\Http\Resources\SignalementResource;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** V17 : signaler un contenu publié, jamais une page. V18 : mes signalements. */
class SignalementController extends Controller
{
    public function store(SignalerRequest $request): JsonResponse
    {
        $type = $request->input('cible.type');
        $id = (string) $request->input('cible.id');

        // Seulement un contenu publié et visible de cette bibliothèque.
        $contenu = match ($type) {
            'annotation' => ctype_digit($id) ? Annotation::visibles()->find((int) $id) : null,
            'collection' => ctype_digit($id) ? Collection::visibles()->find((int) $id) : null,
            'lien_court' => LienCourt::where('slug', $id)->whereNull('masque_le')->first(),
        };
        if (! $contenu) {
            throw ErreurApi::introuvable('id');
        }

        $membre = $request->user();
        $colonne = $type.'_id';
        if ($membre && ($existant = Signalement::where('auteur_id', $membre->id)->where($colonne, $contenu->id)->first())) {
            return (new SignalementResource($existant->load('lienCourt')))->response()->setStatusCode(200);
        }

        $signalement = Signalement::create([
            $colonne => $contenu->id,
            'auteur_id' => $membre?->id,
            'motif' => $request->input('motif'),
        ]);

        return (new SignalementResource($signalement->fresh('lienCourt')))->response()->setStatusCode(201);
    }

    public function mes(Request $request): JsonResponse
    {
        $requete = Signalement::where('auteur_id', $request->user()->id)->with('lienCourt')->orderByDesc('cree_le')->orderByDesc('id');

        return response()->json(Lots::reponse($request, $requete, fn ($s) => (new SignalementResource($s))->resolve($request)));
    }
}
