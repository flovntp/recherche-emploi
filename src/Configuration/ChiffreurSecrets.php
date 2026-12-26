<?php

declare(strict_types=1);

namespace App\Configuration;

/**
 * Chiffrement authentifié des secrets gardés en base (libsodium, XChaCha20-Poly1305).
 * Format stocké : « v1: » + base64(nonce de 24 octets . chiffré). Le nom du secret sert de données associées :
 * une valeur recopiée sous un autre nom est refusée.
 */
final class ChiffreurSecrets
{
    public const PREFIXE = 'v1:';
    public const LONGUEUR_CLE = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES;

    private const LONGUEUR_NONCE = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

    private string $cleBase64;

    /** @param string $cleBase64 clé maîtresse de 32 octets en base64 ; vide : chiffrement indisponible. Décodée à l'usage seulement. */
    public function __construct(#[\SensitiveParameter] string $cleBase64 = '')
    {
        $this->cleBase64 = trim($cleBase64);
    }

    /** Nouvelle clé maîtresse, prête à mettre dans APP_CLE_SECRETS. */
    public static function genererCle(): string
    {
        return base64_encode(random_bytes(self::LONGUEUR_CLE));
    }

    public static function estChiffree(string $stocke): bool
    {
        return str_starts_with($stocke, self::PREFIXE);
    }

    public function disponible(): bool
    {
        return '' !== $this->cleBase64;
    }

    /** @throws ErreurSecret clé absente ou invalide */
    public function chiffrer(string $nom, #[\SensitiveParameter] string $valeur): string
    {
        $cle = $this->cle();
        $nonce = random_bytes(self::LONGUEUR_NONCE);
        try {
            $chiffre = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($valeur, $nom, $nonce, $cle);
        } finally {
            sodium_memzero($cle);
        }

        return self::PREFIXE.base64_encode($nonce.$chiffre);
    }

    /** @throws ErreurSecret clé absente ou fausse, valeur sans préfixe, altérée ou copiée sous un autre nom */
    public function dechiffrer(string $nom, #[\SensitiveParameter] string $stocke): string
    {
        if (!self::estChiffree($stocke)) {
            throw new ErreurSecret(sprintf('Le secret %s n\'est pas chiffré (préfixe %s absent).', $nom, self::PREFIXE));
        }
        $brut = base64_decode(substr($stocke, strlen(self::PREFIXE)), true);
        if (false === $brut || strlen($brut) <= self::LONGUEUR_NONCE) {
            throw new ErreurSecret(sprintf('Le secret %s est illisible (valeur tronquée ou mal encodée).', $nom));
        }
        $cle = $this->cle();
        try {
            $clair = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                substr($brut, self::LONGUEUR_NONCE),
                $nom,
                substr($brut, 0, self::LONGUEUR_NONCE),
                $cle,
            );
        } finally {
            sodium_memzero($cle);
        }
        if (false === $clair) {
            throw new ErreurSecret(sprintf('Le secret %s ne se déchiffre pas : valeur altérée, copiée sous un autre nom, ou clé maîtresse différente.', $nom));
        }

        return $clair;
    }

    /** @throws ErreurSecret clé absente ou invalide */
    private function cle(): string
    {
        if ('' === $this->cleBase64) {
            throw new ErreurSecret(ErreurSecret::MESSAGE_CLE_ABSENTE);
        }
        $cle = base64_decode($this->cleBase64, true);
        if (false !== $cle && self::LONGUEUR_CLE !== strlen($cle)) {
            sodium_memzero($cle);
            $cle = false;
        }
        if (false === $cle) {
            throw new ErreurSecret('La clé maîtresse APP_CLE_SECRETS est invalide : elle doit faire 32 octets encodés en base64 (php bin/console app:secrets:generer-cle).');
        }

        return $cle;
    }
}
