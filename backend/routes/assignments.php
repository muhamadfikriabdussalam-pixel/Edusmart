<?php

declare(strict_types=1);

use EduSmart\controllers\AssignmentController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RoleMiddleware;

/**
 * Registers /api/v1/assignments/* and /api/v1/submissions/* routes.
 */
return static function (
    Router $router,
    AssignmentController $controller,
    AuthMiddleware $authMiddleware
): void {
    $authenticated = [$authMiddleware];
    $teacherOnly = [$authMiddleware, new RoleMiddleware(['teacher'])];
    $studentOnly = [$authMiddleware, new RoleMiddleware(['student'])];
    $teacherOrAdmin = [$authMiddleware, new RoleMiddleware(['teacher', 'admin'])];

    $router->add('GET', '/api/v1/assignments', [$controller, 'index'], $authenticated);
    $router->add('POST', '/api/v1/assignments', [$controller, 'store'], $teacherOnly);
    $router->add('GET', '/api/v1/assignments/{id}', [$controller, 'show'], $authenticated);
    $router->add('PATCH', '/api/v1/assignments/{id}', [$controller, 'update'], $teacherOnly);
    $router->add('PATCH', '/api/v1/assignments/{id}/publish', [$controller, 'publish'], $teacherOnly);
    $router->add('PATCH', '/api/v1/assignments/{id}/close', [$controller, 'close'], $teacherOnly);
    $router->add('POST', '/api/v1/assignments/{id}/files', [$controller, 'uploadAttachment'], $teacherOnly);
    $router->add('GET', '/api/v1/assignments/{id}/files/{file_id}/url', [$controller, 'getAttachmentUrl'], $authenticated);

    $router->add('POST', '/api/v1/assignments/{id}/submissions', [$controller, 'submit'], $studentOnly);
    $router->add('GET', '/api/v1/assignments/{id}/submissions', [$controller, 'listSubmissions'], $teacherOrAdmin);

    $router->add('GET', '/api/v1/submissions/{id}', [$controller, 'showSubmission'], $authenticated);
    $router->add('POST', '/api/v1/submissions/{id}/files', [$controller, 'uploadSubmissionFile'], $studentOnly);
    $router->add('GET', '/api/v1/submissions/{id}/files/{file_id}/url', [$controller, 'getSubmissionFileUrl'], $authenticated);
    $router->add('POST', '/api/v1/submissions/{id}/grade', [$controller, 'grade'], $teacherOnly);
    $router->add('POST', '/api/v1/submissions/{id}/feedback', [$controller, 'feedback'], $teacherOnly);
    $router->add('POST', '/api/v1/submissions/{id}/return', [$controller, 'returnSubmission'], $teacherOnly);
    $router->add('GET', '/api/v1/submissions/{id}/result', [$controller, 'result'], $authenticated);
};
