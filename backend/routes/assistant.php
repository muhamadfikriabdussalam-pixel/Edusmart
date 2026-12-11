<?php

declare(strict_types=1);

use EduSmart\controllers\AssistantController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;

/**
 * Registers /api/v1/assistant/* routes.
 */
return static function (
    Router $router,
    AssistantController $controller,
    AuthMiddleware $authMiddleware
): void {
    $authenticated = [$authMiddleware];

    $router->add('GET', '/api/v1/assistant/conversations', [$controller, 'listConversations'], $authenticated);
    $router->add('POST', '/api/v1/assistant/conversations', [$controller, 'createConversation'], $authenticated);
    $router->add('GET', '/api/v1/assistant/conversations/{id}', [$controller, 'showConversation'], $authenticated);
    $router->add('POST', '/api/v1/assistant/conversations/{id}/messages', [$controller, 'sendMessage'], $authenticated);
};
