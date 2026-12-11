<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Persistence layer for ecolens_history and ecolens_knowledge_base.
 */
final class EcolensRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $resultData
     * @return array<string, mixed>
     */
    public function createHistory(
        string $userId,
        string $imagePath,
        ?string $predictedLabel,
        ?float $confidenceScore,
        ?string $modelVersion,
        array $resultData,
        string $processingStatus
    ): array {
        $stmt = $this->pdo->prepare('
            INSERT INTO ecolens_history (
                user_id, image_path, predicted_label, confidence_score,
                model_version, result_data, processing_status
            ) VALUES (
                :user_id, :image_path, :predicted_label, :confidence_score,
                :model_version, :result_data::jsonb, :processing_status
            )
            RETURNING id, user_id, image_path, predicted_label, confidence_score,
                      model_version, result_data, processing_status, created_at
        ');
        $stmt->execute([
            'user_id' => $userId,
            'image_path' => $imagePath,
            'predicted_label' => $predictedLabel,
            'confidence_score' => $confidenceScore,
            'model_version' => $modelVersion,
            'result_data' => json_encode($resultData, JSON_THROW_ON_ERROR),
            'processing_status' => $processingStatus,
        ]);
        $row = $stmt->fetch();
        return $this->decodeRow($row);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listHistoryByUser(string $userId, int $limit, int $offset): array
    {
        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM ecolens_history WHERE user_id = :user_id');
        $countStmt->execute(['user_id' => $userId]);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare('
            SELECT id, user_id, image_path, predicted_label, confidence_score,
                   model_version, result_data, processing_status, created_at
            FROM ecolens_history
            WHERE user_id = :user_id
            ORDER BY created_at DESC
            LIMIT :limit OFFSET :offset
        ');
        $stmt->bindValue(':user_id', $userId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = array_map([$this, 'decodeRow'], $stmt->fetchAll());
        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findHistoryById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, user_id, image_path, predicted_label, confidence_score,
                   model_version, result_data, processing_status, created_at
            FROM ecolens_history
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->decodeRow($row);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findKnowledgeByCategory(string $categoryKey): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, category_key, display_name, definition, characteristics, examples,
                   environmental_impact, sorting_guide, management_recommendation,
                   educational_tips, source_reference, version
            FROM ecolens_knowledge_base
            WHERE category_key = :category_key AND status = 'published'
            LIMIT 1
        ");
        $stmt->execute(['category_key' => strtolower($categoryKey)]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        if (is_string($row['examples'] ?? null)) {
            $decoded = json_decode($row['examples'], true);
            $row['examples'] = is_array($decoded) ? $decoded : [];
        }
        return $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listPublishedKnowledgeBase(): array
    {
        $stmt = $this->pdo->query("
            SELECT id, category_key, display_name, definition, characteristics, examples,
                   environmental_impact, sorting_guide, management_recommendation,
                   educational_tips, source_reference, version
            FROM ecolens_knowledge_base
            WHERE status = 'published'
            ORDER BY category_key ASC
        ");
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            if (is_string($r['examples'] ?? null)) {
                $decoded = json_decode($r['examples'], true);
                $r['examples'] = is_array($decoded) ? $decoded : [];
            }
        }
        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function decodeRow(array $row): array
    {
        if (is_string($row['result_data'] ?? null)) {
            $decoded = json_decode($row['result_data'], true);
            $row['result_data'] = is_array($decoded) ? $decoded : [];
        }
        return $row;
    }
}
