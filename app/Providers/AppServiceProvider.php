<?php

namespace App\Providers;

use App\Babel\Erreurs;
use App\Models\Reglage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Les réponses du contrat ne sont pas enveloppées dans { "data": … }.
        JsonResource::withoutWrapping();

        // Sous Windows, le PHP n'a souvent pas de certificats racine (cURL error 60) : les appels HTTPS
        // vers l'annuaire et les pairs utilisent alors le magasin de certificats du système.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && ! ini_get('curl.cainfo')) {
            Http::globalOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }

        // « composer run dev » lance aussi le serveur temps réel et les tâches planifiées du réseau.
        if ($this->app->runningInConsole()) {
            DevCommands::artisan('reverb:start', 'reverb');
            DevCommands::artisan('schedule:work', 'planificateur');
        }

        // A10 : au moins 60 requêtes par minute et par IP (règle commune 6), réglable dans le back-office.
        // La même limite protège les actions sans compte de la porte application.
        $quota = function (Request $request, string $nom) {
            $parMinute = max(60, (int) Reglage::lire(Reglage::QUOTA_API, '60'));

            return Limit::perMinute($parMinute)->by($nom.'|'.$request->ip())
                ->response(fn (Request $r, array $entetes) => Erreurs::reponse(
                    [Erreurs::une('ERR_TOO_MANY_REQUESTS', 'Trop de requêtes, réessayez dans un instant.')],
                    429,
                    ['Retry-After' => (string) ($entetes['Retry-After'] ?? 60)],
                ));
        };
        RateLimiter::for('reseau', fn (Request $r) => $quota($r, 'reseau'));
        RateLimiter::for('application', fn (Request $r) => $quota($r, 'application'));
    }
}
