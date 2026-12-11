<?php

declare(strict_types=1);

namespace EduSmart\validators;

use EduSmart\helpers\HttpException;

/**
 * Input validation for authentication, registration, profile, and access recovery endpoints.
 */
final class AuthValidator
{
    /**
     * @param array<string, mixed> $data
     * @return array{email: string, password: string}
     */
    public static function validateLogin(array $data): array
    {
        $errors = [];
        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid.';
        }
        if ($password === '') {
            $errors['password'] = 'Password wajib diisi.';
        }

        self::throwIfErrors($errors);
        return ['email' => strtolower($email), 'password' => $password];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{full_name: string, identity_number: string, invitation_code: string, email: string, password: string, phone: ?string}
     */
    public static function validateRegister(array $data): array
    {
        $errors = [];

        if (array_key_exists('role', $data)) {
            $errors['role'] = 'Role ditentukan otomatis oleh sistem dan tidak boleh dikirim pada registrasi.';
        }

        $fullName = trim((string) ($data['full_name'] ?? ''));
        $identityNumber = trim((string) ($data['identity_number'] ?? ''));
        $invitationCode = trim((string) ($data['invitation_code'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $phone = isset($data['phone']) && trim((string) $data['phone']) !== ''
            ? trim((string) $data['phone'])
            : null;

        if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            $errors['full_name'] = 'Nama lengkap harus 2 sampai 150 karakter.';
        }
        if ($identityNumber === '' || mb_strlen($identityNumber) > 100) {
            $errors['identity_number'] = 'Nomor identitas (NIS/NIP) wajib diisi.';
        }
        if ($invitationCode === '' || mb_strlen($invitationCode) > 100) {
            $errors['invitation_code'] = 'Kode registrasi wajib diisi.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            $errors['email'] = 'Format email tidak valid.';
        }
        if (mb_strlen($password) < 8 || mb_strlen($password) > 128) {
            $errors['password'] = 'Password minimal 8 karakter.';
        }
        if ($phone !== null && mb_strlen($phone) > 30) {
            $errors['phone'] = 'Nomor telepon maksimal 30 karakter.';
        }

        self::throwIfErrors($errors);
        return [
            'full_name' => $fullName,
            'identity_number' => $identityNumber,
            'invitation_code' => $invitationCode,
            'email' => strtolower($email),
            'password' => $password,
            'phone' => $phone,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function validateRefresh(array $data): string
    {
        $token = trim((string) ($data['refresh_token'] ?? ''));
        if ($token === '') {
            self::throwIfErrors(['refresh_token' => 'Refresh token wajib diisi.']);
        }
        return $token;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{current_password: string, new_password: string}
     */
    public static function validateChangePassword(array $data): array
    {
        $errors = [];
        $current = (string) ($data['current_password'] ?? '');
        $new = (string) ($data['new_password'] ?? '');

        if ($current === '') {
            $errors['current_password'] = 'Password saat ini wajib diisi.';
        }
        if (mb_strlen($new) < 8 || mb_strlen($new) > 128) {
            $errors['new_password'] = 'Password baru minimal 8 karakter.';
        } elseif ($new === $current) {
            $errors['new_password'] = 'Password baru tidak boleh sama dengan password saat ini.';
        }

        self::throwIfErrors($errors);
        return ['current_password' => $current, 'new_password' => $new];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{full_name?: string, phone?: ?string}
     */
    public static function validateUpdateOwnProfile(array $data): array
    {
        $errors = [];
        if (array_key_exists('role', $data)) {
            $errors['role'] = 'Role tidak dapat diubah melalui profil.';
        }
        if (array_key_exists('status', $data)) {
            $errors['status'] = 'Status akun tidak dapat diubah sendiri.';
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
            $phone = trim((string) ($data['phone'] ?? ''));
            if (mb_strlen($phone) > 30) {
                $errors['phone'] = 'Nomor telepon maksimal 30 karakter.';
            } else {
                $fields['phone'] = $phone === '' ? null : $phone;
            }
        }

        self::throwIfErrors($errors);
        return $fields;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{email: string, recovery_token: string, new_password: string}
     */
    public static function validateRecoveryReset(array $data): array
    {
        $errors = [];
        $email = trim((string) ($data['email'] ?? ''));
        $token = trim((string) ($data['recovery_token'] ?? ''));
        $newPassword = (string) ($data['new_password'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid.';
        }
        if ($token === '') {
            $errors['recovery_token'] = 'Token pemulihan wajib diisi.';
        }
        if (mb_strlen($newPassword) < 8 || mb_strlen($newPassword) > 128) {
            $errors['new_password'] = 'Password baru minimal 8 karakter.';
        }

        self::throwIfErrors($errors);
        return [
            'email' => strtolower($email),
            'recovery_token' => $token,
            'new_password' => $newPassword,
        ];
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
