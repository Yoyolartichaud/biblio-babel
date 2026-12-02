<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paires clé/valeur (règle 22) : inscriptions ouvertes ou fermées, quota de l'API publique. */
class Reglage extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'cle';

    protected $keyType = 'string';

    protected $fillable = ['cle', 'valeur'];

    public const INSCRIPTIONS = 'inscriptions_ouvertes';

    public const QUOTA_API = 'quota_api_par_minute';

    public static function lire(string $cle, ?string $defaut = null): ?string
    {
        return static::find($cle)?->valeur ?? $defaut;
    }

    public static function ecrire(string $cle, ?string $valeur): void
    {
        static::updateOrCreate(['cle' => $cle], ['valeur' => $valeur]);
    }

    public static function inscriptionsOuvertes(): bool
    {
        return static::lire(self::INSCRIPTIONS, '1') === '1';
    }
}
