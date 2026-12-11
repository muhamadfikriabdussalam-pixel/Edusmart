<?php

declare(strict_types=1);

use EduSmart\controllers\AttendanceController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RoleMiddleware;

/**
 * Registers /api/v1/attendance/* routes.
 */
return static function (
    Router $router,
    AttendanceController $controller,
    AuthMiddleware $authMiddleware
): void {
    $authenticated = [$authMiddleware];
    $teacherOnly = [$authMiddleware, new RoleMiddleware(['teacher'])];
    $studentOrAdminOrTeacher = [$authMiddleware, new RoleMiddleware(['student', 'teacher', 'admin'])];

    $router->add('GET', '/api/v1/attendance/sessions', [$controller, 'indexSessions'], $authenticated);
    $router->add('POST', '/api/v1/attendance/sessions', [$controller, 'createSession'], $teacherOnly);
    $router->add('GET', '/api/v1/attendance/sessions/{id}', [$controller, 'showSession'], $authenticated);
    $router->add('PATCH', '/api/v1/attendance/sessions/{id}/close', [$controller, 'closeSession'], $teacherOnly);
    $router->add('GET', '/api/v1/attendance/sessions/{id}/records', [$controller, 'listSessionRecords'], $authenticated);
    $router->add('POST', '/api/v1/attendance/sessions/{id}/records/manual', [$controller, 'recordManual'], $teacherOnly);
    $router->add('PATCH', '/api/v1/attendance/records/{id}/verify', [$controller, 'verifyRecord'], $teacherOnly);
    $router->add('PATCH', '/api/v1/attendance/records/{id}', [$controller, 'correctRecord'], $teacherOnly);
    $router->add('GET', '/api/v1/attendance/history', [$controller, 'history'], $authenticated);

    $router->add('GET', '/api/v1/attendance/consents/me', [$controller, 'myConsent'], $authenticated);
    $router->add('POST', '/api/v1/attendance/consents', [$controller, 'grantConsent'], $studentOrAdminOrTeacher);
    $router->add('POST', '/api/v1/attendance/consents/withdraw', [$controller, 'withdrawConsent'], $studentOrAdminOrTeacher);

    $router->add('GET', '/api/v1/attendance/face/embeddings/me', [$controller, 'myFaceEmbeddings'], $authenticated);
    $router->add('POST', '/api/v1/attendance/face/enroll', [$controller, 'enrollFace'], $studentOrAdminOrTeacher);
    $router->add('POST', '/api/v1/attendance/sessions/{id}/recognize', [$controller, 'recognizeFace'], $teacherOnly);
    $router->add('POST', '/api/v1/attendance/sessions/{id}/records/face-confirm', [$controller, 'confirmFaceRecord'], $teacherOnly);
};
