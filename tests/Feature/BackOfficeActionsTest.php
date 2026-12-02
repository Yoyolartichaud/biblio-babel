<?php

namespace Tests\Feature;

use App\Filament\Resources\SignalementResource\ListeSignalements;
use App\Filament\Resources\TexteBanniResource\ListeTextesBannis;
use App\Filament\Resources\UtilisateurResource\ListeUtilisateurs;
use App\Models\Annotation;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\Utilisateur;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Les actions du back-office (A2, A3, A4, A5) font bien ce qu'elles annoncent. */
class BackOfficeActionsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Utilisateur::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');
    }

    public function test_suspendre_ferme_les_sessions_puis_retablir(): void
    {
        $membre = Utilisateur::factory()->create();
        $membre->createToken('application-web');

        Livewire::test(ListeUtilisateurs::class)->callAction(TestAction::make('suspendre')->table($membre))->assertHasNoErrors();
        $this->assertTrue($membre->fresh()->estSuspendu());
        $this->assertSame(0, $membre->tokens()->count());

        Livewire::test(ListeUtilisateurs::class)->callAction(TestAction::make('suspendre')->table($membre));
        $this->assertFalse($membre->fresh()->estSuspendu());
    }

    public function test_un_admin_ne_peut_pas_se_suspendre_lui_meme(): void
    {
        Livewire::test(ListeUtilisateurs::class)->assertActionHidden(TestAction::make('suspendre')->table($this->admin));
    }

    public function test_promouvoir_un_membre(): void
    {
        $membre = Utilisateur::factory()->create();

        Livewire::test(ListeUtilisateurs::class)->callAction(TestAction::make('promouvoir')->table($membre));
        $this->assertTrue($membre->fresh()->estAdmin());
    }

    public function test_masquer_puis_retablir_le_contenu_signale(): void
    {
        $annotation = Annotation::factory()->create(['est_publique' => true]);
        $signalement = Signalement::create(['annotation_id' => $annotation->id, 'motif' => 'spam']);

        Livewire::test(ListeSignalements::class)->callAction(TestAction::make('masquer')->table($signalement));
        $this->assertNotNull($annotation->fresh()->masque_le);
        $this->assertSame('traite', $signalement->fresh()->statut);
        $this->assertSame($this->admin->id, $signalement->fresh()->traite_par_id);

        Livewire::test(ListeSignalements::class)
            ->filterTable('statut', 'traite')   // la liste n'affiche par défaut que ceux en attente
            ->callAction(TestAction::make('retablir')->table($signalement));
        $this->assertNull($annotation->fresh()->masque_le);
    }

    public function test_rejeter_un_signalement_ne_touche_pas_au_contenu(): void
    {
        $annotation = Annotation::factory()->create(['est_publique' => true]);
        $signalement = Signalement::create(['annotation_id' => $annotation->id, 'motif' => 'pas d\'accord']);

        Livewire::test(ListeSignalements::class)->callAction(TestAction::make('rejeter')->table($signalement));
        $this->assertSame('rejete', $signalement->fresh()->statut);
        $this->assertNull($annotation->fresh()->masque_le);
    }

    public function test_declarer_un_texte_banni_le_normalise_et_l_applique(): void
    {
        Livewire::test(ListeTextesBannis::class)
            ->callAction('declarer', data: ['texte' => 'texte interdit', 'motif' => 'test'])
            ->assertHasNoFormErrors();

        $banni = TexteBanni::sole();
        $this->assertSame('texte interdit', $banni->texte);
        $this->assertSame(hash('sha256', 'texte interdit'), $banni->empreinte);
        $this->assertSame('applique', $banni->statut);

        Livewire::test(ListeTextesBannis::class)->callAction(TestAction::make('lever')->table($banni));
        $this->assertSame('rejete', $banni->fresh()->statut);
    }

    public function test_declarer_un_texte_vide_ne_cree_rien(): void
    {
        Livewire::test(ListeTextesBannis::class)->callAction('declarer', data: ['texte' => '!!!']);

        $this->assertSame(0, TexteBanni::count());
    }
}
