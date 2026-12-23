<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Settings;

final class SecretBox
{
    private const VERSION = 'v1';

    private ?string $key = null;

    /**
     * The key is checked only when something is encrypted or decrypted, so a wrong encryption key
     * switches the assistant off instead of breaking every page.
     */
    public function __construct(
        private readonly ?string $encryptionKey,
        private readonly string $appSecret,
    ) {
    }

    public function usable(): bool
    {
        try {
            $this->key();

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    public function encrypt(string $plainText, string $context): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipherText = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $plainText,
            self::aad($context),
            $nonce,
            $this->key()
        );

        return implode('.', [
            self::VERSION,
            sodium_bin2base64($nonce, \SODIUM_BASE64_VARIANT_ORIGINAL),
            sodium_bin2base64($cipherText, \SODIUM_BASE64_VARIANT_ORIGINAL),
        ]);
    }

    public function decrypt(string $encrypted, string $context): ?string
    {
        if (!$this->usable()) {
            return null;
        }
        $parts = explode('.', $encrypted);
        if (3 !== \count($parts) || self::VERSION !== $parts[0]) {
            return null;
        }

        try {
            $nonce = sodium_base642bin($parts[1], \SODIUM_BASE64_VARIANT_ORIGINAL);
            $cipherText = sodium_base642bin($parts[2], \SODIUM_BASE64_VARIANT_ORIGINAL);
            $plainText = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                $cipherText,
                self::aad($context),
                $nonce,
                $this->key()
            );
        } catch (\SodiumException) {
            return null;
        }

        return false === $plainText ? null : $plainText;
    }

    private static function aad(string $context): string
    {
        return 'x-commerce-sulu:' . $context;
    }

    private function key(): string
    {
        return $this->key ??= self::derive($this->encryptionKey, $this->appSecret);
    }

    private static function derive(?string $configured, string $appSecret): string
    {
        $configured = null !== $configured ? trim($configured) : '';
        if ('' !== $configured) {
            $raw = ctype_xdigit($configured) && 64 === \strlen($configured)
                ? hex2bin($configured)
                : base64_decode($configured, true);
            if (!\is_string($raw) || \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES !== \strlen($raw)) {
                throw new \InvalidArgumentException(
                    'x_commerce_sulu.encryption_key must be 32 bytes, as base64 or 64 hex characters '
                    . '(e.g. "openssl rand -base64 32").'
                );
            }

            return $raw;
        }

        if ('' === $appSecret) {
            throw new \InvalidArgumentException(
                'Set x_commerce_sulu.encryption_key (XC_ENCRYPTION_KEY) or the Symfony APP_SECRET.'
            );
        }

        return hash_hkdf(
            'sha256',
            $appSecret,
            \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES,
            'x-commerce-sulu settings encryption'
        );
    }
}
