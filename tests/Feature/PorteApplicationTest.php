<?php

namespace Tests\Feature;

use App\Babel\Bibliotheque;
use App\Models\Annotation;
use App\Models\LienCourt;
use App\Models\Reglage;
use App\Models\Utilisateur;
use App\Services\Moderation;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** La porte application (/api/v1/app), parcours visiteur et membre, contre openapi.yaml. */
class PorteApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /** @return array{0: string, 1: array} jeton et utilisateur */
    private function inscrire(string $pseudo = 'lecteur'): array
    {
        $r = $this->postJson('/api/v1/app/auth/inscription', [
            'pseudo' => $pseudo, 'email' => "$pseudo@example.org", 'mot_de_passe' => 'motdepasse',
        ])->assertCreated();

        return [$r->json('jeton'), $r->json('utilisateur')];
    }

    /** Oublie le jeton : les requêtes suivantes sont celles d'un visiteur. */
    private function visiteur(): void
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    private function avec(string $jeton): self
    {
        return $this->withHeader('Authorization', "Bearer $jeton");
    }

    public function test_infos_et_bibliotheques(): void
    {
        $r = $this->getJson('/api/v1/app/infos')->assertOk()
            ->assertJsonPath('constantes.dernier_hexagone', gmp_strval(Bibliotheque::hexagoneMax(), 36))
            ->assertJsonPath('limites.pseudo_max', 30)
            ->assertJsonPath('reseau.delai_pair_ms', 2000);
        $this->assertSame(['identifiant', 'nom', 'description', 'empreinte_cle', 'algorithme', 'contrat', 'application_web',
            'inscriptions_ouvertes', 'constantes', 'limites', 'reseau', 'temps_reel'], array_keys($r->json()));

        $this->getJson('/api/v1/app/bibliotheques')->assertOk()
            ->assertJsonPath('elements.0.est_locale', true)->assertJsonPath('elements.0.etat', 'en_ligne');
        $this->getJson('/api/v1/app/bibliotheques/inconnue/collections')->assertStatus(404)
            ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');
    }

    public function test_inscription_connexion_session_et_deconnexion(): void
    {
        [$jeton, $u] = $this->inscrire();
        $this->assertSame(['id', 'pseudo', 'email', 'role', 'cree_le'], array_keys($u));
        $this->assertIsString($u['id']);

        $this->postJson('/api/v1/app/auth/inscription', ['pseudo' => 'autre', 'email' => 'lecteur@example.org', 'mot_de_passe' => 'motdepasse'])
            ->assertStatus(409)->assertJsonPath('erreurs.0.champ', 'email');
        $this->postJson('/api/v1/app/auth/inscription', ['pseudo' => '', 'email' => 'pas-un-email', 'mot_de_passe' => 'court'])
            ->assertStatus(422)->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER')->assertJsonCount(3, 'erreurs');

        $this->postJson('/api/v1/app/auth/connexion', ['email' => 'lecteur@example.org', 'mot_de_passe' => 'faux-mot-de-passe'])
            ->assertStatus(401)->assertJsonPath('erreurs.0.code', 'ERR_INVALID_CREDENTIALS');
        $this->postJson('/api/v1/app/auth/connexion', ['email' => 'lecteur@example.org', 'mot_de_passe' => 'motdepasse'])
            ->assertOk()->assertJsonPath('type', 'Bearer');

        $this->getJson('/api/v1/app/moi')->assertStatus(401)->assertJsonPath('erreurs.0.code', 'ERR_UNAUTHENTICATED');
        $this->avec($jeton)->getJson('/api/v1/app/moi')->assertOk()->assertJsonPath('pseudo', 'lecteur');
        $this->avec($jeton)->postJson('/api/v1/app/auth/deconnexion')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->avec($jeton)->getJson('/api/v1/app/moi')->assertStatus(401);
    }

    public function test_inscriptions_fermees_et_compte_suspendu(): void
    {
        [$jeton] = $this->inscrire();
        Utilisateur::where('pseudo', 'lecteur')->update(['suspendu_le' => now()]);
        $this->avec($jeton)->getJson('/api/v1/app/moi')->assertStatus(403)->assertJsonPath('erreurs.0.code', 'ERR_ACCOUNT_SUSPENDED');
        $this->postJson('/api/v1/app/auth/connexion', ['email' => 'lecteur@example.org', 'mot_de_passe' => 'motdepasse'])->assertStatus(403);

        Reglage::ecrire(Reglage::INSCRIPTIONS, '0');
        $this->postJson('/api/v1/app/auth/inscription', ['pseudo' => 'x', 'email' => 'x@example.org', 'mot_de_passe' => 'motdepasse'])
            ->assertStatus(403)->assertJsonPath('erreurs.0.code', 'ERR_REGISTRATION_CLOSED');
    }

    public function test_page_lue_votes_et_marque_page(): void
    {
        [$jeton] = $this->inscrire();
        $this->getJson('/api/v1/app/hasard')->assertOk()->assertJsonStructure(['bibliotheque', 'adresse']);

        $page = $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->assertOk()
            ->assertJsonPath('adresse_livre', '0-w1-s1-v1')->assertJsonPath('mon_vote', null)->assertJsonPath('marque_page', null);
        $this->assertSame(['bibliotheque', 'adresse', 'adresse_livre', 'texte', 'score', 'mon_vote', 'marque_page', 'annotations'], array_keys($page->json()));
        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=inconnue')->assertStatus(404)->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');

        $this->avec($jeton)->putJson('/api/v1/app/pages/0-w1-s1-v1:1/vote', ['valeur' => 1])->assertOk()
            ->assertJsonPath('mon_vote', 1)->assertJsonPath('score', 1);
        $mp = $this->avec($jeton)->postJson('/api/v1/app/moi/marque-pages', ['adresse' => '0-w1-s1-v1:1', 'titre' => 'Début'])->assertCreated();
        $this->assertSame(['id', 'bibliotheque', 'adresse', 'titre', 'a_convertir', 'cree_le'], array_keys($mp->json()));
        $this->avec($jeton)->postJson('/api/v1/app/moi/marque-pages', ['adresse' => '0-w1-s1-v1:1'])
            ->assertStatus(409)->assertJsonPath('erreurs.0.code', 'ERR_ALREADY_EXISTS');
        $this->avec($jeton)->postJson('/api/v1/app/moi/marque-pages', ['adresse' => '0-w1-s1-v1'])->assertStatus(422);

        $this->avec($jeton)->getJson('/api/v1/app/pages/0-w1-s1-v1:1')
            ->assertJsonPath('score', 2)->assertJsonPath('mon_vote', 1)->assertJsonPath('marque_page.titre', 'Début');
        $this->avec($jeton)->getJson('/api/v1/app/moi/marque-pages?livre=0-w1-s1-v1')->assertJsonPath('total', 1);
        $this->avec($jeton)->patchJson('/api/v1/app/moi/marque-pages/'.$mp->json('id'), ['titre' => null])->assertJsonPath('titre', null);
        $this->avec($jeton)->deleteJson('/api/v1/app/pages/0-w1-s1-v1:1/vote')->assertJsonPath('mon_vote', null);
        $this->avec($jeton)->getJson('/api/v1/app/moi/votes')->assertJsonPath('total', 0);
    }

    public function test_collections_du_membre_ordonnees(): void
    {
        [$jeton] = $this->inscrire();
        $c = $this->avec($jeton)->postJson('/api/v1/app/moi/collections', ['nom' => 'Parcours'])->assertCreated()
            ->assertJsonPath('est_publique', false)->assertJsonPath('description', '');
        $id = $c->json('id');
        $base = "/api/v1/app/moi/collections/$id/pages";

        $this->avec($jeton)->postJson($base, ['adresse' => '0-w1-s1-v1:2']);
        $this->avec($jeton)->postJson($base, ['adresse' => '0-w1-s1-v1:3']);
        $r = $this->avec($jeton)->postJson($base, ['adresse' => '0-w1-s1-v1:1', 'position' => 1])->assertOk();
        $this->assertSame(['0-w1-s1-v1:1', '0-w1-s1-v1:2', '0-w1-s1-v1:3'], array_column($r->json('pages'), 'adresse'));
        $this->assertSame([1, 2, 3], array_column($r->json('pages'), 'position'));

        $r = $this->avec($jeton)->deleteJson("$base/2")->assertOk();
        $this->assertSame(['0-w1-s1-v1:1', '0-w1-s1-v1:3'], array_column($r->json('pages'), 'adresse'));
        $r = $this->avec($jeton)->putJson($base, ['pages' => [['adresse' => '0-w1-s1-v1:3'], ['adresse' => '0-w1-s1-v1:1']]])->assertOk();
        $this->assertSame(['0-w1-s1-v1:3', '0-w1-s1-v1:1'], array_column($r->json('pages'), 'adresse'));

        $this->avec($jeton)->postJson($base, ['adresse' => '0-w1-s1-v1:4', 'position' => 9])->assertStatus(422);
        $this->avec($jeton)->patchJson("/api/v1/app/moi/collections/$id", ['est_publique' => true])->assertJsonPath('est_publique', true);

        // La collection d'un autre membre répond 404, pas 403.
        [$autre] = $this->inscrire('autre');
        $this->app['auth']->forgetGuards();
        $this->avec($autre)->getJson("/api/v1/app/moi/collections/$id")->assertStatus(404);
    }

    public function test_annotations_publiques_privees_et_masquees(): void
    {
        [$jeton] = $this->inscrire();
        $a = $this->avec($jeton)->postJson('/api/v1/app/moi/annotations', [
            'adresse' => '0-w1-s1-v1:1', 'contenu' => 'Une belle page', 'est_publique' => true,
        ])->assertCreated()->assertJsonPath('est_a_moi', true)->assertJsonPath('auteur.pseudo', 'lecteur');
        $this->avec($jeton)->postJson('/api/v1/app/moi/annotations', [
            'adresse' => '0-w1-s1-v1:1', 'contenu' => str_repeat('a', 2001), 'est_publique' => false,
        ])->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'contenu');

        $this->visiteur();
        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->assertJsonPath('annotations.0.contenu', 'Une belle page')
            ->assertJsonPath('annotations.0.est_a_moi', false);

        Annotation::find((int) $a->json('id'))->forceFill(['masque_le' => now()])->save();
        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->assertJsonCount(0, 'annotations');
        $this->avec($jeton)->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->assertJsonPath('annotations.0.masquee', true);
    }

    public function test_liens_courts_visiteur_et_expiration(): void
    {
        $adresse = app(Moteur::class)->chercher('bonjour', 'exact');
        $l = $this->postJson('/api/v1/app/liens-courts', [
            'cible' => ['type' => 'adresse', 'adresse' => $adresse], 'passage' => 'bonjour',
        ])->assertCreated()->assertJsonPath('cible.niveau', 'page');
        $this->assertNotNull($l->json('expire_le'), 'Sans compte, le lien expire obligatoirement');
        $this->assertSame(['slug', 'cible', 'passage', 'visites', 'expire_le', 'cree_le'], array_keys($l->json()));

        $this->postJson('/api/v1/app/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => $adresse], 'passage' => 'absent'])
            ->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'passage');
        $this->postJson('/api/v1/app/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => $adresse], 'expire_le' => now()->addYear()->toIso8601String()])
            ->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'expire_le');

        $livre = $this->postJson('/api/v1/app/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1']])->assertCreated();
        $this->getJson('/api/v1/app/liens-courts/'.$livre->json('slug'))->assertOk()
            ->assertJsonPath('cible.niveau', 'livre')->assertJsonPath('cible.adresse_a_ouvrir', '0-w1-s1-v1:1');

        LienCourt::where('slug', $l->json('slug'))->update(['expire_le' => now()->subDay()]);
        $this->getJson('/api/v1/app/liens-courts/'.$l->json('slug'))->assertStatus(410)->assertJsonPath('erreurs.0.code', 'ERR_SHORT_LINK_EXPIRED');
        $this->getJson('/api/v1/app/liens-courts/inconnu')->assertStatus(404);
    }

    public function test_signalements_et_doublon_du_membre(): void
    {
        [$jeton] = $this->inscrire();
        $id = $this->getJson('/api/v1/collections')->json('elements.0.id');

        $this->postJson('/api/v1/app/signalements', ['cible' => ['type' => 'collection', 'id' => $id], 'motif' => 'test'])->assertCreated()
            ->assertJsonPath('statut', 'en_attente')->assertJsonPath('cible.id', $id);
        $this->avec($jeton)->postJson('/api/v1/app/signalements', ['cible' => ['type' => 'collection', 'id' => $id], 'motif' => 'un'])->assertCreated();
        $this->avec($jeton)->postJson('/api/v1/app/signalements', ['cible' => ['type' => 'collection', 'id' => $id], 'motif' => 'deux'])->assertOk();
        $this->avec($jeton)->getJson('/api/v1/app/moi/signalements')->assertJsonPath('total', 1);
        $this->postJson('/api/v1/app/signalements', ['cible' => ['type' => 'annotation', 'id' => '999'], 'motif' => 'x'])->assertStatus(404);
        $this->postJson('/api/v1/app/signalements', ['cible' => ['type' => 'collection', 'id' => $id]])->assertStatus(422);
    }

    public function test_recherche_locale_et_historique(): void
    {
        [$jeton] = $this->inscrire();
        $this->avec($jeton)->postJson('/api/v1/app/recherches', ['texte' => "L'été", 'mode' => 'exact'])->assertOk()
            ->assertJsonPath('texte_normalise', 'l ete');
        $h = $this->avec($jeton)->getJson('/api/v1/app/moi/recherches')->assertJsonPath('total', 1)->assertJsonPath('elements.0.portee', 'locale');
        $this->avec($jeton)->deleteJson('/api/v1/app/moi/recherches/'.$h->json('elements.0.id'))->assertNoContent();
        $this->avec($jeton)->getJson('/api/v1/app/moi/recherches')->assertJsonPath('total', 0);
    }

    public function test_recherche_reseau_sans_pair_et_etat(): void
    {
        $id = '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f';
        $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $id, 'texte' => "L'été", 'mode' => 'exact'])
            ->assertStatus(202)->assertJsonPath('canal', "recherche-reseau.$id")->assertJsonPath('interroges', []);
        $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $id, 'texte' => 'x', 'mode' => 'exact'])->assertStatus(409);
        $this->getJson("/api/v1/app/recherches-reseau/$id")->assertOk()->assertJsonPath('etat', 'terminee');
        $this->getJson('/api/v1/app/recherches-reseau/00000000-0000-4000-8000-000000000000')->assertStatus(404);
    }

    public function test_export_puis_import_dans_un_autre_compte(): void
    {
        [$jeton] = $this->inscrire();
        $this->avec($jeton)->postJson('/api/v1/app/moi/marque-pages', ['adresse' => '0-w1-s1-v1:5', 'titre' => 'Cinq']);
        $c = $this->avec($jeton)->postJson('/api/v1/app/moi/collections', ['nom' => 'Ma liste', 'est_publique' => true]);
        $this->avec($jeton)->postJson('/api/v1/app/moi/collections/'.$c->json('id').'/pages', ['adresse' => '0-w1-s1-v1:6']);

        $export = $this->avec($jeton)->getJson('/api/v1/app/moi/export')->assertOk()
            ->assertHeader('Content-Disposition')->assertJsonPath('format', 'babel-export/v1');
        $this->assertStringNotContainsString('mot_de_passe', $export->getContent());

        [$autre] = $this->inscrire('nouveau');
        $this->app['auth']->forgetGuards();
        $this->avec($autre)->postJson('/api/v1/app/moi/import', $export->json())->assertStatus(202)
            ->assertJsonPath('importes', ['marque_pages' => 1, 'collections' => 1, 'annotations' => 0])
            ->assertJsonPath('a_convertir', 0);
        $this->avec($autre)->getJson('/api/v1/app/moi/collections')->assertJsonPath('elements.0.est_publique', false);

        $mauvais = $export->json();
        $mauvais['format'] = 'autre';
        $mauvais['marque_pages'][0]['adresse'] = '0-W1-s1-v1:5';
        $this->avec($autre)->postJson('/api/v1/app/moi/import', $mauvais)->assertStatus(422)
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_IMPORT')->assertJsonFragment(['champ' => 'marque_pages[0].adresse']);
    }

    public function test_un_texte_banni_masque_les_annotations_publiques(): void
    {
        [$jeton] = $this->inscrire();
        $adresse = app(Moteur::class)->chercher('texte interdit', 'exact');
        $this->avec($jeton)->postJson('/api/v1/app/moi/annotations', ['adresse' => $adresse, 'contenu' => 'Regardez', 'est_publique' => true]);
        app(Moderation::class)->declarer('Texte INTERDIT !', null);

        $this->visiteur();
        $this->getJson("/api/v1/app/pages/$adresse")->assertOk()->assertJsonCount(0, 'annotations');
    }

    public function test_suppression_du_compte(): void
    {
        [$jeton] = $this->inscrire();
        $this->avec($jeton)->postJson('/api/v1/app/moi/marque-pages', ['adresse' => '0-w1-s1-v1:1']);
        $this->avec($jeton)->deleteJson('/api/v1/app/moi', ['mot_de_passe' => 'faux-faux-faux'])->assertStatus(401);
        $this->avec($jeton)->deleteJson('/api/v1/app/moi', ['mot_de_passe' => 'motdepasse'])->assertNoContent();
        $this->assertDatabaseMissing('utilisateurs', ['pseudo' => 'lecteur']);
        $this->assertDatabaseCount('marque_pages', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
