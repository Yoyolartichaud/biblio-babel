<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\ErreurApi;
use App\Http\Controllers\Controller;
use App\Services\RechercheReseau;
use App\Services\Recherches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Recherche ici (V4, V5, V6, M8) ou sur tout le réseau (V15). */
class RechercheController extends Controller
{
    /** Même traitement que POST /recherches ; un membre garde son historique (portée locale). */
    public function locale(Request $request, Recherches $recherches): JsonResponse
    {
        $resultat = $recherches->chercher($request->input('texte'), $request->input('mode'));
        $recherches->memoriser($request->user(), $resultat['texte_normalise'], $resultat['mode']);

        return response()->json($resultat);
    }

    /**
     * L'application web s'est abonnée au canal recherche-reseau.{identifiant} avant d'appeler.
     * On cherche ici, on dépose une tâche par pair en ligne et on répond tout de suite (202).
     */
    public function lancerReseau(Request $request, RechercheReseau $reseau): JsonResponse
    {
        $identifiant = $request->input('identifiant');
        if (! is_string($identifiant) || ! RechercheReseau::identifiantValide($identifiant)) {
            throw ErreurApi::parametre('identifiant', 'L\'identifiant doit être un UUID v4 en minuscules.');
        }

        return response()->json(
            $reseau->lancer($identifiant, $request->input('texte'), $request->input('mode'), $request->user()),
            202,
        );
    }

    /** L'état gardé en cache au moins 10 minutes (rattrapage, ou interrogation toutes les 500 ms). */
    public function etatReseau(string $identifiant, RechercheReseau $reseau): JsonResponse
    {
        $etat = RechercheReseau::identifiantValide($identifiant) ? $reseau->etat($identifiant) : null;
        if ($etat === null) {
            throw ErreurApi::introuvable('identifiant');
        }

        return response()->json($etat);
    }
}
