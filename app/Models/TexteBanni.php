<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un texte banni, stocké en clair et normalisé (règles 16 et 17). */
class TexteBanni extends Model
{
    protected $table = 'textes_bannis';

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $fillable = ['texte', 'empreinte', 'motif', 'origine_id', 'statut', 'decide_le'];

    protected function casts(): array
    {
        return ['decide_le' => 'datetime', 'cree_le' => 'datetime'];
    }

    public function origine(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class, 'origine_id');
    }

    public function scopeAppliques($query)
    {
        return $query->where('statut', 'applique');
    }
}
