<?php

namespace Tests\Feature;

use App\Services\Contrat;
use Tests\TestCase;

/** Le vérificateur du contrat (utilisé par TestCase pour chaque réponse) refuse bien ce qui s'en écarte. */
class ContratTest extends TestCase
{
    public function test_retrouve_le_chemin_du_contrat_d_une_url(): void
    {
        $this->assertSame('/pages/{adresse}', Contrat::cheminDuContrat('GET', '/pages/0-w1-s1-v1:1'));
        $this->assertSame('/app/moi/collections/{id}/pages/{position}', Contrat::cheminDuContrat('DELETE', '/app/moi/collections/3/pages/2'));
        $this->assertNull(Contrat::cheminDuContrat('GET', '/nexiste-pas'));
    }

    public function test_une_reponse_conforme_passe(): void
    {
        $identite = ['identifiant' => 'exemple', 'nom' => 'Exemple', 'description' => '', 'empreinte_cle' => str_repeat('a', 64),
            'algorithme' => 'babel-moteur/v1', 'contrat' => '1.1.0', 'application_web' => null];

        $this->assertSame([], app(Contrat::class)->erreursReponse('GET', '/identite', 200, $identite));
    }

    public function test_champ_en_trop_manquant_ou_mal_type_est_refuse(): void
    {
        $contrat = app(Contrat::class);
        $identite = ['identifiant' => 'exemple', 'nom' => 'Exemple', 'description' => '', 'empreinte_cle' => str_repeat('a', 64),
            'algorithme' => 'babel-moteur/v1', 'contrat' => '1.1.0', 'application_web' => null];

        $this->assertNotEmpty($contrat->erreursReponse('GET', '/identite', 200, $identite + ['bonus' => 1]));
        $this->assertNotEmpty($contrat->erreursReponse('GET', '/identite', 200, array_diff_key($identite, ['nom' => 1])));
        $this->assertNotEmpty($contrat->erreursReponse('GET', '/identite', 200, ['application_web' => ''] + $identite));
        $this->assertNotEmpty($contrat->erreursReponse('GET', '/collections/{id}', 200, ['id' => 12]));        // id en entier
        $this->assertNotEmpty($contrat->erreursReponse('GET', '/identite', 418, []));                          // statut non prévu
        $this->assertNotEmpty($contrat->erreursReponse('GET', '/pages/{adresse}', 422, ['erreurs' => []]));     // liste vide
    }
}
