<?php

declare(strict_types=1);

use EduSmart\controllers\QuizController;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\RoleMiddleware;

/**
 * Registers /api/v1/quizzes/*, /api/v1/quiz-attempts/*, and /api/v1/points/* routes.
 */
return static function (
    Router $router,
    QuizController $controller,
    AuthMiddleware $authMiddleware
): void {
    $authenticated = [$authMiddleware];
    $teacherOrAdmin = [$authMiddleware, new RoleMiddleware(['teacher', 'admin'])];
    $studentOnly = [$authMiddleware, new RoleMiddleware(['student'])];

    $router->add('GET', '/api/v1/quizzes', [$controller, 'index'], $authenticated);
    $router->add('POST', '/api/v1/quizzes', [$controller, 'store'], $teacherOrAdmin);
    $router->add('GET', '/api/v1/quizzes/{id}', [$controller, 'show'], $authenticated);
    $router->add('POST', '/api/v1/quizzes/{id}/publish', [$controller, 'publish'], $teacherOrAdmin);

    $router->add('POST', '/api/v1/quizzes/{id}/attempts', [$controller, 'startAttempt'], $studentOnly);
    $router->add('POST', '/api/v1/quiz-attempts/{id}/answers', [$controller, 'saveAnswer'], $studentOnly);
    $router->add('POST', '/api/v1/quiz-attempts/{id}/submit', [$controller, 'submitAttempt'], $studentOnly);

    $router->add('GET', '/api/v1/points/balance', [$controller, 'pointsBalance'], $authenticated);
    $router->add('GET', '/api/v1/points/history', [$controller, 'pointsHistory'], $authenticated);
};
