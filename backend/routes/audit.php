<?php

declare(strict_types=1);

use EduSmart\controllers\AuditController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RoleMiddleware;

/**
 * Registers /api/v1/audit-logs routes (Admin only).
 */
return static function (
    Router $router,
    AuditController $controller,
    AuthMiddleware $authMiddleware
): void {
    $router->add('GET', '/api/v1/audit-logs', [$controller, 'index'], [
        $authMiddleware,
        new RoleMiddleware(['admin']),
    ]);
};
