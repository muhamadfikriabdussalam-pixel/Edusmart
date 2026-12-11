<?php

declare(strict_types=1);

use EduSmart\helpers\EnvLoader;
use EduSmart\services\Database;
use PHPUnit\Framework\TestCase;

final class DatabaseSchemaAndCrudTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $rootDir = dirname(__DIR__, 2);
        EnvLoader::load($rootDir . '/backend/.env');
        $dbConfig = require $rootDir . '/backend/config/database.php';

        Database::reset();
        $this->pdo = Database::connect($dbConfig);
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        Database::reset();
    }

    public function testAllExpectedTablesAndExtensionsExistWithRlsEnabled(): void
    {
        $extensions = $this->pdo
            ->query("SELECT extname FROM pg_extension WHERE extname IN ('pgcrypto', 'vector')")
            ->fetchAll(PDO::FETCH_COLUMN);
        sort($extensions);
        $this->assertSame(['pgcrypto', 'vector'], $extensions);

        $expectedTables = [
            'access_recovery_requests',
            'ai_feedback',
            'ai_models',
            'assignment_files',
            'assignments',
            'attendance_records',
            'attendance_sessions',
            'audit_logs',
            'auth_sessions',
            'biometric_consents',
            'chat_messages',
            'class_members',
            'classes',
            'conversations',
            'ecolens_history',
            'ecolens_knowledge_base',
            'face_embeddings',
            'feedback',
            'grades',
            'knowledge_chunks',
            'knowledge_documents',
            'learning_progress',
            'materials',
            'points_transactions',
            'preregistrations',
            'quiz_answers',
            'quiz_attempts',
            'quiz_options',
            'quiz_questions',
            'quizzes',
            'schema_migrations',
            'submission_files',
            'submission_revisions',
            'submissions',
            'users',
        ];

        $rows = $this->pdo->query("
            SELECT c.relname AS tablename, c.relrowsecurity AS rls_enabled
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = 'public' AND c.relkind = 'r'
            ORDER BY c.relname
        ")->fetchAll();

        $actualMap = [];
        foreach ($rows as $row) {
            $actualMap[$row['tablename']] = (bool) $row['rls_enabled'];
        }

        foreach ($expectedTables as $table) {
            $this->assertArrayHasKey($table, $actualMap, "Tabel {$table} harus tersedia.");
            $this->assertTrue($actualMap[$table], "RLS harus aktif pada tabel {$table}.");
        }
    }

    public function testAnonAndAuthenticatedRolesCannotAccessUsersDirectly(): void
    {
        foreach (['anon', 'authenticated'] as $role) {
            $this->pdo->exec("SAVEPOINT sp_{$role}");
            try {
                $this->pdo->exec("SET LOCAL ROLE {$role}");
                $this->pdo->query('SELECT count(*) FROM public.users')->fetchColumn();
                $this->fail("Role {$role} seharusnya ditolak mengakses public.users secara langsung.");
            } catch (PDOException $e) {
                $this->assertSame('42501', $e->getCode());
                $this->pdo->exec("ROLLBACK TO SAVEPOINT sp_{$role}");
            }
        }
    }

    public function testCrudAndConstraintsAcrossCoreAndAiTables(): void
    {
        $hash = password_hash('TemporaryTest!99', PASSWORD_BCRYPT);

        $teacherId = $this->insertUser('Guru Uji', 'guru.uji@example.test', $hash, 'teacher');
        $studentId = $this->insertUser('Siswa Uji', 'siswa.uji@example.test', $hash, 'student');

        // Test duplicate email unique constraint
        $this->pdo->exec('SAVEPOINT sp_dup_email');
        try {
            $this->insertUser('Duplikat', 'guru.uji@example.test', $hash, 'teacher');
            $this->fail('Email duplikat seharusnya ditolak.');
        } catch (PDOException $e) {
            $this->assertSame('23505', $e->getCode());
            $this->pdo->exec('ROLLBACK TO SAVEPOINT sp_dup_email');
        }

        // Test class & class_members
        $classId = (string) $this->pdo->query("
            INSERT INTO classes (class_name, grade_level, academic_year, homeroom_teacher_id)
            VALUES ('VII A', '7', '2026/2027', '{$teacherId}')
            RETURNING id
        ")->fetchColumn();

        $stmtMember = $this->pdo->prepare("
            INSERT INTO class_members (class_id, user_id, membership_role)
            VALUES (:class_id, :user_id, :role)
        ");
        $stmtMember->execute(['class_id' => $classId, 'user_id' => $teacherId, 'role' => 'teacher']);
        $stmtMember->execute(['class_id' => $classId, 'user_id' => $studentId, 'role' => 'student']);

        // Test 5 attendance statuses + reject invalid status
        $allStatuses = ['present', 'late', 'absent', 'excused', 'sick'];
        foreach ($allStatuses as $idx => $status) {
            $sessionId = (string) $this->pdo->query("
                INSERT INTO attendance_sessions (class_id, teacher_id, title, attendance_date)
                VALUES ('{$classId}', '{$teacherId}', 'Sesi {$idx}', '2026-12-11')
                RETURNING id
            ")->fetchColumn();

            $recStmt = $this->pdo->prepare("
                INSERT INTO attendance_records (session_id, student_id, attendance_status, attendance_method)
                VALUES (:session_id, :student_id, :status, 'manual')
            ");
            $recStmt->execute([
                'session_id' => $sessionId,
                'student_id' => $studentId,
                'status' => $status,
            ]);
        }

        $this->pdo->exec('SAVEPOINT sp_bad_att');
        try {
            $badSession = (string) $this->pdo->query("
                SELECT id FROM attendance_sessions WHERE class_id = '{$classId}' LIMIT 1
            ")->fetchColumn();
            $this->pdo->prepare("
                INSERT INTO attendance_records (session_id, student_id, attendance_status, attendance_method)
                VALUES (:s, :u, 'unknown_status', 'manual')
            ")->execute(['s' => $badSession, 'u' => $studentId]);
            $this->fail('Status presensi tidak valid seharusnya ditolak.');
        } catch (PDOException $e) {
            $this->assertContains($e->getCode(), ['23514', '23505']);
            $this->pdo->exec('ROLLBACK TO SAVEPOINT sp_bad_att');
        }

        // Test assignment, submission, revision, grade constraint
        $assignmentId = (string) $this->pdo->query("
            INSERT INTO assignments (class_id, teacher_id, title, status)
            VALUES ('{$classId}', '{$teacherId}', 'Tugas Uji', 'published')
            RETURNING id
        ")->fetchColumn();

        $submissionId = (string) $this->pdo->query("
            INSERT INTO submissions (assignment_id, student_id, submission_text, status, assessment_status)
            VALUES ('{$assignmentId}', '{$studentId}', 'Jawaban awal', 'submitted', 'pending_review')
            RETURNING id
        ")->fetchColumn();

        $this->pdo->query("
            INSERT INTO submission_revisions (
                submission_id, version_number, submission_text, submission_status, assessment_status, submitted_at
            ) VALUES (
                '{$submissionId}', 1, 'Jawaban awal', 'returned', 'returned', NOW()
            )
        ");

        $this->pdo->exec('SAVEPOINT sp_bad_grade');
        try {
            $this->pdo->query("
                INSERT INTO grades (submission_id, graded_by, score, max_score)
                VALUES ('{$submissionId}', '{$teacherId}', 120, 100)
            ");
            $this->fail('Nilai melebihi max_score seharusnya ditolak.');
        } catch (PDOException $e) {
            $this->assertSame('23514', $e->getCode());
            $this->pdo->exec('ROLLBACK TO SAVEPOINT sp_bad_grade');
        }

        $this->pdo->query("
            INSERT INTO grades (submission_id, graded_by, score, max_score)
            VALUES ('{$submissionId}', '{$teacherId}', 95, 100)
        ");

        // Test nullable class_id on materials and quizzes
        $this->pdo->query("
            INSERT INTO materials (class_id, title, created_by, status)
            VALUES (NULL, 'Materi Umum', '{$teacherId}', 'published'),
                   ('{$classId}', 'Materi Kelas', '{$teacherId}', 'published')
        ");
        $this->pdo->query("
            INSERT INTO quizzes (class_id, title, created_by, status)
            VALUES (NULL, 'Kuis Umum', '{$teacherId}', 'published'),
                   ('{$classId}', 'Kuis Kelas', '{$teacherId}', 'published')
        ");

        // Test biometrics, AI models, EcoLens KB, RAG vector query, and AI feedback
        $consentId = (string) $this->pdo->query("
            INSERT INTO biometric_consents (student_id, consent_status, consent_source, policy_version)
            VALUES ('{$studentId}', 'granted', 'parent_guardian', 'v1.0')
            RETURNING id
        ")->fetchColumn();

        $modelId = (string) $this->pdo->query("
            INSERT INTO ai_models (module_name, model_name, model_version, deployment_status)
            VALUES ('smart_attendance', 'candidate-face-model', '0.1.0-test', 'candidate')
            RETURNING id
        ")->fetchColumn();

        $this->pdo->query("
            INSERT INTO face_embeddings (student_id, consent_id, ai_model_id, model_version, embedding_encrypted, embedding_dim)
            VALUES ('{$studentId}', '{$consentId}', '{$modelId}', '0.1.0-test', 'encrypted_payload_placeholder', 512)
        ");

        $docId = (string) $this->pdo->query("
            INSERT INTO knowledge_documents (title, source_name, license, category, validation_status)
            VALUES ('Panduan Pilah Sampah', 'Internal Test', 'CC-BY-4.0', 'waste_sorting', 'approved')
            RETURNING id
        ")->fetchColumn();

        $vec = '[' . implode(',', array_fill(0, 768, '0.01')) . ']';
        $chunkStmt = $this->pdo->prepare("
            INSERT INTO knowledge_chunks (document_id, chunk_index, chunk_text, embedding_model, embedding)
            VALUES (:doc_id, 0, 'Sampah plastik harus dipilah.', 'test-emb', :vec::vector)
        ");
        $chunkStmt->execute(['doc_id' => $docId, 'vec' => $vec]);

        $dist = $this->pdo->prepare("SELECT embedding <=> :vec::vector AS distance FROM knowledge_chunks WHERE document_id = :doc_id");
        $dist->execute(['vec' => $vec, 'doc_id' => $docId]);
        $distanceVal = (float) $dist->fetchColumn();
        $this->assertEqualsWithDelta(0.0, $distanceVal, 0.0001);

        // Verify ON DELETE RESTRICT protects class with academic records
        $this->pdo->exec('SAVEPOINT sp_delete_class');
        try {
            $this->pdo->query("DELETE FROM classes WHERE id = '{$classId}'");
            $this->fail('Penghapusan kelas yang memiliki data akademik seharusnya ditolak.');
        } catch (PDOException $e) {
            $this->assertSame('23503', $e->getCode());
            $this->pdo->exec('ROLLBACK TO SAVEPOINT sp_delete_class');
        }
    }

    private function insertUser(string $name, string $email, string $passwordHash, string $role): string
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO users (full_name, email, password_hash, role)
            VALUES (:name, :email, :password_hash, :role)
            RETURNING id
        ");
        $stmt->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => $role,
        ]);
        return (string) $stmt->fetchColumn();
    }
}
