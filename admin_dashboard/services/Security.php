<?php

declare(strict_types=1);

/**
 * Security, session, CSRF, flash messaging, and output escaping helpers for Admin Web.
 */

function loadEnvFile(string $filePath): void
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        return;
    }

    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $pos));
        $val = trim(substr($trimmed, $pos + 1));
        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }
        $procVal = getenv($key);
        $effective = ($procVal !== false && $procVal !== '') ? $procVal : $val;
        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $effective;
        }
    }
}

function initSecureSession(array $config): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) === '443');

    session_name($config['session_name']);
    session_set_cookie_params([
        'lifetime' => $config['session_lifetime'],
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrfToken(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrfToken()) . '">';
}

function verifyCsrfToken(): bool
{
    $submitted = (string) ($_POST['_csrf'] ?? '');
    $sessionToken = (string) ($_SESSION['_csrf_token'] ?? '');
    return $submitted !== '' && $sessionToken !== '' && hash_equals($sessionToken, $submitted);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function setFlash(string $type, string $message, mixed $extra = null): void
{
    $_SESSION['_flashes'][] = [
        'type' => $type,
        'message' => $message,
        'extra' => $extra,
    ];
}

/**
 * @return array<int, array{type: string, message: string, extra: mixed}>
 */
function consumeFlashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

function clearAdminAuthSession(): void
{
    unset($_SESSION['access_token'], $_SESSION['refresh_token'], $_SESSION['admin_user']);
}

function isAdminAuthenticated(): bool
{
    return !empty($_SESSION['access_token'])
        && !empty($_SESSION['admin_user'])
        && (($_SESSION['admin_user']['role'] ?? '') === 'admin');
}

function currentAdminUser(): ?array
{
    return isAdminAuthenticated() ? $_SESSION['admin_user'] : null;
}

function redirectTo(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function statusBadge(string $status): string
{
    $clean = strtolower(trim($status));
    $class = match ($clean) {
        'active', 'present', 'published', 'verified', 'completed', 'used', 'approved', 'graded' => 'badge-success',
        'pending', 'pending_review', 'late', 'reviewed', 'open', 'draft', 'candidate', 'staging' => 'badge-warning',
        'inactive', 'suspended', 'absent', 'revoked', 'rejected', 'closed', 'cancelled', 'failed', 'expired' => 'badge-danger',
        'excused', 'sick', 'returned', 'archived', 'deprecated' => 'badge-info',
        default => 'badge-neutral',
    };
    return '<span class="status-badge ' . $class . '">' . e($status) . '</span>';
}
