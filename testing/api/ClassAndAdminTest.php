<?php

declare(strict_types=1);

use EduSmart\helpers\Crypto;
use EduSmart\helpers\EnvLoader;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\Database;
use EduSmart\services\Kernel;
use PHPUnit\Framework\TestCase;

final class ClassAndAdminTest extends TestCase
{
    private PDO $pdo;
    private Kernel $kernel;

    protected function setUp(): void
    {
        $rootDir = dirname(__DIR__, 2);
        EnvLoader::load($rootDir . '/backend/.env');
        $appConfig = require $rootDir . '/backend/config/app.php';
        $dbConfig = require $rootDir . '/backend/config/database.php';

        Database::reset();
        $this->pdo = Database::connect($dbConfig);
        $this->pdo->beginTransaction();
        $this->kernel = new Kernel($appConfig, $dbConfig, $this->pdo, false);
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        Database::reset();
    }

    public function testClassManagementScopedAccessAndAdminMonitoring(): void
    {
        $pass = 'TestPass!2026';
        $hash = Crypto::hashPassword($pass);

        $this->insertUser('Admin CP04', 'admin.cp04@example.test', $hash, 'admin');
        $teacherId = $this->insertUser('Guru CP04', 'guru.cp04@example.test', $hash, 'teacher');
        $studentAId = $this->insertUser('Siswa A', 'siswa.a.cp04@example.test', $hash, 'student');
        $studentBId = $this->insertUser('Siswa B', 'siswa.b.cp04@example.test', $hash, 'student');

        $adminToken = $this->login('admin.cp04@example.test', $pass);
        $teacherToken = $this->login('guru.cp04@example.test', $pass);
        $studentAToken = $this->login('siswa.a.cp04@example.test', $pass);
        $studentBToken = $this->login('siswa.b.cp04@example.test', $pass);

        // 1. Non-admin cannot create class or access /admin/*
        $this->assertSame(403, $this->dispatch('POST', '/api/v1/classes', [
            'class_name' => 'VII A',
            'academic_year' => '2026/2027',
        ], $teacherToken)->statusCode);
        $this->assertSame(403, $this->dispatch('GET', '/api/v1/admin/overview', null, $studentAToken)->statusCode);

        // 2. Admin creates two classes
        $cls1 = $this->dispatch('POST', '/api/v1/classes', [
            'class_name' => 'VII A',
            'grade_level' => '7',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacherId,
            'description' => 'Kelas VII A',
        ], $adminToken);
        $this->assertSame(201, $cls1->statusCode);
        $class1Id = $cls1->payload['data']['id'];

        $cls2 = $this->dispatch('POST', '/api/v1/classes', [
            'class_name' => 'VII B',
            'grade_level' => '7',
            'academic_year' => '2026/2027',
        ], $adminToken);
        $this->assertSame(201, $cls2->statusCode);
        $class2Id = $cls2->payload['data']['id'];

        // 3. Reject mismatched role in class membership
        $badMember = $this->dispatch('POST', "/api/v1/classes/{$class1Id}/members", [
            'user_id' => $studentAId,
            'membership_role' => 'teacher',
        ], $adminToken);
        $this->assertSame(422, $badMember->statusCode);

        // 4. Add teacher and studentA to class1; studentB to class2
        $this->assertSame(201, $this->dispatch('POST', "/api/v1/classes/{$class1Id}/members", [
            'user_id' => $teacherId,
            'membership_role' => 'teacher',
        ], $adminToken)->statusCode);
        $this->assertSame(201, $this->dispatch('POST', "/api/v1/classes/{$class1Id}/members", [
            'user_id' => $studentAId,
            'membership_role' => 'student',
        ], $adminToken)->statusCode);
        $this->assertSame(201, $this->dispatch('POST', "/api/v1/classes/{$class2Id}/members", [
            'user_id' => $studentBId,
            'membership_role' => 'student',
        ], $adminToken)->statusCode);

        // 5. Scoped class visibility: Student A sees only VII A, denied VII B
        $stuAClasses = $this->dispatch('GET', '/api/v1/classes', null, $studentAToken);
        $this->assertSame(200, $stuAClasses->statusCode);
        $this->assertCount(1, $stuAClasses->payload['data']);
        $this->assertSame($class1Id, $stuAClasses->payload['data'][0]['id']);

        $this->assertSame(403, $this->dispatch('GET', "/api/v1/classes/{$class2Id}", null, $studentAToken)->statusCode);
        $this->assertSame(403, $this->dispatch('GET', "/api/v1/classes/{$class1Id}/members", null, $studentBToken)->statusCode);
        $this->assertSame(200, $this->dispatch('GET', "/api/v1/classes/{$class1Id}/members", null, $teacherToken)->statusCode);

        // 6. Remove member & deactivate class
        $this->assertSame(200, $this->dispatch('DELETE', "/api/v1/classes/{$class1Id}/members/{$studentAId}", null, $adminToken)->statusCode);
        $this->assertSame(403, $this->dispatch('GET', "/api/v1/classes/{$class1Id}", null, $studentAToken)->statusCode);

        // 7. Admin monitoring & reports endpoints
        $this->assertSame(200, $this->dispatch('GET', '/api/v1/admin/overview', null, $adminToken)->statusCode);
        $this->assertSame(200, $this->dispatch('GET', '/api/v1/admin/attendance', null, $adminToken)->statusCode);
        $this->assertSame(200, $this->dispatch('GET', '/api/v1/admin/assignments', null, $adminToken)->statusCode);
        $this->assertSame(200, $this->dispatch('GET', '/api/v1/admin/ai-monitoring', null, $adminToken)->statusCode);
        $rep = $this->dispatch('GET', '/api/v1/admin/reports', null, $adminToken);
        $this->assertSame(200, $rep->statusCode);
        $this->assertArrayHasKey('class_summary', $rep->payload['data']);

        $deact = $this->dispatch('DELETE', "/api/v1/classes/{$class2Id}", null, $adminToken);
        $this->assertSame(200, $deact->statusCode);
        $this->assertSame('inactive', $deact->payload['data']['status']);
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

        return $this->kernel->handle(new Request($method, $path, $query, $headers, $rawBody, '127.0.0.1', 'PHPUnit-CP04'));
    }
}
