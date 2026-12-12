<?php

declare(strict_types=1);

namespace App\Core;

final class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private const IV_LENGTH = 12; // 96-bit IV recommended for GCM
    private const TAG_LENGTH = 16;

    /**
     * Encrypts plaintext using AES-256-GCM.
     * Returns base64 encoded: IV (12 bytes) + Tag (16 bytes) + Ciphertext
     */
    public static function encrypt(?string $plaintext, ?string $key = null): ?string
    {
        if ($plaintext === null || $plaintext === '') {
            return $plaintext;
        }

        $encryptionKey = self::resolveKey($key);
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('Encryption failed.');
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    /**
     * Decrypts base64 encoded AES-256-GCM payload.
     * Returns null if decryption fails or format is invalid.
     */
    public static function decrypt(?string $payload, ?string $key = null): ?string
    {
        if ($payload === null || $payload === '') {
            return $payload;
        }

        $raw = base64_decode($payload, true);
        if ($raw === false) {
            return null;
        }

        $minLen = self::IV_LENGTH + self::TAG_LENGTH;
        if (strlen($raw) < $minLen) {
            return null;
        }

        $iv = substr($raw, 0, self::IV_LENGTH);
        $tag = substr($raw, self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH + self::TAG_LENGTH);

        $encryptionKey = self::resolveKey($key);

        $decrypted = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        return $decrypted !== false ? $decrypted : null;
    }

    public static function signHmac(string $data, string $purpose = 'default'): string
    {
        // Zweckgebunden abgeleiteter Schlüssel trennt HMAC kryptografisch vom AES-Master-Key (LOW-07)
        $key = self::derivePurposeKey('hmac:' . $purpose);
        return hash_hmac('sha256', $purpose . '|' . $data, $key);
    }

    public static function verifyHmac(string $data, string $signature, string $purpose = 'default'): bool
    {
        if ($signature === '') {
            return false;
        }
        $expected = self::signHmac($data, $purpose);
        return hash_equals($expected, $signature);
    }

    public static function derivePurposeKey(string $purpose): string
    {
        return hash_hmac('sha256', $purpose, self::resolveKey(null), true);
    }

    private static function resolveKey(?string $key): string
    {
        if ($key === null || $key === '') {
            $key = (string) Env::get('APP_KEY', '');
            if ($key === '') {
                $appEnv = strtolower(trim((string) Env::get('APP_ENV', 'production')));
                if (!in_array($appEnv, ['local', 'dev', 'development', 'testing'], true)) {
                    throw new \RuntimeException(
                        'Kritischer Sicherheitsfehler: APP_KEY ist nicht in der Konfiguration definiert. Bitte einen 32-Byte-Schlüssel in der .env-Datei setzen.'
                    );
                }
                $key = 'dev-fallback-key-please-set-app-key-in-env';
            }
        }

        return hash('sha256', $key, true);
    }
}
