<?php

declare(strict_types=1);

namespace EduSmart\middleware;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\repositories\SessionRepository;

/**
 * Verifies Bearer access token, session validity, user active status, and mandatory password change lock.
 */
final class AuthMiddleware
{
    private const ALLOWED_DURING_PASSWORD_CHANGE = [
        '/api/v1/auth/me',
        '/api/v1/auth/logout',
        '/api/v1/auth/change-password',
        '/api/v1/auth/refresh',
    ];

    public function __construct(
        private readonly SessionRepository $sessions,
        private readonly string $sessionSecret,
        private readonly bool $enforcePasswordChange = true
    ) {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            throw new HttpException(401, 'Autentikasi diperlukan.');
        }

        $tokenHash = Crypto::hashToken($token, $this->sessionSecret);
        $record = $this->sessions->findActiveByAccessTokenHash($tokenHash);

        if ($record === null) {
            throw new HttpException(401, 'Sesi tidak valid atau telah berakhir.');
        }

        if (($record['user_status'] ?? '') !== 'active') {
            throw new HttpException(403, 'Akun Anda sedang nonaktif atau ditangguhkan.');
        }

        $mustChange = (bool) ($record['must_change_password'] ?? false);
        if (
            $this->enforcePasswordChange &&
            $mustChange &&
            !in_array($request->path, self::ALLOWED_DURING_PASSWORD_CHANGE, true)
        ) {
            throw new HttpException(403, 'Anda wajib mengganti password awal terlebih dahulu sebelum mengakses fitur lain.');
        }

        $this->sessions->touchLastUsed((string) $record['session_id']);

        $user = [
            'id' => (string) $record['user_id'],
            'full_name' => (string) $record['full_name'],
            'email' => (string) $record['email'],
            'role' => (string) $record['role'],
            'phone' => $record['phone'],
            'student_number' => $record['student_number'],
            'employee_number' => $record['employee_number'],
            'status' => (string) $record['user_status'],
            'must_change_password' => $mustChange,
        ];

        return $next($request->withAuthContext($user, (string) $record['session_id']));
    }
}
