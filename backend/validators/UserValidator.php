<?php

declare(strict_types=1);

namespace EduSmart\validators;

use DateTimeImmutable;
use EduSmart\helpers\HttpException;

/**
 * Input validation for Admin user management and preregistration endpoints.
 */
final class UserValidator
{
    private const VALID_ROLES = ['admin', 'teacher', 'student'];
    private const VALID_PREREG_ROLES = ['teacher', 'student'];
    private const VALID_STATUSES = ['active', 'inactive', 'suspended'];

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function validateCreateUser(array $data): array
    {
        $errors = [];
        $fullName = trim((string) ($data['full_name'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $role = trim((string) ($data['role'] ?? ''));
        $status = trim((string) ($data['status'] ?? 'active'));
        $password = isset($data['password']) ? (string) $data['password'] : null;

        if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            $errors['full_name'] = 'Nama lengkap harus 2 sampai 150 karakter.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            $errors['email'] = 'Format email tidak valid.';
        }
        if (!in_array($role, self::VALID_ROLES, true)) {
            $errors['role'] = 'Role harus salah satu dari: admin, teacher, student.';
        }
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'] = 'Status awal harus active atau inactive.';
        }
        if ($password !== null && $password !== '' && (mb_strlen($password) < 8 || mb_strlen($password) > 128)) {
            $errors['password'] = 'Password minimal 8 karakter.';
        }

        self::throwIfErrors($errors);
        return [
            'full_name' => $fullName,
            'email' => strtolower($email),
            'role' => $role,
            'status' => $status,
            'password' => $password === '' ? null : $password,
            'phone' => self::nullableTrimmed($data['phone'] ?? null, 30, 'phone'),
            'student_number' => $role === 'student'
                ? self::nullableTrimmed($data['student_number'] ?? null, 50, 'student_number')
                : null,
            'employee_number' => $role === 'teacher'
                ? self::nullableTrimmed($data['employee_number'] ?? null, 50, 'employee_number')
                : null,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function validateUpdateUser(array $data): array
    {
        $errors = [];
        if (array_key_exists('role', $data)) {
            $errors['role'] = 'Perubahan role tidak diizinkan melalui endpoint ini.';
        }

        $fields = [];
        if (array_key_exists('full_name', $data)) {
            $name = trim((string) $data['full_name']);
            if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 150) {
                $errors['full_name'] = 'Nama lengkap harus 2 sampai 150 karakter.';
            } else {
                $fields['full_name'] = $name;
            }
        }
        if (array_key_exists('phone', $data)) {
            $fields['phone'] = self::nullableTrimmed($data['phone'], 30, 'phone');
        }
        if (array_key_exists('student_number', $data)) {
            $fields['student_number'] = self::nullableTrimmed($data['student_number'], 50, 'student_number');
        }
        if (array_key_exists('employee_number', $data)) {
            $fields['employee_number'] = self::nullableTrimmed($data['employee_number'], 50, 'employee_number');
        }

        self::throwIfErrors($errors);
        return $fields;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function validateUpdateStatus(array $data): string
    {
        $status = trim((string) ($data['status'] ?? ''));
        if (!in_array($status, self::VALID_STATUSES, true)) {
            self::throwIfErrors(['status' => 'Status harus salah satu dari: active, inactive, suspended.']);
        }
        return $status;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function validateCreatePreregistration(array $data): array
    {
        $errors = [];
        $fullName = trim((string) ($data['full_name'] ?? ''));
        $identityNumber = trim((string) ($data['identity_number'] ?? ''));
        $role = trim((string) ($data['role'] ?? ''));
        $email = isset($data['email']) ? trim((string) $data['email']) : '';
        $expiresAt = isset($data['expires_at']) ? trim((string) $data['expires_at']) : '';

        if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            $errors['full_name'] = 'Nama lengkap harus 2 sampai 150 karakter.';
        }
        if ($identityNumber === '' || mb_strlen($identityNumber) > 100) {
            $errors['identity_number'] = 'Nomor identitas (NIS/NIP) wajib diisi.';
        }
        if (!in_array($role, self::VALID_PREREG_ROLES, true)) {
            $errors['role'] = 'Role pra-registrasi harus teacher atau student.';
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255)) {
            $errors['email'] = 'Format email tidak valid.';
        }

        $parsedExpiry = null;
        if ($expiresAt !== '') {
            try {
                $dt = new DateTimeImmutable($expiresAt);
                if ($dt <= new DateTimeImmutable('now')) {
                    $errors['expires_at'] = 'Tanggal kedaluwarsa harus di masa depan.';
                } else {
                    $parsedExpiry = $dt->format(DATE_ATOM);
                }
            } catch (\Throwable) {
                $errors['expires_at'] = 'Format tanggal kedaluwarsa tidak valid (gunakan ISO-8601).';
            }
        }

        self::throwIfErrors($errors);
        return [
            'full_name' => $fullName,
            'identity_number' => $identityNumber,
            'role' => $role,
            'email' => $email === '' ? null : strtolower($email),
            'expires_at' => $parsedExpiry,
        ];
    }

    private static function nullableTrimmed(mixed $value, int $maxLength, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }
        if (mb_strlen($str) > $maxLength) {
            self::throwIfErrors([$field => "Maksimal {$maxLength} karakter."]);
        }
        return $str;
    }

    /**
     * @param array<string, string> $errors
     */
    private static function throwIfErrors(array $errors): void
    {
        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }
    }
}
