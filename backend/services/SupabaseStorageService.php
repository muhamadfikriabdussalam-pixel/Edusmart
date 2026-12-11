<?php

declare(strict_types=1);

namespace EduSmart\services;

use RuntimeException;

/**
 * Server-side Supabase Storage REST API client using SUPABASE_SERVICE_ROLE_KEY.
 */
final class SupabaseStorageService implements StorageServiceInterface
{
    private readonly string $baseUrl;
    private readonly string $serviceKey;
    private readonly ?string $caBundle;

    /**
     * @param array<string, mixed> $dbConfig
     */
    public function __construct(array $dbConfig)
    {
        $this->baseUrl = rtrim((string) ($dbConfig['supabase_url'] ?? ''), '/');
        $this->serviceKey = (string) ($dbConfig['supabase_service_role_key'] ?? '');
        $this->caBundle = $this->resolveCaBundle((string) ($dbConfig['ca_bundle'] ?? ''));
    }

    public function upload(string $bucket, string $objectPath, string $localFilePath, string $mimeType): string
    {
        $this->assertConfigured();
        $contents = file_get_contents($localFilePath);
        if ($contents === false) {
            throw new RuntimeException('Gagal membaca berkas unggahan.');
        }

        $encodedPath = implode('/', array_map('rawurlencode', explode('/', ltrim($objectPath, '/'))));
        $url = "{$this->baseUrl}/storage/v1/object/" . rawurlencode($bucket) . '/' . $encodedPath;

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Gagal menginisialisasi koneksi storage.');
        }

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_TIMEOUT => 30,
            CURLOPT_POSTFIELDS => $contents,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->serviceKey,
                'apikey: ' . $this->serviceKey,
                'Content-Type: ' . $mimeType,
                'x-upsert: true',
            ],
        ];
        if ($this->caBundle !== null) {
            $opts[CURLOPT_CAINFO] = $this->caBundle;
        }
        curl_setopt_array($ch, $opts);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException('Gagal mengunggah berkas ke Storage (' . ($err !== '' ? $err : "HTTP {$status}") . ').');
        }

        return ltrim($objectPath, '/');
    }

    public function createSignedUrl(string $bucket, string $objectPath, int $expiresInSeconds = 300): string
    {
        $this->assertConfigured();
        $encodedPath = implode('/', array_map('rawurlencode', explode('/', ltrim($objectPath, '/'))));
        $url = "{$this->baseUrl}/storage/v1/object/sign/" . rawurlencode($bucket) . '/' . $encodedPath;

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Gagal menginisialisasi koneksi storage.');
        }

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_POSTFIELDS => json_encode(['expiresIn' => $expiresInSeconds], JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->serviceKey,
                'apikey: ' . $this->serviceKey,
                'Content-Type: application/json',
            ],
        ];
        if ($this->caBundle !== null) {
            $opts[CURLOPT_CAINFO] = $this->caBundle;
        }
        curl_setopt_array($ch, $opts);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException("Gagal membuat signed URL (HTTP {$status}).");
        }

        $decoded = json_decode($body, true);
        $signedPath = is_array($decoded) ? ($decoded['signedURL'] ?? '') : '';
        if (!is_string($signedPath) || $signedPath === '') {
            throw new RuntimeException('Respons signed URL tidak valid.');
        }

        if (str_starts_with($signedPath, 'http')) {
            return $signedPath;
        }
        return $this->baseUrl . '/storage/v1' . (str_starts_with($signedPath, '/') ? $signedPath : ('/' . $signedPath));
    }

    public function delete(string $bucket, string $objectPath): void
    {
        $this->assertConfigured();
        $encodedPath = implode('/', array_map('rawurlencode', explode('/', ltrim($objectPath, '/'))));
        $url = "{$this->baseUrl}/storage/v1/object/" . rawurlencode($bucket) . '/' . $encodedPath;

        $ch = curl_init($url);
        if ($ch === false) {
            return;
        }

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'DELETE',
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->serviceKey,
                'apikey: ' . $this->serviceKey,
            ],
        ];
        if ($this->caBundle !== null) {
            $opts[CURLOPT_CAINFO] = $this->caBundle;
        }
        curl_setopt_array($ch, $opts);
        curl_exec($ch);
        curl_close($ch);
    }

    private function assertConfigured(): void
    {
        if ($this->baseUrl === '' || $this->serviceKey === '' || str_contains($this->serviceKey, 'REPLACE_WITH_')) {
            throw new RuntimeException('Konfigurasi Supabase Storage belum lengkap.');
        }
    }

    private function resolveCaBundle(string $configured): ?string
    {
        $candidates = array_filter([
            $configured !== '' ? $configured : null,
            'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt',
            'C:/Program Files/Git/etc/pki/ca-trust/extracted/pem/tls-ca-bundle.pem',
            dirname(__DIR__, 2) . '/ai_service/.venv/Lib/site-packages/certifi/cacert.pem',
        ]);
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return null;
    }
}
