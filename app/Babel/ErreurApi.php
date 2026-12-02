<?php

declare(strict_types=1);

namespace App\Babel;

/**
 * Une erreur du contrat, levée n'importe où et rendue par bootstrap/app.php
 * sous la forme commune {"erreurs": [{code, champ, message}]}.
 */
final class ErreurApi extends \RuntimeException
{
    /**
     * @param  list<array{code: string, champ: string|null, message: string}>  $erreurs
     * @param  array<string, string>  $entetes
     */
    public function __construct(
        public readonly array $erreurs,
        public readonly int $statut,
        public readonly array $entetes = [],
    ) {
        parent::__construct($erreurs[0]['code'] ?? 'ERR');
    }

    public static function une(string $code, int $statut, string $message, ?string $champ = null, array $entetes = []): self
    {
        return new self([Erreurs::une($code, $message, $champ)], $statut, $entetes);
    }

    public static function introuvable(string $champ = 'id'): self
    {
        return self::une('ERR_NOT_FOUND', 404, 'Cette ressource n\'existe pas ou n\'est pas visible.', $champ);
    }

    public static function bibliothequeInconnue(string $champ = 'bibliotheque'): self
    {
        return self::une('ERR_UNKNOWN_LIBRARY', 404, 'Cette bibliothèque ne fait pas partie du réseau.', $champ);
    }

    public static function parametre(string $champ, string $message): self
    {
        return self::une('ERR_INVALID_PARAMETER', 422, $message, $champ);
    }

    public static function doublon(string $champ, string $message): self
    {
        return self::une('ERR_ALREADY_EXISTS', 409, $message, $champ);
    }

    public static function identifiantsFaux(): self
    {
        return self::une('ERR_INVALID_CREDENTIALS', 401, 'Email ou mot de passe incorrect.');
    }

    public static function pairInjoignable(): self
    {
        return self::une('ERR_PEER_UNREACHABLE', 502, 'La bibliothèque voisine ne répond pas.', 'bibliotheque');
    }

    public static function pairOccupe(?int $retryAfter = null): self
    {
        return self::une('ERR_PEER_BUSY', 503, 'La bibliothèque voisine est occupée, réessayez plus tard.', 'bibliotheque',
            $retryAfter ? ['Retry-After' => (string) $retryAfter] : []);
    }
}
