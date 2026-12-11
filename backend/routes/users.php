<?php

declare(strict_types=1);

use EduSmart\controllers\UserController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RoleMiddleware;

/**
 * Registers /api/v1/users/* routes (Admin only).
 * Static paths are registered before {id} parameter routes.
 */
return static function (
    Router $router,
    UserController $controller,
    AuthMiddleware $authMiddleware
): void {
    $adminOnly = [$authMiddleware, new RoleMiddleware(['admin'])];

    $router->add('POST', '/api/v1/users/preregistrations', [$controller, 'createPreregistration'], $adminOnly);
    $router->add('GET', '/api/v1/users/preregistrations', [$controller, 'listPreregistrations'], $adminOnly);
    $router->add('POST', '/api/v1/users/preregistrations/{id}/revoke', [$controller, 'revokePreregistration'], $adminOnly);

    $router->add('GET', '/api/v1/users', [$controller, 'index'], $adminOnly);
    $router->add('POST', '/api/v1/users', [$controller, 'store'], $adminOnly);
    $router->add('GET', '/api/v1/users/{id}', [$controller, 'show'], $adminOnly);
    $router->add('PATCH', '/api/v1/users/{id}', [$controller, 'update'], $adminOnly);
    $router->add('PATCH', '/api/v1/users/{id}/status', [$controller, 'updateStatus'], $adminOnly);
    $router->add('POST', '/api/v1/users/{id}/recovery', [$controller, 'issueRecovery'], $adminOnly);
};
