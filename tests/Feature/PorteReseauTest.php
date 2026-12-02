<?php

namespace Tests\Feature;

use App\Models\Bibliotheque;
use App\Models\Reglage;
use App\Models\TexteBanni;
use App\Services\Moderation;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** La porte réseau (/api/v1), route par route, contre openapi.yaml. */
class PorteReseauTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_identite_publie_l_empreinte_jamais_la_cle(): void
    {
        $r = $this->getJson('/api/v1/identite')->assertOk();
        $this->assertSame(['identifiant', 'nom', 'description', 'empreinte_cle', 'algorithme', 'contrat', 'application_web'], array_keys($r->json()));
        $r->assertJsonPath('identifiant', 'test-locale')
            ->assertJsonPath('empreinte_cle', app(Moteur::class)->empreinte())
            ->assertJsonPath('algorithme', 'babel-moteur/v1')
            ->assertJsonPath('contrat', '1.1.0');
        $this->assertStringNotContainsString(substr((string) config('babel.cle'), 7, 20), $r->getContent());
    }

    public function test_lire_une_page(): void
    {
        $r = $this->getJson('/api/v1/pages/0-w1-s1-v1:1')->assertOk();
        $this->assertSame(['bibliotheque', 'adresse', 'texte'], array_keys($r->json()));
        $this->assertMatchesRegularExpression('/\A[a-z ,.]{3200}\z/', $r->json('texte'));
    }

    public function test_erreurs_d_adresse_422_ou_404(): void
    {
        $this->getJson('/api/v1/pages/0-w04-s1-v1:1')->assertStatus(422)
            ->assertExactJson(['erreurs' => [[
                'code' => 'ERR_INVALID_ADDRESS_SYNTAX', 'champ' => 'mur',
                'message' => 'Le mur doit être un nombre décimal sans zéro de tête ni signe.',
            ]]]);
        $this->getJson('/api/v1/pages/0-w1-s1-v33:1')->assertStatus(404)->assertJsonPath('erreurs.0.code', 'ERR_OUT_OF_BOUNDS');
        $this->getJson('/api/v1/pages/ABC-w9-s1-v1:1')->assertStatus(422)->assertJsonCount(2, 'erreurs');
        $this->getJson('/api/v1/pages/0-w1-s1-v1')->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'page');
    }

    public function test_lectures_garde_l_ordre_et_isole_les_erreurs(): void
    {
        $r = $this->postJson('/api/v1/lectures', ['adresses' => ['0-w1-s1-v1:1', '0-w1-s1-v33:1']])->assertOk();
        $r->assertJsonPath('elements.0.erreurs', null)
            ->assertJsonPath('elements.1.texte', null)
            ->assertJsonPath('elements.1.erreurs.0.code', 'ERR_OUT_OF_BOUNDS');
        $this->assertSame(3200, strlen($r->json('elements.0.texte')));

        $this->postJson('/api/v1/lectures', ['adresses' => array_fill(0, 51, '0-w1-s1-v1:1')])
            ->assertStatus(422)->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER')->assertJsonPath('erreurs.0.champ', 'adresses');
    }

    public function test_recherche_normalise_et_redonne_la_meme_adresse(): void
    {
        $r1 = $this->postJson('/api/v1/recherches', ['texte' => "Où est passé l'été ?", 'mode' => 'bruit'])->assertOk();
        $this->assertSame(['bibliotheque', 'texte_normalise', 'mode', 'adresse'], array_keys($r1->json()));
        $r1->assertJsonPath('texte_normalise', 'ou est passe l ete');
        $r2 = $this->postJson('/api/v1/recherches', ['texte' => 'ou est passe l ete', 'mode' => 'bruit']);
        $this->assertSame($r1->json('adresse'), $r2->json('adresse'));
        $this->assertStringContainsString('ou est passe l ete', app(Moteur::class)->lire($r1->json('adresse')));
    }

    public function test_recherche_controle_mode_puis_vide_puis_longueur(): void
    {
        $code = fn (array $corps) => $this->postJson('/api/v1/recherches', $corps)->assertStatus(422)->json('erreurs.0.code');
        $this->assertSame('ERR_UNKNOWN_MODE', $code(['texte' => '']));                       // mode absent d'abord
        $this->assertSame('ERR_UNKNOWN_MODE', $code(['texte' => 'abc', 'mode' => 'Exact'])); // la casse compte
        $this->assertSame('ERR_EMPTY_QUERY', $code(['mode' => 'exact']));                    // texte absent
        $this->assertSame('ERR_EMPTY_QUERY', $code(['texte' => '?!', 'mode' => 'exact']));
        $this->assertSame('ERR_TEXT_TOO_LONG', $code(['texte' => str_repeat('a', 3201), 'mode' => 'exact']));
        $this->assertSame('ERR_INVALID_PAGE_LENGTH', $code(['texte' => 'abc', 'mode' => 'page']));
    }

    public function test_mode_page_garde_les_espaces_en_bord(): void
    {
        $texte = app(Moteur::class)->lire('0-w1-s1-v1:7');
        $texte[0] = ' ';
        $texte[3199] = ' ';
        $adresse = app(Moteur::class)->chercher($texte, 'page');
        $this->postJson('/api/v1/recherches', ['texte' => $texte, 'mode' => 'page'])->assertOk()->assertJsonPath('adresse', $adresse);
    }

    public function test_collections_publiques_et_detail(): void
    {
        $liste = $this->getJson('/api/v1/collections')->assertOk()
            ->assertJsonPath('lot', 1)->assertJsonPath('taille', 20)->assertJsonPath('total', 1);
        $this->assertSame(['id', 'nom', 'description', 'nombre_pages', 'maj_le'], array_keys($liste->json('elements.0')));
        $id = $liste->json('elements.0.id');
        $this->assertIsString($id);

        $this->getJson("/api/v1/collections/{$id}")->assertOk()
            ->assertJsonPath('pages.0', ['position' => 1, 'bibliotheque' => 'test-locale', 'adresse' => '0-w1-s1-v1:1']);
        $this->getJson('/api/v1/collections/999')->assertStatus(404)->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');
        $this->getJson('/api/v1/collections?taille=51')->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'taille');
    }

    public function test_une_page_bannie_est_retiree_de_la_collection(): void
    {
        $texte = substr(app(Moteur::class)->lire('0-w1-s1-v1:2'), 100, 30);
        app(Moderation::class)->declarer($texte, 'test');

        $id = $this->getJson('/api/v1/collections')->json('elements.0.id');
        $this->getJson("/api/v1/collections/{$id}")->assertJsonCount(1, 'pages')
            ->assertJsonPath('nombre_pages', 1)->assertJsonPath('pages.0.position', 1);
    }

    public function test_textes_bannis_exigent_le_jeton_reseau(): void
    {
        $this->getJson('/api/v1/textes-bannis')->assertStatus(401)
            ->assertHeader('WWW-Authenticate', 'Bearer')->assertJsonPath('erreurs.0.code', 'ERR_INVALID_NETWORK_TOKEN');
        $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer faux'])->assertStatus(401);

        app(Moderation::class)->declarer('Texte INTERDIT', 'motif');
        TexteBanni::create(['texte' => 'venu d ailleurs', 'empreinte' => hash('sha256', 'venu d ailleurs'),
            'origine_id' => Bibliotheque::create(['identifiant' => 'voisine', 'nom' => 'Voisine'])->id, 'statut' => 'applique']);

        $r = $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer jeton-reseau-de-test'])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'elements') // un texte venu d'un pair n'est jamais republié
            ->assertJsonPath('elements.0.texte', 'texte interdit')
            ->assertJsonPath('elements.0.empreinte', hash('sha256', 'texte interdit'));
        $this->assertSame(['texte', 'empreinte', 'motif', 'banni_le'], array_keys($r->json('elements.0')));
    }

    public function test_quota_429_avec_retry_after(): void
    {
        Reglage::ecrire(Reglage::QUOTA_API, '60');
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/identite');
        }
        $this->getJson('/api/v1/identite')->assertStatus(429)
            ->assertHeader('Retry-After')->assertJsonPath('erreurs.0.code', 'ERR_TOO_MANY_REQUESTS');
    }

    public function test_route_inconnue_en_json(): void
    {
        $this->getJson('/api/v1/nexiste-pas')->assertStatus(404)->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');
    }
}
