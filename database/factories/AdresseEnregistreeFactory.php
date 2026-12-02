<?php

namespace Database\Factories;

use App\Babel\Adresse;
use App\Models\AdresseEnregistree;
use App\Models\Bibliotheque;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Une adresse de page valide dans les premiers hexagones (toujours sous le dernier).
 *
 * @extends Factory<AdresseEnregistree>
 */
class AdresseEnregistreeFactory extends Factory
{
    protected $model = AdresseEnregistree::class;

    public function definition(): array
    {
        $adresse = new Adresse(
            base_convert((string) fake()->numberBetween(0, 1_000_000), 10, 36),
            fake()->numberBetween(1, 4),
            fake()->numberBetween(1, 5),
            fake()->numberBetween(1, 32),
            fake()->numberBetween(1, 410),
        );

        return [
            'bibliotheque_id' => fn () => Bibliotheque::locale()->id,
            'hexagone' => $adresse->hexagone,
            'mur' => $adresse->mur,
            'etagere' => $adresse->etagere,
            'volume' => $adresse->volume,
            'page' => $adresse->page,
            'empreinte' => $adresse->empreinte(),
            'empreinte_livre' => $adresse->empreinteLivre(),
        ];
    }
}
