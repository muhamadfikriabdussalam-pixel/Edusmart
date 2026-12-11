<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Data access layer for Learning Center materials and learning_progress.
 */
final class LearningRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{class_id?: string, category?: string, status?: string, user_id: string, role: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listMaterials(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['class_id'])) {
            $where[] = 'm.class_id = :class_id';
            $params['class_id'] = $filters['class_id'];
        }
        if (!empty($filters['category'])) {
            $where[] = 'm.category = :category';
            $params['category'] = $filters['category'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'm.status = :status';
            $params['status'] = $filters['status'];
        }

        $role = $filters['role'];
        $uid = $filters['user_id'];
        if ($role === 'student') {
            $where[] = "m.status = 'published' AND (
                m.class_id IS NULL
                OR EXISTS (
                    SELECT 1 FROM class_members cm
                    WHERE cm.class_id = m.class_id AND cm.user_id = :uid AND cm.membership_role = 'student' AND cm.status = 'active'
                )
            )";
            $params['uid'] = $uid;
        } elseif ($role === 'teacher') {
            $where[] = "(
                m.class_id IS NULL AND (m.status = 'published' OR m.created_by = :uid_owner)
                OR EXISTS (
                    SELECT 1 FROM classes c
                    WHERE c.id = m.class_id AND (
                        c.homeroom_teacher_id = :uid1
                        OR EXISTS (
                            SELECT 1 FROM class_members cm
                            WHERE cm.class_id = c.id AND cm.user_id = :uid2 AND cm.membership_role = 'teacher' AND cm.status = 'active'
                        )
                    )
                )
            )";
            $params['uid_owner'] = $uid;
            $params['uid1'] = $uid;
            $params['uid2'] = $uid;
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM materials m {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT m.id, m.class_id, c.class_name, m.title, m.description, m.category,
                   m.file_path, m.created_by, u.full_name AS author_name, m.status, m.created_at, m.updated_at,
                   lp.progress_status, lp.progress_percentage
            FROM materials m
            LEFT JOIN classes c ON c.id = m.class_id
            LEFT JOIN users u ON u.id = m.created_by
            LEFT JOIN learning_progress lp ON lp.material_id = m.id AND lp.user_id = :progress_uid
            {$whereSql}
            ORDER BY m.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':progress_uid', $uid);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findMaterialById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT m.*, c.class_name, u.full_name AS author_name
            FROM materials m
            LEFT JOIN classes c ON c.id = m.class_id
            LEFT JOIN users u ON u.id = m.created_by
            WHERE m.id = :id
            LIMIT 1
        ');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createMaterial(array $data): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO materials (class_id, title, description, category, content, created_by, status)
            VALUES (:class_id, :title, :description, :category, :content, :created_by, :status)
            RETURNING id
        ');
        $stmt->execute([
            'class_id' => $data['class_id'],
            'title' => $data['title'],
            'description' => $data['description'],
            'category' => $data['category'],
            'content' => $data['content'],
            'created_by' => $data['created_by'],
            'status' => $data['status'] ?? 'draft',
        ]);
        /** @var array<string, mixed> */
        return $this->findMaterialById((string) $stmt->fetchColumn());
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>|null
     */
    public function updateMaterial(string $id, array $fields): ?array
    {
        $allowed = ['class_id', 'title', 'description', 'category', 'content', 'file_path', 'status'];
        $sets = [];
        $params = ['id' => $id];

        foreach ($allowed as $col) {
            if (array_key_exists($col, $fields)) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = $fields[$col];
            }
        }
        if ($sets === []) {
            return $this->findMaterialById($id);
        }

        $stmt = $this->pdo->prepare('UPDATE materials SET ' . implode(', ', $sets) . ' WHERE id = :id RETURNING id');
        $stmt->execute($params);
        $updated = $stmt->fetchColumn();
        return $updated === false ? null : $this->findMaterialById((string) $updated);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listUserProgress(string $userId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT lp.id, lp.user_id, lp.material_id, m.title AS material_title, m.category, m.class_id,
                   lp.progress_status, lp.progress_percentage, lp.started_at, lp.completed_at, lp.updated_at
            FROM learning_progress lp
            JOIN materials m ON m.id = lp.material_id
            WHERE lp.user_id = :user_id
            ORDER BY lp.updated_at DESC
        ');
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findProgressById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM learning_progress WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function upsertProgress(string $userId, string $materialId, string $status, float $percentage): array
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO learning_progress (
                user_id, material_id, progress_status, progress_percentage,
                started_at, completed_at
            ) VALUES (
                :user_id, :material_id, :progress_status, :progress_percentage,
                CASE WHEN :st1 <> 'not_started' THEN NOW() ELSE NULL END,
                CASE WHEN :st2 = 'completed' THEN NOW() ELSE NULL END
            )
            ON CONFLICT (user_id, material_id)
            DO UPDATE SET
                progress_status = EXCLUDED.progress_status,
                progress_percentage = EXCLUDED.progress_percentage,
                started_at = COALESCE(learning_progress.started_at, EXCLUDED.started_at),
                completed_at = CASE
                    WHEN EXCLUDED.progress_status = 'completed' THEN COALESCE(learning_progress.completed_at, NOW())
                    ELSE learning_progress.completed_at
                END
            RETURNING *
        ");
        $stmt->execute([
            'user_id' => $userId,
            'material_id' => $materialId,
            'progress_status' => $status,
            'progress_percentage' => $percentage,
            'st1' => $status,
            'st2' => $status,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }
}
