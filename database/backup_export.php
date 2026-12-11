<?php

declare(strict_types=1);

/**
 * EduSmart Logical Database Backup Script (CLI only).
 *
 * Exports a consistent read-committed/repeatable-read snapshot of application tables
 * into database/backups/edusmart_backup_<timestamp>.json (gitignored).
 * Transient credential/session token tables (auth_sessions, access_recovery_requests)
 * are intentionally omitted so sensitive hashes/tokens are never duplicated in exports.
 *
 * Usage:
 *   php database/backup_export.php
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

$tables = [
    'schema_migrations',
    'users',
    'preregistrations',
    'classes',
    'class_members',
    'attendance_sessions',
    'attendance_records',
    'biometric_consents',
    'face_embeddings',
    'assignments',
    'assignment_files',
    'submissions',
    'submission_revisions',
    'submission_files',
    'grades',
    'feedback',
    'materials',
    'learning_progress',
    'quizzes',
    'quiz_questions',
    'quiz_options',
    'quiz_attempts',
    'quiz_answers',
    'points_transactions',
    'ecolens_knowledge_base',
    'ecolens_history',
    'knowledge_documents',
    'knowledge_chunks',
    'conversations',
    'chat_messages',
    'ai_models',
    'ai_feedback',
    'audit_logs',
];

$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "Gagal membuat direktori backup: {$backupDir}\n");
    exit(1);
}

try {
    $pdo = Database::connect($dbConfig);
    $pdo->exec('BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');

    $snapshot = [
        'generated_at_utc' => gmdate('c'),
        'database' => $dbConfig['database'] ?? 'postgres',
        'tables' => [],
        'row_counts' => [],
    ];

    foreach ($tables as $table) {
        if ($table === 'users') {
            $stmt = $pdo->query('SELECT id, full_name, email, role, phone, student_number, employee_number, status, must_change_password, password_updated_at, created_by, created_at, updated_at FROM users ORDER BY created_at ASC');
        } elseif ($table === 'preregistrations') {
            $stmt = $pdo->query('SELECT id, full_name, identity_number, email, role, status, expires_at, created_by, used_by, created_at FROM preregistrations ORDER BY created_at ASC');
        } elseif ($table === 'face_embeddings') {
            $stmt = $pdo->query('SELECT id, student_id, consent_id, ai_model_id, model_version, embedding_dim, quality_score, status, enrolled_by, expires_at, revoked_at, created_at FROM face_embeddings ORDER BY created_at ASC');
        } elseif ($table === 'knowledge_chunks') {
            $stmt = $pdo->query('SELECT id, document_id, chunk_index, chunk_text, embedding_model, token_count, metadata, created_at FROM knowledge_chunks ORDER BY document_id, chunk_index ASC');
        } else {
            $stmt = $pdo->query("SELECT * FROM {$table}");
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $snapshot['tables'][$table] = $rows;
        $snapshot['row_counts'][$table] = count($rows);
    }

    $pdo->exec('COMMIT');

    $filename = 'edusmart_backup_' . gmdate('Ymd_His') . '.json';
    $outPath = $backupDir . DIRECTORY_SEPARATOR . $filename;
    $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    file_put_contents($outPath, $json);

    echo "Backup selesai: database/backups/{$filename} (" . count($tables) . " tabel)\n";
    foreach ($snapshot['row_counts'] as $tbl => $cnt) {
        if ($cnt > 0) {
            echo "  - {$tbl}: {$cnt} baris\n";
        }
    }
    exit(0);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->exec('ROLLBACK');
    }
    fwrite(STDERR, "Backup gagal: " . $e->getMessage() . "\n");
    exit(1);
}
