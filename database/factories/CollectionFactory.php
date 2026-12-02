<?php

namespace Database\Factories;

use App\Models\AdresseEnregistree;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Collection> */
class CollectionFactory extends Factory
{
    protected $model = Collection::class;

    public function definition(): array
    {
        return [
            'utilisateur_id' => Utilisateur::factory(),
            'nom' => mb_substr(ucfirst(fake()->words(3, true)), 0, 100),
            'description' => fake()->sentence(),
            'est_publique' => false,
        ];
    }

    public function publique(): static
    {
        return $this->state(['est_publique' => true]);
    }

    /** Ajoute $n pages, positions 1 à $n. */
    public function avecPages(int $n = 3): static
    {
        return $this->afterCreating(function (Collection $c) use ($n) {
            foreach (range(1, $n) as $position) {
                CollectionPage::create([
                    'collection_id' => $c->id,
                    'position' => $position,
                    'adresse_id' => AdresseEnregistree::factory()->create()->id,
                ]);
            }
        });
    }
}
