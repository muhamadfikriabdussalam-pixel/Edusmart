<?php

declare(strict_types=1);

namespace EduSmart\helpers;

/**
 * Encrypts and decrypts sensitive biometric face embeddings using AES-256-GCM.
 */
final class FaceEncryption
{
    private const CIPHER = 'aes-256-gcm';

    /**
     * @param array<int, float> $embedding
     */
    public static function encryptEmbedding(array $embedding, string $secret): string
    {
        $key = self::deriveKey($secret);
        $plaintext = json_encode($embedding, JSON_THROW_ON_ERROR);
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false || $tag === '') {
            throw new HttpException(500, 'Gagal mengenkripsi template biometrik.');
        }

        return json_encode([
            'v' => 1,
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'ct' => base64_encode($ciphertext),
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<int, float>
     */
    public static function decryptEmbedding(string $payload, string $secret): array
    {
        $decoded = json_decode($payload, true);
        if (!is_array($decoded) || empty($decoded['iv']) || empty($decoded['tag']) || empty($decoded['ct'])) {
            throw new HttpException(500, 'Format template biometrik terenkripsi tidak valid.');
        }

        $iv = base64_decode((string) $decoded['iv'], true);
        $tag = base64_decode((string) $decoded['tag'], true);
        $ct = base64_decode((string) $decoded['ct'], true);
        if ($iv === false || $tag === false || $ct === false) {
            throw new HttpException(500, 'Gagal mendekode payload biometrik.');
        }

        $key = self::deriveKey($secret);
        $plaintext = openssl_decrypt($ct, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plaintext === false) {
            throw new HttpException(500, 'Gagal mendekripsi template biometrik.');
        }

        $vector = json_decode($plaintext, true);
        if (!is_array($vector)) {
            throw new HttpException(500, 'Data vektor biometrik tidak valid.');
        }

        return array_map(static fn (mixed $v): float => (float) $v, $vector);
    }

    private static function deriveKey(string $secret): string
    {
        if (trim($secret) === '') {
            throw new HttpException(500, 'Kunci enkripsi biometrik server belum dikonfigurasi.');
        }
        return hash_hmac('sha256', 'edusmart-biometric-embedding-v1', $secret, true);
    }
}
