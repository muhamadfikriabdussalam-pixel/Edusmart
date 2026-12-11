<?php

declare(strict_types=1);

namespace EduSmart\services;

use DateTimeImmutable;
use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\AccessRecoveryRepository;
use EduSmart\repositories\PreregistrationRepository;
use EduSmart\repositories\SessionRepository;
use EduSmart\repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Business logic for authentication, preregistration-based registration, token rotation, and recovery.
 */
final class AuthService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepository $users,
        private readonly SessionRepository $sessions,
        private readonly PreregistrationRepository $preregistrations,
        private readonly AccessRecoveryRepository $recoveries,
        private readonly AuditLogger $audit,
        private readonly string $sessionSecret,
        private readonly int $accessTtlSeconds,
        private readonly int $refreshTtlSeconds
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function login(string $email, string $password, string $ip, string $userAgent): array
    {
        $user = $this->users->findByEmailForAuth($email);

        if ($user === null || !Crypto::verifyPassword($password, (string) $user['password_hash'])) {
            $this->audit->log(
                $user['id'] ?? null,
                'auth.login_failed',
                'users',
                $user['id'] ?? null,
                ['email' => $email],
                $ip,
                $userAgent
            );
            throw new HttpException(401, 'Email atau password tidak valid.');
        }

        if (($user['status'] ?? '') !== 'active') {
            $this->audit->log(
                (string) $user['id'],
                'auth.login_blocked_inactive',
                'users',
                (string) $user['id'],
                ['status' => $user['status']],
                $ip,
                $userAgent
            );
            throw new HttpException(403, 'Akun Anda sedang nonaktif atau ditangguhkan.');
        }

        $tokens = $this->issueTokenPair((string) $user['id'], null, $userAgent);

        $this->audit->log(
            (string) $user['id'],
            'auth.login_success',
            'users',
            (string) $user['id'],
            ['role' => $user['role']],
            $ip,
            $userAgent
        );

        return [
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'token_type' => 'Bearer',
            'expires_at' => $tokens['expires_at'],
            'refresh_expires_at' => $tokens['refresh_expires_at'],
            'user' => [
                'id' => (string) $user['id'],
                'full_name' => (string) $user['full_name'],
                'email' => (string) $user['email'],
                'role' => (string) $user['role'],
                'must_change_password' => (bool) $user['must_change_password'],
            ],
        ];
    }

    /**
     * @param array{full_name: string, identity_number: string, invitation_code: string, email: string, password: string, phone: ?string} $input
     * @return array<string, mixed>
     */
    public function register(array $input, string $ip, string $userAgent): array
    {
        $codeHash = Crypto::hashToken(strtoupper($input['invitation_code']), $this->sessionSecret);
        $startedTx = !$this->pdo->inTransaction();

        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $prereg = $this->preregistrations->findForUpdateByCodeHashAndIdentity(
                $codeHash,
                $input['identity_number']
            );

            if ($prereg === null) {
                throw new HttpException(422, 'Data pra-registrasi tidak ditemukan atau kode tidak sesuai.');
            }

            if (($prereg['status'] ?? '') !== 'pending') {
                throw new HttpException(409, 'Kode registrasi sudah digunakan, dicabut, atau kedaluwarsa.');
            }

            if (!empty($prereg['expires_at'])) {
                $expiresAt = new DateTimeImmutable((string) $prereg['expires_at']);
                if ($expiresAt <= new DateTimeImmutable('now')) {
                    $this->preregistrations->markExpired((string) $prereg['id']);
                    if ($startedTx && $this->pdo->inTransaction()) {
                        $this->pdo->commit();
                    }
                    throw new HttpException(422, 'Kode registrasi telah kedaluwarsa.');
                }
            }

            if (!empty($prereg['email']) && strtolower((string) $prereg['email']) !== strtolower($input['email'])) {
                throw new HttpException(422, 'Email tidak sesuai dengan data pra-registrasi.');
            }

            if ($this->users->emailExists($input['email'])) {
                throw new HttpException(409, 'Email sudah terdaftar.');
            }

            // Role is strictly assigned from backend preregistration record.
            $assignedRole = (string) $prereg['role'];
            $passwordHash = Crypto::hashPassword($input['password']);

            $user = $this->users->create([
                'full_name' => $input['full_name'],
                'email' => $input['email'],
                'password_hash' => $passwordHash,
                'role' => $assignedRole,
                'phone' => $input['phone'],
                'student_number' => $assignedRole === 'student' ? $input['identity_number'] : null,
                'employee_number' => $assignedRole === 'teacher' ? $input['identity_number'] : null,
                'status' => 'active',
                'must_change_password' => false,
                'created_by' => null,
            ]);

            $this->preregistrations->markUsed((string) $prereg['id'], (string) $user['id']);

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->log(
            (string) $user['id'],
            'auth.registered',
            'users',
            (string) $user['id'],
            [
                'preregistration_id' => $prereg['id'],
                'assigned_role' => $user['role'],
            ],
            $ip,
            $userAgent
        );

        return [
            'user' => $user,
        ];
    }

    /**
     * Rotates refresh token and revokes the previous session.
     *
     * @return array<string, mixed>
     */
    public function refresh(string $refreshToken, string $ip, string $userAgent): array
    {
        $refreshHash = Crypto::hashToken($refreshToken, $this->sessionSecret);
        $session = $this->sessions->findByRefreshTokenHash($refreshHash);

        if ($session === null) {
            throw new HttpException(401, 'Refresh token tidak valid.');
        }

        if ($session['revoked_at'] !== null) {
            // Reuse of a revoked refresh token indicates possible token compromise: revoke all active sessions.
            $this->sessions->revokeAllUserSessions((string) $session['user_id']);
            $this->audit->log(
                (string) $session['user_id'],
                'auth.refresh_reuse_detected',
                'auth_sessions',
                (string) $session['session_id'],
                [],
                $ip,
                $userAgent
            );
            throw new HttpException(401, 'Sesi telah dicabut. Silakan login kembali.');
        }

        if (empty($session['refresh_expires_at']) || new DateTimeImmutable((string) $session['refresh_expires_at']) <= new DateTimeImmutable('now')) {
            $this->sessions->revokeSession((string) $session['session_id']);
            throw new HttpException(401, 'Refresh token telah kedaluwarsa. Silakan login kembali.');
        }

        if (($session['user_status'] ?? '') !== 'active') {
            $this->sessions->revokeAllUserSessions((string) $session['user_id']);
            throw new HttpException(403, 'Akun Anda sedang nonaktif atau ditangguhkan.');
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->sessions->revokeSession((string) $session['session_id']);
            $tokens = $this->issueTokenPair((string) $session['user_id'], (string) $session['session_id'], $userAgent);
            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->log(
            (string) $session['user_id'],
            'auth.token_refreshed',
            'auth_sessions',
            (string) $tokens['session_id'],
            [],
            $ip,
            $userAgent
        );

        return [
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'token_type' => 'Bearer',
            'expires_at' => $tokens['expires_at'],
            'refresh_expires_at' => $tokens['refresh_expires_at'],
            'user' => [
                'id' => (string) $session['user_id'],
                'full_name' => (string) $session['full_name'],
                'email' => (string) $session['email'],
                'role' => (string) $session['role'],
                'must_change_password' => (bool) $session['must_change_password'],
            ],
        ];
    }

    public function logout(string $userId, string $sessionId, string $ip, string $userAgent): void
    {
        $this->sessions->revokeSession($sessionId);
        $this->audit->log($userId, 'auth.logout', 'auth_sessions', $sessionId, [], $ip, $userAgent);
    }

    public function changePassword(
        string $userId,
        string $currentSessionId,
        string $currentPassword,
        string $newPassword,
        string $ip,
        string $userAgent
    ): void {
        $me = $this->users->findPublicById($userId);
        if ($me === null) {
            throw new HttpException(404, 'Pengguna tidak ditemukan.');
        }

        $authUser = $this->users->findByEmailForAuth((string) $me['email']);
        if ($authUser === null || !Crypto::verifyPassword($currentPassword, (string) $authUser['password_hash'])) {
            throw new HttpException(422, 'Validasi gagal.', [
                'current_password' => 'Password saat ini tidak sesuai.',
            ]);
        }

        $newHash = Crypto::hashPassword($newPassword);

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->users->updatePassword($userId, $newHash, false);
            // Revoke all sessions except current so other devices must re-authenticate
            $stmt = $this->pdo->prepare('
                UPDATE auth_sessions SET revoked_at = NOW()
                WHERE user_id = :user_id AND id <> :current_id AND revoked_at IS NULL
            ');
            $stmt->execute(['user_id' => $userId, 'current_id' => $currentSessionId]);
            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->log($userId, 'auth.password_changed', 'users', $userId, [], $ip, $userAgent);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function updateOwnProfile(string $userId, array $fields, string $ip, string $userAgent): array
    {
        $updated = $this->users->updateProfile($userId, $fields);
        if ($updated === null) {
            throw new HttpException(404, 'Pengguna tidak ditemukan.');
        }

        $this->audit->log(
            $userId,
            'auth.profile_updated',
            'users',
            $userId,
            ['updated_fields' => array_keys($fields)],
            $ip,
            $userAgent
        );

        return $updated;
    }

    public function completeRecoveryReset(
        string $email,
        string $recoveryToken,
        string $newPassword,
        string $ip,
        string $userAgent
    ): void {
        $user = $this->users->findByEmailForAuth($email);
        if ($user === null) {
            throw new HttpException(422, 'Token pemulihan tidak valid atau telah kedaluwarsa.');
        }

        $tokenHash = Crypto::hashToken($recoveryToken, $this->sessionSecret);
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $recovery = $this->recoveries->findPendingByTokenHashAndUser($tokenHash, (string) $user['id']);
            if ($recovery === null) {
                throw new HttpException(422, 'Token pemulihan tidak valid atau telah kedaluwarsa.');
            }
            if (new DateTimeImmutable((string) $recovery['expires_at']) <= new DateTimeImmutable('now')) {
                throw new HttpException(422, 'Token pemulihan telah kedaluwarsa.');
            }

            $newHash = Crypto::hashPassword($newPassword);
            $this->users->updatePassword((string) $user['id'], $newHash, false);
            $this->recoveries->markUsed((string) $recovery['id']);
            $this->sessions->revokeAllUserSessions((string) $user['id']);

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->log(
            (string) $user['id'],
            'auth.recovery_completed',
            'access_recovery_requests',
            (string) $recovery['id'],
            [],
            $ip,
            $userAgent
        );
    }

    /**
     * @return array{session_id: string, access_token: string, refresh_token: string, expires_at: string, refresh_expires_at: string}
     */
    private function issueTokenPair(string $userId, ?string $rotatedFromId, string $deviceInfo): array
    {
        $accessToken = Crypto::generateToken(32);
        $refreshToken = Crypto::generateToken(48);

        $accessHash = Crypto::hashToken($accessToken, $this->sessionSecret);
        $refreshHash = Crypto::hashToken($refreshToken, $this->sessionSecret);

        $row = $this->sessions->createSession(
            $userId,
            $accessHash,
            $refreshHash,
            $this->accessTtlSeconds,
            $this->refreshTtlSeconds,
            $rotatedFromId,
            $deviceInfo
        );

        return [
            'session_id' => (string) $row['id'],
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_at' => (string) $row['expires_at'],
            'refresh_expires_at' => (string) $row['refresh_expires_at'],
        ];
    }
}
