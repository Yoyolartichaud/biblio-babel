<?php

namespace App\Http\Requests;

use App\Babel\ErreurApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Requête qui modifie une ressource du membre ({id} dans l'URL).
 *
 * authorize() passe AVANT les règles : la ressource d'un autre membre (ou absente) répond
 * 404 ERR_NOT_FOUND, même si le corps est faux — on ne laisse rien deviner (contrat).
 * La décision vient de la Policy du modèle (app/Policies).
 *
 * @template T of Model
 */
abstract class RequeteSurRessource extends RequeteApi
{
    /** @var T|null */
    private ?Model $ressource = null;

    /** @return class-string<T> */
    abstract protected function modele(): string;

    /** Relations à charger avec la ressource. */
    protected function relations(): array
    {
        return [];
    }

    public function authorize(): bool
    {
        $id = (string) $this->route('id');
        $modele = $this->modele();
        $this->ressource = ctype_digit($id) ? $modele::query()->with($this->relations())->find((int) $id) : null;

        return $this->ressource !== null && Gate::allows('update', $this->ressource);
    }

    protected function failedAuthorization()
    {
        throw ErreurApi::introuvable('id');
    }

    /** @return T */
    public function ressource(): Model
    {
        return $this->ressource;
    }
}
