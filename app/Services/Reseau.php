<?php

namespace App\Services;

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Les tâches régulières du réseau : annonce à l'annuaire, contrôle des pairs, relevé des textes bannis.
 */
class Reseau
{
    public function __construct(private readonly Pairs $pairs) {}

    /**
     * POST {annuaire}/api/v1/annonce avec le secret d'annonce et notre URL publique.
     * L'annuaire vérifie notre GET /identite, puis renvoie la liste des pairs.
     *
     * @return int|null nombre de pairs connus, null si l'annuaire n'est pas configuré ou refuse
     */
    public function annoncer(): ?int
    {
        $annuaire = rtrim((string) config('bibliotheque.annuaire.url'), '/');
        $secret = config('bibliotheque.annuaire.secret');
        if ($annuaire === '' || ! $secret) {
            return null;
        }

        try {
            $reponse = Http::acceptJson()->timeout(10)->withToken($secret)
                ->post($annuaire.'/api/v1/annonce', ['url' => rtrim((string) config('app.url'), '/')]);
        } catch (\Throwable $e) {
            Log::warning('Annuaire injoignable : '.$e->getMessage());

            return null;
        }
        if (! $reponse->successful()) {
            Log::warning('Annonce refusée par l\'annuaire', ['statut' => $reponse->status(), 'erreurs' => $reponse->json('erreurs')]);

            return null;
        }
        foreach ((array) $reponse->json('avertissements', []) as $avertissement) {
            Log::warning('Annuaire : '.json_encode($avertissement, JSON_UNESCAPED_UNICODE));
        }

        Bibliotheque::locale()->forceFill(['vue_annuaire_le' => now(), 'url_actuelle' => config('app.url')])->save();

        return $this->enregistrerPairs((array) $reponse->json('pairs', []));
    }

    /** GET {annuaire}/api/v1/pairs : relire la liste sans s'annoncer. */
    public function relirePairs(): ?int
    {
        $annuaire = rtrim((string) config('bibliotheque.annuaire.url'), '/');
        $secret = config('bibliotheque.annuaire.secret');
        if ($annuaire === '' || ! $secret) {
            return null;
        }
        try {
            $reponse = Http::acceptJson()->timeout(10)->withToken($secret)->get($annuaire.'/api/v1/pairs');
        } catch (\Throwable) {
            return null;
        }

        return $reponse->successful() ? $this->enregistrerPairs((array) $reponse->json('pairs', [])) : null;
    }

    /** Identifiant stable, URL qui change : on ne retient jamais l'URL comme identité. */
    private function enregistrerPairs(array $pairs): int
    {
        $locale = Bibliotheque::locale();
        $n = 0;
        foreach ($pairs as $p) {
            $identifiant = is_array($p) ? ($p['identifiant'] ?? null) : null;
            $url = is_array($p) ? ($p['url'] ?? null) : null;
            if (! is_string($identifiant) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $identifiant) !== 1
                || $identifiant === $locale->identifiant || ! is_string($url) || ! preg_match('#\Ahttps?://#', $url)) {
                continue;
            }
            $pair = Bibliotheque::firstOrNew(['identifiant' => $identifiant]);
            $pair->est_locale = false;
            $pair->url_actuelle = rtrim($url, '/');
            $pair->nom = is_string($p['nom'] ?? null) && $p['nom'] !== '' ? mb_substr($p['nom'], 0, 100) : ($pair->nom ?? $identifiant);
            $pair->vue_annuaire_le = now();
            // L'annuaire dit si le pair s'est annoncé depuis moins de 15 minutes.
            // Nos propres échecs (3 de suite) priment jusqu'au prochain contrôle réussi.
            if (($p['en_ligne'] ?? null) === false) {
                $pair->etat = 'hors_ligne';
            } elseif (($p['en_ligne'] ?? null) === true && $pair->echecs_consecutifs < config('bibliotheque.echecs_avant_hors_ligne')) {
                $pair->etat = 'en_ligne';
            } else {
                $pair->etat ??= 'inconnu';
            }
            $this->noterEmpreinte($pair, $p['empreinte_cle'] ?? null);
            $pair->save();
            $n++;
        }

        return $n;
    }

    /**
     * A9 : lire l'identité de chaque pair (même hors ligne, pour le remettre en ligne),
     * détecter un changement de clé par son empreinte.
     */
    public function controlerPairs(): void
    {
        foreach (Bibliotheque::pairs()->whereNotNull('url_actuelle')->get() as $pair) {
            $r = $this->pairs->identite($pair->url_actuelle);
            $j = $r->json ?? [];
            $conforme = $r->ok()
                && ($j['identifiant'] ?? null) === $pair->identifiant
                && is_string($j['empreinte_cle'] ?? null)
                && preg_match('/\A[0-9a-f]{64}\z/', $j['empreinte_cle']) === 1;

            if (! $this->pairs->noter($pair, $r, $conforme)) {
                continue;
            }
            $this->noterEmpreinte($pair, $j['empreinte_cle']);
            $pair->forceFill([
                'nom' => is_string($j['nom'] ?? null) && $j['nom'] !== '' ? mb_substr($j['nom'], 0, 100) : $pair->nom,
                'description' => is_string($j['description'] ?? null) ? mb_substr($j['description'], 0, 1000) : $pair->description,
                'application_web' => is_string($j['application_web'] ?? null) && preg_match('#\Ahttps?://#', $j['application_web'])
                    ? $j['application_web'] : null,
            ])->save();
        }
    }

    /**
     * B5 / A7 : relever les textes bannis par chaque pair en ligne. Un texte nouveau arrive « propose ».
     * On ne republie jamais un texte venu d'ailleurs (seuls les textes d'origine locale sont publiés).
     */
    public function releverTextesBannis(): int
    {
        $nouveaux = 0;
        foreach (Bibliotheque::pairs()->where('etat', 'en_ligne')->get() as $pair) {
            foreach ($this->pairs->textesBannis($pair) ?? [] as $t) {
                $banni = TexteBanni::firstOrCreate(
                    ['empreinte' => hash('sha256', $t['texte'])],
                    ['texte' => $t['texte'], 'motif' => $t['motif'], 'origine_id' => $pair->id, 'statut' => 'propose'],
                );
                $nouveaux += $banni->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $nouveaux;
    }

    /** Une empreinte différente de celle gardée : la clé a changé (A9). */
    private function noterEmpreinte(Bibliotheque $pair, mixed $empreinte): void
    {
        if (! is_string($empreinte) || preg_match('/\A[0-9a-f]{64}\z/', $empreinte) !== 1) {
            return;
        }
        if ($pair->empreinte_cle !== null && $pair->empreinte_cle !== $empreinte) {
            $pair->cle_changee_le = now();
        }
        $pair->empreinte_cle = $empreinte;
    }
}
