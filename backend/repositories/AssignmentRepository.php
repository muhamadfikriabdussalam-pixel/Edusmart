<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Data access layer for assignments, submissions, revisions, files, grades, and feedback.
 */
final class AssignmentRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{class_id?: string, status?: string, user_id: string, role: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listAssignments(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['class_id'])) {
            $where[] = 'a.class_id = :class_id';
            $params['class_id'] = $filters['class_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'a.status = :status';
            $params['status'] = $filters['status'];
        }

        $role = $filters['role'];
        $uid = $filters['user_id'];
        if ($role === 'teacher') {
            $where[] = "(c.homeroom_teacher_id = :uid1 OR EXISTS (
                SELECT 1 FROM class_members cm
                WHERE cm.class_id = c.id AND cm.user_id = :uid2 AND cm.membership_role = 'teacher' AND cm.status = 'active'
            ))";
            $params['uid1'] = $uid;
            $params['uid2'] = $uid;
        } elseif ($role === 'student') {
            $where[] = "a.status IN ('published', 'closed') AND EXISTS (
                SELECT 1 FROM class_members cm
                WHERE cm.class_id = c.id AND cm.user_id = :uid AND cm.membership_role = 'student' AND cm.status = 'active'
            )";
            $params['uid'] = $uid;
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM assignments a
            JOIN classes c ON c.id = a.class_id
            {$whereSql}
        ");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $studentSelect = $role === 'student'
            ? ", (SELECT sub.status FROM submissions sub WHERE sub.assignment_id = a.id AND sub.student_id = :sub_uid LIMIT 1) AS my_submission_status,
                 (SELECT sub.assessment_status FROM submissions sub WHERE sub.assignment_id = a.id AND sub.student_id = :sub_uid2 LIMIT 1) AS my_assessment_status,
                 (SELECT sub.id FROM submissions sub WHERE sub.assignment_id = a.id AND sub.student_id = :sub_uid3 LIMIT 1) AS my_submission_id"
            : '';

        $stmt = $this->pdo->prepare("
            SELECT a.id, a.class_id, c.class_name, a.teacher_id, u.full_name AS teacher_name,
                   a.title, a.description, a.start_at, a.deadline_at, a.status, a.created_at, a.updated_at
                   {$studentSelect}
            FROM assignments a
            JOIN classes c ON c.id = a.class_id
            JOIN users u ON u.id = a.teacher_id
            {$whereSql}
            ORDER BY a.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        if ($role === 'student') {
            $stmt->bindValue(':sub_uid', $uid);
            $stmt->bindValue(':sub_uid2', $uid);
            $stmt->bindValue(':sub_uid3', $uid);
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
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT a.id, a.class_id, c.class_name, a.teacher_id, u.full_name AS teacher_name,
                   a.title, a.description, a.start_at, a.deadline_at, a.status, a.created_at, a.updated_at
            FROM assignments a
            JOIN classes c ON c.id = a.class_id
            JOIN users u ON u.id = a.teacher_id
            WHERE a.id = :id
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
    public function create(array $data): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO assignments (class_id, teacher_id, title, description, start_at, deadline_at, status)
            VALUES (:class_id, :teacher_id, :title, :description, :start_at, :deadline_at, :status)
            RETURNING id
        ');
        $stmt->execute([
            'class_id' => $data['class_id'],
            'teacher_id' => $data['teacher_id'],
            'title' => $data['title'],
            'description' => $data['description'],
            'start_at' => $data['start_at'],
            'deadline_at' => $data['deadline_at'],
            'status' => $data['status'] ?? 'draft',
        ]);
        /** @var array<string, mixed> */
        return $this->findById((string) $stmt->fetchColumn());
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>|null
     */
    public function update(string $id, array $fields): ?array
    {
        $allowed = ['title', 'description', 'start_at', 'deadline_at', 'status'];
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

        $stmt = $this->pdo->prepare('UPDATE assignments SET ' . implode(', ', $sets) . ' WHERE id = :id RETURNING id');
        $stmt->execute($params);
        $updated = $stmt->fetchColumn();
        return $updated === false ? null : $this->findById((string) $updated);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAssignmentFiles(string $assignmentId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, assignment_id, file_name, file_path, mime_type, file_size, uploaded_at
            FROM assignment_files
            WHERE assignment_id = :assignment_id
            ORDER BY uploaded_at ASC
        ');
        $stmt->execute(['assignment_id' => $assignmentId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAssignmentFile(string $assignmentId, string $fileId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, assignment_id, file_name, file_path, mime_type, file_size, uploaded_at
            FROM assignment_files
            WHERE id = :file_id AND assignment_id = :assignment_id
            LIMIT 1
        ');
        $stmt->execute(['file_id' => $fileId, 'assignment_id' => $assignmentId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function addAssignmentFile(
        string $assignmentId,
        string $fileName,
        string $filePath,
        string $mimeType,
        int $fileSize
    ): array {
        $stmt = $this->pdo->prepare('
            INSERT INTO assignment_files (assignment_id, file_name, file_path, mime_type, file_size)
            VALUES (:assignment_id, :file_name, :file_path, :mime_type, :file_size)
            RETURNING id, assignment_id, file_name, file_path, mime_type, file_size, uploaded_at
        ');
        $stmt->execute([
            'assignment_id' => $assignmentId,
            'file_name' => $fileName,
            'file_path' => $filePath,
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findSubmissionByAssignmentAndStudent(string $assignmentId, string $studentId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT s.*, a.class_id, a.title AS assignment_title, u.full_name AS student_name
            FROM submissions s
            JOIN assignments a ON a.id = s.assignment_id
            JOIN users u ON u.id = s.student_id
            WHERE s.assignment_id = :assignment_id AND s.student_id = :student_id
            LIMIT 1
        ');
        $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findSubmissionById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT s.*, a.class_id, a.title AS assignment_title, a.deadline_at, u.full_name AS student_name, u.student_number
            FROM submissions s
            JOIN assignments a ON a.id = s.assignment_id
            JOIN users u ON u.id = s.student_id
            WHERE s.id = :id
            LIMIT 1
        ');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function createSubmission(string $assignmentId, string $studentId, ?string $text, string $status): array
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO submissions (
                assignment_id, student_id, submission_text, status, assessment_status, submission_version
            ) VALUES (
                :assignment_id, :student_id, :submission_text, :status, 'pending_review', 1
            )
            RETURNING id
        ");
        $stmt->execute([
            'assignment_id' => $assignmentId,
            'student_id' => $studentId,
            'submission_text' => $text,
            'status' => $status,
        ]);
        /** @var array<string, mixed> */
        return $this->findSubmissionById((string) $stmt->fetchColumn());
    }

    /**
     * Archives the prior returned submission and updates current submission as a new version.
     *
     * @param array<string, mixed> $existing
     * @param array<int, array<string, mixed>> $existingFiles
     * @return array<string, mixed>
     */
    public function resubmitWithRevision(
        array $existing,
        array $existingFiles,
        ?string $newText,
        string $newStatus
    ): array {
        $subId = (string) $existing['id'];

        $revStmt = $this->pdo->prepare('
            INSERT INTO submission_revisions (
                submission_id, version_number, submission_text, files_snapshot,
                submission_status, assessment_status, submitted_at,
                returned_at, returned_by, return_notes
            ) VALUES (
                :submission_id, :version_number, :submission_text, :files_snapshot::jsonb,
                :submission_status, :assessment_status, :submitted_at,
                :returned_at, :returned_by, :return_notes
            )
        ');
        $revStmt->execute([
            'submission_id' => $subId,
            'version_number' => (int) $existing['submission_version'],
            'submission_text' => $existing['submission_text'],
            'files_snapshot' => json_encode($existingFiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'submission_status' => $existing['status'],
            'assessment_status' => $existing['assessment_status'],
            'submitted_at' => $existing['submitted_at'],
            'returned_at' => $existing['returned_at'],
            'returned_by' => $existing['returned_by'],
            'return_notes' => $existing['return_notes'],
        ]);

        // Clear active submission_files links so student uploads fresh files for the new version
        $this->pdo->prepare('DELETE FROM submission_files WHERE submission_id = :id')
            ->execute(['id' => $subId]);

        $upd = $this->pdo->prepare("
            UPDATE submissions
            SET submission_text = :submission_text,
                status = :status,
                assessment_status = 'pending_review',
                submission_version = submission_version + 1,
                allow_resubmission = FALSE,
                submitted_at = NOW()
            WHERE id = :id
        ");
        $upd->execute([
            'id' => $subId,
            'submission_text' => $newText,
            'status' => $newStatus,
        ]);

        /** @var array<string, mixed> */
        return $this->findSubmissionById($subId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listSubmissionsByAssignment(string $assignmentId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT s.id, s.assignment_id, s.student_id, u.full_name AS student_name, u.student_number,
                   s.status, s.assessment_status, s.submission_version, s.allow_resubmission,
                   s.submitted_at, g.score, g.max_score, g.graded_at,
                   (SELECT COUNT(*)::int FROM submission_files sf WHERE sf.submission_id = s.id) AS files_count
            FROM submissions s
            JOIN users u ON u.id = s.student_id
            LEFT JOIN grades g ON g.submission_id = s.id
            WHERE s.assignment_id = :assignment_id
            ORDER BY s.submitted_at DESC
        ');
        $stmt->execute(['assignment_id' => $assignmentId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listSubmissionFiles(string $submissionId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, submission_id, file_name, file_path, mime_type, file_size, uploaded_at
            FROM submission_files
            WHERE submission_id = :submission_id
            ORDER BY uploaded_at ASC
        ');
        $stmt->execute(['submission_id' => $submissionId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findSubmissionFile(string $submissionId, string $fileId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, submission_id, file_name, file_path, mime_type, file_size, uploaded_at
            FROM submission_files
            WHERE id = :file_id AND submission_id = :submission_id
            LIMIT 1
        ');
        $stmt->execute(['file_id' => $fileId, 'submission_id' => $submissionId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function addSubmissionFile(
        string $submissionId,
        string $fileName,
        string $filePath,
        string $mimeType,
        int $fileSize
    ): array {
        $stmt = $this->pdo->prepare('
            INSERT INTO submission_files (submission_id, file_name, file_path, mime_type, file_size)
            VALUES (:submission_id, :file_name, :file_path, :mime_type, :file_size)
            RETURNING id, submission_id, file_name, file_path, mime_type, file_size, uploaded_at
        ');
        $stmt->execute([
            'submission_id' => $submissionId,
            'file_name' => $fileName,
            'file_path' => $filePath,
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * @return array<string, mixed>
     */
    public function upsertGrade(string $submissionId, string $teacherId, float $score, float $maxScore): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO grades (submission_id, graded_by, score, max_score)
            VALUES (:submission_id, :graded_by, :score, :max_score)
            ON CONFLICT (submission_id)
            DO UPDATE SET graded_by = EXCLUDED.graded_by, score = EXCLUDED.score, max_score = EXCLUDED.max_score, graded_at = NOW()
            RETURNING id, submission_id, graded_by, score, max_score, graded_at, updated_at
        ');
        $stmt->execute([
            'submission_id' => $submissionId,
            'graded_by' => $teacherId,
            'score' => $score,
            'max_score' => $maxScore,
        ]);
        /** @var array<string, mixed> */
        $grade = $stmt->fetch();

        $this->pdo->prepare("UPDATE submissions SET assessment_status = 'graded' WHERE id = :id")
            ->execute(['id' => $submissionId]);

        return $grade;
    }

    /**
     * @return array<string, mixed>
     */
    public function addFeedback(string $submissionId, string $teacherId, string $feedbackText): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO feedback (submission_id, teacher_id, feedback_text)
            VALUES (:submission_id, :teacher_id, :feedback_text)
            RETURNING id, submission_id, teacher_id, feedback_text, created_at, updated_at
        ');
        $stmt->execute([
            'submission_id' => $submissionId,
            'teacher_id' => $teacherId,
            'feedback_text' => $feedbackText,
        ]);
        /** @var array<string, mixed> */
        $fb = $stmt->fetch();

        $this->pdo->prepare("
            UPDATE submissions
            SET assessment_status = 'reviewed'
            WHERE id = :id AND assessment_status = 'pending_review'
        ")->execute(['id' => $submissionId]);

        return $fb;
    }

    /**
     * @return array<string, mixed>
     */
    public function returnSubmission(string $submissionId, string $teacherId, bool $allowResubmission, ?string $returnNotes): array
    {
        $stmt = $this->pdo->prepare("
            UPDATE submissions
            SET status = 'returned',
                assessment_status = 'returned',
                allow_resubmission = :allow_resubmission,
                returned_at = NOW(),
                returned_by = :returned_by,
                return_notes = :return_notes
            WHERE id = :id
        ");
        $stmt->execute([
            'id' => $submissionId,
            'allow_resubmission' => $allowResubmission ? 'true' : 'false',
            'returned_by' => $teacherId,
            'return_notes' => $returnNotes,
        ]);
        /** @var array<string, mixed> */
        return $this->findSubmissionById($submissionId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findGradeBySubmission(string $submissionId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT g.id, g.submission_id, g.graded_by, u.full_name AS graded_by_name,
                   g.score, g.max_score, g.graded_at, g.updated_at
            FROM grades g
            JOIN users u ON u.id = g.graded_by
            WHERE g.submission_id = :submission_id
            LIMIT 1
        ');
        $stmt->execute(['submission_id' => $submissionId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listFeedbackBySubmission(string $submissionId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT f.id, f.submission_id, f.teacher_id, u.full_name AS teacher_name,
                   f.feedback_text, f.created_at, f.updated_at
            FROM feedback f
            JOIN users u ON u.id = f.teacher_id
            WHERE f.submission_id = :submission_id
            ORDER BY f.created_at DESC
        ');
        $stmt->execute(['submission_id' => $submissionId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listRevisionsBySubmission(string $submissionId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, submission_id, version_number, submission_text, files_snapshot,
                   submission_status, assessment_status, submitted_at, returned_at, return_notes, archived_at
            FROM submission_revisions
            WHERE submission_id = :submission_id
            ORDER BY version_number DESC
        ');
        $stmt->execute(['submission_id' => $submissionId]);
        return $stmt->fetchAll();
    }
}
