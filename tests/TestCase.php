<?php

namespace Tests;

use App\Services\Contrat;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    /**
     * Chaque requête des tests vers /api/v1 est comparée au contrat (openapi.yaml) : statut prévu,
     * corps conforme au schéma de la réponse. Un champ oublié, en trop, mal nommé ou du mauvais type
     * fait échouer le test, même s'il vérifiait autre chose.
     */
    protected bool $verifierContrat = true;

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $reponse = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);

        if ($this->verifierContrat) {
            $this->verifierContrat($method, $uri, $reponse);
        }

        return $reponse;
    }

    private function verifierContrat(string $methode, string $uri, TestResponse $reponse): void
    {
        $chemin = (string) parse_url($uri, PHP_URL_PATH);
        if (! str_starts_with($chemin, '/api/v1/') || strtoupper($methode) === 'OPTIONS') {
            return;
        }
        $operation = Contrat::cheminDuContrat($methode, substr($chemin, strlen('/api/v1')));
        if ($operation === null) {
            return; // route hors contrat (une route inconnue, par exemple)
        }

        $statut = $reponse->getStatusCode();
        $corps = $statut === 204 ? null : json_decode((string) $reponse->getContent(), true);
        $erreurs = app(Contrat::class)->erreursReponse($methode, $operation, $statut, $corps);

        Assert::assertSame([], $erreurs ?? [], sprintf(
            "Réponse hors contrat pour %s %s (%d) :\n- %s",
            strtoupper($methode), $operation, $statut, implode("\n- ", $erreurs ?? []),
        ));
    }
}
