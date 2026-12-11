<?php

declare(strict_types=1);

/**
 * Idempotent CLI migration runner for EduSmart PostgreSQL database.
 * Usage: php database/migrate.php
 */

use EduSmart\helpers\EnvLoader;
use EduSmart\services\Database;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya boleh dijalankan melalui CLI.\n");
    exit(1);
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/backend/vendor/autoload.php';

EnvLoader::load($rootDir . '/backend/.env');
$dbConfig = require $rootDir . '/backend/config/database.php';

try {
    $pdo = Database::connect($dbConfig);

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS schema_migrations (
            id SERIAL PRIMARY KEY,
            migration_name VARCHAR(255) NOT NULL UNIQUE,
            executed_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )
    ');

    $migrationFiles = glob($rootDir . '/database/migrations/*.sql');
    if ($migrationFiles === false || $migrationFiles === []) {
        echo "Tidak ada file migrasi ditemukan.\n";
        exit(0);
    }
    sort($migrationFiles);

    $appliedStmt = $pdo->query('SELECT migration_name FROM schema_migrations');
    $applied = array_flip($appliedStmt->fetchAll(PDO::FETCH_COLUMN));

    $countApplied = 0;
    foreach ($migrationFiles as $filePath) {
        $name = basename($filePath);
        if (isset($applied[$name])) {
            echo "[SKIP] {$name} (sudah dijalankan)\n";
            continue;
        }

        $sql = file_get_contents($filePath);
        if ($sql === false) {
            throw new RuntimeException("Gagal membaca file migrasi: {$name}");
        }

        $pdo->beginTransaction();
        try {
            $pdo->exec($sql);
            $insert = $pdo->prepare('INSERT INTO schema_migrations (migration_name) VALUES (:name)');
            $insert->execute(['name' => $name]);
            $pdo->commit();
            echo "[OK]   {$name}\n";
            $countApplied++;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException("Gagal menjalankan migrasi {$name}: " . $e->getMessage(), 0, $e);
        }
    }

    echo "Migrasi selesai. File baru diterapkan: {$countApplied}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
