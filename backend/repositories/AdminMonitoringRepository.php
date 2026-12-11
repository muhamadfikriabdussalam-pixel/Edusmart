<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Aggregated read-only queries for Admin Dashboard overview, monitoring, and reports.
 * Respects user privacy (never exposes private AI chat message contents).
 */
final class AdminMonitoringRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function getOverviewStats(): array
    {
        $counts = $this->pdo->query("
            SELECT
                (SELECT COUNT(*) FROM users) AS total_users,
                (SELECT COUNT(*) FROM users WHERE status = 'active') AS active_users,
                (SELECT COUNT(*) FROM users WHERE role = 'teacher') AS total_teachers,
                (SELECT COUNT(*) FROM users WHERE role = 'student') AS total_students,
                (SELECT COUNT(*) FROM preregistrations WHERE status = 'pending') AS pending_preregistrations,
                (SELECT COUNT(*) FROM classes WHERE status = 'active') AS active_classes,
                (SELECT COUNT(*) FROM attendance_sessions) AS total_attendance_sessions,
                (SELECT COUNT(*) FROM attendance_records) AS total_attendance_records,
                (SELECT COUNT(*) FROM assignments) AS total_assignments,
                (SELECT COUNT(*) FROM submissions) AS total_submissions,
                (SELECT COUNT(*) FROM ecolens_history) AS total_ecolens_scans,
                (SELECT COUNT(*) FROM conversations) AS total_ai_conversations
        ")->fetch();

        $attendanceBreakdown = $this->pdo->query('
            SELECT attendance_status, COUNT(*)::int AS total
            FROM attendance_records
            GROUP BY attendance_status
        ')->fetchAll();

        $recentAudit = $this->pdo->query('
            SELECT a.id, a.action, a.entity_type, a.entity_id, a.created_at,
                   u.full_name AS actor_name, u.role AS actor_role
            FROM audit_logs a
            LEFT JOIN users u ON u.id = a.user_id
            ORDER BY a.created_at DESC
            LIMIT 10
        ')->fetchAll();

        return [
            'counts' => $counts ?: [],
            'attendance_breakdown' => $attendanceBreakdown,
            'recent_activity' => $recentAudit,
        ];
    }

    /**
     * @param array{class_id?: string, date?: string, status?: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listAttendanceMonitoring(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['class_id'])) {
            $where[] = 's.class_id = :class_id';
            $params['class_id'] = $filters['class_id'];
        }
        if (!empty($filters['date'])) {
            $where[] = 's.attendance_date = :attendance_date';
            $params['attendance_date'] = $filters['date'];
        }
        if (!empty($filters['status'])) {
            $where[] = 's.status = :status';
            $params['status'] = $filters['status'];
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM attendance_sessions s {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT s.id, s.class_id, c.class_name, s.teacher_id, u.full_name AS teacher_name,
                   s.title, s.attendance_date, s.started_at, s.ended_at, s.status,
                   COUNT(r.id)::int AS total_records,
                   COUNT(*) FILTER (WHERE r.attendance_status = 'present')::int AS present_count,
                   COUNT(*) FILTER (WHERE r.attendance_status = 'late')::int AS late_count,
                   COUNT(*) FILTER (WHERE r.attendance_status = 'absent')::int AS absent_count,
                   COUNT(*) FILTER (WHERE r.attendance_status = 'excused')::int AS excused_count,
                   COUNT(*) FILTER (WHERE r.attendance_status = 'sick')::int AS sick_count
            FROM attendance_sessions s
            JOIN classes c ON c.id = s.class_id
            JOIN users u ON u.id = s.teacher_id
            LEFT JOIN attendance_records r ON r.session_id = s.id
            {$whereSql}
            GROUP BY s.id, c.class_name, u.full_name
            ORDER BY s.attendance_date DESC, s.started_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
        ];
    }

    /**
     * @param array{class_id?: string, teacher_id?: string, status?: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listAssignmentMonitoring(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['class_id'])) {
            $where[] = 'a.class_id = :class_id';
            $params['class_id'] = $filters['class_id'];
        }
        if (!empty($filters['teacher_id'])) {
            $where[] = 'a.teacher_id = :teacher_id';
            $params['teacher_id'] = $filters['teacher_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'a.status = :status';
            $params['status'] = $filters['status'];
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM assignments a {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT a.id, a.class_id, c.class_name, a.teacher_id, u.full_name AS teacher_name,
                   a.title, a.start_at, a.deadline_at, a.status, a.created_at,
                   COUNT(sub.id)::int AS submission_count,
                   COUNT(*) FILTER (WHERE sub.assessment_status = 'graded')::int AS graded_count,
                   COUNT(*) FILTER (WHERE sub.status = 'late')::int AS late_count
            FROM assignments a
            JOIN classes c ON c.id = a.class_id
            JOIN users u ON u.id = a.teacher_id
            LEFT JOIN submissions sub ON sub.assignment_id = a.id
            {$whereSql}
            GROUP BY a.id, c.class_name, u.full_name
            ORDER BY a.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
        ];
    }

    /**
     * Aggregate AI monitoring metrics without exposing private user chat content.
     *
     * @return array<string, mixed>
     */
    public function getAiMonitoringSummary(): array
    {
        $ecolensByStatus = $this->pdo->query('
            SELECT processing_status, COUNT(*)::int AS total
            FROM ecolens_history
            GROUP BY processing_status
        ')->fetchAll();

        $ecolensByLabel = $this->pdo->query('
            SELECT COALESCE(predicted_label, \'unknown\') AS label, COUNT(*)::int AS total
            FROM ecolens_history
            GROUP BY COALESCE(predicted_label, \'unknown\')
            ORDER BY total DESC
        ')->fetchAll();

        $assistantTotals = $this->pdo->query('
            SELECT
                (SELECT COUNT(*)::int FROM conversations) AS total_conversations,
                (SELECT COUNT(*)::int FROM chat_messages) AS total_messages,
                (SELECT COUNT(*)::int FROM knowledge_documents WHERE validation_status = \'approved\') AS approved_kb_documents,
                (SELECT COUNT(*)::int FROM knowledge_chunks) AS indexed_kb_chunks
        ')->fetch();

        $feedbackSummary = $this->pdo->query('
            SELECT module_name, review_status, COUNT(*)::int AS total
            FROM ai_feedback
            GROUP BY module_name, review_status
        ')->fetchAll();

        $models = $this->pdo->query('
            SELECT id, module_name, model_name, model_version, deployment_status, released_at, created_at
            FROM ai_models
            ORDER BY created_at DESC
            LIMIT 20
        ')->fetchAll();

        return [
            'ecolens' => [
                'by_status' => $ecolensByStatus,
                'by_label' => $ecolensByLabel,
            ],
            'knowledge_assistant' => $assistantTotals ?: [],
            'feedback_summary' => $feedbackSummary,
            'models' => $models,
        ];
    }

    /**
     * @param array{class_id?: string, date_from?: string, date_to?: string} $filters
     * @return array<string, mixed>
     */
    public function getReports(array $filters): array
    {
        $classFilterSql = '';
        $attDateSql = '';
        $assignDateSql = '';
        $params = [];

        if (!empty($filters['class_id'])) {
            $classFilterSql = 'AND c.id = :class_id';
            $params['class_id'] = $filters['class_id'];
        }
        if (!empty($filters['date_from'])) {
            $attDateSql .= ' AND s.attendance_date >= :date_from';
            $assignDateSql .= ' AND a.created_at::date >= :date_from';
            $params['date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $attDateSql .= ' AND s.attendance_date <= :date_to';
            $assignDateSql .= ' AND a.created_at::date <= :date_to';
            $params['date_to'] = $filters['date_to'];
        }

        $classStmt = $this->pdo->prepare("
            SELECT c.id AS class_id, c.class_name, c.academic_year,
                   (SELECT COUNT(*)::int FROM class_members cm WHERE cm.class_id = c.id AND cm.membership_role = 'student' AND cm.status = 'active') AS active_students,
                   (SELECT COUNT(*)::int FROM attendance_sessions s WHERE s.class_id = c.id {$attDateSql}) AS attendance_sessions,
                   (SELECT COUNT(*)::int FROM attendance_records r JOIN attendance_sessions s ON s.id = r.session_id WHERE s.class_id = c.id {$attDateSql} AND r.attendance_status = 'present') AS present_total,
                   (SELECT COUNT(*)::int FROM attendance_records r JOIN attendance_sessions s ON s.id = r.session_id WHERE s.class_id = c.id {$attDateSql} AND r.attendance_status = 'late') AS late_total,
                   (SELECT COUNT(*)::int FROM attendance_records r JOIN attendance_sessions s ON s.id = r.session_id WHERE s.class_id = c.id {$attDateSql} AND r.attendance_status = 'absent') AS absent_total,
                   (SELECT COUNT(*)::int FROM attendance_records r JOIN attendance_sessions s ON s.id = r.session_id WHERE s.class_id = c.id {$attDateSql} AND r.attendance_status = 'excused') AS excused_total,
                   (SELECT COUNT(*)::int FROM attendance_records r JOIN attendance_sessions s ON s.id = r.session_id WHERE s.class_id = c.id {$attDateSql} AND r.attendance_status = 'sick') AS sick_total,
                   (SELECT COUNT(*)::int FROM assignments a WHERE a.class_id = c.id {$assignDateSql}) AS assignments_total,
                   (SELECT COUNT(*)::int FROM submissions sub JOIN assignments a ON a.id = sub.assignment_id WHERE a.class_id = c.id {$assignDateSql}) AS submissions_total
            FROM classes c
            WHERE c.status = 'active' {$classFilterSql}
            ORDER BY c.academic_year DESC, c.class_name ASC
        ");
        $classStmt->execute($params);

        return [
            'filters' => $filters,
            'class_summary' => $classStmt->fetchAll(),
        ];
    }
}
