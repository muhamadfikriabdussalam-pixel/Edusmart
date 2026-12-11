<?php

declare(strict_types=1);

namespace EduSmart\services;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\AccessRecoveryRepository;
use EduSmart\repositories\PreregistrationRepository;
use EduSmart\repositories\SessionRepository;
use EduSmart\repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Admin user management, preregistration, and Access Recovery service.
 */
final class UserService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepository $users,
        private readonly SessionRepository $sessions,
        private readonly PreregistrationRepository $preregistrations,
        private readonly AccessRecoveryRepository $recoveries,
        private readonly AuditLogger $audit,
        private readonly string $sessionSecret
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listUsers(array $filters, int $limit, int $offset): array
    {
        return $this->users->listPaginated($filters, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    public function getUser(string $id): array
    {
        if (!Crypto::isValidUuid($id)) {
            throw new HttpException(400, 'Format ID pengguna tidak valid.');
        }
        $user = $this->users->findPublicById($id);
        if ($user === null) {
            throw new HttpException(404, 'Pengguna tidak ditemukan.');
        }
        return $user;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createUserByAdmin(array $input, string $adminId, string $ip, string $userAgent): array
    {
        if ($this->users->emailExists((string) $input['email'])) {
            throw new HttpException(409, 'Email sudah terdaftar.');
        }

        $generatedTempPassword = null;
        $rawPassword = $input['password'] ?? null;
        if ($rawPassword === null) {
            $generatedTempPassword = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Aa'), '=') . '!9';
            $rawPassword = $generatedTempPassword;
        }

        $user = $this->users->create([
            'full_name' => $input['full_name'],
            'email' => $input['email'],
            'password_hash' => Crypto::hashPassword((string) $rawPassword),
            'role' => $input['role'],
            'phone' => $input['phone'],
            'student_number' => $input['student_number'],
            'employee_number' => $input['employee_number'],
            'status' => $input['status'],
            'must_change_password' => true,
            'created_by' => $adminId,
        ]);

        $this->audit->log(
            $adminId,
            'admin.user_created',
            'users',
            (string) $user['id'],
            ['role' => $user['role'], 'must_change_password' => true],
            $ip,
            $userAgent
        );

        $result = ['user' => $user];
        if ($generatedTempPassword !== null) {
            $result['temporary_password'] = $generatedTempPassword;
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function updateUser(string $id, array $fields, string $adminId, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($id)) {
            throw new HttpException(400, 'Format ID pengguna tidak valid.');
        }

        $updated = $this->users->updateProfile($id, $fields);
        if ($updated === null) {
            throw new HttpException(404, 'Pengguna tidak ditemukan.');
        }

        $this->audit->log(
            $adminId,
            'admin.user_updated',
            'users',
            $id,
            ['updated_fields' => array_keys($fields)],
            $ip,
            $userAgent
        );

        return $updated;
    }

    /**
     * @return array<string, mixed>
     */
    public function updateUserStatus(string $id, string $status, string $adminId, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($id)) {
            throw new HttpException(400, 'Format ID pengguna tidak valid.');
        }
        if ($id === $adminId && $status !== 'active') {
            throw new HttpException(422, 'Admin tidak dapat menonaktifkan akun dirinya sendiri.');
        }

        $updated = $this->users->updateStatus($id, $status);
        if ($updated === null) {
            throw new HttpException(404, 'Pengguna tidak ditemukan.');
        }

        if ($status !== 'active') {
            $this->sessions->revokeAllUserSessions($id);
        }

        $this->audit->log(
            $adminId,
            'admin.user_status_changed',
            'users',
            $id,
            ['new_status' => $status],
            $ip,
            $userAgent
        );

        return $updated;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createPreregistration(array $input, string $adminId, string $ip, string $userAgent): array
    {
        $rawCode = Crypto::generateInvitationCode();
        $codeHash = Crypto::hashToken(strtoupper($rawCode), $this->sessionSecret);

        $prereg = $this->preregistrations->create([
            'full_name' => $input['full_name'],
            'email' => $input['email'],
            'identity_number' => $input['identity_number'],
            'role' => $input['role'],
            'invitation_code_hash' => $codeHash,
            'expires_at' => $input['expires_at'],
            'created_by' => $adminId,
        ]);

        $this->audit->log(
            $adminId,
            'admin.preregistration_created',
            'preregistrations',
            (string) $prereg['id'],
            ['role' => $prereg['role'], 'identity_number' => $prereg['identity_number']],
            $ip,
            $userAgent
        );

        // Raw invitation code is returned once on creation and never stored in plaintext.
        $prereg['invitation_code'] = $rawCode;
        return $prereg;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listPreregistrations(array $filters, int $limit, int $offset): array
    {
        return $this->preregistrations->listPaginated($filters, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    public function revokePreregistration(string $id, string $adminId, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($id)) {
            throw new HttpException(400, 'Format ID pra-registrasi tidak valid.');
        }

        $existing = $this->preregistrations->findById($id);
        if ($existing === null) {
            throw new HttpException(404, 'Data pra-registrasi tidak ditemukan.');
        }
        if (($existing['status'] ?? '') !== 'pending') {
            throw new HttpException(409, 'Hanya pra-registrasi berstatus pending yang dapat dicabut.');
        }

        $revoked = $this->preregistrations->revoke($id);
        if ($revoked === null) {
            throw new HttpException(409, 'Pra-registrasi tidak dapat dicabut.');
        }

        $this->audit->log(
            $adminId,
            'admin.preregistration_revoked',
            'preregistrations',
            $id,
            [],
            $ip,
            $userAgent
        );

        return $revoked;
    }

    /**
     * Issues a secure, single-use recovery token (FR-ADM-010) without logging the secret token.
     *
     * @return array<string, mixed>
     */
    public function issueAccessRecovery(string $targetUserId, string $adminId, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($targetUserId)) {
            throw new HttpException(400, 'Format ID pengguna tidak valid.');
        }

        $target = $this->users->findPublicById($targetUserId);
        if ($target === null) {
            throw new HttpException(404, 'Pengguna tidak ditemukan.');
        }

        $rawToken = Crypto::generateToken(24);
        $tokenHash = Crypto::hashToken($rawToken, $this->sessionSecret);

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->recoveries->revokePendingForUser($targetUserId);
            $recovery = $this->recoveries->create($targetUserId, $adminId, $tokenHash, 3600);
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
            $adminId,
            'admin.access_recovery_issued',
            'access_recovery_requests',
            (string) $recovery['id'],
            ['target_user_id' => $targetUserId],
            $ip,
            $userAgent
        );

        return [
            'id' => $recovery['id'],
            'user_id' => $targetUserId,
            'recovery_token' => $rawToken,
            'expires_at' => $recovery['expires_at'],
        ];
    }
}
