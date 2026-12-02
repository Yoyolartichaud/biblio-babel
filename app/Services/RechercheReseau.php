<?php

namespace App\Services;

use App\Babel\ErreurApi;
use App\Events\RechercheTerminee;
use App\Events\ResultatPair;
use App\Jobs\ChercherChezUnPair;
use App\Models\Bibliotheque;
use App\Models\Utilisateur;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * V15 : l'état d'une recherche réseau vit dans le cache (pas en base), au moins 10 minutes.
 * Chaque tâche de pair y ajoute son résultat ; la dernière publie « terminee ».
 */
class RechercheReseau
{
    public function __construct(private readonly Recherches $recherches) {}

    public static function identifiantValide(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $id) === 1;
    }

    public function lancer(string $identifiant, mixed $texte, mixed $mode, ?Utilisateur $membre): array
    {
        $resultat = $this->recherches->chercher($texte, $mode); // normalisé une fois, envoyé tel quel aux pairs

        $pairs = Bibliotheque::pairs()->whereNotNull('url_actuelle')->orderBy('identifiant')->get();
        [$interroges, $absents] = $pairs->partition(fn (Bibliotheque $p) => $p->etat !== 'hors_ligne');

        $etat = [
            'identifiant' => $identifiant,
            'texte_normalise' => $resultat['texte_normalise'],
            'mode' => $resultat['mode'],
            'etat' => $interroges->isEmpty() ? 'terminee' : 'en_cours',
            'locale' => ['bibliotheque' => $resultat['bibliotheque'], 'adresse' => $resultat['adresse']],
            'interroges' => $interroges->pluck('identifiant')->values()->all(),
            'absents' => $absents->pluck('identifiant')->values()->all(),
            'resultats' => [],
            'lancee_le' => now()->toIso8601String(),
        ];
        // Un identifiant déjà utilisé : 409.
        if (! Cache::add(self::cle($identifiant), $etat, now()->addMinutes(config('bibliotheque.duree_etat_recherche_minutes')))) {
            throw ErreurApi::doublon('identifiant', 'Cet identifiant de recherche est déjà utilisé.');
        }
        $this->recherches->memoriser($membre, $resultat['texte_normalise'], $resultat['mode'], 'reseau');

        foreach ($interroges as $pair) {
            ChercherChezUnPair::dispatch($identifiant, $pair->id, $resultat['texte_normalise'], $resultat['mode']);
        }
        if ($interroges->isEmpty()) {
            self::diffuser(new RechercheTerminee($identifiant, 0, 0, $etat['absents']));
        }

        return [
            'identifiant' => $identifiant,
            'texte_normalise' => $resultat['texte_normalise'],
            'mode' => $resultat['mode'],
            'locale' => $etat['locale'],
            'interroges' => $etat['interroges'],
            'absents' => $etat['absents'],
            'delai_pair_ms' => (int) config('bibliotheque.delai_pair_ms'),
            'canal' => 'recherche-reseau.'.$identifiant,
        ];
    }

    public function etat(string $identifiant): ?array
    {
        return Cache::get(self::cle($identifiant));
    }

    /**
     * Appelé par chaque tâche : ajoute le résultat, publie « resultat », et « terminee » pour le dernier.
     *
     * @param  array{bibliotheque: string, statut: string, adresse: ?string, texte_normalise: ?string, recu_le: string}  $resultat
     */
    public function ajouter(string $identifiant, array $resultat): void
    {
        $terminee = null;
        Cache::lock(self::cle($identifiant).':verrou', 10)->block(5, function () use ($identifiant, $resultat, &$terminee) {
            $etat = $this->etat($identifiant);
            if ($etat === null) {
                return;
            }
            $etat['resultats'][] = $resultat;
            if (count($etat['resultats']) >= count($etat['interroges'])) {
                $etat['etat'] = 'terminee';
                $trouves = collect($etat['resultats'])->where('statut', 'trouve')->pluck('bibliotheque');
                $terminee = new RechercheTerminee(
                    $identifiant,
                    count($etat['interroges']),
                    $trouves->count(),
                    collect($etat['interroges'])->diff($trouves)->merge($etat['absents'])->values()->all(),
                );
            }
            Cache::put(self::cle($identifiant), $etat, now()->addMinutes(config('bibliotheque.duree_etat_recherche_minutes')));
        });

        self::diffuser(new ResultatPair($identifiant, $resultat));
        if ($terminee) {
            self::diffuser($terminee);
        }
    }

    /**
     * Pousse un événement au serveur temps réel. S'il est arrêté, la recherche continue :
     * l'application web retrouve tout sur GET /app/recherches-reseau/{identifiant}.
     */
    private static function diffuser(object $evenement): void
    {
        try {
            event($evenement);
        } catch (\Throwable $e) {
            Log::warning('Temps réel indisponible : '.$e->getMessage());
        }
    }

    private static function cle(string $identifiant): string
    {
        return 'recherche-reseau:'.$identifiant;
    }
}
