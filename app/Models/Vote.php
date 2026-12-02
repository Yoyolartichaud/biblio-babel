<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un vote par membre et par page (règle 10). Clé composite : on passe par des requêtes. */
class Vote extends Model
{
    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['utilisateur_id', 'adresse_id', 'valeur'];

    protected function casts(): array
    {
        return ['cree_le' => 'datetime'];
    }

    public function adresse(): BelongsTo
    {
        return $this->belongsTo(AdresseEnregistree::class, 'adresse_id');
    }
}
