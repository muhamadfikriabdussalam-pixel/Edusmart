<?php

declare(strict_types=1);

namespace EduSmart\helpers;

/**
 * Standardized JSON response builder aligned with Document 03 (Section 03.8.3).
 */
final class Response
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly array $payload,
        public readonly array $headers = []
    ) {
    }

    public static function makeSuccess(
        string $message,
        mixed $data = null,
        mixed $meta = null,
        int $statusCode = 200
    ): self {
        return new self($statusCode, [
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
        ]);
    }

    /**
     * @param array<string, string> $errors
     */
    public static function makeError(
        string $message,
        array $errors = [],
        int $statusCode = 400
    ): self {
        $payload = [
            'success' => false,
            'message' => $message,
        ];
        if ($errors !== []) {
            $payload['errors'] = $errors;
        }
        return new self($statusCode, $payload);
    }

    public function withHeader(string $name, string $value): self
    {
        $headers = $this->headers;
        $headers[$name] = $value;
        return new self($this->statusCode, $this->payload, $headers);
    }

    public function send(): void
    {
        http_response_code($this->statusCode);
        header('Content-Type: application/json; charset=utf-8');
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        if ($this->statusCode === 204) {
            return;
        }
        echo json_encode($this->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Legacy helper preserved for compatibility.
     */
    public static function success(
        string $message,
        mixed $data = null,
        mixed $meta = null,
        int $statusCode = 200
    ): void {
        self::makeSuccess($message, $data, $meta, $statusCode)->send();
    }

    /**
     * Legacy helper preserved for compatibility.
     *
     * @param array<string, string> $errors
     */
    public static function error(
        string $message,
        array $errors = [],
        int $statusCode = 400
    ): void {
        self::makeError($message, $errors, $statusCode)->send();
    }
}
