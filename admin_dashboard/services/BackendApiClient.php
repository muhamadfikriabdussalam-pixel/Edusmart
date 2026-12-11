<?php

declare(strict_types=1);

/**
 * Server-side HTTP client communicating with PHP Native REST API (/api/v1).
 * Access & refresh tokens remain strictly in PHP server-side $_SESSION.
 */
final class BackendApiClient
{
    public function __construct(private readonly string $baseUrl)
    {
    }

    public function getHealth(): array
    {
        return $this->request('GET', '/health', null, false);
    }

    public function get(string $path, array $query = []): array
    {
        if ($query !== []) {
            $filtered = array_filter($query, static fn ($v): bool => $v !== null && $v !== '');
            if ($filtered !== []) {
                $path .= '?' . http_build_query($filtered);
            }
        }
        return $this->requestWithAutoRefresh('GET', $path);
    }

    public function post(string $path, array $body = [], bool $authenticated = true): array
    {
        return $authenticated
            ? $this->requestWithAutoRefresh('POST', $path, $body)
            : $this->request('POST', $path, $body, false);
    }

    public function patch(string $path, array $body = []): array
    {
        return $this->requestWithAutoRefresh('PATCH', $path, $body);
    }

    public function delete(string $path): array
    {
        return $this->requestWithAutoRefresh('DELETE', $path);
    }

    private function requestWithAutoRefresh(string $method, string $path, ?array $body = null): array
    {
        $response = $this->request($method, $path, $body, true);

        if ($response['status'] === 401 && !empty($_SESSION['refresh_token'])) {
            $refreshRes = $this->request('POST', '/auth/refresh', [
                'refresh_token' => (string) $_SESSION['refresh_token'],
            ], false);

            if ($refreshRes['ok'] && !empty($refreshRes['data']['access_token'])) {
                $_SESSION['access_token'] = $refreshRes['data']['access_token'];
                $_SESSION['refresh_token'] = $refreshRes['data']['refresh_token'];
                if (!empty($refreshRes['data']['user'])) {
                    $_SESSION['admin_user'] = $refreshRes['data']['user'];
                }
                return $this->request($method, $path, $body, true);
            }

            clearAdminAuthSession();
        }

        return $response;
    }

    private function request(string $method, string $path, ?array $body, bool $useSessionToken): array
    {
        $url = rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/');
        $ch = curl_init($url);
        if ($ch === false) {
            return [
                'ok' => false,
                'status' => 0,
                'message' => 'Gagal menginisialisasi koneksi ke backend.',
                'data' => null,
                'meta' => null,
                'errors' => [],
            ];
        }

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
        ];
        if ($useSessionToken && !empty($_SESSION['access_token'])) {
            $headers[] = 'Authorization: Bearer ' . $_SESSION['access_token'];
        }

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return [
                'ok' => false,
                'status' => 0,
                'message' => 'Server API tidak dapat dijangkau (' . $curlErr . ').',
                'data' => null,
                'meta' => null,
                'errors' => [],
            ];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [
                'ok' => false,
                'status' => $status,
                'message' => 'Respons server tidak valid.',
                'data' => null,
                'meta' => null,
                'errors' => [],
            ];
        }

        return [
            'ok' => (bool) ($decoded['success'] ?? ($status >= 200 && $status < 300)),
            'status' => $status,
            'message' => (string) ($decoded['message'] ?? ''),
            'data' => $decoded['data'] ?? null,
            'meta' => $decoded['meta'] ?? null,
            'errors' => is_array($decoded['errors'] ?? null) ? $decoded['errors'] : [],
        ];
    }
}
