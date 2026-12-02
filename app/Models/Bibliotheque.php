<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Notre bibliothèque (est_locale) ou un pair du réseau. Identifiant stable, URL qui change.
 */
class Bibliotheque extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'est_locale' => 'boolean',
            'dernier_contact_le' => 'datetime',
            'vue_annuaire_le' => 'datetime',
            'cle_changee_le' => 'datetime',
        ];
    }

    /**
     * Une seule ligne est locale (règle 5). Son identifiant suit la configuration
     * (BIBLIOTHEQUE_IDENTIFIANT, remis par la plateforme) même s'il change après l'installation.
     */
    public static function locale(): self
    {
        return once(function () {
            $ici = static::where('est_locale', true)->firstOrFail();
            $identifiant = config('bibliotheque.identifiant');
            if ($identifiant && $ici->identifiant !== $identifiant) {
                $ici->update(['identifiant' => $identifiant]);
            }

            return $ici;
        });
    }

    public function scopePairs($query)
    {
        return $query->where('est_locale', false);
    }
}
