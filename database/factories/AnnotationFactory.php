<?php

namespace Database\Factories;

use App\Models\AdresseEnregistree;
use App\Models\Annotation;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Annotation> */
class AnnotationFactory extends Factory
{
    protected $model = Annotation::class;

    public function definition(): array
    {
        return [
            'utilisateur_id' => Utilisateur::factory(),
            'adresse_id' => AdresseEnregistree::factory(),
            'contenu' => fake()->paragraph(),
            'est_publique' => false,
        ];
    }

    public function publique(): static
    {
        return $this->state(['est_publique' => true]);
    }
}
