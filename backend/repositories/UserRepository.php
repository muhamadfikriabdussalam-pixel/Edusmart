<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Data access layer for users table using PDO prepared statements.
 */
final class UserRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmailForAuth(string $email): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, full_name, email, password_hash, role, phone, student_number, employee_number,
                   status, must_change_password, created_at, updated_at
            FROM users
            WHERE LOWER(email) = LOWER(:email)
            LIMIT 1
        ');
        $stmt->execute(['email' => trim($email)]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPublicById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, full_name, email, role, phone, student_number, employee_number,
                   status, must_change_password, password_updated_at, created_by, created_at, updated_at
            FROM users
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function emailExists(string $email, ?string $excludeUserId = null): bool
    {
        if ($excludeUserId !== null) {
            $stmt = $this->pdo->prepare('
                SELECT 1 FROM users WHERE LOWER(email) = LOWER(:email) AND id <> :exclude_id LIMIT 1
            ');
            $stmt->execute(['email' => trim($email), 'exclude_id' => $excludeUserId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1');
            $stmt->execute(['email' => trim($email)]);
        }
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO users (
                full_name, email, password_hash, role, phone,
                student_number, employee_number, status, must_change_password, created_by
            ) VALUES (
                :full_name, :email, :password_hash, :role, :phone,
                :student_number, :employee_number, :status, :must_change_password, :created_by
            )
            RETURNING id, full_name, email, role, phone, student_number, employee_number,
                      status, must_change_password, created_by, created_at, updated_at
        ');
        $stmt->execute([
            'full_name' => $data['full_name'],
            'email' => strtolower(trim((string) $data['email'])),
            'password_hash' => $data['password_hash'],
            'role' => $data['role'],
            'phone' => $data['phone'] ?? null,
            'student_number' => $data['student_number'] ?? null,
            'employee_number' => $data['employee_number'] ?? null,
            'status' => $data['status'] ?? 'active',
            'must_change_password' => !empty($data['must_change_password']) ? 'true' : 'false',
            'created_by' => $data['created_by'] ?? null,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>|null
     */
    public function updateProfile(string $id, array $fields): ?array
    {
        $allowed = ['full_name', 'phone', 'student_number', 'employee_number'];
        $sets = [];
        $params = ['id' => $id];

        foreach ($allowed as $col) {
            if (array_key_exists($col, $fields)) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = $fields[$col];
            }
        }

        if ($sets === []) {
            return $this->findPublicById($id);
        }

        $sql = 'UPDATE users SET ' . implode(', ', $sets) . '
                WHERE id = :id
                RETURNING id, full_name, email, role, phone, student_number, employee_number,
                          status, must_change_password, password_updated_at, created_by, created_at, updated_at';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function updateStatus(string $id, string $status): ?array
    {
        $stmt = $this->pdo->prepare('
            UPDATE users
            SET status = :status
            WHERE id = :id
            RETURNING id, full_name, email, role, phone, student_number, employee_number,
                      status, must_change_password, created_at, updated_at
        ');
        $stmt->execute(['id' => $id, 'status' => $status]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function updatePassword(string $id, string $passwordHash, bool $mustChangePassword = false): void
    {
        $stmt = $this->pdo->prepare('
            UPDATE users
            SET password_hash = :password_hash,
                must_change_password = :must_change_password,
                password_updated_at = NOW()
            WHERE id = :id
        ');
        $stmt->execute([
            'id' => $id,
            'password_hash' => $passwordHash,
            'must_change_password' => $mustChangePassword ? 'true' : 'false',
        ]);
    }

    /**
     * @param array{role?: string, status?: string, search?: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listPaginated(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['role'])) {
            $where[] = 'role = :role';
            $params['role'] = $filters['role'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(full_name ILIKE :search OR email ILIKE :search OR student_number ILIKE :search OR employee_number ILIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM users {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $listStmt = $this->pdo->prepare("
            SELECT id, full_name, email, role, phone, student_number, employee_number,
                   status, must_change_password, created_at, updated_at
            FROM users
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
