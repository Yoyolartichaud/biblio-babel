<?php

namespace App\Http\Middleware;

use App\Babel\ErreurApi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route « membre » : 401 ERR_UNAUTHENTICATED sans jeton valide,
 * 403 ERR_ACCOUNT_SUSPENDED pour un compte suspendu (A2).
 */
class Membre
{
    public function handle(Request $request, Closure $next): Response
    {
        $membre = Auth::guard('sanctum')->user();
        if (! $membre) {
            throw ErreurApi::une('ERR_UNAUTHENTICATED', 401, 'Connectez-vous pour continuer.');
        }
        if ($membre->estSuspendu()) {
            throw ErreurApi::une('ERR_ACCOUNT_SUSPENDED', 403, 'Ce compte est suspendu.');
        }
        Auth::shouldUse('sanctum');

        return $next($request);
    }
}
