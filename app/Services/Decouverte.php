<?php

namespace App\Services;

use App\Babel\Adresse;
use App\Babel\ErreurApi;
use App\Http\Lots;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\TexteBanni;
use Illuminate\Http\Request;

/**
 * B3, B4 (porte réseau) et V13, V21 (porte application) : ce que les membres ont publié,
 * ici ou chez un pair. Les pages marquées par un texte banni appliqué ici ne sont pas montrées.
 */
class Decouverte
{
    public function __construct(
        private readonly Pairs $pairs,
        private readonly Lecteur $lecteur,
        private readonly Moderation $moderation,
        private readonly Populaires $populaires,
    ) {}

    // ---------------------------------------------------------------- ici

    public function collectionsLocales(Request $request): array
    {
        $requete = Collection::visibles()
            ->withCount(['pages as pages_montrees' => fn ($q) => $q->whereHas('adresse', fn ($a) => $a->whereNull('texte_banni_id'))])
            ->orderByDesc('maj_le')->orderByDesc('id');

        return Lots::reponse($request, $requete, fn (Collection $c) => self::resume($c, (int) $c->pages_montrees));
    }

    /** Privée, masquée ou inexistante : la même réponse 404. */
    public function collectionLocale(string $id): array
    {
        $collection = ctype_digit($id) ? Collection::visibles()->with('pages.adresse.bibliotheque')->find((int) $id) : null;
        if (! $collection) {
            throw ErreurApi::introuvable();
        }
        $pages = $collection->pages
            ->filter(fn (CollectionPage $p) => $p->adresse->texte_banni_id === null)
            ->map(fn (CollectionPage $p) => [
                'position' => $p->position,
                'bibliotheque' => $p->adresse->bibliotheque->identifiant,
                'adresse' => $p->adresse->texte(),
            ])->values()->all();

        return self::resume($collection, count($pages)) + ['pages' => $pages];
    }

    public function populairesLocales(int $taille): array
    {
        return $this->populaires->liste($taille)->map(fn ($p) => [
            'bibliotheque' => $p['adresse']->bibliotheque->identifiant,
            'adresse' => $p['adresse']->texte(),
            'score' => $p['score'],
        ])->values()->all();
    }

    // ---------------------------------------------------------------- chez un pair (V21)

    public function collectionsDistantes(Bibliotheque $pair, Request $request): array
    {
        [$lot, $taille] = Lots::lire($request);

        return $this->pairs->collections($pair, $lot, $taille);
    }

    public function collectionDistante(Bibliotheque $pair, string $id): array
    {
        $collection = $this->pairs->collection($pair, $id);
        $collection['pages'] = $this->filtrer($collection['pages']);
        $collection['nombre_pages'] = count($collection['pages']);

        return $collection;
    }

    public function populairesDistantes(Bibliotheque $pair, int $taille): array
    {
        return $this->filtrer($this->pairs->populaires($pair, $taille));
    }

    /**
     * Retire les pages qui contiennent un de nos textes bannis appliqués (livrable 3, étape 6),
     * en lisant chaque page chez la bibliothèque indiquée (POST /lectures). Rien n'est enregistré.
     * Une page qu'on ne peut pas lire (bibliothèque inconnue ou muette) n'est pas montrée.
     *
     * @param  list<array{bibliotheque: string, adresse: string}>  $pages
     */
    private function filtrer(array $pages): array
    {
        if (! TexteBanni::appliques()->exists()) {
            $connues = Bibliotheque::pluck('identifiant')->all();

            return array_values(array_filter($pages, fn ($p) => in_array($p['bibliotheque'], $connues, true)));
        }

        $textes = [];
        foreach (collect($pages)->groupBy('bibliotheque') as $identifiant => $groupe) {
            $bibliotheque = Bibliotheque::where('identifiant', $identifiant)->first();
            if (! $bibliotheque) {
                continue;
            }
            try {
                $lus = $this->lecteur->lirePlusieurs(
                    $groupe->map(fn ($p) => Adresse::depuisTexte($p['adresse']))->all(), $bibliotheque,
                );
            } catch (ErreurApi) {
                continue;
            }
            foreach ($lus as $adresse => $texte) {
                $textes[$identifiant.'|'.$adresse] = $texte;
            }
        }

        return array_values(array_filter($pages, function ($p) use ($textes) {
            $texte = $textes[$p['bibliotheque'].'|'.$p['adresse']] ?? null;

            return $texte !== null && ! $this->moderation->contientUnTexteBanni($texte);
        }));
    }

    private static function resume(Collection $c, int $nombrePages): array
    {
        return [
            'id' => (string) $c->id,
            'nom' => $c->nom,
            'description' => (string) $c->description,
            'nombre_pages' => $nombrePages,
            'maj_le' => $c->maj_le->toIso8601String(),
        ];
    }
}
