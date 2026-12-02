<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Policies (app/Policies) : seul l'auteur voit, modifie ou supprime sa ressource.
 * Pour un autre membre, le contrat veut un 404, jamais un 403.
 */
class AutorisationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_la_ressource_d_un_autre_membre_repond_404(): void
    {
        $auteur = Utilisateur::factory()->create();
        $intrus = Utilisateur::factory()->create();
        $collection = Collection::factory()->for($auteur)->avecPages(2)->create();
        $annotation = Annotation::factory()->for($auteur)->create();
        $marquePage = MarquePage::factory()->for($auteur)->create();
        $lien = LienCourt::factory()->create(['utilisateur_id' => $auteur->id, 'expire_le' => null]);
        $recherche = Recherche::create(['utilisateur_id' => $auteur->id, 'texte' => 'abc', 'mode' => 'exact', 'portee' => 'locale']);

        $this->withToken($intrus->createToken('t')->plainTextToken);
        $this->getJson("/api/v1/app/moi/collections/{$collection->id}")->assertStatus(404)->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');
        $this->deleteJson("/api/v1/app/moi/collections/{$collection->id}/pages/1")->assertStatus(404);
        $this->patchJson("/api/v1/app/moi/annotations/{$annotation->id}", ['contenu' => 'piraté'])->assertStatus(404);
        $this->deleteJson("/api/v1/app/moi/marque-pages/{$marquePage->id}")->assertStatus(404);
        $this->deleteJson("/api/v1/app/moi/liens-courts/{$lien->slug}")->assertStatus(404);
        $this->deleteJson("/api/v1/app/moi/recherches/{$recherche->id}")->assertStatus(404);

        $this->assertDatabaseHas('annotations', ['id' => $annotation->id, 'contenu' => $annotation->contenu]);
        $this->assertSame(2, $collection->pages()->count());

        // L'auteur, lui, y a accès.
        $this->app['auth']->forgetGuards();
        $this->withToken($auteur->createToken('t')->plainTextToken);
        $this->getJson("/api/v1/app/moi/collections/{$collection->id}")->assertOk()->assertJsonCount(2, 'pages');
        $this->deleteJson("/api/v1/app/moi/liens-courts/{$lien->slug}")->assertNoContent();
    }

    public function test_cors_pour_l_application_angular(): void
    {
        $this->withHeaders(['Origin' => 'http://localhost:4200', 'Access-Control-Request-Method' => 'POST'])
            ->options('/api/v1/app/auth/connexion')
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }
}
