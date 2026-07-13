<?php declare(strict_types=1);

namespace Frosh\AI\Auth;

/**
 * AES-256-GCM helpers for ChatGPT OAuth tokens at rest.
 * Output: base64(nonce|ciphertext|tag).
 */
final class SecretEncryptor
{
    private const CIPHER = 'aes-256-gcm';
    private const NONCE_LENGTH = 12;
    private const TAG_LENGTH = 16;

    private readonly string $key;

    public function __construct(string $appSecret)
    {
        $this->key = hash('sha256', 'frosh-ai:' . $appSecret, true);
    }

    public function encrypt(string $plaintext): string
    {
        $nonce = random_bytes(self::NONCE_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->key,
            \OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            '',
            self::TAG_LENGTH,
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('Failed to encrypt Frosh AI secret.');
        }

        return base64_encode($nonce . $ciphertext . $tag);
    }

    public function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, true);

        if ($raw === false || \strlen($raw) < self::NONCE_LENGTH + self::TAG_LENGTH) {
            throw new \RuntimeException('Invalid encrypted Frosh AI secret.');
        }

        $nonce = substr($raw, 0, self::NONCE_LENGTH);
        $tag = substr($raw, -self::TAG_LENGTH);
        $ciphertext = substr($raw, self::NONCE_LENGTH, -self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->key,
            \OPENSSL_RAW_DATA,
            $nonce,
            $tag,
        );

        if ($plaintext === false) {
            throw new \RuntimeException('Failed to decrypt Frosh AI secret.');
        }

        return $plaintext;
    }
}
