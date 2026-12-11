<?php

declare(strict_types=1);

return [
    'name' => 'EduSmart REST API',
    'version' => '0.1.0-cp01',
    'env' => $_ENV['APP_ENV'] ?? 'development',
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Asia/Jakarta',
    'base_url' => $_ENV['APP_BASE_URL'] ?? 'http://127.0.0.1:8000',
    'cors_allowed_origins' => array_filter(
        array_map('trim', explode(',', $_ENV['CORS_ALLOWED_ORIGINS'] ?? 'http://127.0.0.1:8080'))
    ),
    'auth' => [
        'session_secret' => $_ENV['SESSION_SECRET'] ?? '',
        'access_token_ttl_seconds' => (int) ($_ENV['AUTH_ACCESS_TOKEN_TTL_SECONDS'] ?? 900),
        'refresh_token_ttl_seconds' => (int) ($_ENV['AUTH_REFRESH_TOKEN_TTL_SECONDS'] ?? 604800),
    ],
    'rate_limit' => [
        'enabled' => filter_var($_ENV['RATE_LIMIT_ENABLED'] ?? true, FILTER_VALIDATE_BOOLEAN),
        'auth_max_attempts' => (int) ($_ENV['RATE_LIMIT_AUTH_MAX'] ?? 15),
        'window_seconds' => (int) ($_ENV['RATE_LIMIT_WINDOW_SECONDS'] ?? 60),
    ],
    'upload' => [
        'max_image_mb' => (int) ($_ENV['UPLOAD_MAX_IMAGE_MB'] ?? 5),
        'max_document_mb' => (int) ($_ENV['UPLOAD_MAX_DOCUMENT_MB'] ?? 10),
        'max_files_per_submission' => (int) ($_ENV['UPLOAD_MAX_FILES_PER_SUBMISSION'] ?? 5),
        'allowed_image_mimes' => ['image/jpeg', 'image/png'],
        'allowed_assignment_mimes' => [
            'image/jpeg',
            'image/png',
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
    ],
    'retention' => [
        'attendance_photo_days' => (int) ($_ENV['RETENTION_ATTENDANCE_PHOTO_DAYS'] ?? 30),
        'ecolens_image_days' => (int) ($_ENV['RETENTION_ECOLENS_IMAGE_DAYS'] ?? 90),
        'biometric_days' => (int) ($_ENV['RETENTION_BIOMETRIC_DAYS'] ?? 365),
    ],
    'ai_service' => [
        'base_url' => $_ENV['AI_SERVICE_BASE_URL'] ?? 'http://127.0.0.1:8001',
        'internal_token' => $_ENV['AI_SERVICE_INTERNAL_TOKEN'] ?? '',
    ],
];
