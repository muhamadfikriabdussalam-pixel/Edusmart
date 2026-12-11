<?php

declare(strict_types=1);

namespace EduSmart\services;

use EduSmart\controllers\AdminController;
use EduSmart\controllers\AiGovernanceController;
use EduSmart\controllers\AssignmentController;
use EduSmart\controllers\AssistantController;
use EduSmart\controllers\AttendanceController;
use EduSmart\controllers\AuditController;
use EduSmart\controllers\AuthController;
use EduSmart\controllers\ClassController;
use EduSmart\controllers\EcolensController;
use EduSmart\controllers\LearningController;
use EduSmart\controllers\QuizController;
use EduSmart\controllers\UserController;
use EduSmart\helpers\HttpException;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\helpers\Router;
use EduSmart\middleware\AuthMiddleware;
use EduSmart\middleware\CorsMiddleware;
use EduSmart\middleware\RateLimitMiddleware;
use EduSmart\repositories\AccessRecoveryRepository;
use EduSmart\repositories\AdminMonitoringRepository;
use EduSmart\repositories\AiGovernanceRepository;
use EduSmart\repositories\AssignmentRepository;
use EduSmart\repositories\AssistantRepository;
use EduSmart\repositories\AttendanceRepository;
use EduSmart\repositories\AuditLogRepository;
use EduSmart\repositories\ClassRepository;
use EduSmart\repositories\EcolensRepository;
use EduSmart\repositories\LearningRepository;
use EduSmart\repositories\PreregistrationRepository;
use EduSmart\repositories\QuizRepository;
use EduSmart\repositories\SessionRepository;
use EduSmart\repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Application HTTP Kernel wiring routing, middleware, DI, and safe error responses.
 */
final class Kernel
{
    private Router $router;
    private CorsMiddleware $cors;

    /**
     * @param array<string, mixed> $appConfig
     * @param array<string, mixed> $dbConfig
     */
    public function __construct(
        private readonly array $appConfig,
        private readonly array $dbConfig,
        ?PDO $pdo = null,
        ?bool $rateLimitEnabledOverride = null,
        ?StorageServiceInterface $storageOverride = null,
        ?AiClientInterface $aiClientOverride = null
    ) {
        $this->cors = new CorsMiddleware($appConfig['cors_allowed_origins'] ?? []);
        $this->router = new Router();

        $this->registerHealthRoute();

        $pdoInstance = $pdo ?? Database::connect($dbConfig);

        $userRepo = new UserRepository($pdoInstance);
        $sessionRepo = new SessionRepository($pdoInstance);
        $preregRepo = new PreregistrationRepository($pdoInstance);
        $recoveryRepo = new AccessRecoveryRepository($pdoInstance);
        $auditRepo = new AuditLogRepository($pdoInstance);
        $classRepo = new ClassRepository($pdoInstance);
        $adminMonitoringRepo = new AdminMonitoringRepository($pdoInstance);
        $attendanceRepo = new AttendanceRepository($pdoInstance);
        $assignmentRepo = new AssignmentRepository($pdoInstance);
        $learningRepo = new LearningRepository($pdoInstance);
        $quizRepo = new QuizRepository($pdoInstance);
        $ecolensRepo = new EcolensRepository($pdoInstance);
        $assistantRepo = new AssistantRepository($pdoInstance);
        $aiGovernanceRepo = new AiGovernanceRepository($pdoInstance);
        $auditLogger = new AuditLogger($pdoInstance);
        $storageService = $storageOverride ?? new SupabaseStorageService($dbConfig);
        $aiClient = $aiClientOverride ?? new HttpAiClient((array) ($appConfig['ai_service'] ?? []));
        $uploadConfig = (array) ($appConfig['upload'] ?? []);

        $sessionSecret = (string) ($appConfig['auth']['session_secret'] ?? '');
        $accessTtl = (int) ($appConfig['auth']['access_token_ttl_seconds'] ?? 900);
        $refreshTtl = (int) ($appConfig['auth']['refresh_token_ttl_seconds'] ?? 604800);

        $authService = new AuthService(
            $pdoInstance,
            $userRepo,
            $sessionRepo,
            $preregRepo,
            $recoveryRepo,
            $auditLogger,
            $sessionSecret,
            $accessTtl,
            $refreshTtl
        );
        $userService = new UserService(
            $pdoInstance,
            $userRepo,
            $sessionRepo,
            $preregRepo,
            $recoveryRepo,
            $auditLogger,
            $sessionSecret
        );
        $classService = new ClassService($classRepo, $userRepo, $auditLogger);
        $attendanceService = new AttendanceService(
            $attendanceRepo,
            $classRepo,
            $auditLogger,
            $aiClient,
            $sessionSecret,
            $uploadConfig
        );
        $assignmentService = new AssignmentService(
            $pdoInstance,
            $assignmentRepo,
            $classRepo,
            $storageService,
            $auditLogger,
            $uploadConfig
        );
        $learningService = new LearningService(
            $learningRepo,
            $classRepo,
            $quizRepo,
            $storageService,
            $auditLogger,
            $uploadConfig
        );
        $quizService = new QuizService($pdoInstance, $quizRepo, $classRepo, $auditLogger);
        $ecolensService = new EcolensService($ecolensRepo, $storageService, $aiClient, $auditLogger, $uploadConfig);
        $assistantService = new AssistantService($assistantRepo, $ecolensRepo, $aiClient, $auditLogger);
        $aiGovernanceService = new AiGovernanceService($aiGovernanceRepo, $aiClient, $auditLogger);

        $authMiddleware = new AuthMiddleware($sessionRepo, $sessionSecret);
        $rateLimitMiddleware = new RateLimitMiddleware(
            $rateLimitEnabledOverride ?? (bool) ($appConfig['rate_limit']['enabled'] ?? true),
            (int) ($appConfig['rate_limit']['auth_max_attempts'] ?? 15),
            (int) ($appConfig['rate_limit']['window_seconds'] ?? 60),
            dirname(__DIR__) . '/storage/tmp/ratelimit'
        );

        $authController = new AuthController($authService);
        $userController = new UserController($userService);
        $auditController = new AuditController($auditRepo);
        $classController = new ClassController($classService);
        $adminController = new AdminController($adminMonitoringRepo);
        $attendanceController = new AttendanceController($attendanceService);
        $assignmentController = new AssignmentController($assignmentService);
        $learningController = new LearningController($learningService);
        $quizController = new QuizController($quizService);
        $ecolensController = new EcolensController($ecolensService);
        $assistantController = new AssistantController($assistantService);
        $aiGovernanceController = new AiGovernanceController($aiGovernanceService);

        $registerAuth = require dirname(__DIR__) . '/routes/auth.php';
        $registerUsers = require dirname(__DIR__) . '/routes/users.php';
        $registerAudit = require dirname(__DIR__) . '/routes/audit.php';
        $registerClasses = require dirname(__DIR__) . '/routes/classes.php';
        $registerAdmin = require dirname(__DIR__) . '/routes/admin.php';
        $registerAttendance = require dirname(__DIR__) . '/routes/attendance.php';
        $registerAssignments = require dirname(__DIR__) . '/routes/assignments.php';
        $registerLearning = require dirname(__DIR__) . '/routes/learning.php';
        $registerQuizzes = require dirname(__DIR__) . '/routes/quizzes.php';
        $registerEcolens = require dirname(__DIR__) . '/routes/ecolens.php';
        $registerAssistant = require dirname(__DIR__) . '/routes/assistant.php';
        $registerAiGovernance = require dirname(__DIR__) . '/routes/ai_governance.php';

        $registerAuth($this->router, $authController, $authMiddleware, $rateLimitMiddleware);
        $registerUsers($this->router, $userController, $authMiddleware);
        $registerAudit($this->router, $auditController, $authMiddleware);
        $registerClasses($this->router, $classController, $authMiddleware);
        $registerAdmin($this->router, $adminController, $authMiddleware);
        $registerAttendance($this->router, $attendanceController, $authMiddleware);
        $registerAssignments($this->router, $assignmentController, $authMiddleware);
        $registerLearning($this->router, $learningController, $authMiddleware);
        $registerQuizzes($this->router, $quizController, $authMiddleware);
        $registerEcolens($this->router, $ecolensController, $authMiddleware);
        $registerAssistant($this->router, $assistantController, $authMiddleware);
        $registerAiGovernance($this->router, $aiGovernanceController, $authMiddleware);
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->cors->handle($request, fn (Request $req): Response => $this->router->dispatch($req));
        } catch (HttpException $e) {
            $response = Response::makeError($e->getMessage(), $e->errors, $e->statusCode);
        } catch (Throwable) {
            // Never expose stack traces, SQL queries, or credentials to clients.
            $response = Response::makeError('Terjadi kesalahan internal pada server.', [], 500);
        }

        return $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Cache-Control', 'no-store');
    }

    private function registerHealthRoute(): void
    {
        $handler = function (): Response {
            $dbConfigured = ($this->dbConfig['host'] ?? '') !== ''
                && !str_contains((string) $this->dbConfig['host'], 'YOUR_SUPABASE_PROJECT_REF')
                && ($this->dbConfig['password'] ?? '') !== ''
                && !str_contains((string) $this->dbConfig['password'], 'REPLACE_WITH_');

            return Response::makeSuccess('EduSmart PHP REST API is running.', [
                'service' => $this->appConfig['name'],
                'version' => $this->appConfig['version'],
                'environment' => $this->appConfig['env'],
                'php_version' => PHP_VERSION,
                'extensions' => [
                    'pdo_pgsql' => extension_loaded('pdo_pgsql'),
                    'openssl' => extension_loaded('openssl'),
                    'curl' => extension_loaded('curl'),
                    'fileinfo' => extension_loaded('fileinfo'),
                ],
                'supabase_configured' => $dbConfigured,
            ]);
        };

        $this->router->add('GET', '/api/v1/health', $handler);
        $this->router->add('GET', '/health', $handler);
    }
}
