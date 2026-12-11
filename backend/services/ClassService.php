<?php

declare(strict_types=1);

namespace EduSmart\services;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\ClassRepository;
use EduSmart\repositories\UserRepository;

/**
 * Business logic for class management, membership integrity, and scoped class access.
 */
final class ClassService
{
    public function __construct(
        private readonly ClassRepository $classes,
        private readonly UserRepository $users,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listClasses(array $filters, array $actor, int $limit, int $offset): array
    {
        $filters['role'] = $actor['role'];
        $filters['user_id'] = $actor['id'];
        return $this->classes->listPaginated($filters, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    public function getClass(string $classId, array $actor): array
    {
        if (!Crypto::isValidUuid($classId)) {
            throw new HttpException(400, 'Format ID kelas tidak valid.');
        }
        $class = $this->classes->findById($classId);
        if ($class === null) {
            throw new HttpException(404, 'Kelas tidak ditemukan.');
        }
        if (!$this->classes->userHasAccessToClass($classId, (string) $actor['id'], (string) $actor['role'])) {
            throw new HttpException(403, 'Anda tidak memiliki izin untuk mengakses kelas ini.');
        }
        return $class;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createClass(array $input, string $adminId, string $ip, string $userAgent): array
    {
        if (!empty($input['homeroom_teacher_id'])) {
            $this->assertActiveTeacher((string) $input['homeroom_teacher_id'], 'homeroom_teacher_id');
        }

        $created = $this->classes->create($input);
        $this->audit->log(
            $adminId,
            'admin.class_created',
            'classes',
            (string) $created['id'],
            ['class_name' => $created['class_name'], 'academic_year' => $created['academic_year']],
            $ip,
            $userAgent
        );
        return $created;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function updateClass(string $classId, array $fields, string $adminId, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($classId)) {
            throw new HttpException(400, 'Format ID kelas tidak valid.');
        }
        if (!empty($fields['homeroom_teacher_id'])) {
            $this->assertActiveTeacher((string) $fields['homeroom_teacher_id'], 'homeroom_teacher_id');
        }

        $updated = $this->classes->update($classId, $fields);
        if ($updated === null) {
            throw new HttpException(404, 'Kelas tidak ditemukan.');
        }

        $this->audit->log(
            $adminId,
            'admin.class_updated',
            'classes',
            $classId,
            ['updated_fields' => array_keys($fields)],
            $ip,
            $userAgent
        );
        return $updated;
    }

    /**
     * @return array<string, mixed>
     */
    public function deactivateClass(string $classId, string $adminId, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($classId)) {
            throw new HttpException(400, 'Format ID kelas tidak valid.');
        }
        $updated = $this->classes->update($classId, ['status' => 'inactive']);
        if ($updated === null) {
            throw new HttpException(404, 'Kelas tidak ditemukan.');
        }

        $this->audit->log($adminId, 'admin.class_deactivated', 'classes', $classId, [], $ip, $userAgent);
        return $updated;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listMembers(string $classId, array $actor, ?string $statusFilter = 'active'): array
    {
        $this->getClass($classId, $actor);
        return $this->classes->listMembers($classId, $statusFilter);
    }

    /**
     * @return array<string, mixed>
     */
    public function addMember(
        string $classId,
        string $userId,
        string $membershipRole,
        string $adminId,
        string $ip,
        string $userAgent
    ): array {
        if (!Crypto::isValidUuid($classId)) {
            throw new HttpException(400, 'Format ID kelas tidak valid.');
        }
        $class = $this->classes->findById($classId);
        if ($class === null) {
            throw new HttpException(404, 'Kelas tidak ditemukan.');
        }

        $target = $this->users->findPublicById($userId);
        if ($target === null) {
            throw new HttpException(404, 'Pengguna tidak ditemukan.');
        }
        if (($target['status'] ?? '') !== 'active') {
            throw new HttpException(422, 'Validasi gagal.', [
                'user_id' => 'Hanya akun berstatus active yang dapat ditambahkan ke kelas.',
            ]);
        }
        if (($target['role'] ?? '') !== $membershipRole) {
            throw new HttpException(422, 'Validasi gagal.', [
                'membership_role' => 'Role keanggotaan tidak sesuai dengan role pengguna.',
            ]);
        }

        $existing = $this->classes->findMembership($classId, $userId);
        if ($existing !== null && ($existing['status'] ?? '') === 'active') {
            throw new HttpException(409, 'Pengguna sudah terdaftar aktif pada kelas ini.');
        }

        $member = $this->classes->upsertActiveMember($classId, $userId, $membershipRole);

        $this->audit->log(
            $adminId,
            'admin.class_member_added',
            'class_members',
            (string) $member['id'],
            ['class_id' => $classId, 'user_id' => $userId, 'membership_role' => $membershipRole],
            $ip,
            $userAgent
        );
        return $member;
    }

    public function removeMember(
        string $classId,
        string $userId,
        string $adminId,
        string $ip,
        string $userAgent
    ): void {
        if (!Crypto::isValidUuid($classId) || !Crypto::isValidUuid($userId)) {
            throw new HttpException(400, 'Format ID kelas atau pengguna tidak valid.');
        }

        $deactivated = $this->classes->deactivateMember($classId, $userId);
        if (!$deactivated) {
            throw new HttpException(404, 'Keanggotaan aktif tidak ditemukan pada kelas ini.');
        }

        $this->audit->log(
            $adminId,
            'admin.class_member_removed',
            'class_members',
            null,
            ['class_id' => $classId, 'user_id' => $userId],
            $ip,
            $userAgent
        );
    }

    private function assertActiveTeacher(string $teacherId, string $field): void
    {
        $user = $this->users->findPublicById($teacherId);
        if ($user === null) {
            throw new HttpException(422, 'Validasi gagal.', [$field => 'Guru tidak ditemukan.']);
        }
        if (($user['role'] ?? '') !== 'teacher') {
            throw new HttpException(422, 'Validasi gagal.', [$field => 'Pengguna yang dipilih bukan Guru.']);
        }
        if (($user['status'] ?? '') !== 'active') {
            throw new HttpException(422, 'Validasi gagal.', [$field => 'Akun Guru tidak aktif.']);
        }
    }
}
