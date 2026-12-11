<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Read-only paginated repository for audit_logs (Admin only).
 */
final class AuditLogRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{user_id?: string, action?: string, entity_type?: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listPaginated(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['user_id'])) {
            $where[] = 'a.user_id = :user_id';
            $params['user_id'] = $filters['user_id'];
        }
        if (!empty($filters['action'])) {
            $where[] = 'a.action = :action';
            $params['action'] = $filters['action'];
        }
        if (!empty($filters['entity_type'])) {
            $where[] = 'a.entity_type = :entity_type';
            $params['entity_type'] = $filters['entity_type'];
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM audit_logs a {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $listStmt = $this->pdo->prepare("
            SELECT a.id, a.user_id, u.full_name AS actor_name, u.role AS actor_role,
                   a.action, a.entity_type, a.entity_id, a.details, a.ip_address, a.created_at
            FROM audit_logs a
            LEFT JOIN users u ON u.id = a.user_id
            {$whereSql}
            ORDER BY a.created_at DESC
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
