<?php

declare(strict_types=1);

namespace EduSmart\services;

use CURLFile;
use EduSmart\helpers\HttpException;

/**
 * HTTP client calling the internal Python FastAPI AI Service with X-Internal-Token auth.
 */
final class HttpAiClient implements AiClientInterface
{
    private string $baseUrl;
    private string $internalToken;

    /**
     * @param array<string, mixed> $aiConfig
     */
    public function __construct(array $aiConfig)
    {
        $this->baseUrl = rtrim((string) ($aiConfig['base_url'] ?? 'http://127.0.0.1:8001'), '/');
        $this->internalToken = (string) ($aiConfig['internal_token'] ?? '');
    }

    public function classifyEcolens(string $filePath, string $mimeType, string $originalName): array
    {
        return $this->postMultipart('/internal/ecolens/classify', [
            'file' => new CURLFile($filePath, $mimeType, $originalName),
        ], 45);
    }

    public function enrollFace(string $filePath, string $mimeType, string $originalName): array
    {
        return $this->postMultipart('/internal/face/enroll', [
            'file' => new CURLFile($filePath, $mimeType, $originalName),
        ], 45);
    }

    public function recognizeFace(string $filePath, string $mimeType, string $originalName, array $candidates): array
    {
        return $this->postMultipart('/internal/face/recognize', [
            'file' => new CURLFile($filePath, $mimeType, $originalName),
            'candidates_json' => json_encode($candidates, JSON_THROW_ON_ERROR),
        ], 45);
    }

    public function indexKnowledgeDocument(string $documentId): array
    {
        return $this->postJson('/internal/kb/index', ['document_id' => $documentId], 60);
    }

    public function askAssistant(string $question, array $history, ?array $ecolensContext = null, int $topK = 4): array
    {
        return $this->postJson('/internal/assistant/chat', [
            'question' => $question,
            'history' => $history,
            'ecolens_context' => $ecolensContext,
            'top_k' => $topK,
        ], 60);
    }

    /**
     * @param array<string, mixed> $postFields
     * @return array<string, mixed>
     */
    private function postMultipart(string $path, array $postFields, int $timeoutSec): array
    {
        $ch = curl_init($this->baseUrl . $path);
        if ($ch === false) {
            throw new HttpException(502, 'Gagal menginisialisasi koneksi ke layanan AI.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => $this->buildHeaders(false),
        ]);

        return $this->executeAndDecode($ch);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postJson(string $path, array $payload, int $timeoutSec): array
    {
        $ch = curl_init($this->baseUrl . $path);
        if ($ch === false) {
            throw new HttpException(502, 'Gagal menginisialisasi koneksi ke layanan AI.');
        }

        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => $this->buildHeaders(true),
        ]);

        return $this->executeAndDecode($ch);
    }

    /**
     * @return array<int, string>
     */
    private function buildHeaders(bool $json): array
    {
        $headers = [];
        if ($json) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($this->internalToken !== '') {
            $headers[] = 'X-Internal-Token: ' . $this->internalToken;
        }
        return $headers;
    }

    /**
     * @param \CurlHandle $ch
     * @return array<string, mixed>
     */
    private function executeAndDecode(\CurlHandle $ch): array
    {
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false || $raw === '') {
            throw new HttpException(503, 'Layanan AI sedang tidak tersedia (' . ($err !== '' ? $err : 'no response') . ').');
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new HttpException(502, 'Respons layanan AI tidak valid.');
        }

        if ($code >= 400) {
            $msg = (string) ($decoded['detail'] ?? $decoded['message'] ?? 'Pemrosesan AI gagal.');
            throw new HttpException($code >= 500 ? 502 : $code, $msg);
        }

        /** @var array<string, mixed> */
        return is_array($decoded['data'] ?? null) ? $decoded['data'] : $decoded;
    }
}
