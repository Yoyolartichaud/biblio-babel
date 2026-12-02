<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Vise exactement un contenu publié : annotation, collection ou lien court (règle 13). */
class Signalement extends Model
{
    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $fillable = ['annotation_id', 'collection_id', 'lien_court_id', 'auteur_id', 'motif'];

    protected function casts(): array
    {
        return ['traite_le' => 'datetime', 'cree_le' => 'datetime'];
    }

    protected static function booted(): void
    {
        // La base ne vérifie pas « exactement une cible » (pas de CHECK portable) : on le garantit ici.
        static::saving(function (self $s) {
            $cibles = array_filter([$s->annotation_id, $s->collection_id, $s->lien_court_id]);
            if (count($cibles) !== 1) {
                throw new \LogicException('Un signalement vise exactement un contenu.');
            }
        });
    }

    public function annotation(): BelongsTo
    {
        return $this->belongsTo(Annotation::class);
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    public function lienCourt(): BelongsTo
    {
        return $this->belongsTo(LienCourt::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'auteur_id');
    }

    public function traitePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'traite_par_id');
    }

    /** Le contenu visé, quel que soit son type. */
    public function contenu(): ?Model
    {
        return $this->annotation ?? $this->collection ?? $this->lienCourt;
    }

    public function type(): string
    {
        return match (true) {
            $this->annotation_id !== null => 'annotation',
            $this->collection_id !== null => 'collection',
            default => 'lien court',
        };
    }
}
