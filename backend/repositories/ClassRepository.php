<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Data access layer for classes and class_members.
 */
final class ClassRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{status?: string, academic_year?: string, search?: string, user_id?: string, role?: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listPaginated(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'c.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['academic_year'])) {
            $where[] = 'c.academic_year = :academic_year';
            $params['academic_year'] = $filters['academic_year'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(c.class_name ILIKE :search OR c.grade_level ILIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        $role = $filters['role'] ?? 'admin';
        $userId = $filters['user_id'] ?? null;
        if ($role === 'teacher' && $userId !== null) {
            $where[] = "(c.homeroom_teacher_id = :scope_uid OR EXISTS (
                SELECT 1 FROM class_members cm
                WHERE cm.class_id = c.id AND cm.user_id = :scope_uid2 AND cm.membership_role = 'teacher' AND cm.status = 'active'
            ))";
            $params['scope_uid'] = $userId;
            $params['scope_uid2'] = $userId;
        } elseif ($role === 'student' && $userId !== null) {
            $where[] = "EXISTS (
                SELECT 1 FROM class_members cm
                WHERE cm.class_id = c.id AND cm.user_id = :scope_uid AND cm.membership_role = 'student' AND cm.status = 'active'
            )";
            $params['scope_uid'] = $userId;
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM classes c {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $listStmt = $this->pdo->prepare("
            SELECT c.id, c.class_name, c.grade_level, c.academic_year, c.homeroom_teacher_id,
                   ht.full_name AS homeroom_teacher_name, c.description, c.status, c.created_at, c.updated_at,
                   (SELECT COUNT(*) FROM class_members cm WHERE cm.class_id = c.id AND cm.membership_role = 'student' AND cm.status = 'active') AS student_count,
                   (SELECT COUNT(*) FROM class_members cm WHERE cm.class_id = c.id AND cm.membership_role = 'teacher' AND cm.status = 'active') AS teacher_count
            FROM classes c
            LEFT JOIN users ht ON ht.id = c.homeroom_teacher_id
            {$whereSql}
            ORDER BY c.academic_year DESC, c.class_name ASC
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

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT c.id, c.class_name, c.grade_level, c.academic_year, c.homeroom_teacher_id,
                   ht.full_name AS homeroom_teacher_name, c.description, c.status, c.created_at, c.updated_at,
                   (SELECT COUNT(*) FROM class_members cm WHERE cm.class_id = c.id AND cm.membership_role = 'student' AND cm.status = 'active') AS student_count,
                   (SELECT COUNT(*) FROM class_members cm WHERE cm.class_id = c.id AND cm.membership_role = 'teacher' AND cm.status = 'active') AS teacher_count
            FROM classes c
            LEFT JOIN users ht ON ht.id = c.homeroom_teacher_id
            WHERE c.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function userHasAccessToClass(string $classId, string $userId, string $role): bool
    {
        if ($role === 'admin') {
            return true;
        }
        if ($role === 'teacher') {
            $stmt = $this->pdo->prepare("
                SELECT 1 FROM classes c
                WHERE c.id = :class_id
                  AND (
                      c.homeroom_teacher_id = :uid1
                      OR EXISTS (
                          SELECT 1 FROM class_members cm
                          WHERE cm.class_id = c.id AND cm.user_id = :uid2
                            AND cm.membership_role = 'teacher' AND cm.status = 'active'
                      )
                  )
                LIMIT 1
            ");
            $stmt->execute(['class_id' => $classId, 'uid1' => $userId, 'uid2' => $userId]);
            return $stmt->fetchColumn() !== false;
        }

        $stmt = $this->pdo->prepare("
            SELECT 1 FROM class_members
            WHERE class_id = :class_id AND user_id = :user_id
              AND membership_role = 'student' AND status = 'active'
            LIMIT 1
        ");
        $stmt->execute(['class_id' => $classId, 'user_id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO classes (class_name, grade_level, academic_year, homeroom_teacher_id, description, status)
            VALUES (:class_name, :grade_level, :academic_year, :homeroom_teacher_id, :description, :status)
            RETURNING id
        ');
        $stmt->execute([
            'class_name' => $data['class_name'],
            'grade_level' => $data['grade_level'] ?? null,
            'academic_year' => $data['academic_year'],
            'homeroom_teacher_id' => $data['homeroom_teacher_id'] ?? null,
            'description' => $data['description'] ?? null,
            'status' => $data['status'] ?? 'active',
        ]);
        $id = (string) $stmt->fetchColumn();
        /** @var array<string, mixed> */
        return $this->findById($id);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>|null
     */
    public function update(string $id, array $fields): ?array
    {
        $allowed = ['class_name', 'grade_level', 'academic_year', 'homeroom_teacher_id', 'description', 'status'];
        $sets = [];
        $params = ['id' => $id];

        foreach ($allowed as $col) {
            if (array_key_exists($col, $fields)) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = $fields[$col];
            }
        }

        if ($sets === []) {
            return $this->findById($id);
        }

        $stmt = $this->pdo->prepare('UPDATE classes SET ' . implode(', ', $sets) . ' WHERE id = :id RETURNING id');
        $stmt->execute($params);
        $updatedId = $stmt->fetchColumn();
        return $updatedId === false ? null : $this->findById((string) $updatedId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listMembers(string $classId, ?string $statusFilter = 'active'): array
    {
        $where = 'cm.class_id = :class_id';
        $params = ['class_id' => $classId];
        if ($statusFilter !== null && $statusFilter !== '') {
            $where .= ' AND cm.status = :status';
            $params['status'] = $statusFilter;
        }

        $stmt = $this->pdo->prepare("
            SELECT cm.id, cm.class_id, cm.user_id, cm.membership_role, cm.joined_at, cm.status,
                   u.full_name, u.email, u.student_number, u.employee_number, u.status AS user_status
            FROM class_members cm
            JOIN users u ON u.id = cm.user_id
            WHERE {$where}
            ORDER BY cm.membership_role ASC, u.full_name ASC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findMembership(string $classId, string $userId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, class_id, user_id, membership_role, joined_at, status
            FROM class_members
            WHERE class_id = :class_id AND user_id = :user_id
            LIMIT 1
        ');
        $stmt->execute(['class_id' => $classId, 'user_id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function upsertActiveMember(string $classId, string $userId, string $membershipRole): array
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO class_members (class_id, user_id, membership_role, status, joined_at)
            VALUES (:class_id, :user_id, :membership_role, 'active', NOW())
            ON CONFLICT (class_id, user_id)
            DO UPDATE SET membership_role = EXCLUDED.membership_role, status = 'active', joined_at = NOW()
            RETURNING id, class_id, user_id, membership_role, joined_at, status
        ");
        $stmt->execute([
            'class_id' => $classId,
            'user_id' => $userId,
            'membership_role' => $membershipRole,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    public function deactivateMember(string $classId, string $userId): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE class_members
            SET status = 'inactive'
            WHERE class_id = :class_id AND user_id = :user_id AND status = 'active'
        ");
        $stmt->execute(['class_id' => $classId, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }
}
