<?php

declare(strict_types=1);

namespace EduSmart\validators;

use DateTimeImmutable;
use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;

/**
 * Input validation for Homework, Submission, Grading, Feedback, and Return endpoints.
 */
final class AssignmentValidator
{
    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function validateCreateAssignment(array $data): array
    {
        $errors = [];
        $classId = trim((string) ($data['class_id'] ?? ''));
        $title = trim((string) ($data['title'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $startAt = self::parseOptionalIsoDate($data['start_at'] ?? null, 'start_at', $errors);
        $deadlineAt = self::parseOptionalIsoDate($data['deadline_at'] ?? null, 'deadline_at', $errors);
        $status = trim((string) ($data['status'] ?? 'draft'));

        if ($classId === '' || !Crypto::isValidUuid($classId)) {
            $errors['class_id'] = 'Format ID kelas tidak valid.';
        }
        if ($title === '' || mb_strlen($title) > 200) {
            $errors['title'] = 'Judul tugas wajib diisi (maksimal 200 karakter).';
        }
        if ($description === '') {
            $errors['description'] = 'Instruksi tugas wajib diisi.';
        }
        if (!in_array($status, ['draft', 'published'], true)) {
            $errors['status'] = 'Status awal tugas harus draft atau published.';
        }
        if ($startAt !== null && $deadlineAt !== null && new DateTimeImmutable($deadlineAt) < new DateTimeImmutable($startAt)) {
            $errors['deadline_at'] = 'Tenggat waktu tidak boleh lebih awal dari waktu mulai.';
        }

        self::throwIfErrors($errors);
        return [
            'class_id' => $classId,
            'title' => $title,
            'description' => $description,
            'start_at' => $startAt,
            'deadline_at' => $deadlineAt,
            'status' => $status,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function validateUpdateAssignment(array $data): array
    {
        $errors = [];
        $fields = [];

        if (array_key_exists('title', $data)) {
            $title = trim((string) $data['title']);
            if ($title === '' || mb_strlen($title) > 200) {
                $errors['title'] = 'Judul tugas harus 1 sampai 200 karakter.';
            } else {
                $fields['title'] = $title;
            }
        }
        if (array_key_exists('description', $data)) {
            $desc = trim((string) $data['description']);
            if ($desc === '') {
                $errors['description'] = 'Instruksi tugas tidak boleh kosong.';
            } else {
                $fields['description'] = $desc;
            }
        }
        if (array_key_exists('start_at', $data)) {
            $fields['start_at'] = self::parseOptionalIsoDate($data['start_at'], 'start_at', $errors);
        }
        if (array_key_exists('deadline_at', $data)) {
            $fields['deadline_at'] = self::parseOptionalIsoDate($data['deadline_at'], 'deadline_at', $errors);
        }

        self::throwIfErrors($errors);
        return $fields;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{score: float, max_score: float}
     */
    public static function validateGrade(array $data): array
    {
        $errors = [];
        $score = $data['score'] ?? null;
        $maxScore = $data['max_score'] ?? 100;

        if (!is_numeric($score) || (float) $score < 0) {
            $errors['score'] = 'Nilai harus berupa angka >= 0.';
        }
        if (!is_numeric($maxScore) || (float) $maxScore <= 0) {
            $errors['max_score'] = 'Nilai maksimum harus lebih besar dari 0.';
        }
        if (is_numeric($score) && is_numeric($maxScore) && (float) $score > (float) $maxScore) {
            $errors['score'] = 'Nilai tidak boleh melebihi nilai maksimum.';
        }

        self::throwIfErrors($errors);
        return ['score' => (float) $score, 'max_score' => (float) $maxScore];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function validateFeedback(array $data): string
    {
        $text = trim((string) ($data['feedback_text'] ?? ''));
        if ($text === '') {
            self::throwIfErrors(['feedback_text' => 'Isi feedback wajib diisi.']);
        }
        return $text;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{allow_resubmission: bool, return_notes: ?string}
     */
    public static function validateReturn(array $data): array
    {
        $allow = filter_var($data['allow_resubmission'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $notes = isset($data['return_notes']) ? trim((string) $data['return_notes']) : '';
        return [
            'allow_resubmission' => $allow,
            'return_notes' => $notes === '' ? null : $notes,
        ];
    }

    /**
     * @param array<string, string> $errors
     */
    private static function parseOptionalIsoDate(mixed $raw, string $field, array &$errors): ?string
    {
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable(trim((string) $raw)))->format(DATE_ATOM);
        } catch (\Throwable) {
            $errors[$field] = 'Format tanggal tidak valid (gunakan ISO-8601).';
            return null;
        }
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
