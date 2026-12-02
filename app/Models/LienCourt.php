<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Exactement une cible : une adresse (page ou livre) ou une collection (règle 11). */
class LienCourt extends Model
{
    use HasFactory;

    protected $table = 'liens_courts';

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $fillable = ['slug', 'utilisateur_id', 'collection_id', 'adresse_id', 'passage', 'expire_le'];

    protected function casts(): array
    {
        return ['expire_le' => 'datetime', 'masque_le' => 'datetime', 'cree_le' => 'datetime'];
    }

    public static function nouveauSlug(): string
    {
        do {
            $slug = Str::lower(Str::random(8));
        } while (static::where('slug', $slug)->exists());

        return $slug;
    }

    public function adresse(): BelongsTo
    {
        return $this->belongsTo(AdresseEnregistree::class, 'adresse_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class);
    }

    public function estExpire(): bool
    {
        return $this->expire_le !== null && $this->expire_le->isPast();
    }
}
