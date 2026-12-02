<?php

namespace App\Services;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use Symfony\Component\Yaml\Yaml;

/**
 * Le contrat d'API commun (openapi.yaml), lu tel quel : c'est le fichier de l'enseignant qui décide.
 *
 * OpenAPI 3.1 décrit les corps en JSON Schema (2020-12) : un validateur JSON Schema suffit.
 * Sert à deux choses :
 * - vérifier la réponse d'un pair avant de s'en servir (livrable 4, choix 7 : hors contrat = échec) ;
 * - vérifier, dans les tests, que chacune de nos réponses respecte le contrat.
 */
class Contrat
{
    /** Adresse (fictive, jamais appelée) sous laquelle le validateur connaît le document. */
    private const URI = 'https://contrat.babel.test/openapi.json';

    private static ?array $document = null;

    private ?Validator $validateur = null;

    /** Le document entier, en tableaux PHP. */
    public static function document(): array
    {
        return self::$document ??= Yaml::parseFile(base_path('openapi.yaml'));
    }

    /**
     * Les erreurs de $donnees par rapport à un schéma des composants du contrat (liste vide : conforme).
     *
     * @return list<string>
     */
    public function erreurs(mixed $donnees, string $schema): array
    {
        return $this->valider($donnees, '#/components/schemas/'.$schema);
    }

    public function conforme(mixed $donnees, string $schema): bool
    {
        return $this->erreurs($donnees, $schema) === [];
    }

    /**
     * Les erreurs d'un corps de réponse pour une opération du contrat.
     * null : le contrat ne décrit pas de corps JSON pour cette opération et ce statut.
     *
     * @param  string  $chemin  le chemin tel qu'écrit dans le contrat, ex. « /pages/{adresse} »
     * @return list<string>|null
     */
    public function erreursReponse(string $methode, string $chemin, int $statut, mixed $donnees): ?array
    {
        $chemins = self::document()['paths'];
        $reponse = $chemins[$chemin][strtolower($methode)]['responses'][(string) $statut]
            ?? $chemins[$chemin][strtolower($methode)]['responses'][$statut]
            ?? null;
        if ($reponse === null) {
            return ['statut '.$statut.' non prévu par le contrat pour '.strtoupper($methode).' '.$chemin];
        }

        $pointeur = sprintf('#/paths/%s/%s/responses/%d', self::echapper($chemin), strtolower($methode), $statut);
        if (isset($reponse['$ref'])) {           // réponse commune : #/components/responses/…
            $pointeur = $reponse['$ref'];
            $reponse = self::resoudre($pointeur);
        }
        if (! isset($reponse['content']['application/json']['schema'])) {
            return null;
        }

        return $this->valider($donnees, $pointeur.'/content/application~1json/schema');
    }

    /** Retrouve le chemin du contrat (« /pages/{adresse} ») qui correspond à une URL réelle. */
    public static function cheminDuContrat(string $methode, string $url): ?string
    {
        $url = '/'.ltrim(rawurldecode($url), '/');
        foreach (self::document()['paths'] as $chemin => $operations) {
            if (! isset($operations[strtolower($methode)])) {
                continue;
            }
            $motif = '#\A'.preg_replace('#\\\\\{[^}]+\\\\\}#', '[^/]+', preg_quote($chemin, '#')).'\z#';
            if (preg_match($motif, $url) === 1) {
                return $chemin;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function valider(mixed $donnees, string $pointeur): array
    {
        // Le validateur veut des objets JSON (stdClass), pas des tableaux associatifs.
        $json = json_decode(json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
        $resultat = $this->validateur()->validate($json, (object) ['$ref' => self::URI.$pointeur]);
        if ($resultat->isValid()) {
            return [];
        }

        $erreurs = [];
        foreach ((new ErrorFormatter)->format($resultat->error(), true) as $chemin => $messages) {
            foreach ($messages as $message) {
                $erreurs[] = ($chemin === '/' ? '' : $chemin.' : ').$message;
            }
        }

        return $erreurs;
    }

    private function validateur(): Validator
    {
        if ($this->validateur === null) {
            $this->validateur = new Validator;
            $this->validateur->setMaxErrors(5);
            $this->validateur->resolver()->registerRaw(
                json_encode(self::document(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                self::URI,
            );
        }

        return $this->validateur;
    }

    private static function resoudre(string $pointeur): array
    {
        $noeud = self::document();
        foreach (explode('/', ltrim($pointeur, '#/')) as $morceau) {
            $noeud = $noeud[str_replace(['~1', '~0'], ['/', '~'], $morceau)] ?? [];
        }

        return $noeud;
    }

    private static function echapper(string $chemin): string
    {
        // Pointeur JSON (~0, ~1), puis encodé pour une URI (les accolades de « {id} »).
        return str_replace(['{', '}'], ['%7B', '%7D'], str_replace(['~', '/'], ['~0', '~1'], $chemin));
    }
}
