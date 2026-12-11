<?php

declare(strict_types=1);

/**
 * Secure CLI seed script for creating the initial Admin account.
 * Security rules:
 * - No hardcoded permanent default password.
 * - Generates a cryptographically random one-time password if not provided via interactive prompt.
 * - Enforces must_change_password = TRUE on first login.
 * - Records creation in audit_logs without logging any password or secret.
 *
 * Usage:
 *   php database/seeds/seed_admin.php --email="admin@sekolah.sch.id" --name="Administrator EduSmart"
 */

use EduSmart\helpers\EnvLoader;
use EduSmart\services\Database;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya boleh dijalankan melalui CLI.\n");
    exit(1);
}

$rootDir = dirname(__DIR__, 2);
require_once $rootDir . '/backend/vendor/autoload.php';

EnvLoader::load($rootDir . '/backend/.env');
$dbConfig = require $rootDir . '/backend/config/database.php';

$options = getopt('', ['email:', 'name:']);
$email = isset($options['email']) ? trim((string) $options['email']) : '';
$fullName = isset($options['name']) ? trim((string) $options['name']) : '';

if ($email === '') {
    echo 'Masukkan email Admin pertama: ';
    $email = trim((string) fgets(STDIN));
}
if ($fullName === '') {
    echo 'Masukkan nama lengkap Admin pertama: ';
    $fullName = trim((string) fgets(STDIN));
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "ERROR: Format email tidak valid.\n");
    exit(1);
}
if ($fullName === '' || mb_strlen($fullName) < 3) {
    fwrite(STDERR, "ERROR: Nama lengkap minimal 3 karakter.\n");
    exit(1);
}

function generateSecureOneTimePassword(int $bytes = 12): string
{
    $raw = rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', 'Aa'), '=');
    return $raw . '!9';
}

try {
    $pdo = Database::connect($dbConfig);

    $existingAdmin = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    if ((int) $existingAdmin > 0) {
        fwrite(STDERR, "DIBATALKAN: Akun admin sudah ada di database. Gunakan alur manajemen Admin atau Access Recovery.\n");
        exit(1);
    }

    $emailCheck = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(:email)');
    $emailCheck->execute(['email' => $email]);
    if ($emailCheck->fetchColumn() !== false) {
        fwrite(STDERR, "ERROR: Email sudah terdaftar.\n");
        exit(1);
    }

    $oneTimePassword = generateSecureOneTimePassword();
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $passwordHash = password_hash($oneTimePassword, $algo);

    $pdo->beginTransaction();

    $insertUser = $pdo->prepare("
        INSERT INTO users (full_name, email, password_hash, role, status, must_change_password)
        VALUES (:full_name, :email, :password_hash, 'admin', 'active', TRUE)
        RETURNING id
    ");
    $insertUser->execute([
        'full_name' => $fullName,
        'email' => strtolower($email),
        'password_hash' => $passwordHash,
    ]);
    $adminId = (string) $insertUser->fetchColumn();

    $insertAudit = $pdo->prepare("
        INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details)
        VALUES (:user_id, 'admin.seed_created', 'users', :entity_id, :details::jsonb)
    ");
    $insertAudit->execute([
        'user_id' => $adminId,
        'entity_id' => $adminId,
        'details' => json_encode([
            'seeded_via' => 'cli',
            'must_change_password' => true,
        ], JSON_THROW_ON_ERROR),
    ]);

    $pdo->commit();

    echo "============================================================\n";
    echo "Admin pertama berhasil dibuat.\n";
    echo "User ID             : {$adminId}\n";
    echo "Email               : " . strtolower($email) . "\n";
    echo "Password Sementara  : {$oneTimePassword}\n";
    echo "Catatan             : Password WAJIB diganti pada login pertama.\n";
    echo "Jangan menyimpan password ini di repository atau file log.\n";
    echo "============================================================\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "ERROR: Gagal membuat admin awal.\n");
    exit(1);
}
