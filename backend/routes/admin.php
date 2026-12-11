<?php

declare(strict_types=1);

use EduSmart\controllers\AdminController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RoleMiddleware;

/**
 * Registers /api/v1/admin/* monitoring and reporting routes (Admin only).
 */
return static function (
    Router $router,
    AdminController $controller,
    AuthMiddleware $authMiddleware
): void {
    $adminOnly = [$authMiddleware, new RoleMiddleware(['admin'])];

    $router->add('GET', '/api/v1/admin/overview', [$controller, 'overview'], $adminOnly);
    $router->add('GET', '/api/v1/admin/attendance', [$controller, 'attendance'], $adminOnly);
    $router->add('GET', '/api/v1/admin/assignments', [$controller, 'assignments'], $adminOnly);
    $router->add('GET', '/api/v1/admin/ai-monitoring', [$controller, 'aiMonitoring'], $adminOnly);
    $router->add('GET', '/api/v1/admin/reports', [$controller, 'reports'], $adminOnly);
};
