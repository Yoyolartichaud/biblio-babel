<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un regroupement ordonné de pages (règle 8). */
class Collection extends Model
{
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = 'maj_le';

    protected $fillable = ['utilisateur_id', 'nom', 'description', 'est_publique'];

    protected function casts(): array
    {
        return ['est_publique' => 'boolean', 'masque_le' => 'datetime', 'cree_le' => 'datetime', 'maj_le' => 'datetime'];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(CollectionPage::class)->orderBy('position');
    }

    /** Visible du public : publique et non masquée par la modération. */
    public function scopeVisibles($query)
    {
        return $query->where('est_publique', true)->whereNull('masque_le');
    }
}
