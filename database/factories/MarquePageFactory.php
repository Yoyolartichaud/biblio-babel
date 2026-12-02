<?php

namespace Database\Factories;

use App\Models\AdresseEnregistree;
use App\Models\MarquePage;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarquePage> */
class MarquePageFactory extends Factory
{
    protected $model = MarquePage::class;

    public function definition(): array
    {
        return [
            'utilisateur_id' => Utilisateur::factory(),
            'adresse_id' => AdresseEnregistree::factory(),
            'titre' => fake()->optional()->words(3, true),
        ];
    }
}
