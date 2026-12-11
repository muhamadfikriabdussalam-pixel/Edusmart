<?php

declare(strict_types=1);

use EduSmart\controllers\AuthController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RateLimitMiddleware;

/**
 * Registers /api/v1/auth/* routes.
 */
return static function (
    Router $router,
    AuthController $controller,
    AuthMiddleware $authMiddleware,
    RateLimitMiddleware $rateLimitMiddleware
): void {
    $router->add('POST', '/api/v1/auth/login', [$controller, 'login'], [$rateLimitMiddleware]);
    $router->add('POST', '/api/v1/auth/register', [$controller, 'register'], [$rateLimitMiddleware]);
    $router->add('POST', '/api/v1/auth/refresh', [$controller, 'refresh'], [$rateLimitMiddleware]);
    $router->add('POST', '/api/v1/auth/recovery/reset', [$controller, 'completeRecovery'], [$rateLimitMiddleware]);

    $router->add('POST', '/api/v1/auth/logout', [$controller, 'logout'], [$authMiddleware]);
    $router->add('GET', '/api/v1/auth/me', [$controller, 'me'], [$authMiddleware]);
    $router->add('PATCH', '/api/v1/auth/me', [$controller, 'updateMe'], [$authMiddleware]);
    $router->add('POST', '/api/v1/auth/change-password', [$controller, 'changePassword'], [$authMiddleware]);
};
