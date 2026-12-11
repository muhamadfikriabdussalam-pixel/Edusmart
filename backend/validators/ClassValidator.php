<?php

declare(strict_types=1);

namespace EduSmart\validators;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;

/**
 * Input validation for Class Management and Class Membership endpoints.
 */
final class ClassValidator
{
    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function validateCreateClass(array $data): array
    {
        $errors = [];
        $className = trim((string) ($data['class_name'] ?? ''));
        $academicYear = trim((string) ($data['academic_year'] ?? ''));
        $gradeLevel = isset($data['grade_level']) ? trim((string) $data['grade_level']) : '';
        $description = isset($data['description']) ? trim((string) $data['description']) : '';
        $homeroomTeacherId = isset($data['homeroom_teacher_id']) ? trim((string) $data['homeroom_teacher_id']) : '';
        $status = trim((string) ($data['status'] ?? 'active'));

        if ($className === '' || mb_strlen($className) > 100) {
            $errors['class_name'] = 'Nama kelas wajib diisi (maksimal 100 karakter).';
        }
        if ($academicYear === '' || mb_strlen($academicYear) > 20) {
            $errors['academic_year'] = 'Tahun ajaran wajib diisi (maksimal 20 karakter).';
        }
        if ($gradeLevel !== '' && mb_strlen($gradeLevel) > 50) {
            $errors['grade_level'] = 'Tingkat kelas maksimal 50 karakter.';
        }
        if ($homeroomTeacherId !== '' && !Crypto::isValidUuid($homeroomTeacherId)) {
            $errors['homeroom_teacher_id'] = 'Format ID wali kelas tidak valid.';
        }
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'] = 'Status kelas harus active atau inactive.';
        }

        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }

        return [
            'class_name' => $className,
            'grade_level' => $gradeLevel === '' ? null : $gradeLevel,
            'academic_year' => $academicYear,
            'homeroom_teacher_id' => $homeroomTeacherId === '' ? null : $homeroomTeacherId,
            'description' => $description === '' ? null : $description,
            'status' => $status,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function validateUpdateClass(array $data): array
    {
        $errors = [];
        $fields = [];

        if (array_key_exists('class_name', $data)) {
            $val = trim((string) $data['class_name']);
            if ($val === '' || mb_strlen($val) > 100) {
                $errors['class_name'] = 'Nama kelas harus 1 sampai 100 karakter.';
            } else {
                $fields['class_name'] = $val;
            }
        }
        if (array_key_exists('academic_year', $data)) {
            $val = trim((string) $data['academic_year']);
            if ($val === '' || mb_strlen($val) > 20) {
                $errors['academic_year'] = 'Tahun ajaran harus 1 sampai 20 karakter.';
            } else {
                $fields['academic_year'] = $val;
            }
        }
        if (array_key_exists('grade_level', $data)) {
            $val = trim((string) ($data['grade_level'] ?? ''));
            if (mb_strlen($val) > 50) {
                $errors['grade_level'] = 'Tingkat kelas maksimal 50 karakter.';
            } else {
                $fields['grade_level'] = $val === '' ? null : $val;
            }
        }
        if (array_key_exists('description', $data)) {
            $val = trim((string) ($data['description'] ?? ''));
            $fields['description'] = $val === '' ? null : $val;
        }
        if (array_key_exists('homeroom_teacher_id', $data)) {
            $val = trim((string) ($data['homeroom_teacher_id'] ?? ''));
            if ($val !== '' && !Crypto::isValidUuid($val)) {
                $errors['homeroom_teacher_id'] = 'Format ID wali kelas tidak valid.';
            } else {
                $fields['homeroom_teacher_id'] = $val === '' ? null : $val;
            }
        }
        if (array_key_exists('status', $data)) {
            $val = trim((string) $data['status']);
            if (!in_array($val, ['active', 'inactive'], true)) {
                $errors['status'] = 'Status kelas harus active atau inactive.';
            } else {
                $fields['status'] = $val;
            }
        }

        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }
        return $fields;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{user_id: string, membership_role: string}
     */
    public static function validateAddMember(array $data): array
    {
        $errors = [];
        $userId = trim((string) ($data['user_id'] ?? ''));
        $role = trim((string) ($data['membership_role'] ?? ''));

        if ($userId === '' || !Crypto::isValidUuid($userId)) {
            $errors['user_id'] = 'Format ID pengguna tidak valid.';
        }
        if (!in_array($role, ['teacher', 'student'], true)) {
            $errors['membership_role'] = 'Role keanggotaan harus teacher atau student.';
        }

        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }

        return ['user_id' => $userId, 'membership_role' => $role];
    }
}
