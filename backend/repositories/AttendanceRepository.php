<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Data access layer for Smart Attendance sessions, records, and biometric consents.
 */
final class AttendanceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{class_id?: string, status?: string, date?: string, user_id: string, role: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listSessions(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['class_id'])) {
            $where[] = 's.class_id = :class_id';
            $params['class_id'] = $filters['class_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 's.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['date'])) {
            $where[] = 's.attendance_date = :attendance_date';
            $params['attendance_date'] = $filters['date'];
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
            $where[] = "EXISTS (
                SELECT 1 FROM class_members cm
                WHERE cm.class_id = c.id AND cm.user_id = :uid AND cm.membership_role = 'student' AND cm.status = 'active'
            )";
            $params['uid'] = $uid;
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM attendance_sessions s
            JOIN classes c ON c.id = s.class_id
            {$whereSql}
        ");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT s.id, s.class_id, c.class_name, s.teacher_id, u.full_name AS teacher_name,
                   s.title, s.attendance_date, s.started_at, s.ended_at, s.status, s.created_at,
                   (SELECT COUNT(*)::int FROM attendance_records r WHERE r.session_id = s.id) AS recorded_count
            FROM attendance_sessions s
            JOIN classes c ON c.id = s.class_id
            JOIN users u ON u.id = s.teacher_id
            {$whereSql}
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
     * @return array<string, mixed>|null
     */
    public function findSessionById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT s.id, s.class_id, c.class_name, s.teacher_id, u.full_name AS teacher_name,
                   s.title, s.attendance_date, s.started_at, s.ended_at, s.status, s.created_at
            FROM attendance_sessions s
            JOIN classes c ON c.id = s.class_id
            JOIN users u ON u.id = s.teacher_id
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
    public function createSession(string $classId, string $teacherId, string $title, string $date): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO attendance_sessions (class_id, teacher_id, title, attendance_date)
            VALUES (:class_id, :teacher_id, :title, :attendance_date)
            RETURNING id
        ');
        $stmt->execute([
            'class_id' => $classId,
            'teacher_id' => $teacherId,
            'title' => $title,
            'attendance_date' => $date,
        ]);
        $id = (string) $stmt->fetchColumn();
        /** @var array<string, mixed> */
        return $this->findSessionById($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function closeSession(string $id): ?array
    {
        $stmt = $this->pdo->prepare("
            UPDATE attendance_sessions
            SET status = 'closed', ended_at = NOW()
            WHERE id = :id AND status = 'open'
            RETURNING id
        ");
        $stmt->execute(['id' => $id]);
        $updated = $stmt->fetchColumn();
        return $updated === false ? null : $this->findSessionById((string) $updated);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listSessionRecords(string $sessionId, ?string $onlyStudentId = null): array
    {
        $where = 'r.session_id = :session_id';
        $params = ['session_id' => $sessionId];
        if ($onlyStudentId !== null) {
            $where .= ' AND r.student_id = :student_id';
            $params['student_id'] = $onlyStudentId;
        }

        $stmt = $this->pdo->prepare("
            SELECT r.id, r.session_id, r.student_id, stu.full_name AS student_name, stu.student_number,
                   r.attendance_status, r.attendance_method, r.confidence_score,
                   r.verification_status, r.verified_by, r.notes, r.recorded_at, r.created_at, r.updated_at
            FROM attendance_records r
            JOIN users stu ON stu.id = r.student_id
            WHERE {$where}
            ORDER BY stu.full_name ASC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listClassActiveStudents(string $classId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT u.id AS student_id, u.full_name, u.student_number,
                   EXISTS (
                       SELECT 1 FROM biometric_consents bc
                       WHERE bc.student_id = u.id AND bc.consent_status = 'granted'
                   ) AS has_biometric_consent
            FROM class_members cm
            JOIN users u ON u.id = cm.user_id
            WHERE cm.class_id = :class_id
              AND cm.membership_role = 'student'
              AND cm.status = 'active'
              AND u.status = 'active'
            ORDER BY u.full_name ASC
        ");
        $stmt->execute(['class_id' => $classId]);
        return $stmt->fetchAll();
    }

    public function isStudentActiveInClass(string $classId, string $studentId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM class_members cm
            JOIN users u ON u.id = cm.user_id
            WHERE cm.class_id = :class_id
              AND cm.user_id = :student_id
              AND cm.membership_role = 'student'
              AND cm.status = 'active'
              AND u.role = 'student'
              AND u.status = 'active'
            LIMIT 1
        ");
        $stmt->execute(['class_id' => $classId, 'student_id' => $studentId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findRecordById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT r.id, r.session_id, s.class_id, r.student_id, stu.full_name AS student_name,
                   r.attendance_status, r.attendance_method, r.confidence_score,
                   r.verification_status, r.verified_by, r.notes, r.recorded_at, r.created_at, r.updated_at
            FROM attendance_records r
            JOIN attendance_sessions s ON s.id = r.session_id
            JOIN users stu ON stu.id = r.student_id
            WHERE r.id = :id
            LIMIT 1
        ');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findRecordBySessionAndStudent(string $sessionId, string $studentId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id FROM attendance_records
            WHERE session_id = :session_id AND student_id = :student_id
            LIMIT 1
        ');
        $stmt->execute(['session_id' => $sessionId, 'student_id' => $studentId]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : $this->findRecordById((string) $id);
    }

    /**
     * @return array<string, mixed>
     */
    public function createManualRecord(
        string $sessionId,
        string $studentId,
        string $status,
        string $verifiedBy,
        ?string $notes
    ): array {
        $stmt = $this->pdo->prepare("
            INSERT INTO attendance_records (
                session_id, student_id, attendance_status, attendance_method,
                verification_status, verified_by, notes
            ) VALUES (
                :session_id, :student_id, :attendance_status, 'manual',
                'verified', :verified_by, :notes
            )
            RETURNING id
        ");
        $stmt->execute([
            'session_id' => $sessionId,
            'student_id' => $studentId,
            'attendance_status' => $status,
            'verified_by' => $verifiedBy,
            'notes' => $notes,
        ]);
        $id = (string) $stmt->fetchColumn();
        /** @var array<string, mixed> */
        return $this->findRecordById($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function updateVerification(
        string $recordId,
        string $verificationStatus,
        string $verifiedBy,
        ?string $newStatus,
        ?string $notes
    ): ?array {
        $sets = ['verification_status = :verification_status', 'verified_by = :verified_by'];
        $params = [
            'id' => $recordId,
            'verification_status' => $verificationStatus,
            'verified_by' => $verifiedBy,
        ];
        if ($newStatus !== null) {
            $sets[] = 'attendance_status = :attendance_status';
            $params['attendance_status'] = $newStatus;
        }
        if ($notes !== null) {
            $sets[] = 'notes = :notes';
            $params['notes'] = $notes;
        }

        $stmt = $this->pdo->prepare('UPDATE attendance_records SET ' . implode(', ', $sets) . ' WHERE id = :id RETURNING id');
        $stmt->execute($params);
        $id = $stmt->fetchColumn();
        return $id === false ? null : $this->findRecordById((string) $id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function correctRecord(string $recordId, string $status, string $verifiedBy, ?string $notes): ?array
    {
        $stmt = $this->pdo->prepare('
            UPDATE attendance_records
            SET attendance_status = :status,
                verified_by = :verified_by,
                notes = :notes
            WHERE id = :id
            RETURNING id
        ');
        $stmt->execute([
            'id' => $recordId,
            'status' => $status,
            'verified_by' => $verifiedBy,
            'notes' => $notes,
        ]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : $this->findRecordById((string) $id);
    }

    /**
     * @param array{class_id?: string, date?: string, user_id: string, role: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listHistory(array $filters, int $limit, int $offset): array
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

        if ($filters['role'] === 'student') {
            $where[] = 'r.student_id = :student_id';
            $params['student_id'] = $filters['user_id'];
        } elseif ($filters['role'] === 'teacher') {
            $where[] = "(c.homeroom_teacher_id = :uid1 OR EXISTS (
                SELECT 1 FROM class_members cm
                WHERE cm.class_id = c.id AND cm.user_id = :uid2 AND cm.membership_role = 'teacher' AND cm.status = 'active'
            ))";
            $params['uid1'] = $filters['user_id'];
            $params['uid2'] = $filters['user_id'];
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM attendance_records r
            JOIN attendance_sessions s ON s.id = r.session_id
            JOIN classes c ON c.id = s.class_id
            {$whereSql}
        ");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT r.id, r.session_id, s.title AS session_title, s.attendance_date,
                   s.class_id, c.class_name, r.student_id, stu.full_name AS student_name,
                   r.attendance_status, r.attendance_method, r.confidence_score,
                   r.verification_status, r.notes, r.recorded_at
            FROM attendance_records r
            JOIN attendance_sessions s ON s.id = r.session_id
            JOIN classes c ON c.id = s.class_id
            JOIN users stu ON stu.id = r.student_id
            {$whereSql}
            ORDER BY s.attendance_date DESC, r.recorded_at DESC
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
     * @return array<string, mixed>|null
     */
    public function findLatestConsentForStudent(string $studentId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, student_id, consent_status, consent_source, guardian_name,
                   policy_version, granted_at, withdrawn_at, withdrawal_reason
            FROM biometric_consents
            WHERE student_id = :student_id
            ORDER BY created_at DESC
            LIMIT 1
        ');
        $stmt->execute(['student_id' => $studentId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function grantConsent(
        string $studentId,
        string $source,
        ?string $guardianName,
        string $policyVersion,
        string $recordedBy
    ): array {
        $this->pdo->prepare("
            UPDATE biometric_consents
            SET consent_status = 'expired'
            WHERE student_id = :student_id AND consent_status = 'granted'
        ")->execute(['student_id' => $studentId]);

        $stmt = $this->pdo->prepare("
            INSERT INTO biometric_consents (
                student_id, consent_status, consent_source, guardian_name, policy_version, recorded_by
            ) VALUES (
                :student_id, 'granted', :consent_source, :guardian_name, :policy_version, :recorded_by
            )
            RETURNING id, student_id, consent_status, consent_source, guardian_name, policy_version, granted_at
        ");
        $stmt->execute([
            'student_id' => $studentId,
            'consent_source' => $source,
            'guardian_name' => $guardianName,
            'policy_version' => $policyVersion,
            'recorded_by' => $recordedBy,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    public function withdrawConsentAndRevokeEmbeddings(string $studentId, ?string $reason): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE biometric_consents
            SET consent_status = 'withdrawn',
                withdrawn_at = NOW(),
                withdrawal_reason = :reason
            WHERE student_id = :student_id AND consent_status = 'granted'
        ");
        $stmt->execute(['student_id' => $studentId, 'reason' => $reason]);
        $updated = $stmt->rowCount() > 0;

        $this->pdo->prepare("
            UPDATE face_embeddings
            SET status = 'revoked', revoked_at = NOW()
            WHERE student_id = :student_id AND status = 'active'
        ")->execute(['student_id' => $studentId]);

        return $updated;
    }

    /**
     * @return array<string, mixed>
     */
    public function upsertFaceEmbedding(
        string $studentId,
        string $consentId,
        ?string $aiModelId,
        string $modelVersion,
        string $encryptedEmbedding,
        int $embeddingDim,
        ?string $enrollmentPhotoPath,
        ?float $qualityScore,
        string $enrolledBy
    ): array {
        $this->pdo->prepare("
            UPDATE face_embeddings
            SET status = 'revoked', revoked_at = NOW()
            WHERE student_id = :student_id AND status = 'active'
        ")->execute(['student_id' => $studentId]);

        $stmt = $this->pdo->prepare("
            INSERT INTO face_embeddings (
                student_id, consent_id, ai_model_id, model_version,
                embedding_encrypted, embedding_dim, enrollment_photo_path,
                quality_score, status, enrolled_by
            ) VALUES (
                :student_id, :consent_id, :ai_model_id, :model_version,
                :embedding_encrypted, :embedding_dim, :enrollment_photo_path,
                :quality_score, 'active', :enrolled_by
            )
            RETURNING id, student_id, consent_id, model_version, embedding_dim, quality_score, status, created_at
        ");
        $stmt->execute([
            'student_id' => $studentId,
            'consent_id' => $consentId,
            'ai_model_id' => $aiModelId,
            'model_version' => $modelVersion,
            'embedding_encrypted' => $encryptedEmbedding,
            'embedding_dim' => $embeddingDim,
            'enrollment_photo_path' => $enrollmentPhotoPath,
            'quality_score' => $qualityScore,
            'enrolled_by' => $enrolledBy,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listMyFaceEmbeddingMetadata(string $studentId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, student_id, consent_id, model_version, embedding_dim, quality_score, status, created_at, revoked_at
            FROM face_embeddings
            WHERE student_id = :student_id
            ORDER BY created_at DESC
            LIMIT 10
        ');
        $stmt->execute(['student_id' => $studentId]);
        return $stmt->fetchAll();
    }

    /**
     * Loads active encrypted biometric templates strictly for students enrolled in the class
     * who have a currently granted biometric consent.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listConsentedClassEmbeddings(string $classId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT ON (fe.student_id)
                   fe.student_id, u.full_name AS student_name, fe.embedding_encrypted,
                   fe.model_version, fe.embedding_dim
            FROM face_embeddings fe
            JOIN users u ON u.id = fe.student_id
            JOIN class_members cm ON cm.user_id = fe.student_id
            JOIN biometric_consents bc ON bc.id = fe.consent_id
            WHERE cm.class_id = :class_id
              AND cm.membership_role = 'student'
              AND cm.status = 'active'
              AND u.status = 'active'
              AND fe.status = 'active'
              AND bc.consent_status = 'granted'
            ORDER BY fe.student_id, fe.created_at DESC
        ");
        $stmt->execute(['class_id' => $classId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>
     */
    public function createFaceVerifiedRecord(
        string $sessionId,
        string $studentId,
        string $status,
        ?float $confidenceScore,
        ?string $photoPath,
        string $verifiedBy,
        ?string $notes
    ): array {
        $stmt = $this->pdo->prepare("
            INSERT INTO attendance_records (
                session_id, student_id, attendance_status, attendance_method,
                photo_path, confidence_score, verification_status, verified_by, notes
            ) VALUES (
                :session_id, :student_id, :attendance_status, 'face',
                :photo_path, :confidence_score, 'verified', :verified_by, :notes
            )
            RETURNING id
        ");
        $stmt->execute([
            'session_id' => $sessionId,
            'student_id' => $studentId,
            'attendance_status' => $status,
            'photo_path' => $photoPath,
            'confidence_score' => $confidenceScore,
            'verified_by' => $verifiedBy,
            'notes' => $notes,
        ]);
        $id = (string) $stmt->fetchColumn();
        /** @var array<string, mixed> */
        return $this->findRecordById($id);
    }
}
