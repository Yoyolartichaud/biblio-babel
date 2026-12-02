<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\Collection;
use App\Models\Reglage;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Les FormRequests (app/Http/Requests) : format d'erreur du contrat, ordre des contrôles
 * (403 / 404 avant 422), un champ au moins sur les PATCH, limites de longueur.
 */
class ValidationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function connecter(Utilisateur $membre): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($membre->createToken('t')->plainTextToken);
    }

    private function assertParametre(TestResponse $r, string $champ): void
    {
        $r->assertStatus(422)
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER')
            ->assertJsonPath('erreurs.0.champ', $champ);
    }

    public function test_une_erreur_par_champ_fautif(): void
    {
        $r = $this->postJson('/api/v1/app/auth/inscription', ['pseudo' => str_repeat('p', 31), 'email' => 'pas-un-email'])
            ->assertStatus(422);

        $champs = collect($r->json('erreurs'))->pluck('champ')->sort()->values()->all();
        $this->assertSame(['email', 'mot_de_passe', 'pseudo'], $champs);
        $this->assertSame('Le pseudo fait au plus 30 caractères.', collect($r->json('erreurs'))->firstWhere('champ', 'pseudo')['message']);
    }

    public function test_inscriptions_fermees_repondent_403_avant_la_validation(): void
    {
        Reglage::ecrire(Reglage::INSCRIPTIONS, '0');

        $this->postJson('/api/v1/app/auth/inscription', [])   // corps vide : pas de 422
            ->assertStatus(403)->assertJsonPath('erreurs.0.code', 'ERR_REGISTRATION_CLOSED');
    }

    public function test_la_ressource_d_un_autre_repond_404_meme_si_le_corps_est_faux(): void
    {
        $auteur = Utilisateur::factory()->create();
        $collection = Collection::factory()->for($auteur)->create();
        $annotation = Annotation::factory()->for($auteur)->create();
        $this->connecter(Utilisateur::factory()->create());

        $this->patchJson("/api/v1/app/moi/collections/{$collection->id}", ['nom' => ''])
            ->assertStatus(404)->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');
        $this->patchJson("/api/v1/app/moi/annotations/{$annotation->id}", ['contenu' => str_repeat('a', 5000)])
            ->assertStatus(404);
        $this->patchJson('/api/v1/app/moi/collections/abc', [])->assertStatus(404);
    }

    public function test_un_patch_vide_est_refuse(): void
    {
        $membre = Utilisateur::factory()->create();
        $collection = Collection::factory()->for($membre)->create();
        $annotation = Annotation::factory()->for($membre)->create();
        $this->connecter($membre);

        $this->assertParametre($this->patchJson("/api/v1/app/moi/collections/{$collection->id}", []), 'nom');
        $this->assertParametre($this->patchJson("/api/v1/app/moi/annotations/{$annotation->id}", []), 'contenu');
        $this->assertParametre($this->patchJson('/api/v1/app/moi', ['mot_de_passe_actuel' => 'x']), 'pseudo');

        // Un seul champ suffit.
        $this->patchJson("/api/v1/app/moi/collections/{$collection->id}", ['est_publique' => true])
            ->assertOk()->assertJsonPath('est_publique', true);
    }

    public function test_limites_des_champs(): void
    {
        $membre = Utilisateur::factory()->create();
        $this->connecter($membre);

        $this->assertParametre($this->postJson('/api/v1/app/moi/collections', ['nom' => str_repeat('n', 101)]), 'nom');
        $this->assertParametre($this->postJson('/api/v1/app/moi/collections', ['nom' => 'ok', 'est_publique' => 'oui']), 'est_publique');
        $this->postJson('/api/v1/app/moi/collections', ['nom' => 'ok', 'description' => null])
            ->assertCreated()->assertJsonPath('description', '');

        $page = '0-w1-s1-v1:1';
        $this->assertParametre($this->postJson('/api/v1/app/moi/annotations', [
            'adresse' => $page, 'contenu' => str_repeat('a', Annotation::LONGUEUR_MAX + 1), 'est_publique' => false,
        ]), 'contenu');
        $this->postJson('/api/v1/app/moi/annotations', [
            'adresse' => $page, 'contenu' => str_repeat('a', Annotation::LONGUEUR_MAX), 'est_publique' => false,
        ])->assertCreated();

        $this->assertParametre($this->putJson("/api/v1/app/pages/$page/vote", ['valeur' => 2]), 'valeur');
        $this->assertParametre($this->putJson("/api/v1/app/pages/$page/vote", []), 'valeur');
        $this->putJson("/api/v1/app/pages/$page/vote", ['valeur' => -1])->assertOk();
    }

    public function test_signalement_mal_forme(): void
    {
        $this->assertParametre($this->postJson('/api/v1/app/signalements', [
            'cible' => ['type' => 'page', 'id' => '1'], 'motif' => 'spam',
        ]), 'cible.type');
        $this->assertParametre($this->postJson('/api/v1/app/signalements', [
            'cible' => ['type' => 'annotation', 'id' => '1'], 'motif' => str_repeat('m', 501),
        ]), 'motif');
    }
}
