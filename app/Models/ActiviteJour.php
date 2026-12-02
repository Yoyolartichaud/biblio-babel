<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Compteurs par jour (règle 21) : pas une ligne par page lue. */
class ActiviteJour extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'jour';

    protected $keyType = 'string';

    protected $guarded = [];

    public static function compter(string $colonne): void
    {
        $jour = now()->toDateString();
        DB::table('activite_jours')->insertOrIgnore(['jour' => $jour]);
        DB::table('activite_jours')->where('jour', $jour)->increment($colonne);
    }
}
