<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/admin_dashboard/services/Security.php';
require_once dirname(__DIR__, 2) . '/admin_dashboard/services/BackendApiClient.php';

final class AdminWebSecurityTest extends TestCase
{
    public function testXssEscapingAndStatusBadgeEscapeUntrustedInput(): void
    {
        $dirty = '<script>alert("xss")</script>';
        $escaped = e($dirty);
        $this->assertStringNotContainsString('<script>', $escaped);
        $this->assertStringContainsString('&lt;script&gt;', $escaped);

        $badge = statusBadge($dirty);
        $this->assertStringNotContainsString('<script>', $badge);
        $this->assertStringContainsString('badge-neutral', $badge);
    }

    public function testAdminDashboardContainsNoSecretKeysOrLocalStorageTokenUsage(): void
    {
        $root = dirname(__DIR__, 2) . '/admin_dashboard';
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $content = file_get_contents($file->getPathname());
            $this->assertIsString($content);
            $this->assertStringNotContainsString('SUPABASE_SERVICE_ROLE_KEY', $content);
            $this->assertStringNotContainsString('localStorage.setItem', $content);
            $this->assertStringNotContainsString('sessionStorage.setItem', $content);
            $this->assertStringNotContainsString('getCsrfToken(', $content);
        }
    }
}
