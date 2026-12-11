<?php

declare(strict_types=1);

use EduSmart\helpers\Crypto;
use EduSmart\helpers\EnvLoader;
use EduSmart\helpers\HttpException;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\middleware\RateLimitMiddleware;
use EduSmart\services\Database;
use EduSmart\services\Kernel;
use PHPUnit\Framework\TestCase;

final class AuthAndRbacTest extends TestCase
{
    private PDO $pdo;
    private Kernel $kernel;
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

        $this->kernel = new Kernel($this->appConfig, $this->dbConfig, $this->pdo, false);
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        Database::reset();
    }

    public function testHealthEndpointReturnsSuccess(): void
    {
        $res = $this->dispatch('GET', '/api/v1/health');
        $this->assertSame(200, $res->statusCode);
        $this->assertTrue($res->payload['success']);
        $this->assertTrue($res->payload['data']['supabase_configured']);
    }

    public function testFirstLoginPasswordChangePreregistrationAndRbacFlow(): void
    {
        // Seed temporary admin with must_change_password = true inside rolled-back tx
        $initialAdminPass = 'InitAdmin!2026';
        $adminStmt = $this->pdo->prepare("
            INSERT INTO users (full_name, email, password_hash, role, status, must_change_password)
            VALUES ('Admin Uji', 'admin.cp03@example.test', :hash, 'admin', 'active', TRUE)
            RETURNING id
        ");
        $adminStmt->execute(['hash' => Crypto::hashPassword($initialAdminPass)]);

        // 1. Login fails with wrong password
        $badLogin = $this->dispatch('POST', '/api/v1/auth/login', [
            'email' => 'admin.cp03@example.test',
            'password' => 'WrongPassword!',
        ]);
        $this->assertSame(401, $badLogin->statusCode);

        // 2. Admin logs in with valid credentials
        $adminLogin = $this->dispatch('POST', '/api/v1/auth/login', [
            'email' => 'admin.cp03@example.test',
            'password' => $initialAdminPass,
        ]);
        $this->assertSame(200, $adminLogin->statusCode);
        $this->assertTrue($adminLogin->payload['data']['user']['must_change_password']);
        $adminToken = $adminLogin->payload['data']['access_token'];

        // 3. Blocked from /users until password is changed
        $blockedUsers = $this->dispatch('GET', '/api/v1/users', null, $adminToken);
        $this->assertSame(403, $blockedUsers->statusCode);

        // 4. Admin changes initial password -> unlocked
        $newAdminPass = 'StrongAdmin!2026';
        $changePwd = $this->dispatch('POST', '/api/v1/auth/change-password', [
            'current_password' => $initialAdminPass,
            'new_password' => $newAdminPass,
        ], $adminToken);
        $this->assertSame(200, $changePwd->statusCode);

        $usersList = $this->dispatch('GET', '/api/v1/users', null, $adminToken);
        $this->assertSame(200, $usersList->statusCode);

        // 5. Admin creates preregistrations for student & teacher
        $stuPrereg = $this->dispatch('POST', '/api/v1/users/preregistrations', [
            'full_name' => 'Siswa CP03',
            'identity_number' => 'NIS-2026-001',
            'email' => 'siswa.cp03@example.test',
            'role' => 'student',
        ], $adminToken);
        $this->assertSame(201, $stuPrereg->statusCode);
        $stuCode = $stuPrereg->payload['data']['invitation_code'];

        $teaPrereg = $this->dispatch('POST', '/api/v1/users/preregistrations', [
            'full_name' => 'Guru CP03',
            'identity_number' => 'NIP-2026-001',
            'role' => 'teacher',
        ], $adminToken);
        $this->assertSame(201, $teaPrereg->statusCode);
        $teaPreregId = $teaPrereg->payload['data']['id'];
        $teaCode = $teaPrereg->payload['data']['invitation_code'];

        // 6. Registration rejects client-chosen role
        $tamperedReg = $this->dispatch('POST', '/api/v1/auth/register', [
            'full_name' => 'Siswa CP03',
            'identity_number' => 'NIS-2026-001',
            'invitation_code' => $stuCode,
            'email' => 'siswa.cp03@example.test',
            'password' => 'StudentPass!123',
            'role' => 'admin',
        ]);
        $this->assertSame(422, $tamperedReg->statusCode);

        // 7. Student registers cleanly and gets role='student' automatically
        $stuReg = $this->dispatch('POST', '/api/v1/auth/register', [
            'full_name' => 'Siswa CP03',
            'identity_number' => 'NIS-2026-001',
            'invitation_code' => $stuCode,
            'email' => 'siswa.cp03@example.test',
            'password' => 'StudentPass!123',
        ]);
        $this->assertSame(201, $stuReg->statusCode);
        $this->assertSame('student', $stuReg->payload['data']['user']['role']);
        $studentId = $stuReg->payload['data']['user']['id'];

        // 8. Reusing invitation code fails (409)
        $reuseCode = $this->dispatch('POST', '/api/v1/auth/register', [
            'full_name' => 'Siswa Lain',
            'identity_number' => 'NIS-2026-001',
            'invitation_code' => $stuCode,
            'email' => 'lain@example.test',
            'password' => 'StudentPass!123',
        ]);
        $this->assertSame(409, $reuseCode->statusCode);

        // 9. Revoking teacher preregistration blocks registration
        $revokeRes = $this->dispatch('POST', "/api/v1/users/preregistrations/{$teaPreregId}/revoke", [], $adminToken);
        $this->assertSame(200, $revokeRes->statusCode);
        $revokedReg = $this->dispatch('POST', '/api/v1/auth/register', [
            'full_name' => 'Guru CP03',
            'identity_number' => 'NIP-2026-001',
            'invitation_code' => $teaCode,
            'email' => 'guru.cp03@example.test',
            'password' => 'TeacherPass!123',
        ]);
        $this->assertSame(409, $revokedReg->statusCode);

        // 10. Student logs in & RBAC blocks Admin endpoints
        $stuLogin = $this->dispatch('POST', '/api/v1/auth/login', [
            'email' => 'siswa.cp03@example.test',
            'password' => 'StudentPass!123',
        ]);
        $this->assertSame(200, $stuLogin->statusCode);
        $stuAccess = $stuLogin->payload['data']['access_token'];
        $stuRefresh = $stuLogin->payload['data']['refresh_token'];

        $this->assertSame(401, $this->dispatch('GET', '/api/v1/users')->statusCode);
        $this->assertSame(403, $this->dispatch('GET', '/api/v1/users', null, $stuAccess)->statusCode);
        $this->assertSame(403, $this->dispatch('GET', '/api/v1/audit-logs', null, $stuAccess)->statusCode);
        $this->assertSame(422, $this->dispatch('PATCH', '/api/v1/auth/me', ['role' => 'admin'], $stuAccess)->statusCode);

        // 11. Refresh token rotation invalidates old tokens
        $refreshed = $this->dispatch('POST', '/api/v1/auth/refresh', ['refresh_token' => $stuRefresh]);
        $this->assertSame(200, $refreshed->statusCode);
        $newStuAccess = $refreshed->payload['data']['access_token'];

        $this->assertSame(401, $this->dispatch('GET', '/api/v1/auth/me', null, $stuAccess)->statusCode);
        $this->assertSame(200, $this->dispatch('GET', '/api/v1/auth/me', null, $newStuAccess)->statusCode);

        // Reuse of rotated refresh token revokes active session family
        $reuseRefresh = $this->dispatch('POST', '/api/v1/auth/refresh', ['refresh_token' => $stuRefresh]);
        $this->assertSame(401, $reuseRefresh->statusCode);
        $this->assertSame(401, $this->dispatch('GET', '/api/v1/auth/me', null, $newStuAccess)->statusCode);

        // 12. Admin issues Access Recovery and student completes reset
        $recIssue = $this->dispatch('POST', "/api/v1/users/{$studentId}/recovery", [], $adminToken);
        $this->assertSame(201, $recIssue->statusCode);
        $recoveryToken = $recIssue->payload['data']['recovery_token'];

        $recComplete = $this->dispatch('POST', '/api/v1/auth/recovery/reset', [
            'email' => 'siswa.cp03@example.test',
            'recovery_token' => $recoveryToken,
            'new_password' => 'RecoveredPass!456',
        ]);
        $this->assertSame(200, $recComplete->statusCode);

        $stuLogin2 = $this->dispatch('POST', '/api/v1/auth/login', [
            'email' => 'siswa.cp03@example.test',
            'password' => 'RecoveredPass!456',
        ]);
        $this->assertSame(200, $stuLogin2->statusCode);
        $stuAccess2 = $stuLogin2->payload['data']['access_token'];

        // 13. Admin suspends student -> active session revoked & login denied
        $suspendRes = $this->dispatch('PATCH', "/api/v1/users/{$studentId}/status", [
            'status' => 'suspended',
        ], $adminToken);
        $this->assertSame(200, $suspendRes->statusCode);
        $this->assertSame(401, $this->dispatch('GET', '/api/v1/auth/me', null, $stuAccess2)->statusCode);
        $this->assertSame(403, $this->dispatch('POST', '/api/v1/auth/login', [
            'email' => 'siswa.cp03@example.test',
            'password' => 'RecoveredPass!456',
        ])->statusCode);

        // 14. Admin inspects audit logs and ensures no secrets leaked
        $auditRes = $this->dispatch('GET', '/api/v1/audit-logs?limit=20', null, $adminToken);
        $this->assertSame(200, $auditRes->statusCode);
        $actions = array_column($auditRes->payload['data'], 'action');
        $this->assertContains('auth.login_success', $actions);
        $this->assertContains('auth.registered', $actions);
        $this->assertContains('admin.access_recovery_issued', $actions);

        $serializedLogs = json_encode($auditRes->payload['data']);
        $this->assertIsString($serializedLogs);
        $this->assertStringNotContainsString($initialAdminPass, $serializedLogs);
        $this->assertStringNotContainsString($newAdminPass, $serializedLogs);
        $this->assertStringNotContainsString($recoveryToken, $serializedLogs);
        $this->assertStringNotContainsString($stuCode, $serializedLogs);
    }

    public function testRateLimitMiddlewareBlocksExcessiveAttempts(): void
    {
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'edusmart_rl_' . bin2hex(random_bytes(4));
        $mw = new RateLimitMiddleware(true, 2, 60, $tempDir);
        $req = new Request('POST', '/api/v1/auth/login', [], [], '', '203.0.113.10', 'PHPUnit');
        $next = static fn (Request $r): Response => Response::makeSuccess('OK');

        try {
            $this->assertSame(200, $mw($req, $next)->statusCode);
            $this->assertSame(200, $mw($req, $next)->statusCode);
            $this->expectException(HttpException::class);
            $this->expectExceptionCode(429);
            $mw($req, $next);
        } finally {
            array_map('unlink', glob($tempDir . DIRECTORY_SEPARATOR . '*.json') ?: []);
            @rmdir($tempDir);
        }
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

        $req = new Request($method, $path, $query, $headers, $rawBody, '127.0.0.1', 'PHPUnit-Test');
        return $this->kernel->handle($req);
    }
}
