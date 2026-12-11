<?php

declare(strict_types=1);

namespace EduSmart\services;

use PDO;
use RuntimeException;

/**
 * Central PostgreSQL PDO connection factory for PHP Native REST API.
 */
final class Database
{
    private static ?PDO $connection = null;

    /**
     * @param array<string, mixed> $config
     */
    public static function connect(array $config): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $host = (string) ($config['host'] ?? '');
        $port = (int) ($config['port'] ?? 5432);
        $dbname = (string) ($config['database'] ?? 'postgres');
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        $sslmode = (string) ($config['sslmode'] ?? 'require');

        if ($host === '' || $username === '' || $password === '') {
            throw new RuntimeException('Konfigurasi koneksi database belum lengkap.');
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $host,
            $port,
            $dbname,
            $sslmode
        );

        self::$connection = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 20,
        ]);

        return self::$connection;
    }

    public static function reset(): void
    {
        self::$connection = null;
    }
}
