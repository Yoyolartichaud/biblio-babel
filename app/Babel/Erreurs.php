<?php

declare(strict_types=1);

namespace App\Babel;

use Illuminate\Http\JsonResponse;

/**
 * Forme commune des réponses d'erreur (contrat, « La forme des erreurs ») :
 * {"erreurs": [{"code": "ERR_…", "champ": "…" | null, "message": "…"}]}.
 *
 * Statut d'une liste d'erreurs d'adresse : 422 dès qu'une erreur de forme y figure,
 * 404 quand il ne reste que des ERR_OUT_OF_BOUNDS.
 */
final class Erreurs
{
    /**
     * @param  list<array{code: string, champ?: string|null, message: string}>  $erreurs
     * @param  array<string, string>  $entetes
     */
    public static function reponse(array $erreurs, ?int $statut = null, array $entetes = []): JsonResponse
    {
        $propres = array_map(fn (array $e) => [
            'code' => $e['code'],
            'champ' => $e['champ'] ?? null,
            'message' => $e['message'],
        ], $erreurs);

        return response()->json(['erreurs' => $propres], $statut ?? self::statut($erreurs), $entetes);
    }

    /**
     * @param  list<array{code: string}>  $erreurs
     */
    public static function statut(array $erreurs): int
    {
        foreach ($erreurs as $e) {
            if ($e['code'] !== 'ERR_OUT_OF_BOUNDS') {
                return 422;
            }
        }

        return 404;
    }

    /**
     * @return array{code: string, champ: string|null, message: string}
     */
    public static function une(string $code, string $message, ?string $champ = null): array
    {
        return ['code' => $code, 'champ' => $champ, 'message' => $message];
    }
}
