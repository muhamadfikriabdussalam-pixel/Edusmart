<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class EnvironmentConfigTest extends TestCase
{
    public function testAppConfigLoadsExpectedDefaults(): void
    {
        $config = require dirname(__DIR__, 2) . '/backend/config/app.php';
        $this->assertSame('EduSmart REST API', $config['name']);
        $this->assertSame(900, $config['auth']['access_token_ttl_seconds']);
        $this->assertSame(604800, $config['auth']['refresh_token_ttl_seconds']);
        $this->assertSame(5, $config['upload']['max_image_mb']);
        $this->assertSame(10, $config['upload']['max_document_mb']);
    }

    public function testDatabaseConfigUsesPgsqlDriver(): void
    {
        $db = require dirname(__DIR__, 2) . '/backend/config/database.php';
        $this->assertSame('pgsql', $db['driver']);
        $this->assertSame(5432, $db['port']);
    }
}
