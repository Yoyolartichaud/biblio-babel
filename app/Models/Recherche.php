<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Recherches des membres seulement (règle 12). L'adresse n'est pas stockée : la recherche la redonne. */
class Recherche extends Model
{
    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $fillable = ['utilisateur_id', 'texte', 'mode', 'portee'];

    protected function casts(): array
    {
        return ['cree_le' => 'datetime'];
    }
}
