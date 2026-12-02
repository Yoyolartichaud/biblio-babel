<?php

namespace App\Services;

use App\Babel\ErreurApi;
use App\Babel\Normaliseur;
use App\Babel\Validateur;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;
use Illuminate\Support\Facades\Http;

/**
 * Appels vers les autres bibliothèques, par leur porte réseau (même contrat partout).
 *
 * - 2 secondes au plus par appel (règle commune 5).
 * - Chaque réponse est vérifiée contre le contrat : hors contrat = échec (502).
 * - Un 429 n'est pas un échec : le pair est occupé (503), son compteur ne bouge pas.
 * - Au 3e échec de suite, le pair passe hors ligne (livrable 4, choix 8).
 */
class Pairs
{
    public function __construct(
        private readonly Validateur $validateur,
        private readonly Normaliseur $normaliseur,
    ) {}

    /** B1 chez le pair : le texte d'une page. Lève 502 ou 503. */
    public function lirePage(Bibliotheque $pair, string $adresse): string
    {
        $r = $this->appeler($pair, 'get', '/api/v1/pages/'.$adresse);
        $texte = $r->json['texte'] ?? null;

        return $this->exiger($pair, $r, is_string($texte) && self::estUnePage($texte)) ? $texte : '';
    }

    /**
     * POST /lectures chez le pair, par paquets de 50. Lève 502 ou 503.
     *
     * @param  list<string>  $adresses
     * @return array<string, string|null> adresse => texte (null si le pair l'a refusée)
     */
    public function lirePages(Bibliotheque $pair, array $adresses): array
    {
        $textes = [];
        foreach (array_chunk(array_values(array_unique($adresses)), 50) as $paquet) {
            $r = $this->appeler($pair, 'post', '/api/v1/lectures', ['adresses' => $paquet]);
            $elements = $r->json['elements'] ?? null;
            $conforme = is_array($elements) && count($elements) === count($paquet);
            $this->exiger($pair, $r, $conforme);
            foreach ($elements as $i => $e) {
                $t = is_array($e) ? ($e['texte'] ?? null) : null;
                $textes[$paquet[$i]] = is_string($t) && self::estUnePage($t) ? $t : null;
            }
        }

        return $textes;
    }

    /**
     * B2 chez le pair, pendant une recherche réseau.
     *
     * @return array{statut: string, adresse: ?string, texte_normalise: ?string}
     */
    public function chercher(Bibliotheque $pair, string $texte, string $mode): array
    {
        $r = $this->appeler($pair, 'post', '/api/v1/recherches', ['texte' => $texte, 'mode' => $mode]);
        if ($r->statut === 429) {
            return ['statut' => 'occupe', 'adresse' => null, 'texte_normalise' => null];
        }
        $adresse = $r->json['adresse'] ?? null;
        $normalise = $r->json['texte_normalise'] ?? null;
        $conforme = is_string($adresse) && $this->validateur->valider($adresse)->estUnePage()
            && is_string($normalise) && preg_match('/\A[a-z ,.]{1,3200}\z/', $normalise) === 1;

        return $this->noter($pair, $r, $conforme)
            ? ['statut' => 'trouve', 'adresse' => $adresse, 'texte_normalise' => $normalise]
            : ['statut' => 'sans_reponse', 'adresse' => null, 'texte_normalise' => null];
    }

    /** B6 chez une URL (contrôle des pairs). */
    public function identite(string $url): ReponsePair
    {
        return $this->appelerUrl('get', rtrim($url, '/').'/api/v1/identite');
    }

    /**
     * B5 chez le pair, avec le jeton réseau : des textes, normalisés à l'arrivée.
     *
     * @return list<array{texte: string, motif: ?string}>|null
     */
    public function textesBannis(Bibliotheque $pair): ?array
    {
        $jeton = config('bibliotheque.jeton_reseau');
        if (! $jeton) {
            return null;
        }
        $r = $this->appeler($pair, 'get', '/api/v1/textes-bannis', [], $jeton);
        $liste = $r->json['elements'] ?? null;
        if (! $this->noter($pair, $r, is_array($liste))) {
            return null;
        }

        return collect($liste)
            ->filter(fn ($t) => is_array($t) && is_string($t['texte'] ?? null))
            ->map(fn ($t) => [
                'texte' => $this->normaliseur->normaliser($t['texte']),
                'motif' => is_string($t['motif'] ?? null) ? mb_substr($t['motif'], 0, 500) : null,
            ])
            ->filter(fn ($t) => $t['texte'] !== '' && strlen($t['texte']) <= Moteur::LONGUEUR_PAGE)
            ->values()->all();
    }

    /** B3 chez le pair : un lot de collections, vérifié. Lève 502 ou 503. */
    public function collections(Bibliotheque $pair, int $lot, int $taille): array
    {
        $r = $this->appeler($pair, 'get', '/api/v1/collections', ['lot' => $lot, 'taille' => $taille]);
        $j = $r->json;
        $conforme = is_array($j) && is_array($j['elements'] ?? null) && isset($j['lot'], $j['taille'], $j['total'])
            && collect($j['elements'])->every(fn ($c) => is_array($c) && isset($c['id'], $c['nom']) && array_key_exists('description', $c)
                && isset($c['nombre_pages'], $c['maj_le']));
        $this->exiger($pair, $r, $conforme);

        return [
            'lot' => (int) $j['lot'], 'taille' => (int) $j['taille'], 'total' => (int) $j['total'],
            'elements' => collect($j['elements'])->map(fn ($c) => self::resumeCollection($c))->values()->all(),
        ];
    }

    /** B3 chez le pair : une collection avec ses pages. Lève 404, 502 ou 503. */
    public function collection(Bibliotheque $pair, string $id): array
    {
        $r = $this->appeler($pair, 'get', '/api/v1/collections/'.rawurlencode($id));
        if ($r->statut === 404) {
            $this->noter($pair, $r, true); // le pair a bien répondu
            throw ErreurApi::introuvable();
        }
        $j = $r->json;
        $pages = is_array($j) ? ($j['pages'] ?? null) : null;
        $conforme = is_array($pages) && isset($j['id'], $j['nom']) && collect($pages)->every(
            fn ($p) => is_array($p) && is_int($p['position'] ?? null) && is_string($p['bibliotheque'] ?? null)
                && is_string($p['adresse'] ?? null) && $this->validateur->valider($p['adresse'])->estUnePage(),
        );
        $this->exiger($pair, $r, $conforme);

        return self::resumeCollection($j) + ['pages' => collect($pages)->map(fn ($p) => [
            'position' => $p['position'], 'bibliotheque' => $p['bibliotheque'], 'adresse' => $p['adresse'],
        ])->values()->all()];
    }

    /** B4 chez le pair. Lève 502 ou 503. */
    public function populaires(Bibliotheque $pair, int $taille): array
    {
        $r = $this->appeler($pair, 'get', '/api/v1/pages-populaires', ['taille' => $taille]);
        $liste = $r->json['elements'] ?? null;
        $conforme = is_array($liste) && collect($liste)->every(
            fn ($p) => is_array($p) && is_string($p['bibliotheque'] ?? null) && is_string($p['adresse'] ?? null)
                && is_int($p['score'] ?? null) && $this->validateur->valider($p['adresse'])->estUnePage(),
        );
        $this->exiger($pair, $r, $conforme);

        return collect($liste)->map(fn ($p) => ['bibliotheque' => $p['bibliotheque'], 'adresse' => $p['adresse'], 'score' => $p['score']])
            ->values()->all();
    }

    public static function estUnePage(string $texte): bool
    {
        return strlen($texte) === Moteur::LONGUEUR_PAGE && preg_match('/\A[a-z ,.]+\z/', $texte) === 1;
    }

    /** Met à jour l'état du pair. Renvoie true si la réponse est conforme. */
    public function noter(Bibliotheque $pair, ReponsePair $r, bool $conforme): bool
    {
        if ($r->statut === 429) {
            return false; // occupé, pas un échec
        }
        if ($r->ok() && $conforme) {
            $pair->forceFill(['etat' => 'en_ligne', 'echecs_consecutifs' => 0, 'dernier_contact_le' => now()])->save();

            return true;
        }
        $this->echec($pair);

        return false;
    }

    public function echec(Bibliotheque $pair): void
    {
        if (! $pair->url_actuelle) {
            return; // pas encore d'URL connue : rien n'a été tenté
        }
        $pair->echecs_consecutifs++;
        if ($pair->echecs_consecutifs >= config('bibliotheque.echecs_avant_hors_ligne')) {
            $pair->etat = 'hors_ligne';
        }
        $pair->save();
    }

    /** Comme noter(), mais lève l'erreur du contrat : 503 si occupé, 502 sinon. */
    private function exiger(Bibliotheque $pair, ReponsePair $r, bool $conforme): bool
    {
        if ($r->statut === 429) {
            throw ErreurApi::pairOccupe($r->retryAfter);
        }
        if (! $this->noter($pair, $r, $conforme)) {
            throw ErreurApi::pairInjoignable();
        }

        return true;
    }

    private static function resumeCollection(array $c): array
    {
        return [
            'id' => (string) $c['id'],
            'nom' => (string) $c['nom'],
            'description' => (string) ($c['description'] ?? ''),
            'nombre_pages' => (int) ($c['nombre_pages'] ?? 0),
            'maj_le' => (string) ($c['maj_le'] ?? ''),
        ];
    }

    private function appeler(Bibliotheque $pair, string $methode, string $chemin, array $donnees = [], ?string $jeton = null): ReponsePair
    {
        if (! $pair->url_actuelle) {
            return new ReponsePair(null, null);
        }

        return $this->appelerUrl($methode, rtrim($pair->url_actuelle, '/').$chemin, $donnees, $jeton);
    }

    private function appelerUrl(string $methode, string $url, array $donnees = [], ?string $jeton = null): ReponsePair
    {
        $delai = config('bibliotheque.delai_pair_ms') / 1000;
        try {
            $requete = Http::acceptJson()->asJson()->timeout($delai)->connectTimeout($delai)
                ->withHeaders(['ngrok-skip-browser-warning' => '1']);
            if ($jeton) {
                $requete = $requete->withToken($jeton);
            }
            $reponse = $methode === 'post' ? $requete->post($url, $donnees) : $requete->get($url, $donnees);
        } catch (\Throwable) {
            return new ReponsePair(null, null); // éteint ou trop lent
        }

        $retry = $reponse->header('Retry-After');

        return new ReponsePair(
            $reponse->status(),
            is_array($reponse->json()) ? $reponse->json() : null,
            ctype_digit($retry) && (int) $retry > 0 ? (int) $retry : null,
        );
    }
}
