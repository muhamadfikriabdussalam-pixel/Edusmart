<?php

declare(strict_types=1);

use EduSmart\controllers\LearningController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RoleMiddleware;

/**
 * Registers /api/v1/materials/* and /api/v1/learning/progress/* routes.
 */
return static function (
    Router $router,
    LearningController $controller,
    AuthMiddleware $authMiddleware
): void {
    $authenticated = [$authMiddleware];
    $teacherOrAdmin = [$authMiddleware, new RoleMiddleware(['teacher', 'admin'])];

    $router->add('GET', '/api/v1/materials', [$controller, 'indexMaterials'], $authenticated);
    $router->add('POST', '/api/v1/materials', [$controller, 'storeMaterial'], $teacherOrAdmin);
    $router->add('GET', '/api/v1/materials/{id}', [$controller, 'showMaterial'], $authenticated);
    $router->add('PATCH', '/api/v1/materials/{id}', [$controller, 'updateMaterial'], $teacherOrAdmin);
    $router->add('POST', '/api/v1/materials/{id}/publish', [$controller, 'publishMaterial'], $teacherOrAdmin);
    $router->add('POST', '/api/v1/materials/{id}/file', [$controller, 'uploadMaterialFile'], $teacherOrAdmin);
    $router->add('GET', '/api/v1/materials/{id}/file/url', [$controller, 'getMaterialFileUrl'], $authenticated);

    $router->add('GET', '/api/v1/learning/progress', [$controller, 'listProgress'], $authenticated);
    $router->add('POST', '/api/v1/learning/progress', [$controller, 'storeProgress'], $authenticated);
    $router->add('PATCH', '/api/v1/learning/progress/{id}', [$controller, 'updateProgress'], $authenticated);
};
