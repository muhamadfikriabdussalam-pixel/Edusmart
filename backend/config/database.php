<?php

declare(strict_types=1);

return [
    'driver' => 'pgsql',
    'host' => $_ENV['DB_HOST'] ?? '',
    'port' => (int) ($_ENV['DB_PORT'] ?? 5432),
    'database' => $_ENV['DB_NAME'] ?? 'postgres',
    'username' => $_ENV['DB_USER'] ?? 'postgres',
    'password' => $_ENV['DB_PASSWORD'] ?? '',
    'sslmode' => $_ENV['DB_SSLMODE'] ?? 'require',
    'supabase_url' => $_ENV['SUPABASE_URL'] ?? '',
    'supabase_service_role_key' => $_ENV['SUPABASE_SERVICE_ROLE_KEY'] ?? '',
    'ca_bundle' => $_ENV['CURL_CA_BUNDLE'] ?? '',
];
