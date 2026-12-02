<?php

namespace App\Services;

use App\Babel\Validateur;
use App\Models\AdresseEnregistree;
use App\Models\Bibliotheque;
use App\Models\Utilisateur;
use App\Models\Vote;
use Illuminate\Support\Carbon;

/**
 * Le fichier d'export commun « babel-export/v1 » (schéma ExportCompte) :
 * produire (M11) et vérifier en entier avant d'importer (M12).
 */
class FichierExport
{
    public const FORMAT = 'babel-export/v1';

    private const RACINE = ['format', 'exporte_le', 'bibliotheque', 'profil', 'marque_pages', 'collections', 'annotations', 'votes', 'recherches', 'liens_courts'];

    /** @var list<array{code: string, champ: string, message: string}> */
    private array $erreurs = [];

    public function __construct(private readonly Validateur $validateur) {}

    // ---------------------------------------------------------------- M11 : produire

    public function exporter(Utilisateur $m): array
    {
        $m->load(['marquePages.adresse.bibliotheque', 'collections.pages.adresse.bibliotheque', 'annotations.adresse.bibliotheque',
            'recherches', 'liensCourts.adresse.bibliotheque']);
        $adr = fn (AdresseEnregistree $a) => ['bibliotheque' => $a->bibliotheque->identifiant, 'adresse' => $a->texte()];
        $indices = $m->collections->pluck('id')->flip(); // une collection se désigne par son indice dans le fichier

        return [
            'format' => self::FORMAT,
            'exporte_le' => now()->toIso8601String(),
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'profil' => ['pseudo' => $m->pseudo, 'email' => $m->email, 'cree_le' => $m->cree_le->toIso8601String()],
            'marque_pages' => $m->marquePages->map(fn ($x) => $adr($x->adresse) + ['titre' => $x->titre, 'cree_le' => $x->cree_le->toIso8601String()])->values(),
            'collections' => $m->collections->map(fn ($c) => [
                'nom' => $c->nom,
                'description' => (string) $c->description,
                'est_publique' => (bool) $c->est_publique,
                'pages' => $c->pages->map(fn ($p) => ['position' => $p->position] + $adr($p->adresse))->values(),
                'cree_le' => $c->cree_le->toIso8601String(),
            ])->values(),
            'annotations' => $m->annotations->map(fn ($a) => $adr($a->adresse) + [
                'contenu' => $a->contenu, 'est_publique' => (bool) $a->est_publique,
                'cree_le' => $a->cree_le->toIso8601String(), 'maj_le' => $a->maj_le->toIso8601String(),
            ])->values(),
            'votes' => Vote::with('adresse.bibliotheque')->where('utilisateur_id', $m->id)->get()
                ->map(fn ($v) => $adr($v->adresse) + ['valeur' => (int) $v->valeur, 'cree_le' => $v->cree_le->toIso8601String()])->values(),
            'recherches' => $m->recherches->map(fn ($r) => [
                'texte' => $r->texte, 'mode' => $r->mode, 'portee' => $r->portee, 'cree_le' => $r->cree_le->toIso8601String(),
            ])->values(),
            'liens_courts' => $m->liensCourts->map(fn ($l) => [
                'slug' => $l->slug,
                'cible' => $l->collection_id !== null
                    ? ['type' => 'collection', 'collection' => (int) ($indices[$l->collection_id] ?? 0)]
                    : ['type' => 'adresse'] + $adr($l->adresse),
                'passage' => $l->passage,
                'visites' => (int) $l->visites,
                'expire_le' => $l->expire_le?->toIso8601String(),
                'cree_le' => $l->cree_le->toIso8601String(),
            ])->values(),
        ];
    }

    // ---------------------------------------------------------------- M12 : vérifier

    /**
     * Vérifie tout le fichier contre le schéma ; renvoie toutes les erreurs (champ au format
     * « marque_pages[3].adresse »). Liste vide : le fichier est conforme.
     *
     * @return list<array{code: string, champ: string, message: string}>
     */
    public function verifier(mixed $f): array
    {
        $this->erreurs = [];
        if (! $this->objet($f, 'fichier', self::RACINE)) {
            return $this->erreurs;
        }
        if (($f['format'] ?? null) !== self::FORMAT) {
            $this->erreur('format', 'Le format doit être '.self::FORMAT.'.');
        }
        $this->date($f, 'exporte_le', 'exporte_le');
        $this->identifiant($f['bibliotheque'] ?? null, 'bibliotheque');
        if ($this->objet($f['profil'] ?? null, 'profil', ['pseudo', 'email', 'cree_le'])) {
            $this->chaine($f['profil'], 'pseudo', 'profil.pseudo', 1);
            if (! is_string($f['profil']['email'] ?? null) || ! filter_var($f['profil']['email'], FILTER_VALIDATE_EMAIL)) {
                $this->erreur('profil.email', 'L\'email n\'est pas valide.');
            }
            $this->date($f['profil'], 'cree_le', 'profil.cree_le');
        }

        foreach ($this->liste($f, 'marque_pages') as $i => $m) {
            $c = "marque_pages[$i]";
            if ($this->objet($m, $c, ['bibliotheque', 'adresse', 'titre', 'cree_le'])) {
                $this->page($m, $c);
                if ($m['titre'] !== null && ! is_string($m['titre'])) {
                    $this->erreur("$c.titre", 'Le titre est une chaîne ou null.');
                }
                $this->date($m, 'cree_le', "$c.cree_le");
            }
        }
        $collections = $this->liste($f, 'collections');
        foreach ($collections as $i => $col) {
            $c = "collections[$i]";
            if ($this->objet($col, $c, ['nom', 'description', 'est_publique', 'pages', 'cree_le'])) {
                $this->chaine($col, 'nom', "$c.nom", 1);
                $this->chaine($col, 'description', "$c.description", 0);
                $this->booleen($col, 'est_publique', "$c.est_publique");
                $this->date($col, 'cree_le', "$c.cree_le");
                foreach ($this->liste($col, 'pages', "$c.pages") as $j => $p) {
                    if ($this->objet($p, "$c.pages[$j]", ['position', 'bibliotheque', 'adresse'])) {
                        if (! is_int($p['position']) || $p['position'] < 1) {
                            $this->erreur("$c.pages[$j].position", 'La position est un entier à partir de 1.');
                        }
                        $this->page($p, "$c.pages[$j]");
                    }
                }
            }
        }
        foreach ($this->liste($f, 'annotations') as $i => $a) {
            $c = "annotations[$i]";
            if ($this->objet($a, $c, ['bibliotheque', 'adresse', 'contenu', 'est_publique', 'cree_le', 'maj_le'])) {
                $this->page($a, $c);
                $this->chaine($a, 'contenu', "$c.contenu", 1, 2000);
                $this->booleen($a, 'est_publique', "$c.est_publique");
                $this->date($a, 'cree_le', "$c.cree_le");
                $this->date($a, 'maj_le', "$c.maj_le");
            }
        }
        foreach ($this->liste($f, 'votes') as $i => $v) {
            $c = "votes[$i]";
            if ($this->objet($v, $c, ['bibliotheque', 'adresse', 'valeur', 'cree_le'])) {
                $this->page($v, $c);
                if (! in_array($v['valeur'], [1, -1], true)) {
                    $this->erreur("$c.valeur", 'La valeur vaut 1 ou -1.');
                }
                $this->date($v, 'cree_le', "$c.cree_le");
            }
        }
        foreach ($this->liste($f, 'recherches') as $i => $r) {
            $c = "recherches[$i]";
            if ($this->objet($r, $c, ['texte', 'mode', 'portee', 'cree_le'])) {
                $this->chaine($r, 'texte', "$c.texte", 0);
                if (! in_array($r['mode'], ['exact', 'bruit', 'page'], true)) {
                    $this->erreur("$c.mode", 'Le mode vaut exact, bruit ou page.');
                }
                if (! in_array($r['portee'], ['locale', 'reseau'], true)) {
                    $this->erreur("$c.portee", 'La portée vaut locale ou reseau.');
                }
                $this->date($r, 'cree_le', "$c.cree_le");
            }
        }
        foreach ($this->liste($f, 'liens_courts') as $i => $l) {
            $c = "liens_courts[$i]";
            if ($this->objet($l, $c, ['slug', 'cible', 'passage', 'visites', 'expire_le', 'cree_le'])) {
                $this->chaine($l, 'slug', "$c.slug", 0);
                $cible = $l['cible'];
                if (is_array($cible) && ($cible['type'] ?? null) === 'collection'
                    && $this->objet($cible, "$c.cible", ['type', 'collection'])) {
                    if (! is_int($cible['collection']) || $cible['collection'] < 0 || $cible['collection'] >= count($collections)) {
                        $this->erreur("$c.cible.collection", 'Indice de collection hors du fichier.');
                    }
                } elseif (is_array($cible) && ($cible['type'] ?? null) === 'adresse'
                    && $this->objet($cible, "$c.cible", ['type', 'bibliotheque', 'adresse'])) {
                    $this->identifiant($cible['bibliotheque'], "$c.cible.bibliotheque");
                    if (! is_string($cible['adresse']) || ! $this->validateur->valider($cible['adresse'])->valide) {
                        $this->erreur("$c.cible.adresse", 'Cette adresse est mal écrite.');
                    }
                } elseif (! is_array($cible) || ! in_array($cible['type'] ?? null, ['adresse', 'collection'], true)) {
                    $this->erreur("$c.cible", 'La cible est une adresse ou une collection.');
                }
                if ($l['passage'] !== null && ! is_string($l['passage'])) {
                    $this->erreur("$c.passage", 'Le passage est une chaîne ou null.');
                }
                if (! is_int($l['visites']) || $l['visites'] < 0) {
                    $this->erreur("$c.visites", 'Les visites sont un entier positif.');
                }
                if ($l['expire_le'] !== null) {
                    $this->date($l, 'expire_le', "$c.expire_le");
                }
                $this->date($l, 'cree_le', "$c.cree_le");
            }
        }

        return $this->erreurs;
    }

    // ---------------------------------------------------------------- briques

    /** Un objet avec exactement ces clés (additionalProperties: false, toutes requises). */
    private function objet(mixed $v, string $champ, array $cles): bool
    {
        if (! is_array($v) || ($v !== [] && array_is_list($v))) {
            $this->erreur($champ, 'Un objet est attendu.');

            return false;
        }
        $ok = true;
        foreach (array_diff($cles, array_keys($v)) as $manque) {
            $this->erreur($champ === 'fichier' ? $manque : "$champ.$manque", 'Ce champ est obligatoire.');
            $ok = false;
        }
        foreach (array_diff(array_keys($v), $cles) as $enTrop) {
            $this->erreur($champ === 'fichier' ? (string) $enTrop : "$champ.$enTrop", 'Ce champ n\'est pas prévu par le format.');
            $ok = false;
        }

        return $ok;
    }

    private function liste(array $parent, string $cle, ?string $champ = null): array
    {
        $v = $parent[$cle] ?? null;
        if (! is_array($v) || ! array_is_list($v)) {
            $this->erreur($champ ?? $cle, 'Une liste est attendue.');

            return [];
        }

        return $v;
    }

    private function page(array $v, string $champ): void
    {
        $this->identifiant($v['bibliotheque'], "$champ.bibliotheque");
        if (! is_string($v['adresse']) || ! $this->validateur->valider($v['adresse'])->estUnePage()) {
            $this->erreur("$champ.adresse", 'Cette adresse est mal écrite.');
        }
    }

    private function identifiant(mixed $v, string $champ): void
    {
        if (! is_string($v) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $v) !== 1) {
            $this->erreur($champ, 'Identifiant de bibliothèque invalide.');
        }
    }

    private function chaine(array $v, string $cle, string $champ, int $min, int $max = PHP_INT_MAX): void
    {
        $s = $v[$cle] ?? null;
        if (! is_string($s) || mb_strlen($s) < $min || mb_strlen($s) > $max) {
            $this->erreur($champ, 'Chaîne attendue'.($min > 0 ? ', non vide' : '').($max < PHP_INT_MAX ? ", $max caractères au plus" : '').'.');
        }
    }

    private function booleen(array $v, string $cle, string $champ): void
    {
        if (! is_bool($v[$cle] ?? null)) {
            $this->erreur($champ, 'true ou false attendu.');
        }
    }

    private function date(array $v, string $cle, string $champ): void
    {
        $d = $v[$cle] ?? null;
        $ok = is_string($d) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})\z/', $d) === 1;
        if ($ok) {
            try {
                Carbon::parse($d);
            } catch (\Throwable) {
                $ok = false;
            }
        }
        if (! $ok) {
            $this->erreur($champ, 'Date ISO 8601 avec fuseau attendue.');
        }
    }

    private function erreur(string $champ, string $message): void
    {
        $this->erreurs[] = ['code' => 'ERR_INVALID_IMPORT', 'champ' => $champ, 'message' => $message];
    }
}
