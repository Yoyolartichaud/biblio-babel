<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Clé primaire composite (collection_id, position) : on passe par des requêtes, jamais par find(). */
class CollectionPage extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['collection_id', 'position', 'adresse_id', 'a_convertir'];

    protected function casts(): array
    {
        return ['a_convertir' => 'boolean'];
    }

    public function adresse(): BelongsTo
    {
        return $this->belongsTo(AdresseEnregistree::class, 'adresse_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }
}
