<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Data access layer for Admin-assisted Access Recovery requests (FR-ADM-010).
 */
final class AccessRecoveryRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function revokePendingForUser(string $userId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE access_recovery_requests
            SET status = 'revoked'
            WHERE user_id = :user_id AND status = 'pending'
        ");
        $stmt->execute(['user_id' => $userId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function create(
        string $userId,
        string $approvedByAdminId,
        string $tokenHash,
        int $ttlSeconds = 3600
    ): array {
        $stmt = $this->pdo->prepare("
            INSERT INTO access_recovery_requests (
                user_id, requested_by, approved_by, token_hash, status, expires_at
            ) VALUES (
                :user_id, :requested_by, :approved_by, :token_hash, 'pending',
                NOW() + (:ttl * INTERVAL '1 second')
            )
            RETURNING id, user_id, status, expires_at, created_at
        ");
        $stmt->execute([
            'user_id' => $userId,
            'requested_by' => $approvedByAdminId,
            'approved_by' => $approvedByAdminId,
            'token_hash' => $tokenHash,
            'ttl' => $ttlSeconds,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPendingByTokenHashAndUser(string $tokenHash, string $userId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, user_id, status, expires_at
            FROM access_recovery_requests
            WHERE token_hash = :token_hash
              AND user_id = :user_id
              AND status = 'pending'
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([
            'token_hash' => $tokenHash,
            'user_id' => $userId,
        ]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function markUsed(string $id): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE access_recovery_requests
            SET status = 'used', used_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute(['id' => $id]);
    }
}
