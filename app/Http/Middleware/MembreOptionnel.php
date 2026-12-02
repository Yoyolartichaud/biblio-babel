<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Règle commune 4 : une route ouverte aux visiteurs accepte aussi le jeton d'un membre
 * et en tient compte. Si un jeton Sanctum valide est présent, $request->user() est le membre.
 * Un compte suspendu reste un visiteur.
 */
class MembreOptionnel
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() !== null) {
            $membre = Auth::guard('sanctum')->user();
            if ($membre && ! $membre->estSuspendu()) {
                Auth::shouldUse('sanctum');
            }
        }

        return $next($request);
    }
}
