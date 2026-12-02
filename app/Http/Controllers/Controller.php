<?php

namespace App\Http\Controllers;

use App\Babel\ErreurApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

abstract class Controller
{
    /**
     * Vérifie une autorisation par la Policy du modèle (app/Policies).
     * Ressource absente ou refusée : la même réponse 404, pour ne rien laisser deviner (contrat).
     *
     * @template T of Model
     *
     * @param  T|null  $ressource
     * @return T
     */
    protected function autoriser(string $action, ?Model $ressource, string $champ = 'id'): Model
    {
        if ($ressource === null || Gate::denies($action, $ressource)) {
            throw ErreurApi::introuvable($champ);
        }

        return $ressource;
    }
}
