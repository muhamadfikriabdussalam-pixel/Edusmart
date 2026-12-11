<?php

declare(strict_types=1);

namespace EduSmart\services;

/**
 * Contract for communicating with the Python AI Service (Smart Attendance, EcoLens, RAG Assistant).
 */
interface AiClientInterface
{
    /**
     * @return array<string, mixed>
     */
    public function classifyEcolens(string $filePath, string $mimeType, string $originalName): array;

    /**
     * @return array<string, mixed>
     */
    public function enrollFace(string $filePath, string $mimeType, string $originalName): array;

    /**
     * @param array<int, array<string, mixed>> $candidates
     * @return array<string, mixed>
     */
    public function recognizeFace(string $filePath, string $mimeType, string $originalName, array $candidates): array;

    /**
     * @return array<string, mixed>
     */
    public function indexKnowledgeDocument(string $documentId): array;

    /**
     * @param array<int, array<string, mixed>> $history
     * @param array<string, mixed>|null $ecolensContext
     * @return array<string, mixed>
     */
    public function askAssistant(string $question, array $history, ?array $ecolensContext = null, int $topK = 4): array;
}
