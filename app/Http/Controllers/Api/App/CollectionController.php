<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Lots;
use App\Http\Resources\MaCollectionResource;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Services\Designation;
use App\Services\Moderation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Collections du membre (M4, M5) : ordonnées par position (1, 2, 3… sans trou),
 * une même page peut revenir plusieurs fois (règle 8).
 */
class CollectionController extends Controller
{
    public function __construct(
        private readonly Designation $designation,
        private readonly Moderation $moderation,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $requete = $request->user()->collections()->withCount('pages')->orderByDesc('maj_le')->orderByDesc('id');

        return response()->json(Lots::reponse($request, $requete, fn ($c) => MaCollectionResource::resume($c)->resolve($request)));
    }

    /** Une collection vide, privée par défaut (M5). */
    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate($this->regles(true), $this->messages());
        $collection = $request->user()->collections()->create([
            'nom' => $donnees['nom'],
            'description' => (string) ($donnees['description'] ?? ''),
            'est_publique' => (bool) ($donnees['est_publique'] ?? false),
        ]);

        return $this->reponse($collection, 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->reponse($this->trouver($request, $id));
    }

    /** Renommer, décrire, publier ou dépublier : seuls les champs envoyés changent. */
    public function update(Request $request, string $id): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        $donnees = $request->validate($this->regles(false), $this->messages());
        if ($donnees === []) {
            throw ErreurApi::parametre('nom', 'Envoyez au moins un champ à modifier.');
        }
        if (array_key_exists('description', $donnees)) {
            $donnees['description'] = (string) $donnees['description'];
        }
        $collection->update($donnees);
        $this->verifierSiPublique($collection);

        return $this->reponse($collection);
    }

    /** Les liens courts et les signalements qui la visent partent avec elle (cascades). */
    public function destroy(Request $request, string $id): Response
    {
        $this->trouver($request, $id)->delete();

        return response()->noContent();
    }

    /** Sans position, à la fin ; avec, insérée à cette position, les suivantes décalées. */
    public function ajouterPage(Request $request, string $id): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        $adresse = $this->designation->enregistrer($request->input('adresse'), $request->input('bibliotheque'));

        $pages = $this->pagesActuelles($collection);
        $position = $request->input('position');
        if ($position === null) {
            $position = count($pages) + 1;
        } elseif (! is_int($position) || $position < 1 || $position > count($pages) + 1) {
            throw ErreurApi::parametre('position', 'La position va de 1 à la dernière position + 1.');
        }
        array_splice($pages, $position - 1, 0, [['adresse_id' => $adresse->id, 'a_convertir' => false]]);
        $this->remplacer($collection, $pages);

        if ($collection->est_publique) {
            $this->moderation->verifier($adresse->load('bibliotheque'));
        }

        return $this->reponse($collection);
    }

    /** Remplace la liste par celle envoyée, dans cet ordre (glisser-déposer). */
    public function ordonner(Request $request, string $id): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        $liste = $request->input('pages');
        if (! is_array($liste) || ! array_is_list($liste)) {
            throw ErreurApi::parametre('pages', 'Il faut la liste de toutes les pages, dans le nouvel ordre.');
        }

        // Une adresse déjà dans la collection garde son état « à convertir ».
        $aConvertir = CollectionPage::where('collection_id', $collection->id)->pluck('a_convertir', 'adresse_id');
        $pages = [];
        foreach ($liste as $p) {
            $adresse = $this->designation->enregistrer(is_array($p) ? ($p['adresse'] ?? null) : null, is_array($p) ? ($p['bibliotheque'] ?? null) : null);
            $pages[] = ['adresse_id' => $adresse->id, 'a_convertir' => (bool) ($aConvertir[$adresse->id] ?? false)];
        }
        $this->remplacer($collection, $pages);
        $this->verifierSiPublique($collection);

        return $this->reponse($collection);
    }

    /** Les suivantes remontent d'un rang. */
    public function retirerPage(Request $request, string $id, string $position): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        $pages = $this->pagesActuelles($collection);
        if (! ctype_digit($position) || (int) $position < 1 || (int) $position > count($pages)) {
            throw ErreurApi::introuvable('position');
        }
        array_splice($pages, (int) $position - 1, 1);
        $this->remplacer($collection, $pages);

        return $this->reponse($collection);
    }

    /** @return list<array{adresse_id: int, a_convertir: bool}> */
    private function pagesActuelles(Collection $collection): array
    {
        return CollectionPage::where('collection_id', $collection->id)->orderBy('position')->get()
            ->map(fn ($p) => ['adresse_id' => $p->adresse_id, 'a_convertir' => (bool) $p->a_convertir])->all();
    }

    /** La clé (collection_id, position) interdit de décaler en place : on réécrit la liste. */
    private function remplacer(Collection $collection, array $pages): void
    {
        DB::transaction(function () use ($collection, $pages) {
            CollectionPage::where('collection_id', $collection->id)->delete();
            foreach (array_values($pages) as $i => $p) {
                CollectionPage::create(['collection_id' => $collection->id, 'position' => $i + 1] + $p);
            }
            $collection->touch();
        });
    }

    private function verifierSiPublique(Collection $collection): void
    {
        if (! $collection->est_publique) {
            return;
        }
        foreach ($collection->pages()->with('adresse.bibliotheque')->get() as $p) {
            if ($p->adresse->texte_banni_id === null) {
                $this->moderation->verifier($p->adresse);
            }
        }
    }

    private function trouver(Request $request, string $id): Collection
    {
        $c = ctype_digit($id) ? Collection::find((int) $id) : null;

        return $this->autoriser($request->isMethod('GET') ? 'view' : ($request->isMethod('DELETE') && ! $request->route('position') ? 'delete' : 'update'), $c);
    }

    private function reponse(Collection $collection, int $statut = 200): JsonResponse
    {
        $collection->refresh()->load('pages.adresse.bibliotheque');
        $collection->pages_count = null;

        return (new MaCollectionResource($collection))->response()->setStatusCode($statut);
    }

    private function regles(bool $creation): array
    {
        return [
            'nom' => [$creation ? 'required' : 'sometimes', 'string', 'min:1', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'est_publique' => ['sometimes', 'boolean'],
        ];
    }

    private function messages(): array
    {
        return [
            'required' => 'Ce champ est obligatoire.',
            'nom.max' => 'Le nom fait au plus 100 caractères.',
            'description.max' => 'La description fait au plus 1 000 caractères.',
            'boolean' => 'Ce champ vaut true ou false.',
        ];
    }
}
