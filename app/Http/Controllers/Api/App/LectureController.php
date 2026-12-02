<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\Tirage;
use App\Http\Controllers\Controller;
use App\Http\Resources\AnnotationResource;
use App\Models\AdresseEnregistree;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\Vote;
use App\Services\Designation;
use App\Services\Lecteur;
use App\Services\Populaires;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lecture (V1, V9, V14, V16, M7, M13). */
class LectureController extends Controller
{
    public function __construct(
        private readonly Designation $designation,
        private readonly Populaires $populaires,
    ) {}

    /** F7, V9 : un vrai tirage, uniforme sur toutes les pages. */
    public function hasard(Tirage $tirage): JsonResponse
    {
        return response()->json([
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'adresse' => $tirage->auHasard()->texte(),
        ]);
    }

    /**
     * V1 : la page et, en une réponse, ce que l'application web affiche autour.
     * Avec ?bibliotheque=…, la page est lue chez elle par notre serveur (V16, V15, M13).
     */
    public function page(Request $request, string $adresse, Lecteur $lecteur): JsonResponse
    {
        [$a, $b] = $this->designation->resoudre($adresse, $request->query('bibliotheque'));
        $texte = $lecteur->lire($a, $b); // contrôlée avant tout appel réseau ; 502/503 si le pair échoue

        $membre = $request->user();
        $enregistree = AdresseEnregistree::where('bibliotheque_id', $b->id)->where('empreinte', $a->empreinte())->first();

        $annotations = collect();
        if ($enregistree) {
            $annotations = Annotation::with(['utilisateur', 'adresse.bibliotheque'])
                ->where('adresse_id', $enregistree->id)
                ->where(function ($q) use ($membre, $enregistree) {
                    // Publiques non masquées (et page sans texte banni, règle 18), ou les miennes.
                    $q->where(fn ($p) => $p->where('est_publique', true)->whereNull('masque_le')
                        ->when($enregistree->texte_banni_id !== null, fn ($x) => $x->whereRaw('1 = 0')));
                    if ($membre) {
                        $q->orWhere('utilisateur_id', $membre->id);
                    }
                })
                ->orderByDesc('cree_le')->orderByDesc('id')->get();
        }
        $marquePage = $membre && $enregistree
            ? MarquePage::where('utilisateur_id', $membre->id)->where('adresse_id', $enregistree->id)->first()
            : null;

        return response()->json([
            'bibliotheque' => $b->identifiant,
            'adresse' => $adresse,
            'adresse_livre' => $a->livre()->texte(),
            'texte' => $texte,
            'score' => $this->populaires->score($enregistree?->id),
            'mon_vote' => $this->monVote($membre?->id, $enregistree?->id),
            'marque_page' => $marquePage ? ['id' => (string) $marquePage->id, 'titre' => $marquePage->titre] : null,
            'annotations' => AnnotationResource::collection($annotations)->resolve($request),
        ]);
    }

    /** M7 : +1 ou −1, un seul vote par membre et par page (règle 10). */
    public function voter(Request $request, string $adresse): JsonResponse
    {
        $enregistree = $this->designation->enregistrer($adresse, $request->query('bibliotheque'));
        $valeur = $request->validate(['valeur' => ['required', 'integer', 'in:1,-1']], [
            '*' => 'La valeur vaut 1 (pour) ou -1 (contre).',
        ])['valeur'];

        $cle = ['utilisateur_id' => $request->user()->id, 'adresse_id' => $enregistree->id];
        Vote::where($cle)->delete();
        Vote::create($cle + ['valeur' => (int) $valeur]);

        return $this->etatVote($request, $enregistree);
    }

    public function retirerVote(Request $request, string $adresse): JsonResponse
    {
        $enregistree = $this->designation->enregistrer($adresse, $request->query('bibliotheque'));
        Vote::where(['utilisateur_id' => $request->user()->id, 'adresse_id' => $enregistree->id])->delete();

        return $this->etatVote($request, $enregistree);
    }

    private function etatVote(Request $request, AdresseEnregistree $enregistree): JsonResponse
    {
        return response()->json([
            'bibliotheque' => $enregistree->bibliotheque->identifiant,
            'adresse' => $enregistree->texte(),
            'mon_vote' => $this->monVote($request->user()->id, $enregistree->id),
            'score' => $this->populaires->score($enregistree->id),
        ]);
    }

    private function monVote(?int $membreId, ?int $adresseId): ?int
    {
        if ($membreId === null || $adresseId === null) {
            return null;
        }
        $v = Vote::where('utilisateur_id', $membreId)->where('adresse_id', $adresseId)->value('valeur');

        return $v === null ? null : (int) $v;
    }
}
