<?php

namespace App\Filament\Widgets;

use App\Models\ActiviteJour;
use App\Models\AdresseEnregistree;
use App\Models\Signalement;
use App\Models\Utilisateur;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A11 : comptes, membres actifs, pages lues, recherches, signalements, page la plus partagée. */
class Statistiques extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    /** Affiché tout de suite (pas de chargement différé) : les requêtes sont légères. */
    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $depuis = now()->subDays(30)->toDateString();
        $jours = ActiviteJour::where('jour', '>=', $depuis)->orderBy('jour')->get();

        $partagee = DB::table('liens_courts')->whereNotNull('adresse_id')
            ->select('adresse_id', DB::raw('SUM(visites) as total'))->groupBy('adresse_id')
            ->orderByDesc('total')->first();
        $adresse = $partagee ? AdresseEnregistree::find($partagee->adresse_id) : null;

        return [
            Stat::make('Comptes', Utilisateur::count()),
            Stat::make('Membres actifs (30 j)', Utilisateur::where('derniere_connexion_le', '>=', now()->subDays(30))->count()),
            Stat::make('Pages lues (30 j)', number_format($jours->sum('pages_lues'), 0, ',', ' '))
                ->chart($jours->pluck('pages_lues')->all())->color('primary'),
            Stat::make('Recherches (30 j)', number_format($jours->sum('recherches'), 0, ',', ' '))
                ->chart($jours->pluck('recherches')->all()),
            Stat::make('Signalements en attente', Signalement::where('statut', 'en_attente')->count())->color('warning'),
            Stat::make('Page la plus partagée', $partagee ? $partagee->total.' visites' : '—')
                ->description($adresse ? Str::limit($adresse->texte(), 40) : 'aucun lien court visité'),
        ];
    }
}
