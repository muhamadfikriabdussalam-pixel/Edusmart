<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Persistence layer for AI Knowledge Assistant conversations and chat_messages.
 */
final class AssistantRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function createConversation(string $userId, string $title, ?string $relatedEcolensId): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO conversations (user_id, title, related_ecolens_id)
            VALUES (:user_id, :title, :related_ecolens_id)
            RETURNING id, user_id, title, related_ecolens_id, created_at, updated_at
        ');
        $stmt->execute([
            'user_id' => $userId,
            'title' => $title,
            'related_ecolens_id' => $relatedEcolensId,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listConversationsByUser(string $userId, int $limit, int $offset): array
    {
        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM conversations WHERE user_id = :user_id');
        $countStmt->execute(['user_id' => $userId]);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare('
            SELECT c.id, c.user_id, c.title, c.related_ecolens_id, c.created_at, c.updated_at,
                   (SELECT COUNT(*)::int FROM chat_messages m WHERE m.conversation_id = c.id) AS message_count
            FROM conversations c
            WHERE c.user_id = :user_id
            ORDER BY c.updated_at DESC
            LIMIT :limit OFFSET :offset
        ');
        $stmt->bindValue(':user_id', $userId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findConversationById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, user_id, title, related_ecolens_id, created_at, updated_at
            FROM conversations
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listMessages(string $conversationId, int $limit = 100): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, conversation_id, sender_type, message_text, references_data, model_name, created_at
            FROM chat_messages
            WHERE conversation_id = :conversation_id
            ORDER BY created_at ASC
            LIMIT :limit
        ');
        $stmt->bindValue(':conversation_id', $conversationId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            if (is_string($r['references_data'] ?? null)) {
                $decoded = json_decode($r['references_data'], true);
                $r['references_data'] = is_array($decoded) ? $decoded : [];
            }
        }
        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $references
     * @return array<string, mixed>
     */
    public function addMessage(
        string $conversationId,
        string $senderType,
        string $messageText,
        array $references = [],
        ?string $modelName = null
    ): array {
        $stmt = $this->pdo->prepare('
            INSERT INTO chat_messages (conversation_id, sender_type, message_text, references_data, model_name)
            VALUES (:conversation_id, :sender_type, :message_text, :references_data::jsonb, :model_name)
            RETURNING id, conversation_id, sender_type, message_text, references_data, model_name, created_at
        ');
        $stmt->execute([
            'conversation_id' => $conversationId,
            'sender_type' => $senderType,
            'message_text' => $messageText,
            'references_data' => $references === [] ? null : json_encode($references, JSON_THROW_ON_ERROR),
            'model_name' => $modelName,
        ]);

        $this->pdo->prepare('UPDATE conversations SET updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $conversationId]);

        $row = $stmt->fetch();
        if (is_string($row['references_data'] ?? null)) {
            $decoded = json_decode($row['references_data'], true);
            $row['references_data'] = is_array($decoded) ? $decoded : [];
        }
        /** @var array<string, mixed> */
        return $row;
    }
}
