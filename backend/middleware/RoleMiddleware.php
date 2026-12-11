<?php

declare(strict_types=1);

namespace EduSmart\middleware;

use EduSmart\helpers\HttpException;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;

/**
 * Enforces Role-Based Access Control (RBAC) on backend endpoints.
 */
final class RoleMiddleware
{
    /**
     * @param array<int, string> $allowedRoles
     */
    public function __construct(private readonly array $allowedRoles)
    {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            throw new HttpException(401, 'Autentikasi diperlukan.');
        }

        $role = (string) ($user['role'] ?? '');
        if (!in_array($role, $this->allowedRoles, true)) {
            throw new HttpException(403, 'Anda tidak memiliki izin untuk mengakses fitur ini.');
        }

        return $next($request);
    }
}
