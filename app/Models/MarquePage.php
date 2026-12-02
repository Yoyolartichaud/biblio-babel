<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un marque-page est privé (règle 7). */
class MarquePage extends Model
{
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $fillable = ['utilisateur_id', 'adresse_id', 'titre', 'a_convertir'];

    protected function casts(): array
    {
        return ['a_convertir' => 'boolean', 'cree_le' => 'datetime'];
    }

    public function adresse(): BelongsTo
    {
        return $this->belongsTo(AdresseEnregistree::class, 'adresse_id');
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class);
    }
}
