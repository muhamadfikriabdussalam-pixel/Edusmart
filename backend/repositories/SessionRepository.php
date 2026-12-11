<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Manages authentication sessions, token validation, refresh rotation, and revocation.
 */
final class SessionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function createSession(
        string $userId,
        string $accessTokenHash,
        string $refreshTokenHash,
        int $accessTtlSeconds,
        int $refreshTtlSeconds,
        ?string $rotatedFromId = null,
        ?string $deviceInfo = null
    ): array {
        $stmt = $this->pdo->prepare("
            INSERT INTO auth_sessions (
                user_id, token_hash, refresh_token_hash,
                expires_at, refresh_expires_at, rotated_from_id, device_info, last_used_at
            ) VALUES (
                :user_id, :token_hash, :refresh_token_hash,
                NOW() + (:access_ttl * INTERVAL '1 second'),
                NOW() + (:refresh_ttl * INTERVAL '1 second'),
                :rotated_from_id, :device_info, NOW()
            )
            RETURNING id, user_id, expires_at, refresh_expires_at, created_at
        ");
        $stmt->execute([
            'user_id' => $userId,
            'token_hash' => $accessTokenHash,
            'refresh_token_hash' => $refreshTokenHash,
            'access_ttl' => $accessTtlSeconds,
            'refresh_ttl' => $refreshTtlSeconds,
            'rotated_from_id' => $rotatedFromId,
            'device_info' => $deviceInfo !== null && $deviceInfo !== '' ? mb_substr($deviceInfo, 0, 300) : null,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveByAccessTokenHash(string $tokenHash): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT s.id AS session_id, s.user_id, s.expires_at, s.revoked_at,
                   u.full_name, u.email, u.role, u.phone, u.student_number, u.employee_number,
                   u.status AS user_status, u.must_change_password
            FROM auth_sessions s
            JOIN users u ON u.id = s.user_id
            WHERE s.token_hash = :token_hash
              AND s.revoked_at IS NULL
              AND s.expires_at > NOW()
            LIMIT 1
        ');
        $stmt->execute(['token_hash' => $tokenHash]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByRefreshTokenHash(string $refreshTokenHash): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT s.id AS session_id, s.user_id, s.expires_at, s.refresh_expires_at, s.revoked_at,
                   u.full_name, u.email, u.role, u.status AS user_status, u.must_change_password
            FROM auth_sessions s
            JOIN users u ON u.id = s.user_id
            WHERE s.refresh_token_hash = :refresh_token_hash
            LIMIT 1
        ');
        $stmt->execute(['refresh_token_hash' => $refreshTokenHash]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function touchLastUsed(string $sessionId): void
    {
        $stmt = $this->pdo->prepare('UPDATE auth_sessions SET last_used_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $sessionId]);
    }

    public function revokeSession(string $sessionId): void
    {
        $stmt = $this->pdo->prepare('
            UPDATE auth_sessions SET revoked_at = NOW()
            WHERE id = :id AND revoked_at IS NULL
        ');
        $stmt->execute(['id' => $sessionId]);
    }

    public function revokeAllUserSessions(string $userId): void
    {
        $stmt = $this->pdo->prepare('
            UPDATE auth_sessions SET revoked_at = NOW()
            WHERE user_id = :user_id AND revoked_at IS NULL
        ');
        $stmt->execute(['user_id' => $userId]);
    }
}
