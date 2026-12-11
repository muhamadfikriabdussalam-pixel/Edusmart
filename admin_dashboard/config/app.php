<?php

declare(strict_types=1);

return [
    'name' => 'EduSmart Admin Dashboard',
    'version' => '0.1.0-cp01',
    'env' => $_ENV['APP_ENV'] ?? 'development',
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Asia/Jakarta',
    'base_url' => $_ENV['ADMIN_WEB_BASE_URL'] ?? 'http://127.0.0.1:8080',
    'backend_api_base_url' => rtrim($_ENV['BACKEND_API_BASE_URL'] ?? 'http://127.0.0.1:8000/api/v1', '/'),
    'session_name' => $_ENV['SESSION_NAME'] ?? 'edusmart_admin_session',
    'session_lifetime' => (int) ($_ENV['SESSION_LIFETIME_SECONDS'] ?? 3600),
];
