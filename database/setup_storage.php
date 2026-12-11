<?php

declare(strict_types=1);

/**
 * Idempotent CLI setup script for EduSmart private Supabase Storage buckets.
 * Usage: php database/setup_storage.php
 */

use EduSmart\helpers\EnvLoader;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya boleh dijalankan melalui CLI.\n");
    exit(1);
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/backend/vendor/autoload.php';

EnvLoader::load($rootDir . '/backend/.env');
$appConfig = require $rootDir . '/backend/config/app.php';
$dbConfig = require $rootDir . '/backend/config/database.php';

$supabaseUrl = rtrim((string) ($dbConfig['supabase_url'] ?? ''), '/');
$serviceKey = (string) ($dbConfig['supabase_service_role_key'] ?? '');

if ($supabaseUrl === '' || $serviceKey === '' || str_contains($serviceKey, 'REPLACE_WITH_')) {
    fwrite(STDERR, "ERROR: SUPABASE_URL dan SUPABASE_SERVICE_ROLE_KEY belum dikonfigurasi.\n");
    exit(1);
}

$caCandidates = array_filter([
    $_ENV['CURL_CA_BUNDLE'] ?? null,
    'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt',
    'C:/Program Files/Git/etc/pki/ca-trust/extracted/pem/tls-ca-bundle.pem',
    $rootDir . '/ai_service/.venv/Lib/site-packages/certifi/cacert.pem',
]);
$caBundle = null;
foreach ($caCandidates as $candidate) {
    if (is_string($candidate) && is_file($candidate)) {
        $caBundle = $candidate;
        break;
    }
}

$request = static function (string $method, string $path, ?array $payload = null) use ($supabaseUrl, $serviceKey, $caBundle): array {
    $ch = curl_init($supabaseUrl . $path);
    $headers = [
        'Authorization: Bearer ' . $serviceKey,
        'apikey: ' . $serviceKey,
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if ($caBundle !== null) {
        $opts[CURLOPT_CAINFO] = $caBundle;
    }
    if ($payload !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_THROW_ON_ERROR);
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException("Storage API error: {$err}");
    }
    $decoded = json_decode($body, true);
    return ['status' => $status, 'body' => is_array($decoded) ? $decoded : $body];
};

$maxImageBytes = ((int) $appConfig['upload']['max_image_mb']) * 1024 * 1024;
$maxDocBytes = ((int) $appConfig['upload']['max_document_mb']) * 1024 * 1024;

$buckets = [
    [
        'id' => 'attendance-photos',
        'name' => 'attendance-photos',
        'public' => false,
        'file_size_limit' => $maxImageBytes,
        'allowed_mime_types' => ['image/jpeg', 'image/png'],
    ],
    [
        'id' => 'ecolens-images',
        'name' => 'ecolens-images',
        'public' => false,
        'file_size_limit' => $maxImageBytes,
        'allowed_mime_types' => ['image/jpeg', 'image/png'],
    ],
    [
        'id' => 'assignment-files',
        'name' => 'assignment-files',
        'public' => false,
        'file_size_limit' => $maxDocBytes,
        'allowed_mime_types' => $appConfig['upload']['allowed_assignment_mimes'],
    ],
    [
        'id' => 'submission-files',
        'name' => 'submission-files',
        'public' => false,
        'file_size_limit' => $maxDocBytes,
        'allowed_mime_types' => $appConfig['upload']['allowed_assignment_mimes'],
    ],
    [
        'id' => 'learning-materials',
        'name' => 'learning-materials',
        'public' => false,
        'file_size_limit' => $maxDocBytes,
        'allowed_mime_types' => $appConfig['upload']['allowed_assignment_mimes'],
    ],
];

try {
    $existingRes = $request('GET', '/storage/v1/bucket');
    if ($existingRes['status'] < 200 || $existingRes['status'] >= 300 || !is_array($existingRes['body'])) {
        throw new RuntimeException('Gagal membaca daftar bucket Storage: HTTP ' . $existingRes['status']);
    }

    $existingMap = [];
    foreach ($existingRes['body'] as $b) {
        if (isset($b['id'])) {
            $existingMap[$b['id']] = $b;
        }
    }

    foreach ($buckets as $bucket) {
        $id = $bucket['id'];
        if (isset($existingMap[$id])) {
            $upd = $request('PUT', '/storage/v1/bucket/' . rawurlencode($id), [
                'public' => false,
                'file_size_limit' => $bucket['file_size_limit'],
                'allowed_mime_types' => $bucket['allowed_mime_types'],
            ]);
            if ($upd['status'] < 200 || $upd['status'] >= 300) {
                throw new RuntimeException("Gagal memperbarui bucket {$id}: HTTP {$upd['status']}");
            }
            echo "[UPDATE] {$id} (public=false)\n";
        } else {
            $crt = $request('POST', '/storage/v1/bucket', $bucket);
            if ($crt['status'] < 200 || $crt['status'] >= 300) {
                throw new RuntimeException("Gagal membuat bucket {$id}: HTTP {$crt['status']}");
            }
            echo "[CREATE] {$id} (public=false)\n";
        }
    }

    echo "Konfigurasi seluruh bucket privat Supabase Storage selesai.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
