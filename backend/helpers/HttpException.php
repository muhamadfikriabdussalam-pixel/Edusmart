<?php

declare(strict_types=1);

namespace EduSmart\helpers;

use RuntimeException;

/**
 * Domain/HTTP exception with user-safe message and structured validation errors.
 */
final class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(
        public readonly int $statusCode,
        string $message,
        public readonly array $errors = []
    ) {
        parent::__construct($message, $statusCode);
    }
}
