<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Data access layer for Admin preregistrations.
 */
final class PreregistrationRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO preregistrations (
                full_name, email, identity_number, role, invitation_code_hash,
                status, expires_at, created_by
            ) VALUES (
                :full_name, :email, :identity_number, :role, :invitation_code_hash,
                \'pending\', :expires_at, :created_by
            )
            RETURNING id, full_name, email, identity_number, role, status, expires_at, created_by, created_at
        ');
        $stmt->execute([
            'full_name' => $data['full_name'],
            'email' => isset($data['email']) && $data['email'] !== '' ? strtolower(trim((string) $data['email'])) : null,
            'identity_number' => trim((string) $data['identity_number']),
            'role' => $data['role'],
            'invitation_code_hash' => $data['invitation_code_hash'],
            'expires_at' => $data['expires_at'] ?? null,
            'created_by' => $data['created_by'],
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * Locks matching preregistration row inside an active transaction to prevent concurrent reuse.
     *
     * @return array<string, mixed>|null
     */
    public function findForUpdateByCodeHashAndIdentity(string $codeHash, string $identityNumber): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, full_name, email, identity_number, role, status, expires_at, used_by
            FROM preregistrations
            WHERE invitation_code_hash = :code_hash
              AND identity_number = :identity_number
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([
            'code_hash' => $codeHash,
            'identity_number' => trim($identityNumber),
        ]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function markUsed(string $id, string $userId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE preregistrations
            SET status = 'used', used_by = :user_id
            WHERE id = :id AND status = 'pending'
        ");
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
    }

    public function markExpired(string $id): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE preregistrations
            SET status = 'expired'
            WHERE id = :id AND status = 'pending'
        ");
        $stmt->execute(['id' => $id]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, full_name, email, identity_number, role, status, expires_at, used_by, created_by, created_at
            FROM preregistrations
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function revoke(string $id): ?array
    {
        $stmt = $this->pdo->prepare("
            UPDATE preregistrations
            SET status = 'revoked'
            WHERE id = :id AND status = 'pending'
            RETURNING id, full_name, email, identity_number, role, status, expires_at, created_at
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param array{status?: string, role?: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listPaginated(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['role'])) {
            $where[] = 'role = :role';
            $params['role'] = $filters['role'];
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM preregistrations {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $listStmt = $this->pdo->prepare("
            SELECT id, full_name, email, identity_number, role, status, expires_at, used_by, created_by, created_at
            FROM preregistrations
            {$whereSql}
            ORDER BY created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $listStmt->bindValue(':' . $k, $v);
        }
        $listStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $listStmt->execute();

        return [
            'items' => $listStmt->fetchAll(),
            'total' => $total,
        ];
    }
}
