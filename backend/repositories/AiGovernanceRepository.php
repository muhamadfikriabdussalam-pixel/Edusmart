<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Persistence layer for Learning Loop feedback (`ai_feedback`), curated `knowledge_documents`,
 * and AI Model Registry (`ai_models`).
 */
final class AiGovernanceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed>|null $originalOutput
     * @param array<string, mixed>|null $correctedOutput
     * @return array<string, mixed>
     */
    public function createFeedback(
        string $moduleName,
        string $referenceId,
        string $submittedBy,
        string $feedbackType,
        ?array $originalOutput,
        ?array $correctedOutput,
        ?string $notes
    ): array {
        $stmt = $this->pdo->prepare("
            INSERT INTO ai_feedback (
                module_name, reference_id, submitted_by, feedback_type,
                original_output, corrected_output, notes, review_status
            ) VALUES (
                :module_name, :reference_id, :submitted_by, :feedback_type,
                :original_output::jsonb, :corrected_output::jsonb, :notes, 'pending'
            )
            RETURNING id, module_name, reference_id, submitted_by, feedback_type,
                      original_output, corrected_output, notes, review_status, created_at
        ");
        $stmt->execute([
            'module_name' => $moduleName,
            'reference_id' => $referenceId,
            'submitted_by' => $submittedBy,
            'feedback_type' => $feedbackType,
            'original_output' => $originalOutput !== null ? json_encode($originalOutput, JSON_THROW_ON_ERROR) : null,
            'corrected_output' => $correctedOutput !== null ? json_encode($correctedOutput, JSON_THROW_ON_ERROR) : null,
            'notes' => $notes,
        ]);
        /** @var array<string, mixed> */
        return $this->decodeJsonCols($stmt->fetch(), ['original_output', 'corrected_output']);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listFeedback(?string $submittedByFilter, ?string $statusFilter, int $limit, int $offset): array
    {
        $where = [];
        $params = [];
        if ($submittedByFilter !== null) {
            $where[] = 'f.submitted_by = :submitted_by';
            $params['submitted_by'] = $submittedByFilter;
        }
        if ($statusFilter !== null && $statusFilter !== '') {
            $where[] = 'f.review_status = :review_status';
            $params['review_status'] = $statusFilter;
        }
        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM ai_feedback f {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT f.id, f.module_name, f.reference_id, f.submitted_by, u.full_name AS submitted_by_name,
                   f.feedback_type, f.original_output, f.corrected_output, f.notes,
                   f.review_status, f.reviewed_by, f.reviewed_at, f.review_notes, f.created_at
            FROM ai_feedback f
            JOIN users u ON u.id = f.submitted_by
            {$whereSql}
            ORDER BY f.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = array_map(
            fn (array $r): array => $this->decodeJsonCols($r, ['original_output', 'corrected_output']),
            $stmt->fetchAll()
        );
        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function reviewFeedback(string $feedbackId, string $reviewStatus, string $reviewedBy, ?string $reviewNotes): ?array
    {
        $stmt = $this->pdo->prepare('
            UPDATE ai_feedback
            SET review_status = :review_status,
                reviewed_by = :reviewed_by,
                reviewed_at = NOW(),
                review_notes = :review_notes
            WHERE id = :id
            RETURNING id, module_name, reference_id, submitted_by, feedback_type,
                      review_status, reviewed_by, reviewed_at, review_notes
        ');
        $stmt->execute([
            'id' => $feedbackId,
            'review_status' => $reviewStatus,
            'reviewed_by' => $reviewedBy,
            'review_notes' => $reviewNotes,
        ]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listKnowledgeDocuments(bool $onlyApproved, int $limit, int $offset): array
    {
        $whereSql = $onlyApproved ? "WHERE kd.validation_status = 'approved'" : '';
        $total = (int) $this->pdo->query("SELECT COUNT(*) FROM knowledge_documents kd {$whereSql}")->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT kd.id, kd.title, kd.source_name, kd.source_url, kd.author_publisher,
                   kd.license, kd.category, kd.version, kd.validation_status,
                   kd.approved_at, kd.created_at,
                   (SELECT COUNT(*)::int FROM knowledge_chunks kc WHERE kc.document_id = kd.id) AS chunks_count
            FROM knowledge_documents kd
            {$whereSql}
            ORDER BY kd.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createKnowledgeDocument(array $input, string $uploadedBy): array
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO knowledge_documents (
                title, source_name, source_url, author_publisher, license,
                category, version, validation_status, raw_content, uploaded_by
            ) VALUES (
                :title, :source_name, :source_url, :author_publisher, :license,
                :category, :version, 'pending', :raw_content, :uploaded_by
            )
            RETURNING id, title, source_name, source_url, author_publisher, license,
                      category, version, validation_status, created_at
        ");
        $stmt->execute([
            'title' => $input['title'],
            'source_name' => $input['source_name'],
            'source_url' => $input['source_url'] ?? null,
            'author_publisher' => $input['author_publisher'] ?? null,
            'license' => $input['license'],
            'category' => $input['category'],
            'version' => $input['version'] ?? '1.0',
            'raw_content' => $input['raw_content'],
            'uploaded_by' => $uploadedBy,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function updateKnowledgeDocumentStatus(string $docId, string $status, string $adminId): ?array
    {
        $approvedFields = $status === 'approved'
            ? ', approved_by = :approved_by, approved_at = NOW()'
            : '';
        $params = ['id' => $docId, 'validation_status' => $status];
        if ($status === 'approved') {
            $params['approved_by'] = $adminId;
        }

        $stmt = $this->pdo->prepare("
            UPDATE knowledge_documents
            SET validation_status = :validation_status {$approvedFields}
            WHERE id = :id
            RETURNING id, title, validation_status, approved_by, approved_at, updated_at
        ");
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAiModels(?string $moduleName = null): array
    {
        if ($moduleName !== null && $moduleName !== '') {
            $stmt = $this->pdo->prepare('
                SELECT * FROM ai_models WHERE module_name = :module_name ORDER BY created_at DESC LIMIT 30
            ');
            $stmt->execute(['module_name' => $moduleName]);
            $rows = $stmt->fetchAll();
        } else {
            $rows = $this->pdo->query('SELECT * FROM ai_models ORDER BY created_at DESC LIMIT 50')->fetchAll();
        }
        return array_map(
            fn (array $r): array => $this->decodeJsonCols($r, ['training_config', 'preprocessing_config', 'evaluation_metrics']),
            $rows
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function registerAiModel(array $input): array
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO ai_models (
                module_name, model_name, model_version, architecture, dataset_version,
                training_config, preprocessing_config, evaluation_metrics, deployment_status
            ) VALUES (
                :module_name, :model_name, :model_version, :architecture, :dataset_version,
                :training_config::jsonb, :preprocessing_config::jsonb, :evaluation_metrics::jsonb, :deployment_status
            )
            ON CONFLICT (module_name, model_name, model_version) DO UPDATE SET
                architecture = EXCLUDED.architecture,
                dataset_version = EXCLUDED.dataset_version,
                training_config = EXCLUDED.training_config,
                preprocessing_config = EXCLUDED.preprocessing_config,
                evaluation_metrics = EXCLUDED.evaluation_metrics,
                updated_at = NOW()
            RETURNING *
        ");
        $stmt->execute([
            'module_name' => $input['module_name'],
            'model_name' => $input['model_name'],
            'model_version' => $input['model_version'],
            'architecture' => $input['architecture'] ?? null,
            'dataset_version' => $input['dataset_version'] ?? null,
            'training_config' => isset($input['training_config']) ? json_encode($input['training_config'], JSON_THROW_ON_ERROR) : null,
            'preprocessing_config' => isset($input['preprocessing_config']) ? json_encode($input['preprocessing_config'], JSON_THROW_ON_ERROR) : null,
            'evaluation_metrics' => isset($input['evaluation_metrics']) ? json_encode($input['evaluation_metrics'], JSON_THROW_ON_ERROR) : null,
            'deployment_status' => $input['deployment_status'] ?? 'candidate',
        ]);
        /** @var array<string, mixed> */
        return $this->decodeJsonCols($stmt->fetch(), ['training_config', 'preprocessing_config', 'evaluation_metrics']);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function updateAiModelStatus(string $modelId, string $status, string $adminId): ?array
    {
        $sets = ['deployment_status = :status'];
        $params = ['id' => $modelId, 'status' => $status];
        if (in_array($status, ['active', 'staging'], true)) {
            $sets[] = 'approved_by = :admin_id';
            $params['admin_id'] = $adminId;
        }
        if ($status === 'active') {
            $sets[] = 'released_at = COALESCE(released_at, NOW())';
        }

        $stmt = $this->pdo->prepare('UPDATE ai_models SET ' . implode(', ', $sets) . ' WHERE id = :id RETURNING *');
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false
            ? null
            : $this->decodeJsonCols($row, ['training_config', 'preprocessing_config', 'evaluation_metrics']);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, string> $cols
     * @return array<string, mixed>
     */
    private function decodeJsonCols(array $row, array $cols): array
    {
        foreach ($cols as $col) {
            if (is_string($row[$col] ?? null)) {
                $decoded = json_decode($row[$col], true);
                $row[$col] = is_array($decoded) ? $decoded : null;
            }
        }
        return $row;
    }
}
