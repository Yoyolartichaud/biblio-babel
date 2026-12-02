<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Règle commune 9 : listes découpées en lots (lot ≥ 1, taille 1 à 50, 20 par défaut). */
class ListesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_decoupage_en_lots(): void
    {
        $membre = Utilisateur::factory()->create();
        Collection::factory()->for($membre)->count(5)->create();
        $this->withToken($membre->createToken('t')->plainTextToken);

        $this->getJson('/api/v1/app/moi/collections')->assertOk()
            ->assertJsonPath('lot', 1)->assertJsonPath('taille', 20)->assertJsonPath('total', 5)->assertJsonCount(5, 'elements');
        $this->getJson('/api/v1/app/moi/collections?lot=2&taille=2')
            ->assertJsonPath('lot', 2)->assertJsonPath('taille', 2)->assertJsonPath('total', 5)->assertJsonCount(2, 'elements');
        $this->getJson('/api/v1/app/moi/collections?lot=3&taille=2')->assertJsonCount(1, 'elements');
        $this->getJson('/api/v1/app/moi/collections?lot=9')->assertJsonPath('total', 5)->assertJsonCount(0, 'elements');
    }

    public function test_lot_et_taille_hors_bornes(): void
    {
        $this->withToken(Utilisateur::factory()->create()->createToken('t')->plainTextToken);

        foreach (['lot=0' => 'lot', 'lot=-1' => 'lot', 'lot=abc' => 'lot', 'taille=0' => 'taille', 'taille=51' => 'taille', 'taille=2.5' => 'taille'] as $requete => $champ) {
            $this->getJson("/api/v1/app/moi/collections?$requete")->assertStatus(422)
                ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER')->assertJsonPath('erreurs.0.champ', $champ);
        }
    }

    public function test_les_plus_recentes_d_abord(): void
    {
        $membre = Utilisateur::factory()->create();
        $ancienne = Collection::factory()->for($membre)->create(['nom' => 'ancienne']);
        $ancienne->forceFill(['maj_le' => now()->subDay()])->saveQuietly();
        Collection::factory()->for($membre)->create(['nom' => 'récente']);
        $this->withToken($membre->createToken('t')->plainTextToken);

        $this->getJson('/api/v1/app/moi/collections')->assertJsonPath('elements.0.nom', 'récente')->assertJsonPath('elements.1.nom', 'ancienne');
    }
}
