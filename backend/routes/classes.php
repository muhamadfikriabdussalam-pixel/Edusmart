<?php

declare(strict_types=1);

use EduSmart\controllers\ClassController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RoleMiddleware;

/**
 * Registers /api/v1/classes/* routes.
 */
return static function (
    Router $router,
    ClassController $controller,
    AuthMiddleware $authMiddleware
): void {
    $authenticated = [$authMiddleware];
    $adminOnly = [$authMiddleware, new RoleMiddleware(['admin'])];

    $router->add('GET', '/api/v1/classes', [$controller, 'index'], $authenticated);
    $router->add('POST', '/api/v1/classes', [$controller, 'store'], $adminOnly);
    $router->add('GET', '/api/v1/classes/{id}', [$controller, 'show'], $authenticated);
    $router->add('PATCH', '/api/v1/classes/{id}', [$controller, 'update'], $adminOnly);
    $router->add('DELETE', '/api/v1/classes/{id}', [$controller, 'destroy'], $adminOnly);

    $router->add('GET', '/api/v1/classes/{id}/members', [$controller, 'members'], $authenticated);
    $router->add('POST', '/api/v1/classes/{id}/members', [$controller, 'addMember'], $adminOnly);
    $router->add('DELETE', '/api/v1/classes/{id}/members/{user_id}', [$controller, 'removeMember'], $adminOnly);
};
