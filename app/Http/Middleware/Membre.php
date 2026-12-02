<?php

namespace App\Http\Middleware;

use App\Babel\ErreurApi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route « membre » : 401 ERR_UNAUTHENTICATED sans jeton valide,
 * et aussi 401 pour un compte suspendu (A2), dont les jetons sont révoqués.
 */
class Membre
{
    public function handle(Request $request, Closure $next): Response
    {
        $membre = Auth::guard('sanctum')->user();
        if (! $membre) {
            throw ErreurApi::une('ERR_UNAUTHENTICATED', 401, 'Connectez-vous pour continuer.');
        }
        // Un compte suspendu (A2) n'a plus de session valide : le contrat ne prévoit que 401 sur ces routes
        // (le 403 ERR_ACCOUNT_SUSPENDED est réservé à la connexion). Ses jetons sont révoqués.
        if ($membre->estSuspendu()) {
            $membre->tokens()->delete();
            throw ErreurApi::une('ERR_UNAUTHENTICATED', 401, 'Ce compte est suspendu : la session est fermée.');
        }
        Auth::shouldUse('sanctum');

        return $next($request);
    }
}
