<?php
declare(strict_types=1);

namespace App\Security;

use RuntimeException;

final class SecretEncryption
{
    private const KEY_ENVIRONMENT_VARIABLE = 'APP_OWNERSHIP_ENCRYPTION_KEY';

    public static function decrypt(string $encodedCiphertext): string
    {
        if (!function_exists('sodium_crypto_secretbox_open')) {
            throw new RuntimeException('The PHP sodium extension is required.');
        }

        $key = self::encryptionKey();
        $payload = base64_decode($encodedCiphertext, true);

        if (!is_string($payload)
            || strlen($payload) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('The encrypted ownership clue is invalid.');
        }

        $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $key);

        if (!is_string($plaintext)) {
            throw new RuntimeException('The ownership clue could not be decrypted.');
        }

        return $plaintext;
    }

    public static function encrypt(string $plaintext): string
    {
        if (!function_exists('sodium_crypto_secretbox')) {
            throw new RuntimeException('The PHP sodium extension is required.');
        }

        $key = self::encryptionKey();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $key);

        return base64_encode($nonce . $ciphertext);
    }

    private static function encryptionKey(): string
    {
        $encodedKey = getenv(self::KEY_ENVIRONMENT_VARIABLE);
        $key = is_string($encodedKey) ? base64_decode($encodedKey, true) : false;

        if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('The ownership encryption key is missing or invalid.');
        }

        return $key;
    }
}
