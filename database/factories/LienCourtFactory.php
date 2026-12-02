<?php

namespace Database\Factories;

use App\Models\AdresseEnregistree;
use App\Models\LienCourt;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Un lien court de visiteur vers une page : il expire obligatoirement. @extends Factory<LienCourt> */
class LienCourtFactory extends Factory
{
    protected $model = LienCourt::class;

    public function definition(): array
    {
        return [
            'slug' => LienCourt::nouveauSlug(),
            'adresse_id' => AdresseEnregistree::factory(),
            'expire_le' => now()->addDays(30),
        ];
    }
}
