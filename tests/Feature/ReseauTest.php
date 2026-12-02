<?php

namespace Tests\Feature;

use App\Events\RechercheTerminee;
use App\Events\ResultatPair;
use App\Jobs\ConvertirAdressesImportees;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\TexteBanni;
use App\Models\Utilisateur;
use App\Services\Lecteur;
use App\Services\Reseau;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Le réseau, avec des pairs simulés (Http::fake) : personne n'écrit chez personne. */
class ReseauTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const ID = '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f';

    private function pair(string $id = 'voisine', string $etat = 'en_ligne'): Bibliotheque
    {
        return Bibliotheque::create(['identifiant' => $id, 'nom' => ucfirst($id), 'url_actuelle' => "https://{$id}.test", 'etat' => $etat]);
    }

    public function test_recherche_reseau_publie_resultats_puis_terminee(): void
    {
        Event::fake([ResultatPair::class, RechercheTerminee::class]);
        $this->pair('alpha');
        $this->pair('beta');
        $this->pair('gamma', 'hors_ligne');
        Http::fake([
            'alpha.test/*' => Http::response(['bibliotheque' => 'alpha', 'texte_normalise' => 'l ete', 'mode' => 'exact', 'adresse' => 'abc-w1-s2-v3:4']),
            'beta.test/*' => Http::response(['erreurs' => []], 429),
        ]);

        $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => self::ID, 'texte' => "L'été", 'mode' => 'exact'])
            ->assertStatus(202)->assertJsonPath('interroges', ['alpha', 'beta'])->assertJsonPath('absents', ['gamma']);

        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/v1/recherches') && $r['texte'] === 'l ete');
        Event::assertDispatched(ResultatPair::class, fn ($e) => $e->resultat['statut'] === 'trouve' && $e->resultat['adresse'] === 'abc-w1-s2-v3:4');
        Event::assertDispatched(ResultatPair::class, fn ($e) => $e->resultat['statut'] === 'occupe');
        Event::assertDispatched(RechercheTerminee::class, fn ($e) => $e->ontRepondu === 1 && $e->absents === ['beta', 'gamma']);

        $this->getJson('/api/v1/app/recherches-reseau/'.self::ID)->assertJsonPath('etat', 'terminee')->assertJsonCount(2, 'resultats');
        $this->assertSame(0, Bibliotheque::where('identifiant', 'beta')->value('echecs_consecutifs')); // 429 : pas un échec
    }

    public function test_reponse_hors_contrat_et_trois_echecs_mettent_hors_ligne(): void
    {
        Event::fake([ResultatPair::class, RechercheTerminee::class]);
        $pair = $this->pair();
        Http::fake(['voisine.test/*' => Http::response(['adresse' => 'W04-pas-une-adresse'])]);

        foreach (['3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e51', '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e52', '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e53'] as $id) {
            $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $id, 'texte' => 'abc', 'mode' => 'exact']);
        }
        Event::assertDispatched(ResultatPair::class, fn ($e) => $e->resultat['statut'] === 'sans_reponse');
        $this->assertSame('hors_ligne', $pair->fresh()->etat);
    }

    public function test_lire_une_page_chez_un_pair_et_erreurs_502_503(): void
    {
        $this->pair();
        $texte = str_repeat('q', Moteur::LONGUEUR_PAGE);
        Http::fake(['voisine.test/api/v1/pages/*' => Http::sequence()
            ->push(['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'texte' => $texte])
            ->push(['texte' => 'trop court'])
            ->push(['erreurs' => []], 429, ['Retry-After' => '7'])]);

        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')->assertOk()->assertJsonPath('texte', $texte);
        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')->assertStatus(502)->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');
        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')->assertStatus(503)
            ->assertHeader('Retry-After', '7')->assertJsonPath('erreurs.0.code', 'ERR_PEER_BUSY');
        // Une adresse mal écrite est refusée avant tout appel réseau.
        $this->getJson('/api/v1/app/pages/0-w04-s1-v1:1?bibliotheque=voisine')->assertStatus(422);
    }

    public function test_collections_d_un_pair_filtrees_contre_nos_textes_bannis(): void
    {
        $this->pair();
        $propre = str_repeat('a', Moteur::LONGUEUR_PAGE);
        $sale = str_repeat('b', 1000).'texte interdit'.str_repeat('b', 2186);
        TexteBanni::create(['texte' => 'texte interdit', 'empreinte' => hash('sha256', 'texte interdit'),
            'origine_id' => Bibliotheque::locale()->id, 'statut' => 'applique']);
        Http::fake([
            'voisine.test/api/v1/collections/5' => Http::response(['id' => '5', 'nom' => 'Chez elle', 'description' => '', 'nombre_pages' => 2,
                'maj_le' => '2026-11-20T14:05:00+01:00', 'pages' => [
                    ['position' => 1, 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1'],
                    ['position' => 2, 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:2'],
                ]]),
            'voisine.test/api/v1/lectures' => Http::response(['bibliotheque' => 'voisine', 'elements' => [
                ['adresse' => '0-w1-s1-v1:1', 'texte' => $propre, 'erreurs' => null],
                ['adresse' => '0-w1-s1-v1:2', 'texte' => $sale, 'erreurs' => null],
            ]]),
        ]);

        $this->getJson('/api/v1/app/bibliotheques/voisine/collections/5')->assertOk()
            ->assertJsonPath('nombre_pages', 1)->assertJsonPath('pages.0.adresse', '0-w1-s1-v1:1');
    }

    public function test_controle_des_pairs_detecte_un_changement_de_cle(): void
    {
        $pair = $this->pair();
        $pair->update(['empreinte_cle' => str_repeat('a', 64)]);
        Http::fake(['voisine.test/*' => Http::response(['identifiant' => 'voisine', 'nom' => 'La voisine', 'description' => '',
            'empreinte_cle' => str_repeat('b', 64), 'algorithme' => 'babel-moteur/v1', 'contrat' => '1.1.0', 'application_web' => null])]);

        app(Reseau::class)->controlerPairs();

        $pair->refresh();
        $this->assertNotNull($pair->cle_changee_le);
        $this->assertSame(str_repeat('b', 64), $pair->empreinte_cle);
        $this->getJson('/api/v1/app/bibliotheques')->assertJsonPath('elements.1.cle_changee_le', $pair->cle_changee_le->toIso8601String());
    }

    public function test_annonce_a_l_annuaire(): void
    {
        config(['bibliotheque.annuaire.secret' => 'secret', 'bibliotheque.annuaire.url' => 'https://annuaire.test']);
        Http::fake(['annuaire.test/api/v1/annonce' => Http::response([
            'bibliotheque' => ['identifiant' => 'test-locale'],
            'pairs' => [['identifiant' => 'babel-nord', 'nom' => 'Babel Nord', 'url' => 'https://nord.test', 'empreinte_cle' => str_repeat('c', 64),
                'contrat' => '1.1.0', 'en_ligne' => true, 'derniere_annonce_le' => '2026-12-01T09:13:12Z']],
            'annonce_suivante_s' => 300, 'avertissements' => [],
        ])]);

        $this->assertSame(1, app(Reseau::class)->annoncer());
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer secret') && $r['url'] === rtrim(config('app.url'), '/'));
        $this->assertDatabaseHas('bibliotheques', ['identifiant' => 'babel-nord', 'url_actuelle' => 'https://nord.test', 'etat' => 'en_ligne']);
    }

    public function test_textes_bannis_des_pairs_arrivent_proposes(): void
    {
        $this->pair();
        Http::fake(['voisine.test/*' => Http::response(['elements' => [['texte' => 'texte interdit', 'empreinte' => hash('sha256', 'texte interdit'),
            'motif' => 'test', 'banni_le' => '2026-11-20T14:05:00+01:00']]])]);

        $this->assertSame(1, app(Reseau::class)->releverTextesBannis());
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer jeton-reseau-de-test'));
        $this->assertSame('propose', TexteBanni::firstOrFail()->statut);
        $this->assertSame('texte interdit', TexteBanni::firstOrFail()->texte);
    }

    public function test_conversion_d_un_import_par_le_mode_page(): void
    {
        $membre = Utilisateur::create(['pseudo' => 'm', 'email' => 'm@example.org', 'mot_de_passe_hache' => Hash::make('motdepasse')]);
        $jeton = $membre->createToken('t')->plainTextToken;
        $export = ['format' => 'babel-export/v1', 'exporte_le' => '2026-11-20T14:05:00+01:00', 'bibliotheque' => 'ancienne',
            'profil' => ['pseudo' => 'm', 'email' => 'm@example.org', 'cree_le' => '2026-11-01T10:00:00+01:00'],
            'marque_pages' => [['bibliotheque' => 'ancienne', 'adresse' => 'zz-w1-s1-v1:7', 'titre' => 'Souvenir', 'cree_le' => '2026-11-02T10:00:00+01:00']],
            'collections' => [], 'annotations' => [], 'votes' => [], 'recherches' => [], 'liens_courts' => []];

        Queue::fake();
        $this->withHeader('Authorization', "Bearer $jeton")->postJson('/api/v1/app/moi/import', $export)
            ->assertStatus(202)->assertJsonPath('a_convertir', 1);
        $this->getJson('/api/v1/app/moi/import')->assertJsonPath('a_convertir', 1);
        $this->getJson('/api/v1/app/moi/marque-pages')->assertJsonPath('elements.0.a_convertir', true)
            ->assertJsonPath('elements.0.bibliotheque', 'ancienne');

        // L'ancienne bibliothèque répond : la page lue là-bas est retrouvée ici en mode page.
        Bibliotheque::where('identifiant', 'ancienne')->update(['url_actuelle' => 'https://ancienne.test']);
        $texte = str_repeat('q', Moteur::LONGUEUR_PAGE);
        Http::fake(['ancienne.test/api/v1/lectures' => Http::response(['bibliotheque' => 'ancienne',
            'elements' => [['adresse' => 'zz-w1-s1-v1:7', 'texte' => $texte, 'erreurs' => null]]])]);
        (new ConvertirAdressesImportees($membre->id))->handle(app(Moteur::class), app(Lecteur::class));

        $mp = MarquePage::with('adresse.bibliotheque')->firstOrFail();
        $this->assertTrue($mp->adresse->bibliotheque->est_locale);
        $this->assertFalse($mp->a_convertir);
        $this->assertSame($texte, app(Moteur::class)->lire($mp->adresse->texte()));
        $this->getJson('/api/v1/app/moi/import')->assertJsonPath('a_convertir', 0);
    }

    public function test_une_reponse_de_pair_hors_schema_est_un_echec(): void
    {
        $pair = $this->pair();
        // Un champ en trop, un texte non normalisé : le schéma du contrat refuse les deux.
        Http::fake([
            'voisine.test/api/v1/textes-bannis' => Http::response(['elements' => [['texte' => 'Texte Interdit',
                'empreinte' => str_repeat('d', 64), 'motif' => null, 'banni_le' => '2026-11-20T14:05:00+01:00']]]),
            'voisine.test/api/v1/pages-populaires*' => Http::response(['elements' => [], 'bonus' => true]),
        ]);

        $this->assertSame(0, app(Reseau::class)->releverTextesBannis());
        $this->getJson('/api/v1/app/bibliotheques/voisine/pages-populaires')->assertStatus(502)
            ->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');
        $this->assertSame(2, $pair->fresh()->echecs_consecutifs);
        $this->assertDatabaseCount('textes_bannis', 0);
    }
}
