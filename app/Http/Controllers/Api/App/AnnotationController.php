<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Lots;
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

    public function store(Request $request, Designation $designation): JsonResponse
    {
        $donnees = $request->validate($this->regles(true), $this->messages());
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

    public function update(Request $request, string $id): AnnotationResource
    {
        $annotation = $this->trouver($request, $id);
        $donnees = $request->validate($this->regles(false), $this->messages());
        if ($donnees === []) {
            throw ErreurApi::parametre('contenu', 'Envoyez au moins un champ à modifier.');
        }
        $annotation->update($donnees);
        if ($annotation->est_publique) {
            $this->moderation->verifier($annotation->adresse);
        }

        return new AnnotationResource($annotation->fresh(['utilisateur', 'adresse.bibliotheque']));
    }

    /** Ses signalements partent avec elle (règle 13). */
    public function destroy(Request $request, string $id): Response
    {
        $this->trouver($request, $id)->delete();

        return response()->noContent();
    }

    private function trouver(Request $request, string $id): Annotation
    {
        $a = ctype_digit($id) ? Annotation::with(['utilisateur', 'adresse.bibliotheque'])->find((int) $id) : null;

        return $this->autoriser($request->isMethod('GET') ? 'view' : ($request->isMethod('DELETE') ? 'delete' : 'update'), $a);
    }

    private function regles(bool $creation): array
    {
        $presence = $creation ? 'required' : 'sometimes';

        return [
            'contenu' => [$presence, 'string', 'min:1', 'max:'.Annotation::LONGUEUR_MAX],
            'est_publique' => [$presence, 'boolean'],
        ];
    }

    private function messages(): array
    {
        return [
            'required' => 'Ce champ est obligatoire.',
            'contenu.max' => 'Une annotation fait au plus 2 000 caractères.',
            'boolean' => 'Ce champ vaut true ou false.',
        ];
    }
}
