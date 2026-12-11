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

final class SecurityAndNegativeCasesTest extends TestCase
{
    private PDO $pdo;
    private Kernel $kernel;
    private string $tmpPng;

    /** @var array<string, mixed> */
    private array $appConfig;

    /** @var array<string, mixed> */
    private array $dbConfig;

    protected function setUp(): void
    {
        $rootDir = dirname(__DIR__, 2);
        EnvLoader::load($rootDir . '/backend/.env');
        $this->appConfig = require $rootDir . '/backend/config/app.php';
        $this->dbConfig = require $rootDir . '/backend/config/database.php';

        Database::reset();
        $this->pdo = Database::connect($this->dbConfig);
        $this->pdo->beginTransaction();

        $this->tmpPng = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'edusmart_sec_' . uniqid() . '.png';
        file_put_contents(
            $this->tmpPng,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
        );

        $mockStorage = new class implements StorageServiceInterface {
            public function upload(string $bucket, string $objectPath, string $localFilePath, string $mimeType): string
            {
                return $objectPath;
            }
            public function createSignedUrl(string $bucket, string $objectPath, int $expiresInSeconds = 300): string
            {
                return 'https://signed.example.test/' . $bucket . '/' . $objectPath;
            }
            public function delete(string $bucket, string $objectPath): void
            {
            }
        };

        $this->kernel = new Kernel($this->appConfig, $this->dbConfig, $this->pdo, false, $mockStorage);
    }

    protected function tearDown(): void
    {
        if (is_file($this->tmpPng)) {
            @unlink($this->tmpPng);
        }
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        Database::reset();
    }

    private function dispatch(string $method, string $path, ?array $body = null, ?string $token = null, array $query = [], array $files = []): Response
    {
        $headers = [];
        if ($token !== null) {
            $headers['authorization'] = 'Bearer ' . $token;
        }
        $rawBody = $body !== null ? json_encode($body, JSON_THROW_ON_ERROR) : '';
        return $this->kernel->handle(new Request($method, $path, $query, $headers, $rawBody, '127.0.0.1', 'PHPUnit-CP09', $files));
    }

    private function seedUserAndLogin(string $role, string $email, string $name): array
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO users (full_name, email, password_hash, role, status, must_change_password)
            VALUES (:name, :email, :hash, :role, 'active', FALSE)
            RETURNING id
        ");
        $stmt->execute([
            'name' => $name,
            'email' => $email,
            'hash' => Crypto::hashPassword('QaSecure!2026'),
            'role' => $role,
        ]);
        $uid = (string) $stmt->fetchColumn();
        $login = $this->dispatch('POST', '/api/v1/auth/login', ['email' => $email, 'password' => 'QaSecure!2026']);
        $this->assertSame(200, $login->statusCode);
        return ['id' => $uid, 'token' => (string) $login->payload['data']['access_token']];
    }

    public function testSqlLiteralSearchAndMalformedUuidAreHandledSafely(): void
    {
        $admin = $this->seedUserAndLogin('admin', 'adm.cp09@test.local', 'Admin QA');
        $teacher = $this->seedUserAndLogin('teacher', 'tea.cp09@test.local', 'Teacher QA');

        $literalQueries = [
            "' OR '1'='1",
            "'; DROP TABLE users; --",
            "%') UNION SELECT NULL--",
        ];

        foreach ($literalQueries as $q) {
            foreach (['/api/v1/users', '/api/v1/classes', '/api/v1/materials', '/api/v1/assignments'] as $endpoint) {
                $tok = $endpoint === '/api/v1/users' ? $admin['token'] : $teacher['token'];
                $res = $this->dispatch('GET', $endpoint, null, $tok, ['search' => $q]);
                $this->assertSame(200, $res->statusCode, "Endpoint {$endpoint} failed on literal search string");
                $encoded = json_encode($res->payload);
                $this->assertIsString($encoded);
                $this->assertStringNotContainsStringIgnoringCase('SQLSTATE', $encoded);
                $this->assertStringNotContainsStringIgnoringCase('stack trace', $encoded);
            }
        }

        // Users table must still have our seeded users intact
        $count = (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE email IN ('adm.cp09@test.local', 'tea.cp09@test.local')")->fetchColumn();
        $this->assertSame(2, $count);

        // Malformed UUIDs and path-like IDs cleanly rejected with no 500 or trace leak
        foreach (['not-a-uuid', '12345', '00000000-0000-0000-0000-000000000000'] as $badId) {
            foreach (['/api/v1/classes/', '/api/v1/materials/', '/api/v1/assignments/', '/api/v1/attendance/sessions/'] as $prefix) {
                $res = $this->dispatch('GET', $prefix . $badId, null, $admin['token']);
                $this->assertContains($res->statusCode, [400, 404, 422]);
                $this->assertFalse($res->payload['success']);
            }
        }
    }

    public function testBrokenAccessControlAttendanceStatusesAndRecoveryReplay(): void
    {
        $admin = $this->seedUserAndLogin('admin', 'adm2.cp09@test.local', 'Admin 2');
        $teacher1 = $this->seedUserAndLogin('teacher', 'tea1.cp09@test.local', 'Guru 1');
        $teacher2 = $this->seedUserAndLogin('teacher', 'tea2.cp09@test.local', 'Guru 2');
        $student = $this->seedUserAndLogin('student', 'stu1.cp09@test.local', 'Siswa 1');

        $cls = $this->dispatch('POST', '/api/v1/classes', [
            'class_name' => 'IX QA',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher1['id'],
        ], $admin['token']);
        $this->assertSame(201, $cls->statusCode);
        $classId = (string) $cls->payload['data']['id'];

        $this->dispatch('POST', "/api/v1/classes/{$classId}/members", ['user_id' => $teacher1['id'], 'membership_role' => 'teacher'], $admin['token']);
        $this->dispatch('POST', "/api/v1/classes/{$classId}/members", ['user_id' => $student['id'], 'membership_role' => 'student'], $admin['token']);

        $sess = $this->dispatch('POST', '/api/v1/attendance/sessions', [
            'class_id' => $classId,
            'title' => 'Sesi QA',
            'attendance_date' => '2026-12-11',
        ], $teacher1['token']);
        $this->assertSame(201, $sess->statusCode);
        $sessionId = (string) $sess->payload['data']['id'];

        // Teacher 2 (unassigned) cannot read or modify Class 1 attendance or private materials/assignments
        $this->assertSame(403, $this->dispatch('GET', "/api/v1/attendance/sessions/{$sessionId}", null, $teacher2['token'])->statusCode);
        $this->assertSame(403, $this->dispatch('POST', "/api/v1/attendance/sessions/{$sessionId}/records/manual", [
            'student_id' => $student['id'],
            'attendance_status' => 'present',
        ], $teacher2['token'])->statusCode);
        $this->assertSame(403, $this->dispatch('POST', '/api/v1/assignments', [
            'class_id' => $classId,
            'title' => 'Unauthorized Teacher 2',
            'description' => 'Deskripsi tugas uji otorisasi.',
            'deadline_at' => '2030-01-01T23:59:00Z',
            'status' => 'published',
        ], $teacher2['token'])->statusCode);

        // Disallowed attendance status outside locked 5 rejected (422)
        foreach (['alpha', 'permit', 'hadir', 'boloss'] as $badStatus) {
            $badAtt = $this->dispatch('POST', "/api/v1/attendance/sessions/{$sessionId}/records/manual", [
                'student_id' => $student['id'],
                'attendance_status' => $badStatus,
            ], $teacher1['token']);
            $this->assertSame(422, $badAtt->statusCode);
        }

        // Student blocked from Admin & Teacher endpoints
        $this->assertSame(403, $this->dispatch('GET', '/api/v1/admin/reports', null, $student['token'])->statusCode);
        $this->assertSame(403, $this->dispatch('GET', '/api/v1/ai-models', null, $student['token'])->statusCode);
        $this->assertSame(403, $this->dispatch('POST', '/api/v1/materials', ['title' => 'Hack', 'status' => 'published'], $student['token'])->statusCode);
        $this->assertSame(403, $this->dispatch('POST', '/api/v1/knowledge-documents', [
            'title' => 'Unauth KB',
            'source_name' => 'X',
            'license' => 'MIT',
            'category' => 'Env',
            'raw_content' => 'content',
        ], $student['token'])->statusCode);

        // Access recovery single-use enforcement & audit log secret non-leakage
        $recIssue = $this->dispatch('POST', "/api/v1/users/{$student['id']}/recovery", [], $admin['token']);
        $this->assertSame(201, $recIssue->statusCode);
        $recToken = (string) $recIssue->payload['data']['recovery_token'];

        $this->assertSame(200, $this->dispatch('POST', '/api/v1/auth/recovery/reset', [
            'email' => 'stu1.cp09@test.local',
            'recovery_token' => $recToken,
            'new_password' => 'ResetPass!2026',
        ])->statusCode);

        // Replay of same single-use recovery token must fail (422)
        $this->assertSame(422, $this->dispatch('POST', '/api/v1/auth/recovery/reset', [
            'email' => 'stu1.cp09@test.local',
            'recovery_token' => $recToken,
            'new_password' => 'ResetAgain!2026',
        ])->statusCode);

        $auditDump = json_encode($this->pdo->query('SELECT action, details FROM audit_logs ORDER BY created_at DESC LIMIT 20')->fetchAll());
        $this->assertIsString($auditDump);
        $this->assertStringNotContainsString($recToken, $auditDump);
        $this->assertStringNotContainsString('ResetPass!2026', $auditDump);
    }

    public function testSubmissionMaxFilesLimitAndSecretNonExposureInMobileClient(): void
    {
        $admin = $this->seedUserAndLogin('admin', 'adm3.cp09@test.local', 'Admin 3');
        $teacher = $this->seedUserAndLogin('teacher', 'tea3.cp09@test.local', 'Guru 3');
        $student = $this->seedUserAndLogin('student', 'stu3.cp09@test.local', 'Siswa 3');

        $cls = $this->dispatch('POST', '/api/v1/classes', [
            'class_name' => 'IX Files',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher['id'],
        ], $admin['token']);
        $classId = (string) $cls->payload['data']['id'];
        $this->dispatch('POST', "/api/v1/classes/{$classId}/members", ['user_id' => $teacher['id'], 'membership_role' => 'teacher'], $admin['token']);
        $this->dispatch('POST', "/api/v1/classes/{$classId}/members", ['user_id' => $student['id'], 'membership_role' => 'student'], $admin['token']);

        $asg = $this->dispatch('POST', '/api/v1/assignments', [
            'class_id' => $classId,
            'title' => 'Tugas Upload Limit',
            'description' => 'Uji batas jumlah lampiran.',
            'deadline_at' => '2030-01-01T23:59:00Z',
            'status' => 'published',
        ], $teacher['token']);
        $this->assertSame(201, $asg->statusCode);
        $asgId = (string) $asg->payload['data']['id'];

        $sub = $this->dispatch('POST', "/api/v1/assignments/{$asgId}/submissions", ['submission_text' => 'Lampiran banyak'], $student['token']);
        $this->assertSame(201, $sub->statusCode);
        $subId = (string) $sub->payload['data']['id'];

        $upload = ['file' => ['tmp_name' => $this->tmpPng, 'name' => 'img.png', 'size' => filesize($this->tmpPng), 'error' => UPLOAD_ERR_OK]];
        $maxFiles = (int) ($this->appConfig['upload']['max_files_per_submission'] ?? 5);
        for ($i = 1; $i <= $maxFiles; $i++) {
            $up = $this->dispatch('POST', "/api/v1/submissions/{$subId}/files", null, $student['token'], [], $upload);
            $this->assertSame(201, $up->statusCode);
        }

        // Exceeding centralized submission file limit must be rejected (422)
        $exceed = $this->dispatch('POST', "/api/v1/submissions/{$subId}/files", null, $student['token'], [], $upload);
        $this->assertSame(422, $exceed->statusCode);

        // Mobile Flutter app must never contain server secrets or direct DB URIs
        $mobileRoot = dirname(__DIR__, 2) . '/mobile_app/lib';
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($mobileRoot));
        foreach ($it as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'dart') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            $this->assertStringNotContainsString('SUPABASE_SERVICE_ROLE_KEY', $content);
            $this->assertStringNotContainsString('GEMINI_API_KEY', $content);
            $this->assertStringNotContainsString('AI_SERVICE_INTERNAL_TOKEN', $content);
            $this->assertStringNotContainsString('postgresql://', $content);
            $this->assertStringNotContainsString('sb_secret_', $content);
        }
    }
}
