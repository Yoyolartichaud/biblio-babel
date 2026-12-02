<?php

namespace App\Models;

use App\Babel\Adresse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une adresse enregistrée parce que quelqu'un l'a désignée (marque-page, collection, lien court…).
 * Jamais le texte de la page : le moteur le recalcule.
 */
class AdresseEnregistree extends Model
{
    use HasFactory;

    protected $table = 'adresses';

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** Retrouve ou crée la ligne : une adresse n'est enregistrée qu'une fois (règle 2). */
    public static function pour(Adresse $adresse, ?Bibliotheque $bibliotheque = null): self
    {
        $bibliotheque ??= Bibliotheque::locale();

        return static::firstOrCreate(
            ['bibliotheque_id' => $bibliotheque->id, 'empreinte' => $adresse->empreinte()],
            [
                'hexagone' => $adresse->hexagone,
                'mur' => $adresse->mur,
                'etagere' => $adresse->etagere,
                'volume' => $adresse->volume,
                'page' => $adresse->page,
                'empreinte_livre' => $adresse->empreinteLivre(),
            ],
        );
    }

    public function versAdresse(): Adresse
    {
        return new Adresse($this->hexagone, $this->mur, $this->etagere, $this->volume, $this->page);
    }

    public function texte(): string
    {
        return $this->versAdresse()->texte();
    }

    public function bibliotheque(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class);
    }

    public function texteBanni(): BelongsTo
    {
        return $this->belongsTo(TexteBanni::class);
    }

    public function estLocale(): bool
    {
        return (bool) $this->bibliotheque?->est_locale;
    }

    /** Lien vers le lecteur. Une page d'ailleurs garde sa bibliothèque (M13). Un livre s'ouvre en page 1. */
    public function url(?string $surligner = null): string
    {
        $adr = $this->versAdresse();
        $params = ['adresse' => $adr->estLivre() ? $adr->pageUne()->texte() : $adr->texte()];
        if (! $this->estLocale()) {
            $params['bibliotheque'] = $this->bibliotheque->identifiant;
        }
        if ($surligner !== null && $surligner !== '') {
            $params['surligner'] = $surligner;
        }

        return route('page', $params);
    }

    /** Ce qui est publié vers une adresse marquée par un texte banni n'est plus montré (règle 18). */
    public function scopeNonBannie($query)
    {
        return $query->whereNull('texte_banni_id');
    }
}
