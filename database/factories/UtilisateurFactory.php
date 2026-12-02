<?php

namespace Database\Factories;

use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<Utilisateur> */
class UtilisateurFactory extends Factory
{
    protected $model = Utilisateur::class;

    /** Mot de passe de tous les comptes fabriqués (tests et démonstration uniquement). */
    public const MOT_DE_PASSE = 'motdepasse';

    public function definition(): array
    {
        return [
            'pseudo' => mb_substr(fake()->unique()->userName(), 0, 30),
            'email' => fake()->unique()->safeEmail(),
            'mot_de_passe_hache' => Hash::make(self::MOT_DE_PASSE),
            'role' => 'membre',
        ];
    }

    public function admin(): static
    {
        return $this->state(['role' => 'admin']);
    }

    public function suspendu(): static
    {
        return $this->state(['suspendu_le' => now()]);
    }
}
