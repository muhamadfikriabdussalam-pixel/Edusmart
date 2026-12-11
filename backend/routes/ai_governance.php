<?php

declare(strict_types=1);

use EduSmart\controllers\AiGovernanceController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RoleMiddleware;

/**
 * Registers /api/v1/ai-feedback*, /api/v1/knowledge-documents*, and /api/v1/ai-models* routes.
 */
return static function (
    Router $router,
    AiGovernanceController $controller,
    AuthMiddleware $authMiddleware
): void {
    $authenticated = [$authMiddleware];
    $adminOnly = [$authMiddleware, new RoleMiddleware(['admin'])];

    // Learning Loop Feedback
    $router->add('GET', '/api/v1/ai-feedback', [$controller, 'listFeedback'], $authenticated);
    $router->add('POST', '/api/v1/ai-feedback', [$controller, 'submitFeedback'], $authenticated);
    $router->add('PATCH', '/api/v1/ai-feedback/{id}/review', [$controller, 'reviewFeedback'], $adminOnly);

    // Curated Knowledge Base Management
    $router->add('GET', '/api/v1/knowledge-documents', [$controller, 'listKnowledgeDocuments'], $authenticated);
    $router->add('POST', '/api/v1/knowledge-documents', [$controller, 'createKnowledgeDocument'], $adminOnly);
    $router->add('PATCH', '/api/v1/knowledge-documents/{id}/status', [$controller, 'updateKnowledgeDocumentStatus'], $adminOnly);
    $router->add('POST', '/api/v1/knowledge-documents/{id}/index', [$controller, 'indexKnowledgeDocument'], $adminOnly);

    // AI Model Registry & Versioning
    $router->add('GET', '/api/v1/ai-models', [$controller, 'listAiModels'], $adminOnly);
    $router->add('POST', '/api/v1/ai-models', [$controller, 'registerAiModel'], $adminOnly);
    $router->add('PATCH', '/api/v1/ai-models/{id}/status', [$controller, 'updateAiModelStatus'], $adminOnly);
};
