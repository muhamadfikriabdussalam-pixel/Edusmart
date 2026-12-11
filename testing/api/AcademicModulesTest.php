<?php

declare(strict_types=1);

use EduSmart\helpers\Crypto;
use EduSmart\helpers\EnvLoader;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\Database;
use EduSmart\services\Kernel;
use EduSmart\services\StorageServiceInterface;
use PHPUnit\Framework\TestCase;

final class InMemoryFakeStorage implements StorageServiceInterface
{
    /** @var array<string, string> */
    public array $objects = [];

    public function upload(string $bucket, string $objectPath, string $localFilePath, string $mimeType): string
    {
        $this->objects["{$bucket}/{$objectPath}"] = $mimeType;
        return ltrim($objectPath, '/');
    }

    public function createSignedUrl(string $bucket, string $objectPath, int $expiresInSeconds = 300): string
    {
        return "https://signed.local/{$bucket}/{$objectPath}?ttl={$expiresInSeconds}";
    }

    public function delete(string $bucket, string $objectPath): void
    {
        unset($this->objects["{$bucket}/{$objectPath}"]);
    }
}

final class AcademicModulesTest extends TestCase
{
    private PDO $pdo;
    private Kernel $kernel;
    private InMemoryFakeStorage $fakeStorage;

    protected function setUp(): void
    {
        $rootDir = dirname(__DIR__, 2);
        EnvLoader::load($rootDir . '/backend/.env');
        $appConfig = require $rootDir . '/backend/config/app.php';
        $dbConfig = require $rootDir . '/backend/config/database.php';

        Database::reset();
        $this->pdo = Database::connect($dbConfig);
        $this->pdo->beginTransaction();

        $this->fakeStorage = new InMemoryFakeStorage();
        $this->kernel = new Kernel($appConfig, $dbConfig, $this->pdo, false, $this->fakeStorage);
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        Database::reset();
    }

    public function testAttendanceHomeworkLearningAndQuizEndToEndWithRbac(): void
    {
        $pass = 'Academic!2026';
        $hash = Crypto::hashPassword($pass);

        $this->insertUser('Admin Acad', 'admin.acad@example.test', $hash, 'admin');
        $teacherAId = $this->insertUser('Guru A', 'guru.a@example.test', $hash, 'teacher');
        $teacherBId = $this->insertUser('Guru B', 'guru.b@example.test', $hash, 'teacher');
        $studentAId = $this->insertUser('Siswa A', 'siswa.a@example.test', $hash, 'student');
        $studentBId = $this->insertUser('Siswa B', 'siswa.b@example.test', $hash, 'student');

        $adminTok = $this->login('admin.acad@example.test', $pass);
        $teacherATok = $this->login('guru.a@example.test', $pass);
        $teacherBTok = $this->login('guru.b@example.test', $pass);
        $studentATok = $this->login('siswa.a@example.test', $pass);
        $studentBTok = $this->login('siswa.b@example.test', $pass);

        // Setup 2 separate classes
        $class1Id = $this->createClass('VIII A', $teacherAId, $studentAId, $adminTok);
        $class2Id = $this->createClass('VIII B', $teacherBId, $studentBId, $adminTok);

        // --- A. SMART ATTENDANCE ---
        // Teacher B cannot open session on Class 1
        $this->assertSame(403, $this->dispatch('POST', '/api/v1/attendance/sessions', [
            'class_id' => $class1Id,
            'title' => 'Presensi Illegal',
            'attendance_date' => '2026-12-11',
        ], $teacherBTok)->statusCode);

        $sessRes = $this->dispatch('POST', '/api/v1/attendance/sessions', [
            'class_id' => $class1Id,
            'title' => 'Presensi Pagi',
            'attendance_date' => '2026-12-11',
        ], $teacherATok);
        $this->assertSame(201, $sessRes->statusCode);
        $sessionId = $sessRes->payload['data']['id'];

        // Record manual attendance with 'sick' status for Student A
        $recRes = $this->dispatch('POST', "/api/v1/attendance/sessions/{$sessionId}/records/manual", [
            'student_id' => $studentAId,
            'attendance_status' => 'sick',
            'notes' => 'Surat dokter tersedia.',
        ], $teacherATok);
        $this->assertSame(201, $recRes->statusCode);
        $recordId = $recRes->payload['data']['id'];

        // Duplicate manual record rejected (409)
        $this->assertSame(409, $this->dispatch('POST', "/api/v1/attendance/sessions/{$sessionId}/records/manual", [
            'student_id' => $studentAId,
            'attendance_status' => 'present',
        ], $teacherATok)->statusCode);

        // Student B cannot record in Class 1 (422)
        $this->assertSame(422, $this->dispatch('POST', "/api/v1/attendance/sessions/{$sessionId}/records/manual", [
            'student_id' => $studentBId,
            'attendance_status' => 'present',
        ], $teacherATok)->statusCode);

        // Teacher corrects status from sick -> present
        $corrRes = $this->dispatch('PATCH', "/api/v1/attendance/records/{$recordId}", [
            'attendance_status' => 'present',
            'notes' => 'Hadir menyusul.',
        ], $teacherATok);
        $this->assertSame(200, $corrRes->statusCode);
        $this->assertSame('present', $corrRes->payload['data']['attendance_status']);

        // Student A views own history, Student B cannot see Student A's session
        $this->assertSame(200, $this->dispatch('GET', '/api/v1/attendance/history', null, $studentATok)->statusCode);
        $this->assertSame(403, $this->dispatch('GET', "/api/v1/attendance/sessions/{$sessionId}", null, $studentBTok)->statusCode);
        $this->assertSame(200, $this->dispatch('PATCH', "/api/v1/attendance/sessions/{$sessionId}/close", [], $teacherATok)->statusCode);

        // Biometric consent grant & withdraw
        $this->assertSame(201, $this->dispatch('POST', '/api/v1/attendance/consents', [
            'consent_source' => 'parent_guardian',
            'guardian_name' => 'Orang Tua A',
            'policy_version' => 'v1.0',
        ], $studentATok)->statusCode);
        $this->assertSame(200, $this->dispatch('POST', '/api/v1/attendance/consents/withdraw', [
            'reason' => 'Ingin presensi manual saja.',
        ], $studentATok)->statusCode);

        // --- B. HOMEWORK & ASSESSMENT ---
        $assignRes = $this->dispatch('POST', '/api/v1/assignments', [
            'class_id' => $class1Id,
            'title' => 'Laporan Ekologi',
            'description' => 'Buat ringkasan pemilahan sampah.',
            'deadline_at' => '2030-01-01T23:59:00Z',
            'status' => 'draft',
        ], $teacherATok);
        $this->assertSame(201, $assignRes->statusCode);
        $assignId = $assignRes->payload['data']['id'];

        // Student A cannot view draft assignment (403)
        $this->assertSame(403, $this->dispatch('GET', "/api/v1/assignments/{$assignId}", null, $studentATok)->statusCode);

        // Publish assignment
        $this->assertSame(200, $this->dispatch('PATCH', "/api/v1/assignments/{$assignId}/publish", [], $teacherATok)->statusCode);
        // Student B from Class 2 still denied (403)
        $this->assertSame(403, $this->dispatch('GET', "/api/v1/assignments/{$assignId}", null, $studentBTok)->statusCode);

        // Student A submits assignment v1
        $subRes = $this->dispatch('POST', "/api/v1/assignments/{$assignId}/submissions", [
            'submission_text' => 'Jawaban versi 1.',
        ], $studentATok);
        $this->assertSame(201, $subRes->statusCode);
        $subId = $subRes->payload['data']['id'];

        // Teacher returns submission with allow_resubmission = true
        $retRes = $this->dispatch('POST', "/api/v1/submissions/{$subId}/return", [
            'allow_resubmission' => true,
            'return_notes' => 'Mohon lengkapi kesimpulan.',
        ], $teacherATok);
        $this->assertSame(200, $retRes->statusCode);
        $this->assertSame('returned', $retRes->payload['data']['status']);

        // Student A resubmits v2 -> v1 archived in submission_revisions
        $resubRes = $this->dispatch('POST', "/api/v1/assignments/{$assignId}/submissions", [
            'submission_text' => 'Jawaban revisi lengkap.',
        ], $studentATok);
        $this->assertSame(201, $resubRes->statusCode);
        $this->assertSame(2, (int) $resubRes->payload['data']['submission_version']);

        // Teacher adds feedback and grades submission
        $this->assertSame(201, $this->dispatch('POST', "/api/v1/submissions/{$subId}/feedback", [
            'feedback_text' => 'Sudah lengkap dan jelas.',
        ], $teacherATok)->statusCode);
        $gradeRes = $this->dispatch('POST', "/api/v1/submissions/{$subId}/grade", [
            'score' => 92.5,
            'max_score' => 100,
        ], $teacherATok);
        $this->assertSame(200, $gradeRes->statusCode);

        $resultRes = $this->dispatch('GET', "/api/v1/submissions/{$subId}/result", null, $studentATok);
        $this->assertSame(200, $resultRes->statusCode);
        $this->assertCount(1, $resultRes->payload['data']['revisions']);
        $this->assertSame('graded', $resultRes->payload['data']['submission']['assessment_status']);

        // --- C. LEARNING MATERIALS (nullable class_id) ---
        $matClassRes = $this->dispatch('POST', '/api/v1/materials', [
            'class_id' => $class1Id,
            'title' => 'Materi Khusus VIII A',
            'category' => 'Lingkungan',
            'content' => 'Isi materi khusus kelas VIII A.',
            'status' => 'published',
        ], $teacherATok);
        $this->assertSame(201, $matClassRes->statusCode);
        $matClassId = $matClassRes->payload['data']['id'];

        $matGenRes = $this->dispatch('POST', '/api/v1/materials', [
            'class_id' => null,
            'title' => 'Panduan Daur Ulang Umum',
            'category' => 'Eco',
            'content' => 'Konten terbuka untuk semua siswa.',
            'status' => 'published',
        ], $teacherATok);
        $this->assertSame(201, $matGenRes->statusCode);
        $matGenId = $matGenRes->payload['data']['id'];

        // Student B can access general material, denied Class 1 material
        $this->assertSame(200, $this->dispatch('GET', "/api/v1/materials/{$matGenId}", null, $studentBTok)->statusCode);
        $this->assertSame(403, $this->dispatch('GET', "/api/v1/materials/{$matClassId}", null, $studentBTok)->statusCode);

        // Student A completes Class 1 material -> +10 Eco Points awarded once
        $prog1 = $this->dispatch('POST', '/api/v1/learning/progress', [
            'material_id' => $matClassId,
            'progress_status' => 'completed',
            'progress_percentage' => 100,
        ], $studentATok);
        $this->assertSame(201, $prog1->statusCode);
        $this->assertSame(10, $prog1->payload['data']['points_awarded']);

        // Repeating completed does not double-award points
        $prog2 = $this->dispatch('POST', '/api/v1/learning/progress', [
            'material_id' => $matClassId,
            'progress_status' => 'completed',
            'progress_percentage' => 100,
        ], $studentATok);
        $this->assertSame(0, $prog2->payload['data']['points_awarded']);

        // --- D. QUIZ & VALIDATED ECO POINTS ---
        $quizRes = $this->dispatch('POST', '/api/v1/quizzes', [
            'class_id' => $class1Id,
            'title' => 'Kuis Pemilahan Sampah',
            'status' => 'published',
            'questions' => [
                [
                    'question_text' => 'Botol air mineral termasuk kategori apa?',
                    'question_type' => 'multiple_choice',
                    'points' => 15,
                    'options' => [
                        ['option_text' => 'Plastic', 'is_correct' => true],
                        ['option_text' => 'Glass', 'is_correct' => false],
                    ],
                ],
            ],
        ], $teacherATok);
        $this->assertSame(201, $quizRes->statusCode);
        $quizId = $quizRes->payload['data']['quiz']['id'];
        $questionId = $quizRes->payload['data']['questions'][0]['id'];
        $correctOptionId = $quizRes->payload['data']['questions'][0]['options'][0]['id'];

        // Student B cannot view or take Class 1 quiz
        $this->assertSame(403, $this->dispatch('GET', "/api/v1/quizzes/{$quizId}", null, $studentBTok)->statusCode);

        // Student A views quiz -> is_correct must be stripped!
        $stuQuizView = $this->dispatch('GET', "/api/v1/quizzes/{$quizId}", null, $studentATok);
        $this->assertSame(200, $stuQuizView->statusCode);
        $this->assertArrayNotHasKey('is_correct', $stuQuizView->payload['data']['questions'][0]['options'][0]);

        $attRes = $this->dispatch('POST', "/api/v1/quizzes/{$quizId}/attempts", [], $studentATok);
        $this->assertSame(201, $attRes->statusCode);
        $attemptId = $attRes->payload['data']['id'];

        $this->assertSame(200, $this->dispatch('POST', "/api/v1/quiz-attempts/{$attemptId}/answers", [
            'question_id' => $questionId,
            'selected_option_id' => $correctOptionId,
        ], $studentATok)->statusCode);

        $subQuizRes = $this->dispatch('POST', "/api/v1/quiz-attempts/{$attemptId}/submit", [], $studentATok);
        $this->assertSame(200, $subQuizRes->statusCode);
        $this->assertEquals(100.0, (float) $subQuizRes->payload['data']['score']);
        $this->assertSame(15, $subQuizRes->payload['data']['points_awarded']);

        // Total points balance = 10 (material) + 15 (quiz) = 25
        $balRes = $this->dispatch('GET', '/api/v1/points/balance', null, $studentATok);
        $this->assertSame(200, $balRes->statusCode);
        $this->assertSame(25, $balRes->payload['data']['balance']);
    }

    private function createClass(string $name, string $teacherId, string $studentId, string $adminTok): string
    {
        $cls = $this->dispatch('POST', '/api/v1/classes', [
            'class_name' => $name,
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacherId,
        ], $adminTok);
        $this->assertSame(201, $cls->statusCode);
        $classId = (string) $cls->payload['data']['id'];

        $this->dispatch('POST', "/api/v1/classes/{$classId}/members", [
            'user_id' => $teacherId,
            'membership_role' => 'teacher',
        ], $adminTok);
        $this->dispatch('POST', "/api/v1/classes/{$classId}/members", [
            'user_id' => $studentId,
            'membership_role' => 'student',
        ], $adminTok);

        return $classId;
    }

    private function insertUser(string $name, string $email, string $hash, string $role): string
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO users (full_name, email, password_hash, role, status, must_change_password)
            VALUES (:name, :email, :hash, :role, 'active', FALSE)
            RETURNING id
        ");
        $stmt->execute(['name' => $name, 'email' => $email, 'hash' => $hash, 'role' => $role]);
        return (string) $stmt->fetchColumn();
    }

    private function login(string $email, string $password): string
    {
        $res = $this->dispatch('POST', '/api/v1/auth/login', ['email' => $email, 'password' => $password]);
        $this->assertSame(200, $res->statusCode);
        return (string) $res->payload['data']['access_token'];
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function dispatch(string $method, string $uri, ?array $body = null, ?string $bearerToken = null): Response
    {
        $parts = parse_url($uri);
        $path = rtrim((string) ($parts['path'] ?? '/'), '/') ?: '/';
        $query = [];
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        $headers = ['accept' => 'application/json'];
        $rawBody = '';
        if ($body !== null) {
            $headers['content-type'] = 'application/json';
            $rawBody = json_encode($body, JSON_THROW_ON_ERROR);
        }
        if ($bearerToken !== null) {
            $headers['authorization'] = 'Bearer ' . $bearerToken;
        }

        return $this->kernel->handle(new Request($method, $path, $query, $headers, $rawBody, '127.0.0.1', 'PHPUnit-CP06'));
    }
}
