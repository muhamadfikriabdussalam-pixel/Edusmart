<?php

declare(strict_types=1);

namespace EduSmart\helpers;

/**
 * Immutable HTTP Request abstraction supporting both CGI/FPM globals and in-process testing.
 */
final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $parsedBody = null;

    /** @var array<string, string> */
    private array $routeParams = [];

    /** @var array<string, mixed>|null */
    private ?array $authUser = null;

    private ?string $authSessionId = null;

    /** @var array<string, mixed> */
    public readonly array $files;

    /** @var array<string, mixed> */
    public readonly array $formFields;

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers Lowercased header keys
     * @param array<string, mixed> $files
     * @param array<string, mixed> $formFields
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $headers = [],
        public readonly string $rawBody = '',
        public readonly string $ipAddress = '127.0.0.1',
        public readonly string $userAgent = '',
        array $files = [],
        array $formFields = []
    ) {
        $this->files = $files;
        $this->formFields = $formFields;
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = rtrim($uriPath, '/') ?: '/';

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $headers['authorization'] = (string) $_SERVER['HTTP_AUTHORIZATION'];
        } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['authorization'] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        $rawBody = file_get_contents('php://input');

        return new self(
            method: $method,
            path: $path,
            query: $_GET,
            headers: $headers,
            rawBody: $rawBody === false ? '' : $rawBody,
            ipAddress: (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
            userAgent: (string) ($headers['user-agent'] ?? ''),
            files: $_FILES,
            formFields: $_POST
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function uploadedFile(string $field): ?array
    {
        $file = $this->files[$field] ?? null;
        return is_array($file) ? $file : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if ($this->parsedBody !== null) {
            return $this->parsedBody;
        }

        $trimmed = trim($this->rawBody);
        if ($trimmed === '') {
            $this->parsedBody = [];
            return $this->parsedBody;
        }

        $decoded = json_decode($trimmed, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw new HttpException(400, 'Format body JSON tidak valid.');
        }

        $this->parsedBody = $decoded;
        return $this->parsedBody;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('authorization');
        if ($auth === null || !preg_match('/^Bearer\s+(\S+)$/i', trim($auth), $matches)) {
            return null;
        }
        return $matches[1];
    }

    public function queryParam(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * @param array<string, string> $params
     */
    public function withRouteParams(array $params): self
    {
        $clone = clone $this;
        $clone->routeParams = $params;
        return $clone;
    }

    public function routeParam(string $key): ?string
    {
        return $this->routeParams[$key] ?? null;
    }

    /**
     * @param array<string, mixed> $user
     */
    public function withAuthContext(array $user, string $sessionId): self
    {
        $clone = clone $this;
        $clone->authUser = $user;
        $clone->authSessionId = $sessionId;
        return $clone;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        return $this->authUser;
    }

    public function sessionId(): ?string
    {
        return $this->authSessionId;
    }
}
