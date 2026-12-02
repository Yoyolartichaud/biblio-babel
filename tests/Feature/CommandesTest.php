<?php

namespace Tests\Feature;

use App\Jobs\ConvertirAdressesImportees;
use App\Models\MarquePage;
use App\Models\Utilisateur;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Commandes Artisan (routes/console.php) et tâches planifiées. */
class CommandesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_babel_admin_cree_le_premier_administrateur(): void
    {
        $this->artisan('babel:admin')
            ->expectsQuestion('Pseudo', 'chef')
            ->expectsQuestion('Email', 'chef@example.org')
            ->expectsQuestion('Mot de passe (8 caractères au moins)', 'motdepasse')
            ->assertSuccessful();

        $admin = Utilisateur::where('pseudo', 'chef')->sole();
        $this->assertTrue($admin->estAdmin());
        $this->assertTrue(Hash::check('motdepasse', $admin->mot_de_passe_hache));
    }

    public function test_babel_annuaire_sans_secret_ne_s_annonce_pas(): void
    {
        config(['bibliotheque.annuaire.secret' => '']);

        $this->artisan('babel:annuaire')->expectsOutputToContain('Annonce impossible')->assertSuccessful();
    }

    public function test_babel_convertir_imports_relance_un_job_par_compte(): void
    {
        Queue::fake();
        $membre = Utilisateur::factory()->create();
        MarquePage::factory()->for($membre)->count(2)->create(['a_convertir' => true]);
        MarquePage::factory()->create(['a_convertir' => false]);

        $this->artisan('babel:convertir-imports')->expectsOutput('1 compte(s) à convertir.')->assertSuccessful();

        Queue::assertPushed(ConvertirAdressesImportees::class, 1);
    }

    public function test_les_taches_du_reseau_sont_planifiees(): void
    {
        $commandes = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode("\n");

        foreach (['babel:annuaire', 'babel:controler-pairs', 'babel:relever-bannis', 'babel:revoir-publications', 'babel:convertir-imports'] as $nom) {
            $this->assertStringContainsString($nom, $commandes);
        }
    }
}
