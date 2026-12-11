<?php

declare(strict_types=1);

namespace EduSmart\services;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\AiGovernanceRepository;

/**
 * Business logic for Human-in-the-Loop AI Feedback, Curated Knowledge Base Governance,
 * and Versioned AI Model Registry Approvals.
 */
final class AiGovernanceService
{
    private const ALLOWED_MODULES = ['smart_attendance', 'ecolens', 'knowledge_assistant'];
    private const ALLOWED_FEEDBACK_TYPES = [
        'identity_correction',
        'recognition_rejected',
        'label_correction',
        'low_confidence_report',
        'irrelevant_answer',
        'inaccurate_source',
        'processing_failure',
    ];
    private const ALLOWED_REVIEW_STATUSES = ['approved', 'rejected', 'applied'];
    private const ALLOWED_DOC_STATUSES = ['pending', 'approved', 'rejected', 'archived'];
    private const ALLOWED_MODEL_STATUSES = ['candidate', 'staging', 'active', 'deprecated', 'archived'];

    public function __construct(
        private readonly AiGovernanceRepository $repo,
        private readonly AiClientInterface $aiClient,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function submitFeedback(array $input, array $actor, string $ip, string $userAgent): array
    {
        $module = trim((string) ($input['module_name'] ?? ''));
        $refId = trim((string) ($input['reference_id'] ?? ''));
        $type = trim((string) ($input['feedback_type'] ?? ''));

        $errors = [];
        if (!in_array($module, self::ALLOWED_MODULES, true)) {
            $errors['module_name'] = 'Modul AI tidak valid.';
        }
        if (!Crypto::isValidUuid($refId)) {
            $errors['reference_id'] = 'Format reference_id tidak valid.';
        }
        if (!in_array($type, self::ALLOWED_FEEDBACK_TYPES, true)) {
            $errors['feedback_type'] = 'Tipe feedback AI tidak valid.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }

        $orig = is_array($input['original_output'] ?? null) ? $input['original_output'] : null;
        $corr = is_array($input['corrected_output'] ?? null) ? $input['corrected_output'] : null;
        $notes = isset($input['notes']) ? trim((string) $input['notes']) : null;

        $created = $this->repo->createFeedback(
            $module,
            $refId,
            (string) $actor['id'],
            $type,
            $orig,
            $corr,
            $notes === '' ? null : $notes
        );

        $this->audit->log(
            (string) $actor['id'],
            'ai_feedback.submitted',
            'ai_feedback',
            (string) $created['id'],
            ['module_name' => $module, 'feedback_type' => $type],
            $ip,
            $userAgent
        );

        return $created;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listFeedback(?string $statusFilter, array $actor, int $limit, int $offset): array
    {
        $submittedBy = $actor['role'] === 'admin' ? null : (string) $actor['id'];
        return $this->repo->listFeedback($submittedBy, $statusFilter, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    public function reviewFeedback(
        string $feedbackId,
        string $reviewStatus,
        ?string $reviewNotes,
        array $admin,
        string $ip,
        string $userAgent
    ): array {
        if (!Crypto::isValidUuid($feedbackId)) {
            throw new HttpException(400, 'Format ID feedback tidak valid.');
        }
        if (!in_array($reviewStatus, self::ALLOWED_REVIEW_STATUSES, true)) {
            throw new HttpException(422, 'Validasi gagal.', ['review_status' => 'Status review harus approved, rejected, atau applied.']);
        }

        $updated = $this->repo->reviewFeedback($feedbackId, $reviewStatus, (string) $admin['id'], $reviewNotes);
        if ($updated === null) {
            throw new HttpException(404, 'Data feedback AI tidak ditemukan.');
        }

        $this->audit->log(
            (string) $admin['id'],
            'ai_feedback.reviewed',
            'ai_feedback',
            $feedbackId,
            ['review_status' => $reviewStatus],
            $ip,
            $userAgent
        );

        return $updated;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listKnowledgeDocuments(array $actor, int $limit, int $offset): array
    {
        $onlyApproved = $actor['role'] !== 'admin';
        return $this->repo->listKnowledgeDocuments($onlyApproved, $limit, $offset);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createKnowledgeDocument(array $input, array $admin, string $ip, string $userAgent): array
    {
        $errors = [];
        foreach (['title' => 'Judul', 'source_name' => 'Sumber', 'license' => 'Lisensi', 'category' => 'Kategori', 'raw_content' => 'Konten'] as $field => $label) {
            if (trim((string) ($input[$field] ?? '')) === '') {
                $errors[$field] = "{$label} wajib diisi.";
            }
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }

        $created = $this->repo->createKnowledgeDocument([
            'title' => trim((string) $input['title']),
            'source_name' => trim((string) $input['source_name']),
            'source_url' => isset($input['source_url']) && trim((string) $input['source_url']) !== '' ? trim((string) $input['source_url']) : null,
            'author_publisher' => isset($input['author_publisher']) && trim((string) $input['author_publisher']) !== '' ? trim((string) $input['author_publisher']) : null,
            'license' => trim((string) $input['license']),
            'category' => trim((string) $input['category']),
            'version' => isset($input['version']) && trim((string) $input['version']) !== '' ? trim((string) $input['version']) : '1.0',
            'raw_content' => trim((string) $input['raw_content']),
        ], (string) $admin['id']);

        $this->audit->log(
            (string) $admin['id'],
            'kb.document_created',
            'knowledge_documents',
            (string) $created['id'],
            ['title' => $created['title'], 'license' => $created['license']],
            $ip,
            $userAgent
        );

        return $created;
    }

    /**
     * @return array<string, mixed>
     */
    public function updateKnowledgeDocumentStatus(string $docId, string $status, array $admin, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($docId)) {
            throw new HttpException(400, 'Format ID dokumen KB tidak valid.');
        }
        if (!in_array($status, self::ALLOWED_DOC_STATUSES, true)) {
            throw new HttpException(422, 'Validasi gagal.', ['validation_status' => 'Status dokumen tidak valid.']);
        }

        $updated = $this->repo->updateKnowledgeDocumentStatus($docId, $status, (string) $admin['id']);
        if ($updated === null) {
            throw new HttpException(404, 'Dokumen Knowledge Base tidak ditemukan.');
        }

        $this->audit->log(
            (string) $admin['id'],
            'kb.document_status_changed',
            'knowledge_documents',
            $docId,
            ['validation_status' => $status],
            $ip,
            $userAgent
        );

        return $updated;
    }

    /**
     * @return array<string, mixed>
     */
    public function indexKnowledgeDocument(string $docId, array $admin, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($docId)) {
            throw new HttpException(400, 'Format ID dokumen KB tidak valid.');
        }
        $res = $this->aiClient->indexKnowledgeDocument($docId);

        $this->audit->log(
            (string) $admin['id'],
            'kb.document_indexed',
            'knowledge_documents',
            $docId,
            ['chunks_indexed' => $res['chunks_indexed'] ?? 0],
            $ip,
            $userAgent
        );

        return $res;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAiModels(?string $moduleName): array
    {
        if ($moduleName !== null && $moduleName !== '' && !in_array($moduleName, self::ALLOWED_MODULES, true)) {
            throw new HttpException(400, 'Filter module_name tidak valid.');
        }
        return $this->repo->listAiModels($moduleName);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function registerAiModel(array $input, array $admin, string $ip, string $userAgent): array
    {
        $module = trim((string) ($input['module_name'] ?? ''));
        $name = trim((string) ($input['model_name'] ?? ''));
        $version = trim((string) ($input['model_version'] ?? ''));
        $status = trim((string) ($input['deployment_status'] ?? 'candidate'));

        $errors = [];
        if (!in_array($module, self::ALLOWED_MODULES, true)) {
            $errors['module_name'] = 'Modul AI tidak valid.';
        }
        if ($name === '') {
            $errors['model_name'] = 'Nama model wajib diisi.';
        }
        if ($version === '') {
            $errors['model_version'] = 'Versi model wajib diisi.';
        }
        if (!in_array($status, self::ALLOWED_MODEL_STATUSES, true)) {
            $errors['deployment_status'] = 'Status deployment model tidak valid.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }

        $saved = $this->repo->registerAiModel([
            'module_name' => $module,
            'model_name' => $name,
            'model_version' => $version,
            'architecture' => isset($input['architecture']) ? (string) $input['architecture'] : null,
            'dataset_version' => isset($input['dataset_version']) ? (string) $input['dataset_version'] : null,
            'training_config' => is_array($input['training_config'] ?? null) ? $input['training_config'] : null,
            'preprocessing_config' => is_array($input['preprocessing_config'] ?? null) ? $input['preprocessing_config'] : null,
            'evaluation_metrics' => is_array($input['evaluation_metrics'] ?? null) ? $input['evaluation_metrics'] : null,
            'deployment_status' => $status,
        ]);

        $this->audit->log(
            (string) $admin['id'],
            'ai_model.registered',
            'ai_models',
            (string) $saved['id'],
            ['module_name' => $module, 'model_version' => $version],
            $ip,
            $userAgent
        );

        return $saved;
    }

    /**
     * @return array<string, mixed>
     */
    public function updateAiModelStatus(string $modelId, string $status, array $admin, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($modelId)) {
            throw new HttpException(400, 'Format ID model AI tidak valid.');
        }
        if (!in_array($status, self::ALLOWED_MODEL_STATUSES, true)) {
            throw new HttpException(422, 'Validasi gagal.', ['deployment_status' => 'Status deployment tidak valid.']);
        }

        $updated = $this->repo->updateAiModelStatus($modelId, $status, (string) $admin['id']);
        if ($updated === null) {
            throw new HttpException(404, 'Data model AI tidak ditemukan.');
        }

        $this->audit->log(
            (string) $admin['id'],
            'ai_model.status_changed',
            'ai_models',
            $modelId,
            ['deployment_status' => $status],
            $ip,
            $userAgent
        );

        return $updated;
    }
}
