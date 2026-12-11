<?php

declare(strict_types=1);

namespace EduSmart\validators;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;

/**
 * Validates uploaded files using real MIME detection (finfo) and centralized config limits.
 */
final class UploadValidator
{
    private const MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];

    /**
     * @param array<string, mixed>|null $file Entry from $_FILES
     * @param array<int, string> $allowedMimes
     * @return array{tmp_name: string, original_name: string, safe_name: string, mime_type: string, size: int}
     */
    public static function validateFile(?array $file, array $allowedMimes, int $maxSizeMb): array
    {
        if ($file === null || !isset($file['error'])) {
            throw new HttpException(422, 'Validasi gagal.', ['file' => 'Berkas wajib diunggah.']);
        }

        $errorCode = (int) $file['error'];
        if ($errorCode !== UPLOAD_ERR_OK) {
            $msg = match ($errorCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran berkas melebihi batas yang diizinkan.',
                UPLOAD_ERR_NO_FILE => 'Berkas wajib diunggah.',
                default => 'Gagal menerima unggahan berkas.',
            };
            throw new HttpException(422, 'Validasi gagal.', ['file' => $msg]);
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        $maxBytes = $maxSizeMb * 1024 * 1024;

        if ($tmpPath === '' || !is_file($tmpPath) || $size <= 0) {
            throw new HttpException(422, 'Validasi gagal.', ['file' => 'Berkas tidak valid atau kosong.']);
        }
        if ($size > $maxBytes) {
            throw new HttpException(422, 'Validasi gagal.', [
                'file' => "Ukuran berkas melebihi batas maksimum {$maxSizeMb} MB.",
            ]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) ($finfo->file($tmpPath) ?: '');

        // Fallback for DOCX if finfo reports application/zip and original extension is .docx
        $originalName = basename((string) ($file['name'] ?? 'upload'));
        $extLower = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($detectedMime === 'application/zip' && $extLower === 'docx') {
            $detectedMime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }

        if (!in_array($detectedMime, $allowedMimes, true)) {
            throw new HttpException(422, 'Validasi gagal.', [
                'file' => 'Tipe berkas tidak diizinkan (' . ($detectedMime !== '' ? $detectedMime : 'unknown') . ').',
            ]);
        }

        $safeExt = self::MIME_TO_EXTENSION[$detectedMime] ?? 'bin';
        $safeName = Crypto::generateToken(16) . '.' . $safeExt;

        $cleanOriginal = preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName) ?: ('file.' . $safeExt);
        if (mb_strlen($cleanOriginal) > 200) {
            $cleanOriginal = mb_substr($cleanOriginal, 0, 200);
        }

        return [
            'tmp_name' => $tmpPath,
            'original_name' => $cleanOriginal,
            'safe_name' => $safeName,
            'mime_type' => $detectedMime,
            'size' => $size,
        ];
    }
}
