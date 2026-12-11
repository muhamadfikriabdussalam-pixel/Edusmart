<?php

declare(strict_types=1);

namespace EduSmart\services;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\EcolensRepository;
use EduSmart\validators\UploadValidator;

/**
 * Business workflow for EcoLens AI image validation, Storage persistence,
 * Python AI inference, and Knowledge Base enrichment.
 */
final class EcolensService
{
    private const BUCKET = 'ecolens-images';

    /**
     * @param array<string, mixed> $uploadConfig
     */
    public function __construct(
        private readonly EcolensRepository $ecolens,
        private readonly StorageServiceInterface $storage,
        private readonly AiClientInterface $aiClient,
        private readonly AuditLogger $audit,
        private readonly array $uploadConfig
    ) {
    }

    /**
     * @param array<string, mixed>|null $file
     * @return array<string, mixed>
     */
    public function analyzeImage(
        ?array $file,
        array $actor,
        string $ip,
        string $userAgent
    ): array {
        $allowedMimes = (array) ($this->uploadConfig['allowed_image_mimes'] ?? ['image/jpeg', 'image/png']);
        $maxMb = (int) ($this->uploadConfig['max_image_mb'] ?? 5);
        $validated = UploadValidator::validateFile($file, $allowedMimes, $maxMb);

        $userId = (string) $actor['id'];
        $objectPath = "scans/{$userId}/" . $validated['safe_name'];
        $this->storage->upload(self::BUCKET, $objectPath, $validated['tmp_name'], $validated['mime_type']);

        $aiResult = $this->aiClient->classifyEcolens(
            $validated['tmp_name'],
            $validated['mime_type'],
            $validated['safe_name']
        );

        $processingStatus = ($aiResult['processing_status'] ?? 'failed') === 'completed' ? 'completed' : 'failed';
        $predictedLabel = isset($aiResult['predicted_label']) ? (string) $aiResult['predicted_label'] : null;
        $isUncertain = !empty($aiResult['is_uncertain']) || $predictedLabel === 'unknown' || $predictedLabel === null;
        $confidence = isset($aiResult['confidence_score']) ? (float) $aiResult['confidence_score'] : null;
        $modelVersion = isset($aiResult['model_version']) ? (string) $aiResult['model_version'] : null;

        // Fetch Knowledge Base details ONLY when prediction meets calibrated confidence threshold
        $kbEntry = null;
        if ($processingStatus === 'completed' && !$isUncertain && $predictedLabel !== null) {
            $kbEntry = $this->ecolens->findKnowledgeByCategory($predictedLabel);
        }

        $resultData = [
            'raw_top_label' => $aiResult['raw_top_label'] ?? null,
            'is_uncertain' => $isUncertain,
            'threshold' => $aiResult['threshold'] ?? null,
            'warning' => $aiResult['warning'] ?? ($aiResult['error_message'] ?? null),
            'inference_ms' => $aiResult['inference_ms'] ?? null,
            'top_candidates' => $aiResult['top_candidates'] ?? [],
            'image_quality' => $aiResult['image_quality'] ?? null,
            'knowledge' => $kbEntry,
        ];

        $saved = $this->ecolens->createHistory(
            $userId,
            $objectPath,
            $predictedLabel,
            $confidence,
            $modelVersion,
            $resultData,
            $processingStatus
        );

        $this->audit->log(
            $userId,
            'ecolens.analyzed',
            'ecolens_history',
            (string) $saved['id'],
            [
                'predicted_label' => $predictedLabel,
                'is_uncertain' => $isUncertain,
                'processing_status' => $processingStatus,
            ],
            $ip,
            $userAgent
        );

        return $saved;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listMyHistory(string $userId, int $limit, int $offset): array
    {
        return $this->ecolens->listHistoryByUser($userId, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    public function getHistoryDetail(string $historyId, array $actor): array
    {
        if (!Crypto::isValidUuid($historyId)) {
            throw new HttpException(400, 'Format ID riwayat EcoLens tidak valid.');
        }
        $record = $this->ecolens->findHistoryById($historyId);
        if ($record === null) {
            throw new HttpException(404, 'Riwayat EcoLens tidak ditemukan.');
        }
        if ($actor['role'] !== 'admin' && (string) $record['user_id'] !== (string) $actor['id']) {
            throw new HttpException(403, 'Anda tidak berwenang mengakses riwayat EcoLens ini.');
        }
        return $record;
    }

    /**
     * @return array{signed_url: string, expires_in: int}
     */
    public function getHistoryImageSignedUrl(string $historyId, array $actor): array
    {
        $record = $this->getHistoryDetail($historyId, $actor);
        $ttl = 300;
        return [
            'signed_url' => $this->storage->createSignedUrl(self::BUCKET, (string) $record['image_path'], $ttl),
            'expires_in' => $ttl,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listKnowledgeBase(): array
    {
        return $this->ecolens->listPublishedKnowledgeBase();
    }
}
