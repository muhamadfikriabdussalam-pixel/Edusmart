<?php

declare(strict_types=1);

namespace EduSmart\validators;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;

/**
 * Input validation for Smart Attendance endpoints (5 final attendance statuses).
 */
final class AttendanceValidator
{
    public const VALID_STATUSES = ['present', 'late', 'absent', 'excused', 'sick'];

    /**
     * @param array<string, mixed> $data
     * @return array{class_id: string, title: string, attendance_date: string}
     */
    public static function validateCreateSession(array $data): array
    {
        $errors = [];
        $classId = trim((string) ($data['class_id'] ?? ''));
        $title = trim((string) ($data['title'] ?? ''));
        $date = trim((string) ($data['attendance_date'] ?? ''));

        if ($classId === '' || !Crypto::isValidUuid($classId)) {
            $errors['class_id'] = 'Format ID kelas tidak valid.';
        }
        if ($title === '' || mb_strlen($title) > 150) {
            $errors['title'] = 'Nama sesi wajib diisi (maksimal 150 karakter).';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $errors['attendance_date'] = 'Tanggal presensi harus berformat YYYY-MM-DD.';
        }

        self::throwIfErrors($errors);
        return ['class_id' => $classId, 'title' => $title, 'attendance_date' => $date];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{student_id: string, attendance_status: string, notes: ?string}
     */
    public static function validateManualRecord(array $data): array
    {
        $errors = [];
        $studentId = trim((string) ($data['student_id'] ?? ''));
        $status = trim((string) ($data['attendance_status'] ?? ''));
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : '';

        if ($studentId === '' || !Crypto::isValidUuid($studentId)) {
            $errors['student_id'] = 'Format ID siswa tidak valid.';
        }
        if (!in_array($status, self::VALID_STATUSES, true)) {
            $errors['attendance_status'] = 'Status presensi harus salah satu dari: present, late, absent, excused, sick.';
        }

        self::throwIfErrors($errors);
        return [
            'student_id' => $studentId,
            'attendance_status' => $status,
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{verification_status: string, attendance_status: ?string, notes: ?string}
     */
    public static function validateVerify(array $data): array
    {
        $errors = [];
        $verificationStatus = trim((string) ($data['verification_status'] ?? ''));
        $attendanceStatus = isset($data['attendance_status']) ? trim((string) $data['attendance_status']) : '';
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : '';

        if (!in_array($verificationStatus, ['verified', 'rejected'], true)) {
            $errors['verification_status'] = 'Status verifikasi harus verified atau rejected.';
        }
        if ($attendanceStatus !== '' && !in_array($attendanceStatus, self::VALID_STATUSES, true)) {
            $errors['attendance_status'] = 'Status presensi tidak valid.';
        }

        self::throwIfErrors($errors);
        return [
            'verification_status' => $verificationStatus,
            'attendance_status' => $attendanceStatus === '' ? null : $attendanceStatus,
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{attendance_status: string, notes: ?string}
     */
    public static function validateCorrect(array $data): array
    {
        $errors = [];
        $status = trim((string) ($data['attendance_status'] ?? ''));
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : '';

        if (!in_array($status, self::VALID_STATUSES, true)) {
            $errors['attendance_status'] = 'Status presensi harus salah satu dari: present, late, absent, excused, sick.';
        }

        self::throwIfErrors($errors);
        return [
            'attendance_status' => $status,
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{student_id: ?string, consent_source: string, guardian_name: ?string, policy_version: string}
     */
    public static function validateGrantConsent(array $data): array
    {
        $errors = [];
        $studentId = isset($data['student_id']) ? trim((string) $data['student_id']) : '';
        $source = trim((string) ($data['consent_source'] ?? 'student'));
        $guardian = isset($data['guardian_name']) ? trim((string) $data['guardian_name']) : '';
        $policyVersion = trim((string) ($data['policy_version'] ?? 'v1.0'));

        if ($studentId !== '' && !Crypto::isValidUuid($studentId)) {
            $errors['student_id'] = 'Format ID siswa tidak valid.';
        }
        if (!in_array($source, ['student', 'parent_guardian', 'admin_verified_paper'], true)) {
            $errors['consent_source'] = 'Sumber persetujuan tidak valid.';
        }
        if ($source === 'parent_guardian' && $guardian === '') {
            $errors['guardian_name'] = 'Nama orang tua/wali wajib diisi untuk persetujuan wali.';
        }
        if ($policyVersion === '' || mb_strlen($policyVersion) > 50) {
            $errors['policy_version'] = 'Versi kebijakan wajib diisi.';
        }

        self::throwIfErrors($errors);
        return [
            'student_id' => $studentId === '' ? null : $studentId,
            'consent_source' => $source,
            'guardian_name' => $guardian === '' ? null : $guardian,
            'policy_version' => $policyVersion,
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
