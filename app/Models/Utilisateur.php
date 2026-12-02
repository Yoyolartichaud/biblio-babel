<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Un compte, local à cette bibliothèque. L'email sert d'identifiant de connexion.
 * Porte application : jetons Sanctum. Back-office Filament : réservé au rôle admin.
 */
class Utilisateur extends Authenticatable implements FilamentUser, HasName
{
    use HasApiTokens;
    use HasFactory;

    protected $table = 'utilisateurs';

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    /** Pas de « se souvenir de moi » : aucune colonne remember_token. */
    protected $rememberTokenName = '';

    protected $fillable = ['pseudo', 'email', 'mot_de_passe_hache', 'role'];

    protected $hidden = ['mot_de_passe_hache'];

    protected function casts(): array
    {
        return [
            'suspendu_le' => 'datetime',
            'derniere_connexion_le' => 'datetime',
            'import_tente_le' => 'datetime',
            'cree_le' => 'datetime',
        ];
    }

    public function getAuthPassword(): string
    {
        return $this->mot_de_passe_hache;
    }

    public function getAuthPasswordName(): string
    {
        return 'mot_de_passe_hache';
    }

    public function estAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function estSuspendu(): bool
    {
        return $this->suspendu_le !== null;
    }

    /** Back-office : administrateurs non suspendus seulement. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->estAdmin() && ! $this->estSuspendu();
    }

    public function getFilamentName(): string
    {
        return $this->pseudo;
    }

    public function marquePages(): HasMany
    {
        return $this->hasMany(MarquePage::class);
    }

    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }

    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function recherches(): HasMany
    {
        return $this->hasMany(Recherche::class);
    }

    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class);
    }

    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class, 'auteur_id');
    }
}
