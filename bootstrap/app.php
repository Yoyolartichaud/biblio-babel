<?php

use App\Babel\ErreurApi;
use App\Babel\Erreurs;
use App\Http\Middleware\Membre;
use App\Http\Middleware\MembreOptionnel;
use Babel\Moteur\Erreur\ErreurMoteur;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Piège du contrat : TrimStrings casserait le mode page (3 200 caractères exactement),
        // le passage d'un lien court et les mots de passe.
        $middleware->trimStrings(except: ['texte', 'passage', 'mot_de_passe', 'mot_de_passe_actuel', 'adresse', 'adresses']);
        $middleware->alias([
            'membre' => Membre::class,
            'membre.optionnel' => MembreOptionnel::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $api = fn (Request $r) => $r->is('api/*') || $r->expectsJson();
        $exceptions->shouldRenderJsonWhen($api);

        // Une erreur du contrat levée par notre code.
        $exceptions->render(fn (ErreurApi $e) => Erreurs::reponse($e->erreurs, $e->statut, $e->entetes));

        // Une entrée refusée par le moteur : la forme est déjà celle du contrat.
        $exceptions->render(fn (ErreurMoteur $e) => Erreurs::reponse($e->versTableau()));

        // $request->validate() : une erreur ERR_INVALID_PARAMETER par champ, toutes d'un coup.
        $exceptions->render(function (ValidationException $e, Request $r) use ($api) {
            if (! $api($r)) {
                return null;
            }
            $erreurs = [];
            foreach ($e->errors() as $champ => $messages) {
                $erreurs[] = Erreurs::une('ERR_INVALID_PARAMETER', $messages[0], $champ);
            }

            return Erreurs::reponse($erreurs, 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $r) use ($api) {
            return $api($r) ? Erreurs::reponse([Erreurs::une('ERR_UNAUTHENTICATED', 'Connectez-vous pour continuer.')], 401) : null;
        });

        // A10 : quota dépassé, avec Retry-After.
        $exceptions->render(function (ThrottleRequestsException $e, Request $r) use ($api) {
            return $api($r) ? Erreurs::reponse(
                [Erreurs::une('ERR_TOO_MANY_REQUESTS', 'Trop de requêtes, réessayez dans un instant.')],
                429,
                ['Retry-After' => (string) ($e->getHeaders()['Retry-After'] ?? 60)],
            ) : null;
        });

        // Route inconnue, méthode non permise… : toujours du JSON au format du contrat.
        $exceptions->render(function (HttpExceptionInterface $e, Request $r) use ($api) {
            if (! $api($r)) {
                return null;
            }
            $statut = $e->getStatusCode();

            return Erreurs::reponse([Erreurs::une($statut === 404 ? 'ERR_NOT_FOUND' : 'ERR_INVALID_PARAMETER',
                $statut === 404 ? 'Cette ressource n\'existe pas ou n\'est pas visible.' : 'Requête refusée.')],
                $statut, $e->getHeaders());
        });
        // CleInvalide n'est pas attrapée : erreur d'installation, elle remonte en 500.
    })->create();
