<?php

declare(strict_types=1);

namespace EduSmart\services;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\AssistantRepository;
use EduSmart\repositories\EcolensRepository;

/**
 * Business workflow for AI Knowledge Assistant conversations, strict ownership isolation,
 * follow-up EcoLens context linking, and RAG question answering.
 */
final class AssistantService
{
    public function __construct(
        private readonly AssistantRepository $assistant,
        private readonly EcolensRepository $ecolens,
        private readonly AiClientInterface $aiClient,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function createConversation(
        ?string $title,
        ?string $relatedEcolensId,
        array $actor,
        string $ip,
        string $userAgent
    ): array {
        $userId = (string) $actor['id'];
        if ($relatedEcolensId !== null && $relatedEcolensId !== '') {
            if (!Crypto::isValidUuid($relatedEcolensId)) {
                throw new HttpException(422, 'Validasi gagal.', ['related_ecolens_id' => 'Format ID EcoLens tidak valid.']);
            }
            $scan = $this->ecolens->findHistoryById($relatedEcolensId);
            if ($scan === null || (string) $scan['user_id'] !== $userId) {
                throw new HttpException(403, 'Riwayat EcoLens tidak ditemukan atau bukan milik Anda.');
            }
        } else {
            $relatedEcolensId = null;
        }

        $safeTitle = trim((string) $title);
        if ($safeTitle === '') {
            $safeTitle = 'Percakapan Baru';
        } elseif (mb_strlen($safeTitle) > 180) {
            $safeTitle = mb_substr($safeTitle, 0, 180);
        }

        $conv = $this->assistant->createConversation($userId, $safeTitle, $relatedEcolensId);
        $this->audit->log(
            $userId,
            'assistant.conversation_created',
            'conversations',
            (string) $conv['id'],
            ['related_ecolens_id' => $relatedEcolensId],
            $ip,
            $userAgent
        );

        return $conv;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listMyConversations(string $userId, int $limit, int $offset): array
    {
        return $this->assistant->listConversationsByUser($userId, $limit, $offset);
    }

    /**
     * Strict conversation privacy: only the conversation owner (not even Admin) can inspect messages.
     *
     * @return array<string, mixed>
     */
    public function getConversationDetail(string $conversationId, array $actor): array
    {
        $conv = $this->requireOwnConversation($conversationId, (string) $actor['id']);
        $messages = $this->assistant->listMessages($conversationId);

        return [
            'conversation' => $conv,
            'messages' => $messages,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sendMessage(
        string $conversationId,
        string $messageText,
        array $actor,
        string $ip,
        string $userAgent
    ): array {
        $conv = $this->requireOwnConversation($conversationId, (string) $actor['id']);
        $trimmed = trim($messageText);
        if ($trimmed === '') {
            throw new HttpException(422, 'Validasi gagal.', ['message_text' => 'Pesan pertanyaan wajib diisi.']);
        }
        if (mb_strlen($trimmed) > 2000) {
            throw new HttpException(422, 'Validasi gagal.', ['message_text' => 'Pesan maksimal 2000 karakter.']);
        }

        $existingHistory = $this->assistant->listMessages($conversationId, 12);
        $userMessage = $this->assistant->addMessage($conversationId, 'user', $trimmed);

        $ecolensContext = null;
        if (!empty($conv['related_ecolens_id'])) {
            $scan = $this->ecolens->findHistoryById((string) $conv['related_ecolens_id']);
            if ($scan !== null) {
                $ecolensContext = [
                    'predicted_label' => $scan['predicted_label'],
                    'confidence_score' => $scan['confidence_score'],
                ];
            }
        }

        $aiResult = $this->aiClient->askAssistant($trimmed, $existingHistory, $ecolensContext, 4);
        $answerText = trim((string) ($aiResult['answer_text'] ?? ''));
        if ($answerText === '') {
            $answerText = 'Informasi belum tersedia dalam Knowledge Base EduSmart.';
        }

        $refs = is_array($aiResult['references_data'] ?? null) ? $aiResult['references_data'] : [];
        $modelName = isset($aiResult['model_name']) ? (string) $aiResult['model_name'] : 'unknown';

        $assistantMessage = $this->assistant->addMessage(
            $conversationId,
            'assistant',
            $answerText,
            $refs,
            $modelName
        );

        $this->audit->log(
            (string) $actor['id'],
            'assistant.message_sent',
            'conversations',
            $conversationId,
            [
                'model_name' => $modelName,
                'references_count' => count($refs),
                'insufficient_context' => !empty($aiResult['insufficient_context']),
            ],
            $ip,
            $userAgent
        );

        return [
            'user_message' => $userMessage,
            'assistant_message' => $assistantMessage,
            'insufficient_context' => !empty($aiResult['insufficient_context']),
            'latency_ms' => $aiResult['latency_ms'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requireOwnConversation(string $conversationId, string $userId): array
    {
        if (!Crypto::isValidUuid($conversationId)) {
            throw new HttpException(400, 'Format ID percakapan tidak valid.');
        }
        $conv = $this->assistant->findConversationById($conversationId);
        if ($conv === null) {
            throw new HttpException(404, 'Percakapan tidak ditemukan.');
        }
        if ((string) $conv['user_id'] !== $userId) {
            throw new HttpException(403, 'Anda tidak berwenang mengakses percakapan pengguna lain.');
        }
        return $conv;
    }
}
