<?php

declare(strict_types=1);

namespace EduSmart\services;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\ClassRepository;
use EduSmart\repositories\LearningRepository;
use EduSmart\repositories\QuizRepository;
use EduSmart\validators\UploadValidator;

/**
 * Business logic for Learning Center materials and learning progress (with nullable class_id access checks).
 */
final class LearningService
{
    private const COMPLETION_ECO_POINTS = 10;

    /**
     * @param array<string, mixed> $uploadConfig
     */
    public function __construct(
        private readonly LearningRepository $learning,
        private readonly ClassRepository $classes,
        private readonly QuizRepository $quizzes,
        private readonly StorageServiceInterface $storage,
        private readonly AuditLogger $audit,
        private readonly array $uploadConfig
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listMaterials(array $filters, array $actor, int $limit, int $offset): array
    {
        $filters['user_id'] = $actor['id'];
        $filters['role'] = $actor['role'];
        return $this->learning->listMaterials($filters, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    public function getMaterial(string $materialId, array $actor): array
    {
        $material = $this->requireMaterialWithReadAccess($materialId, $actor);
        return $material;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createMaterial(array $input, array $actor, string $ip, string $userAgent): array
    {
        $classId = $input['class_id'] ?? null;
        if ($classId !== null) {
            if (!Crypto::isValidUuid((string) $classId)) {
                throw new HttpException(422, 'Validasi gagal.', ['class_id' => 'Format ID kelas tidak valid.']);
            }
            $cls = $this->classes->findById((string) $classId);
            if ($cls === null) {
                throw new HttpException(404, 'Kelas tidak ditemukan.');
            }
            if ($actor['role'] === 'teacher' && !$this->classes->userHasAccessToClass((string) $classId, (string) $actor['id'], 'teacher')) {
                throw new HttpException(403, 'Anda tidak ditugaskan pada kelas ini.');
            }
        }

        $input['created_by'] = (string) $actor['id'];
        $created = $this->learning->createMaterial($input);

        $this->audit->log(
            (string) $actor['id'],
            'material.created',
            'materials',
            (string) $created['id'],
            ['class_id' => $classId, 'status' => $created['status']],
            $ip,
            $userAgent
        );

        return $created;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function updateMaterial(string $materialId, array $fields, array $actor, string $ip, string $userAgent): array
    {
        $material = $this->requireMaterialManageAccess($materialId, $actor);
        $updated = $this->learning->updateMaterial($materialId, $fields);

        $this->audit->log(
            (string) $actor['id'],
            'material.updated',
            'materials',
            $materialId,
            ['class_id' => $material['class_id']],
            $ip,
            $userAgent
        );

        /** @var array<string, mixed> */
        return $updated;
    }

    /**
     * @return array<string, mixed>
     */
    public function publishMaterial(string $materialId, array $actor, string $ip, string $userAgent): array
    {
        $this->requireMaterialManageAccess($materialId, $actor);
        $updated = $this->learning->updateMaterial($materialId, ['status' => 'published']);
        $this->audit->log((string) $actor['id'], 'material.published', 'materials', $materialId, [], $ip, $userAgent);
        /** @var array<string, mixed> */
        return $updated;
    }

    /**
     * @param array<string, mixed>|null $file
     * @return array<string, mixed>
     */
    public function uploadMaterialFile(string $materialId, ?array $file, array $actor, string $ip, string $userAgent): array
    {
        $this->requireMaterialManageAccess($materialId, $actor);
        $validated = UploadValidator::validateFile(
            $file,
            $this->uploadConfig['allowed_assignment_mimes'] ?? [],
            (int) ($this->uploadConfig['max_document_mb'] ?? 10)
        );

        $objectPath = "{$materialId}/{$validated['safe_name']}";
        $storedPath = $this->storage->upload('learning-materials', $objectPath, $validated['tmp_name'], $validated['mime_type']);
        $updated = $this->learning->updateMaterial($materialId, ['file_path' => $storedPath]);

        $this->audit->log(
            (string) $actor['id'],
            'material.file_uploaded',
            'materials',
            $materialId,
            [],
            $ip,
            $userAgent
        );

        /** @var array<string, mixed> */
        return $updated;
    }

    /**
     * @return array{signed_url: string, expires_in: int}
     */
    public function getMaterialFileSignedUrl(string $materialId, array $actor): array
    {
        $material = $this->requireMaterialWithReadAccess($materialId, $actor);
        if (empty($material['file_path'])) {
            throw new HttpException(404, 'Materi ini tidak memiliki lampiran berkas.');
        }

        $ttl = 300;
        return [
            'signed_url' => $this->storage->createSignedUrl('learning-materials', (string) $material['file_path'], $ttl),
            'expires_in' => $ttl,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listMyProgress(string $userId): array
    {
        return $this->learning->listUserProgress($userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function recordProgress(
        string $materialId,
        string $status,
        float $percentage,
        array $actor,
        string $ip,
        string $userAgent
    ): array {
        $this->requireMaterialWithReadAccess($materialId, $actor);
        $userId = (string) $actor['id'];

        $progress = $this->learning->upsertProgress($userId, $materialId, $status, $percentage);

        $pointsAwarded = 0;
        if (
            $status === 'completed'
            && $actor['role'] === 'student'
            && !$this->quizzes->hasPointsTransaction($userId, 'material_completed', $materialId)
        ) {
            $this->quizzes->addPointsTransaction(
                $userId,
                'material_completed',
                $materialId,
                self::COMPLETION_ECO_POINTS,
                'Menyelesaikan materi pembelajaran.'
            );
            $pointsAwarded = self::COMPLETION_ECO_POINTS;
        }

        $this->audit->log(
            $userId,
            'learning.progress_updated',
            'learning_progress',
            (string) $progress['id'],
            ['material_id' => $materialId, 'status' => $status, 'points_awarded' => $pointsAwarded],
            $ip,
            $userAgent
        );

        $progress['points_awarded'] = $pointsAwarded;
        return $progress;
    }

    /**
     * @return array<string, mixed>
     */
    public function updateProgressById(
        string $progressId,
        string $status,
        float $percentage,
        array $actor,
        string $ip,
        string $userAgent
    ): array {
        if (!Crypto::isValidUuid($progressId)) {
            throw new HttpException(400, 'Format ID progres tidak valid.');
        }
        $existing = $this->learning->findProgressById($progressId);
        if ($existing === null) {
            throw new HttpException(404, 'Data progres tidak ditemukan.');
        }
        if ((string) $existing['user_id'] !== (string) $actor['id']) {
            throw new HttpException(403, 'Anda hanya dapat memperbarui progres milik Anda sendiri.');
        }

        return $this->recordProgress((string) $existing['material_id'], $status, $percentage, $actor, $ip, $userAgent);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireMaterialWithReadAccess(string $materialId, array $actor): array
    {
        if (!Crypto::isValidUuid($materialId)) {
            throw new HttpException(400, 'Format ID materi tidak valid.');
        }
        $material = $this->learning->findMaterialById($materialId);
        if ($material === null) {
            throw new HttpException(404, 'Materi tidak ditemukan.');
        }

        $role = (string) $actor['role'];
        $classId = $material['class_id'] ?? null;

        if ($role === 'admin') {
            return $material;
        }

        if ($role === 'student') {
            if (($material['status'] ?? '') !== 'published') {
                throw new HttpException(403, 'Materi belum dipublikasikan.');
            }
            if ($classId !== null && !$this->classes->userHasAccessToClass((string) $classId, (string) $actor['id'], 'student')) {
                throw new HttpException(403, 'Anda tidak memiliki akses ke materi kelas ini.');
            }
            return $material;
        }

        // Teacher
        if ($classId !== null && !$this->classes->userHasAccessToClass((string) $classId, (string) $actor['id'], 'teacher')) {
            throw new HttpException(403, 'Anda tidak memiliki akses ke materi kelas ini.');
        }
        if ($classId === null && ($material['status'] ?? '') !== 'published' && (string) ($material['created_by'] ?? '') !== (string) $actor['id']) {
            throw new HttpException(403, 'Materi draft hanya dapat diakses pembuatnya.');
        }

        return $material;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireMaterialManageAccess(string $materialId, array $actor): array
    {
        if (!Crypto::isValidUuid($materialId)) {
            throw new HttpException(400, 'Format ID materi tidak valid.');
        }
        $material = $this->learning->findMaterialById($materialId);
        if ($material === null) {
            throw new HttpException(404, 'Materi tidak ditemukan.');
        }
        if ($actor['role'] === 'admin') {
            return $material;
        }

        $classId = $material['class_id'] ?? null;
        if ($classId !== null) {
            if (!$this->classes->userHasAccessToClass((string) $classId, (string) $actor['id'], 'teacher')) {
                throw new HttpException(403, 'Anda tidak berwenang mengelola materi kelas ini.');
            }
        } elseif ((string) ($material['created_by'] ?? '') !== (string) $actor['id']) {
            throw new HttpException(403, 'Anda hanya dapat mengelola materi umum yang Anda buat.');
        }

        return $material;
    }
}
