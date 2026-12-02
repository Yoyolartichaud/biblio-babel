<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Lots;
use App\Http\Requests\CreerAnnotationRequest;
use App\Http\Requests\ModifierAnnotationRequest;
use App\Http\Resources\AnnotationResource;
use App\Models\Annotation;
use App\Services\Designation;
use App\Services\Moderation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Annotations (M6) : 2 000 caractères au plus, publiques ou privées au choix de l'auteur. */
class AnnotationController extends Controller
{
    public function __construct(private readonly Moderation $moderation) {}

    public function index(Request $request): JsonResponse
    {
        $requete = $request->user()->annotations()->with(['utilisateur', 'adresse.bibliotheque'])
            ->orderByDesc('cree_le')->orderByDesc('id');

        return response()->json(Lots::reponse($request, $requete, fn ($a) => (new AnnotationResource($a))->resolve($request)));
    }

    public function store(CreerAnnotationRequest $request, Designation $designation): JsonResponse
    {
        $donnees = $request->validated();
        $adresse = $designation->enregistrer($request->input('adresse'), $request->input('bibliotheque'));

        $annotation = Annotation::create([
            'utilisateur_id' => $request->user()->id,
            'adresse_id' => $adresse->id,
            'contenu' => $donnees['contenu'],
            'est_publique' => (bool) $donnees['est_publique'],
        ]);
        if ($annotation->est_publique) {
            $this->moderation->verifier($adresse->load('bibliotheque')); // vérifiée comme tout ce qui est publié
        }

        return (new AnnotationResource($annotation->fresh(['utilisateur', 'adresse.bibliotheque'])))->response()->setStatusCode(201);
    }

    /** Celle d'un autre membre répond 404 avant toute validation (ModifierAnnotationRequest). */
    public function update(ModifierAnnotationRequest $request): AnnotationResource
    {
        $annotation = $request->ressource();
        $annotation->update($request->validated());
        if ($annotation->est_publique) {
            $this->moderation->verifier($annotation->adresse);
        }

        return new AnnotationResource($annotation->fresh(['utilisateur', 'adresse.bibliotheque']));
    }

    /** Ses signalements partent avec elle (règle 13). */
    public function destroy(Request $request, string $id): Response
    {
        $this->trouver($id)->delete();

        return response()->noContent();
    }

    private function trouver(string $id): Annotation
    {
        $a = ctype_digit($id) ? Annotation::with(['utilisateur', 'adresse.bibliotheque'])->find((int) $id) : null;

        return $this->autoriser('delete', $a);
    }
}
