<?php
declare(strict_types=1);

/**
 * AES-256-CBC Encryption Helper for sensitive configuration values (e.g., SMTP passwords).
 *
 * Ciphertext format: base64(16-byte IV . 32-byte HMAC-SHA256 . raw AES-256-CBC ciphertext)
 */
class EncryptionHelper
{
    private const CIPHER = 'aes-256-cbc';
    private const IV_LENGTH = 16;
    private const HMAC_LENGTH = 32;

    /**
     * Derive a 32-byte binary key from application configuration / environment.
     */
    private static function getKey(): string
    {
        $rawKey = getenv('MAIL_ENCRYPTION_KEY');
        if ($rawKey === false || $rawKey === '') {
            $appConfigPath = __DIR__ . '/app.php';
            if (is_file($appConfigPath)) {
                $appConfig = require $appConfigPath;
                $rawKey = (string) ($appConfig['encryption_key'] ?? $appConfig['jwt_secret'] ?? '');
            }
        }

        if ($rawKey === '' || $rawKey === false) {
            throw new RuntimeException('Application encryption key is not configured.');
        }

        return hash('sha256', $rawKey, true);
    }

    /**
     * Encrypt a plaintext string using AES-256-CBC + HMAC-SHA256.
     */
    public static function encrypt(string $plaintext): string
    {
        if ($plaintext === '') {
            return '';
        }

        $key = self::getKey();
        $iv = random_bytes(self::IV_LENGTH);
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);

        if ($ciphertext === false) {
            throw new RuntimeException('Failed to encrypt value using OpenSSL.');
        }

        $hmac = hash_hmac('sha256', $iv . $ciphertext, $key, true);

        return base64_encode($iv . $hmac . $ciphertext);
    }

    /**
     * Decrypt a payload produced by EncryptionHelper::encrypt().
     */
    public static function decrypt(string $encoded): string
    {
        if ($encoded === '') {
            return '';
        }

        $binary = base64_decode($encoded, true);
        if ($binary === false || strlen($binary) <= (self::IV_LENGTH + self::HMAC_LENGTH)) {
            throw new RuntimeException('Invalid encrypted payload format.');
        }

        $key = self::getKey();
        $iv = substr($binary, 0, self::IV_LENGTH);
        $hmac = substr($binary, self::IV_LENGTH, self::HMAC_LENGTH);
        $ciphertext = substr($binary, self::IV_LENGTH + self::HMAC_LENGTH);

        $expectedHmac = hash_hmac('sha256', $iv . $ciphertext, $key, true);
        if (!hash_equals($expectedHmac, $hmac)) {
            throw new RuntimeException('Encrypted payload failed integrity verification.');
        }

        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        if ($plaintext === false) {
            throw new RuntimeException('Failed to decrypt value using OpenSSL.');
        }

        return $plaintext;
    }
}
