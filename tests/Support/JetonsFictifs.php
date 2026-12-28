<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** Gestionnaire de jetons CSRF de test : un seul jeton est valide, quel que soit son identifiant. */
final class JetonsFictifs implements CsrfTokenManagerInterface
{
    public const VALIDE = 'jeton-fictif';

    public function getToken(string $tokenId): CsrfToken
    {
        return new CsrfToken($tokenId, self::VALIDE);
    }

    public function refreshToken(string $tokenId): CsrfToken
    {
        return $this->getToken($tokenId);
    }

    public function removeToken(string $tokenId): ?string
    {
        return null;
    }

    public function isTokenValid(CsrfToken $token): bool
    {
        return self::VALIDE === $token->getValue();
    }
}
