<?php

declare(strict_types=1);

namespace EduSmart\helpers;

use RuntimeException;

/**
 * Cryptographic helpers for password hashing, high-entropy token generation, and UUID validation.
 */
final class Crypto
{
    public static function hashPassword(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash = password_hash($password, $algo);
        if (!is_string($hash) || $hash === '') {
            throw new RuntimeException('Gagal memproses hash password.');
        }
        return $hash;
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function generateToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function hashToken(string $token, string $secret = ''): string
    {
        if ($secret !== '' && !str_contains($secret, 'REPLACE_WITH_')) {
            return hash_hmac('sha256', $token, $secret);
        }
        return hash('sha256', $token);
    }

    /**
     * Generates a human-friendly single-use registration code with high entropy (e.g., EDU-XXXX-XXXX-XXXX).
     */
    public static function generateInvitationCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        $segments = [];
        for ($s = 0; $s < 3; $s++) {
            $seg = '';
            for ($i = 0; $i < 4; $i++) {
                $seg .= $alphabet[random_int(0, $max)];
            }
            $segments[] = $seg;
        }
        return 'EDU-' . implode('-', $segments);
    }

    public static function isValidUuid(string $value): bool
    {
        return (bool) preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $value
        );
    }
}
