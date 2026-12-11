<?php

declare(strict_types=1);

use EduSmart\helpers\Crypto;
use EduSmart\helpers\EnvLoader;
use EduSmart\helpers\FaceEncryption;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\AiClientInterface;
use EduSmart\services\Database;
use EduSmart\services\Kernel;
use EduSmart\services\StorageServiceInterface;
use PHPUnit\Framework\TestCase;

final class AiModulesTest extends TestCase
{
    private PDO $pdo;
    private Kernel $kernel;
    private string $tmpImage;

    protected function setUp(): void
    {
        $rootDir = dirname(__DIR__, 2);
        EnvLoader::load($rootDir . '/backend/.env');
        $appConfig = require $rootDir . '/backend/config/app.php';
        $dbConfig = require $rootDir . '/backend/config/database.php';

        Database::reset();
        $this->pdo = Database::connect($dbConfig);
        $this->pdo->beginTransaction();

        // Create temporary 1x1 PNG file for upload tests
        $this->tmpImage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'edusmart_ai_test_' . uniqid() . '.png';
        file_put_contents(
            $this->tmpImage,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
        );

        $mockStorage = new class implements StorageServiceInterface {
            /** @var array<int, string> */
            public array $uploadedPaths = [];
            public function upload(string $bucket, string $objectPath, string $localFilePath, string $mimeType): string
            {
                $this->uploadedPaths[] = $bucket . '/' . $objectPath;
                return $objectPath;
            }
            public function createSignedUrl(string $bucket, string $objectPath, int $expiresInSeconds = 300): string
            {
                return 'https://signed.example.test/' . $bucket . '/' . $objectPath;
            }
            public function delete(string $bucket, string $objectPath): void
            {
            }
        };

        $mockAi = new class implements AiClientInterface {
            public bool $returnUncertainEcolens = false;
            public function classifyEcolens(string $filePath, string $mimeType, string $originalName): array
            {
                if ($this->returnUncertainEcolens) {
                    return [
                        'processing_status' => 'completed',
                        'predicted_label' => 'unknown',
                        'raw_top_label' => 'plastic',
                        'confidence_score' => 0.31,
                        'is_uncertain' => true,
                        'threshold' => 0.55,
                        'warning' => 'Tingkat keyakinan rendah.',
                        'model_version' => '1.0.0-mobilenetv2-trashnet',
                    ];
                }
                return [
                    'processing_status' => 'completed',
                    'predicted_label' => 'plastic',
                    'raw_top_label' => 'plastic',
                    'confidence_score' => 0.942,
                    'is_uncertain' => false,
                    'threshold' => 0.55,
                    'model_version' => '1.0.0-mobilenetv2-trashnet',
                    'top_candidates' => [['label' => 'plastic', 'confidence' => 0.942]],
                ];
            }
            public function enrollFace(string $filePath, string $mimeType, string $originalName): array
            {
                return [
                    'success' => true,
                    'face_detected' => true,
                    'face_count' => 1,
                    'quality_score' => 0.88,
                    'model_version' => 'facenet-vggface2-inceptionresnetv1-v1',
                    'embedding_dim' => 4,
                    'embedding' => [0.5, 0.5, 0.5, 0.5],
                ];
            }
            public function recognizeFace(string $filePath, string $mimeType, string $originalName, array $candidates): array
            {
                $first = $candidates[0] ?? null;
                return [
                    'status' => 'completed',
                    'match_status' => $first ? 'match' : 'unknown',
                    'matched_student_id' => $first['student_id'] ?? null,
                    'matched_student_name' => $first['student_name'] ?? null,
                    'confidence_score' => $first ? 0.91 : 0.0,
                    'requires_teacher_verification' => true,
                    'model_version' => 'facenet-vggface2-inceptionresnetv1-v1',
                    'candidates' => $first ? [['student_id' => $first['student_id'], 'similarity' => 0.91]] : [],
                ];
            }
            public function indexKnowledgeDocument(string $documentId): array
            {
                return ['document_id' => $documentId, 'chunks_indexed' => 2, 'embedding_model' => 'local-hash-768-v1'];
            }
            public function askAssistant(string $question, array $history, ?array $ecolensContext = null, int $topK = 4): array
            {
                if (str_contains(strtolower($question), 'piala dunia')) {
                    return [
                        'answer_text' => 'Informasi tidak ditemukan pada Knowledge Base EduSmart.',
                        'references_data' => [],
                        'model_name' => 'edusmart-extractive-fallback-v1',
                        'insufficient_context' => true,
                        'latency_ms' => 4.2,
                    ];
                }
                return [
                    'answer_text' => 'Plastik PET (#1) perlu dikosongkan dan dibilas sebelum masuk Bank Sampah.',
                    'references_data' => [['document_id' => 'doc-seed', 'title' => 'Panduan Pemilahan 3R']],
                    'model_name' => 'gemini-2.5-flash',
                    'insufficient_context' => false,
                    'latency_ms' => 12.5,
                ];
            }
        };

        $this->kernel = new Kernel($appConfig, $dbConfig, $this->pdo, false, $mockStorage, $mockAi);
    }

    protected function tearDown(): void
    {
        if (is_file($this->tmpImage)) {
            @unlink($this->tmpImage);
        }
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private function dispatch(
        string $method,
        string $path,
        array $body = [],
        ?string $token = null,
        array $files = []
    ): array {
        $headers = [];
        if ($token !== null) {
            $headers['authorization'] = 'Bearer ' . $token;
        }
        $raw = $body !== [] ? json_encode($body, JSON_THROW_ON_ERROR) : '';
        $req = new Request($method, $path, [], $headers, $raw, '127.0.0.1', 'PHPUnit', $files);
        $res = $this->kernel->handle($req);
        return [
            'status' => $res->statusCode,
            'body' => $res->payload,
        ];
    }

    private function createUserAndLogin(string $role, string $email, string $name): array
    {
        $idStmt = $this->pdo->prepare("
            INSERT INTO users (full_name, email, password_hash, role, status, must_change_password)
            VALUES (:name, :email, :hash, :role, 'active', false)
            RETURNING id
        ");
        $idStmt->execute([
            'name' => $name,
            'email' => $email,
            'hash' => Crypto::hashPassword('Secret123!'),
            'role' => $role,
        ]);
        $uid = (string) $idStmt->fetchColumn();

        $login = $this->dispatch('POST', '/api/v1/auth/login', ['email' => $email, 'password' => 'Secret123!']);
        return ['id' => $uid, 'token' => (string) $login['body']['data']['access_token']];
    }

    public function testFaceBiometricConsentEnrollmentRecognitionAndWithdrawal(): void
    {
        $admin = $this->createUserAndLogin('admin', 'adm-ai@test.local', 'Admin AI');
        $teacher = $this->createUserAndLogin('teacher', 'guru-ai@test.local', 'Guru AI');
        $student = $this->createUserAndLogin('student', 'siswa-ai@test.local', 'Siswa AI');

        // Seed active class + members + attendance session
        $classId = (string) $this->pdo->query("
            INSERT INTO classes (class_name, grade_level, academic_year, homeroom_teacher_id, status)
            VALUES ('XI IPA AI', '11', '2026/2027', '{$teacher['id']}', 'active')
            RETURNING id
        ")->fetchColumn();
        $this->pdo->exec("
            INSERT INTO class_members (class_id, user_id, membership_role, status)
            VALUES ('{$classId}', '{$teacher['id']}', 'teacher', 'active'),
                   ('{$classId}', '{$student['id']}', 'student', 'active')
        ");

        $upload = ['file' => ['tmp_name' => $this->tmpImage, 'name' => 'face.png', 'size' => filesize($this->tmpImage), 'error' => UPLOAD_ERR_OK]];

        // 1. Face enrollment without consent MUST be blocked (403)
        $noConsent = $this->dispatch('POST', '/api/v1/attendance/face/enroll', [], $student['token'], $upload);
        $this->assertSame(403, $noConsent['status']);

        // 2. Grant consent -> enroll face -> encrypted embedding saved
        $grant = $this->dispatch('POST', '/api/v1/attendance/consents', ['consent_source' => 'student', 'policy_version' => '1.0'], $student['token']);
        $this->assertSame(201, $grant['status']);

        $enrolled = $this->dispatch('POST', '/api/v1/attendance/face/enroll', [], $student['token'], $upload);
        $this->assertSame(201, $enrolled['status']);
        $this->assertArrayNotHasKey('embedding_encrypted', $enrolled['body']['data']);

        // Open attendance session & run face scan -> requires_teacher_verification = true, no record auto-written
        $sess = $this->dispatch('POST', '/api/v1/attendance/sessions', [
            'class_id' => $classId,
            'title' => 'Sesi Face AI',
            'attendance_date' => '2026-12-11',
        ], $teacher['token']);
        $sessId = (string) $sess['body']['data']['id'];

        $rec = $this->dispatch('POST', "/api/v1/attendance/sessions/{$sessId}/recognize", [], $teacher['token'], $upload);
        $this->assertSame(200, $rec['status']);
        $this->assertSame('match', $rec['body']['data']['match_status']);
        $this->assertSame($student['id'], $rec['body']['data']['matched_student_id']);
        $this->assertTrue($rec['body']['data']['requires_teacher_verification']);

        $countBefore = (int) $this->pdo->query("SELECT COUNT(*) FROM attendance_records WHERE session_id = '{$sessId}'")->fetchColumn();
        $this->assertSame(0, $countBefore);

        // Teacher confirms matched identity -> saved as face + verified
        $confirm = $this->dispatch('POST', "/api/v1/attendance/sessions/{$sessId}/records/face-confirm", [
            'student_id' => $student['id'],
            'attendance_status' => 'present',
            'confidence_score' => 0.91,
        ], $teacher['token']);
        $this->assertSame(201, $confirm['status']);
        $this->assertSame('face', $confirm['body']['data']['attendance_method']);
        $this->assertSame('verified', $confirm['body']['data']['verification_status']);

        // Withdraw consent -> active embeddings revoked automatically
        $wd = $this->dispatch('POST', '/api/v1/attendance/consents/withdraw', ['student_id' => $student['id']], $student['token']);
        $this->assertSame(200, $wd['status']);
        $activeCount = (int) $this->pdo->query("SELECT COUNT(*) FROM face_embeddings WHERE student_id = '{$student['id']}' AND status = 'active'")->fetchColumn();
        $this->assertSame(0, $activeCount);

        // Verify FaceEncryption roundtrip
        $enc = FaceEncryption::encryptEmbedding([0.1, 0.2, 0.3], 'test-secret-key');
        $dec = FaceEncryption::decryptEmbedding($enc, 'test-secret-key');
        $this->assertEqualsWithDelta([0.1, 0.2, 0.3], $dec, 0.0001);
        $this->assertNotEmpty($admin['token']);
    }

    public function testEcolensAssistantAndAiGovernanceFlows(): void
    {
        $admin = $this->createUserAndLogin('admin', 'adm-eco@test.local', 'Admin Eco');
        $s1 = $this->createUserAndLogin('student', 's1-eco@test.local', 'Siswa Satu');
        $s2 = $this->createUserAndLogin('student', 's2-eco@test.local', 'Siswa Dua');

        $upload = ['file' => ['tmp_name' => $this->tmpImage, 'name' => 'bottle.png', 'size' => filesize($this->tmpImage), 'error' => UPLOAD_ERR_OK]];

        // 1. EcoLens analyze & knowledge enrichment
        $analyze = $this->dispatch('POST', '/api/v1/ecolens/analyze', [], $s1['token'], $upload);
        $this->assertSame(201, $analyze['status']);
        $scanId = (string) $analyze['body']['data']['id'];
        $this->assertSame('plastic', $analyze['body']['data']['predicted_label']);
        $this->assertNotEmpty($analyze['body']['data']['result_data']['knowledge']);

        // Signed URL access strictly enforced per owner
        $urlOk = $this->dispatch('GET', "/api/v1/ecolens/history/{$scanId}/image-url", [], $s1['token']);
        $this->assertSame(200, $urlOk['status']);
        $urlDenied = $this->dispatch('GET', "/api/v1/ecolens/history/{$scanId}/image-url", [], $s2['token']);
        $this->assertSame(403, $urlDenied['status']);

        // 2. Assistant conversation + ownership isolation (even Admin cannot read s1's private chat)
        $conv = $this->dispatch('POST', '/api/v1/assistant/conversations', [
            'title' => 'Tanya Botol Plastik',
            'related_ecolens_id' => $scanId,
        ], $s1['token']);
        $this->assertSame(201, $conv['status']);
        $convId = (string) $conv['body']['data']['id'];

        $msg = $this->dispatch('POST', "/api/v1/assistant/conversations/{$convId}/messages", [
            'message_text' => 'Bagaimana mengelola botol PET?',
        ], $s1['token']);
        $this->assertSame(201, $msg['status']);
        $this->assertNotEmpty($msg['body']['data']['assistant_message']['references_data']);

        $adminSpy = $this->dispatch('GET', "/api/v1/assistant/conversations/{$convId}", [], $admin['token']);
        $this->assertSame(403, $adminSpy['status']);

        // 3. Feedback + KB governance + Model Registry approval
        $fb = $this->dispatch('POST', '/api/v1/ai-feedback', [
            'module_name' => 'ecolens',
            'reference_id' => $scanId,
            'feedback_type' => 'label_correction',
            'corrected_output' => ['label' => 'glass'],
            'notes' => 'Sebenarnya botol kaca bening',
        ], $s1['token']);
        $this->assertSame(201, $fb['status']);
        $fbId = (string) $fb['body']['data']['id'];

        $review = $this->dispatch('PATCH', "/api/v1/ai-feedback/{$fbId}/review", [
            'review_status' => 'approved',
            'review_notes' => 'Divalidasi Admin untuk kurasi batch berikutnya.',
        ], $admin['token']);
        $this->assertSame(200, $review['status']);

        $kbCreate = $this->dispatch('POST', '/api/v1/knowledge-documents', [
            'title' => 'Panduan Kompos Uji',
            'source_name' => 'EduSmart Lab',
            'license' => 'CC BY 4.0',
            'category' => 'Waste Management',
            'raw_content' => 'Kompos mengolah sampah daun kering menjadi pupuk.',
        ], $admin['token']);
        $this->assertSame(201, $kbCreate['status']);
        $docId = (string) $kbCreate['body']['data']['id'];

        // Student cannot approve KB doc
        $kbForbid = $this->dispatch('PATCH', "/api/v1/knowledge-documents/{$docId}/status", ['validation_status' => 'approved'], $s1['token']);
        $this->assertSame(403, $kbForbid['status']);

        $kbApprove = $this->dispatch('PATCH', "/api/v1/knowledge-documents/{$docId}/status", ['validation_status' => 'approved'], $admin['token']);
        $this->assertSame(200, $kbApprove['status']);

        $modelReg = $this->dispatch('POST', '/api/v1/ai-models', [
            'module_name' => 'ecolens',
            'model_name' => 'EcoLens MobileNetV2 Test',
            'model_version' => '9.9.9-test',
            'architecture' => 'MobileNetV2',
            'deployment_status' => 'candidate',
        ], $admin['token']);
        $this->assertSame(201, $modelReg['status']);
        $modelId = (string) $modelReg['body']['data']['id'];

        $modelPromote = $this->dispatch('PATCH', "/api/v1/ai-models/{$modelId}/status", ['deployment_status' => 'active'], $admin['token']);
        $this->assertSame(200, $modelPromote['status']);
        $this->assertSame('active', $modelPromote['body']['data']['deployment_status']);
    }
}
