<?php

declare(strict_types=1);

use EduSmart\controllers\EcolensController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;

/**
 * Registers /api/v1/ecolens/* routes.
 */
return static function (
    Router $router,
    EcolensController $controller,
    AuthMiddleware $authMiddleware
): void {
    $authenticated = [$authMiddleware];

    $router->add('POST', '/api/v1/ecolens/analyze', [$controller, 'analyze'], $authenticated);
    $router->add('GET', '/api/v1/ecolens/history', [$controller, 'history'], $authenticated);
    $router->add('GET', '/api/v1/ecolens/history/{id}', [$controller, 'showHistory'], $authenticated);
    $router->add('GET', '/api/v1/ecolens/history/{id}/image-url', [$controller, 'imageUrl'], $authenticated);
    $router->add('GET', '/api/v1/ecolens/knowledge-base', [$controller, 'knowledgeBase'], $authenticated);
};
