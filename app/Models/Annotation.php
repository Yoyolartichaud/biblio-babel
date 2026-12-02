<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ce qu'un membre écrit sur une page, public ou privé (règle 9). */
class Annotation extends Model
{
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = 'maj_le';

    public const LONGUEUR_MAX = 2000;

    protected $fillable = ['utilisateur_id', 'adresse_id', 'contenu', 'est_publique', 'a_convertir'];

    protected function casts(): array
    {
        return ['est_publique' => 'boolean', 'a_convertir' => 'boolean', 'masque_le' => 'datetime', 'cree_le' => 'datetime', 'maj_le' => 'datetime'];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class);
    }

    public function adresse(): BelongsTo
    {
        return $this->belongsTo(AdresseEnregistree::class, 'adresse_id');
    }

    /** Montrée au public : publique, non masquée, et pas vers une page qui contient un texte banni. */
    public function scopeVisibles($query)
    {
        return $query->where('est_publique', true)->whereNull('masque_le')
            ->whereHas('adresse', fn ($q) => $q->whereNull('texte_banni_id'));
    }
}
