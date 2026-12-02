<?php

namespace App\Services;

use App\Models\AdresseEnregistree;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pages populaires : somme des votes + nombre de marque-pages. Un total anonyme, calculé,
 * jamais stocké (règle 10). Seules les adresses de page comptent, jamais les livres.
 */
class Populaires
{
    /** @return Collection<int, array{adresse: AdresseEnregistree, score: int}> */
    public function liste(int $limite = 20): Collection
    {
        $scores = $this->scores()
            ->having('total', '>', 0)
            ->orderByDesc('total')->orderBy('adresse_id')
            ->limit($limite * 2)
            ->pluck('total', 'adresse_id');

        $adresses = AdresseEnregistree::with('bibliotheque')->whereIn('id', $scores->keys())
            ->whereNotNull('page')->nonBannie()->get()->keyBy('id');

        return $scores->map(fn ($total, $id) => isset($adresses[$id]) ? ['adresse' => $adresses[$id], 'score' => (int) $total] : null)
            ->filter()->take($limite)->values();
    }

    /** Le score d'une seule page (PageLue, EtatVote), même formule. */
    public function score(?int $adresseId): int
    {
        if ($adresseId === null) {
            return 0;
        }

        return (int) DB::table('votes')->where('adresse_id', $adresseId)->sum('valeur')
            + DB::table('marque_pages')->where('adresse_id', $adresseId)->count();
    }

    private function scores()
    {
        $votes = DB::table('votes')->select('adresse_id', DB::raw('SUM(valeur) as score'))->groupBy('adresse_id');
        $marques = DB::table('marque_pages')->select('adresse_id', DB::raw('COUNT(*) as score'))->groupBy('adresse_id');

        return DB::query()->fromSub($votes->unionAll($marques), 's')
            ->select('adresse_id', DB::raw('SUM(score) as total'))
            ->groupBy('adresse_id');
    }
}
