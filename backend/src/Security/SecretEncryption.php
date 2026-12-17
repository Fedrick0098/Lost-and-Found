<?php
declare(strict_types=1);

namespace App\Security;

use RuntimeException;

final class SecretEncryption
{
    private const KEY_ENVIRONMENT_VARIABLE = 'APP_OWNERSHIP_ENCRYPTION_KEY';

    public static function encrypt(string $plaintext): string
    {
        if (!function_exists('sodium_crypto_secretbox')) {
            throw new RuntimeException('The PHP sodium extension is required.');
        }

        $encodedKey = getenv(self::KEY_ENVIRONMENT_VARIABLE);
        $key = is_string($encodedKey) ? base64_decode($encodedKey, true) : false;

        if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('The ownership encryption key is missing or invalid.');
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $key);

        return base64_encode($nonce . $ciphertext);
    }
}
