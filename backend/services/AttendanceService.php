<?php

declare(strict_types=1);

namespace EduSmart\services;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\FaceEncryption;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\AttendanceRepository;
use EduSmart\repositories\ClassRepository;
use EduSmart\validators\UploadValidator;

/**
 * Business logic for Smart Attendance sessions, manual attendance, face enrollment/recognition, verification, and biometric consents.
 */
final class AttendanceService
{
    /**
     * @param array<string, mixed> $uploadConfig
     */
    public function __construct(
        private readonly AttendanceRepository $attendance,
        private readonly ClassRepository $classes,
        private readonly AuditLogger $audit,
        private readonly ?AiClientInterface $aiClient = null,
        private readonly string $biometricSecret = '',
        private readonly array $uploadConfig = []
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listSessions(array $filters, array $actor, int $limit, int $offset): array
    {
        $filters['user_id'] = $actor['id'];
        $filters['role'] = $actor['role'];
        return $this->attendance->listSessions($filters, $limit, $offset);
    }

    /**
     * @param array{class_id: string, title: string, attendance_date: string} $input
     * @return array<string, mixed>
     */
    public function createSession(array $input, array $teacher, string $ip, string $userAgent): array
    {
        $class = $this->classes->findById($input['class_id']);
        if ($class === null) {
            throw new HttpException(404, 'Kelas tidak ditemukan.');
        }
        if (($class['status'] ?? '') !== 'active') {
            throw new HttpException(422, 'Tidak dapat membuka sesi presensi pada kelas yang nonaktif.');
        }
        if (!$this->classes->userHasAccessToClass($input['class_id'], (string) $teacher['id'], 'teacher')) {
            throw new HttpException(403, 'Anda tidak ditugaskan pada kelas ini.');
        }

        $session = $this->attendance->createSession(
            $input['class_id'],
            (string) $teacher['id'],
            $input['title'],
            $input['attendance_date']
        );

        $this->audit->log(
            (string) $teacher['id'],
            'attendance.session_created',
            'attendance_sessions',
            (string) $session['id'],
            ['class_id' => $input['class_id'], 'attendance_date' => $input['attendance_date']],
            $ip,
            $userAgent
        );

        return $session;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSessionDetail(string $sessionId, array $actor): array
    {
        $session = $this->requireSessionWithAccess($sessionId, $actor);
        $onlyStudentId = $actor['role'] === 'student' ? (string) $actor['id'] : null;
        $records = $this->attendance->listSessionRecords($sessionId, $onlyStudentId);
        $students = $actor['role'] === 'student'
            ? []
            : $this->attendance->listClassActiveStudents((string) $session['class_id']);

        return [
            'session' => $session,
            'students' => $students,
            'records' => $records,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function closeSession(string $sessionId, array $teacher, string $ip, string $userAgent): array
    {
        $session = $this->requireSessionWithAccess($sessionId, $teacher);
        if (($session['status'] ?? '') !== 'open') {
            throw new HttpException(409, 'Sesi presensi sudah ditutup atau dibatalkan.');
        }

        $closed = $this->attendance->closeSession($sessionId);
        if ($closed === null) {
            throw new HttpException(409, 'Gagal menutup sesi presensi.');
        }

        $this->audit->log(
            (string) $teacher['id'],
            'attendance.session_closed',
            'attendance_sessions',
            $sessionId,
            [],
            $ip,
            $userAgent
        );

        return $closed;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listSessionRecords(string $sessionId, array $actor): array
    {
        $this->requireSessionWithAccess($sessionId, $actor);
        $onlyStudentId = $actor['role'] === 'student' ? (string) $actor['id'] : null;
        return $this->attendance->listSessionRecords($sessionId, $onlyStudentId);
    }

    /**
     * @param array{student_id: string, attendance_status: string, notes: ?string} $input
     * @return array<string, mixed>
     */
    public function recordManual(string $sessionId, array $input, array $teacher, string $ip, string $userAgent): array
    {
        $session = $this->requireSessionWithAccess($sessionId, $teacher);
        if (($session['status'] ?? '') !== 'open') {
            throw new HttpException(409, 'Sesi presensi tidak dalam status open.');
        }

        $classId = (string) $session['class_id'];
        if (!$this->attendance->isStudentActiveInClass($classId, $input['student_id'])) {
            throw new HttpException(422, 'Validasi gagal.', [
                'student_id' => 'Siswa tidak terdaftar aktif pada kelas ini.',
            ]);
        }

        $existing = $this->attendance->findRecordBySessionAndStudent($sessionId, $input['student_id']);
        if ($existing !== null) {
            throw new HttpException(409, 'Presensi siswa pada sesi ini sudah tercatat. Gunakan koreksi presensi untuk mengubah status.');
        }

        $record = $this->attendance->createManualRecord(
            $sessionId,
            $input['student_id'],
            $input['attendance_status'],
            (string) $teacher['id'],
            $input['notes']
        );

        $this->audit->log(
            (string) $teacher['id'],
            'attendance.manual_recorded',
            'attendance_records',
            (string) $record['id'],
            ['session_id' => $sessionId, 'student_id' => $input['student_id'], 'status' => $input['attendance_status']],
            $ip,
            $userAgent
        );

        return $record;
    }

    /**
     * @param array{verification_status: string, attendance_status: ?string, notes: ?string} $input
     * @return array<string, mixed>
     */
    public function verifyRecord(string $recordId, array $input, array $teacher, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($recordId)) {
            throw new HttpException(400, 'Format ID catatan presensi tidak valid.');
        }
        $existing = $this->attendance->findRecordById($recordId);
        if ($existing === null) {
            throw new HttpException(404, 'Catatan presensi tidak ditemukan.');
        }
        if (!$this->classes->userHasAccessToClass((string) $existing['class_id'], (string) $teacher['id'], 'teacher')) {
            throw new HttpException(403, 'Anda tidak berwenang memverifikasi presensi kelas ini.');
        }

        $updated = $this->attendance->updateVerification(
            $recordId,
            $input['verification_status'],
            (string) $teacher['id'],
            $input['attendance_status'],
            $input['notes']
        );

        $this->audit->log(
            (string) $teacher['id'],
            'attendance.record_verified',
            'attendance_records',
            $recordId,
            [
                'verification_status' => $input['verification_status'],
                'previous_status' => $existing['attendance_status'],
                'new_status' => $updated['attendance_status'] ?? $existing['attendance_status'],
            ],
            $ip,
            $userAgent
        );

        /** @var array<string, mixed> */
        return $updated;
    }

    /**
     * @param array{attendance_status: string, notes: ?string} $input
     * @return array<string, mixed>
     */
    public function correctRecord(string $recordId, array $input, array $teacher, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($recordId)) {
            throw new HttpException(400, 'Format ID catatan presensi tidak valid.');
        }
        $existing = $this->attendance->findRecordById($recordId);
        if ($existing === null) {
            throw new HttpException(404, 'Catatan presensi tidak ditemukan.');
        }
        if (!$this->classes->userHasAccessToClass((string) $existing['class_id'], (string) $teacher['id'], 'teacher')) {
            throw new HttpException(403, 'Anda tidak berwenang mengoreksi presensi kelas ini.');
        }

        $updated = $this->attendance->correctRecord(
            $recordId,
            $input['attendance_status'],
            (string) $teacher['id'],
            $input['notes']
        );

        $this->audit->log(
            (string) $teacher['id'],
            'attendance.record_corrected',
            'attendance_records',
            $recordId,
            [
                'previous_status' => $existing['attendance_status'],
                'new_status' => $input['attendance_status'],
            ],
            $ip,
            $userAgent
        );

        /** @var array<string, mixed> */
        return $updated;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listHistory(array $filters, array $actor, int $limit, int $offset): array
    {
        $filters['user_id'] = $actor['id'];
        $filters['role'] = $actor['role'];
        return $this->attendance->listHistory($filters, $limit, $offset);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getMyConsent(string $studentId): ?array
    {
        return $this->attendance->findLatestConsentForStudent($studentId);
    }

    /**
     * @param array{student_id: ?string, consent_source: string, guardian_name: ?string, policy_version: string} $input
     * @return array<string, mixed>
     */
    public function grantConsent(array $input, array $actor, string $ip, string $userAgent): array
    {
        $targetStudentId = $actor['role'] === 'student'
            ? (string) $actor['id']
            : (string) ($input['student_id'] ?? '');

        if ($targetStudentId === '') {
            throw new HttpException(422, 'Validasi gagal.', ['student_id' => 'ID siswa wajib diisi.']);
        }

        $consent = $this->attendance->grantConsent(
            $targetStudentId,
            $input['consent_source'],
            $input['guardian_name'],
            $input['policy_version'],
            (string) $actor['id']
        );

        $this->audit->log(
            (string) $actor['id'],
            'biometric.consent_granted',
            'biometric_consents',
            (string) $consent['id'],
            ['student_id' => $targetStudentId, 'source' => $input['consent_source']],
            $ip,
            $userAgent
        );

        return $consent;
    }

    public function withdrawConsent(string $studentId, ?string $reason, string $actorId, string $ip, string $userAgent): bool
    {
        $withdrawn = $this->attendance->withdrawConsentAndRevokeEmbeddings($studentId, $reason);

        $this->audit->log(
            $actorId,
            'biometric.consent_withdrawn',
            'users',
            $studentId,
            ['had_active_consent' => $withdrawn],
            $ip,
            $userAgent
        );

        return $withdrawn;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listMyFaceEmbeddings(string $studentId): array
    {
        return $this->attendance->listMyFaceEmbeddingMetadata($studentId);
    }

    /**
     * Enrolls a student's face template ONLY after verifying active granted biometric consent.
     *
     * @param array<string, mixed>|null $file
     * @return array<string, mixed>
     */
    public function enrollFace(
        string $targetStudentId,
        ?array $file,
        array $actor,
        string $ip,
        string $userAgent
    ): array {
        if ($this->aiClient === null) {
            throw new HttpException(503, 'Layanan AI Face Recognition belum dikonfigurasi.');
        }
        if ($actor['role'] === 'student') {
            $targetStudentId = (string) $actor['id'];
        }
        if (!Crypto::isValidUuid($targetStudentId)) {
            throw new HttpException(422, 'Validasi gagal.', ['student_id' => 'Format ID siswa tidak valid.']);
        }

        $latestConsent = $this->attendance->findLatestConsentForStudent($targetStudentId);
        if ($latestConsent === null || ($latestConsent['consent_status'] ?? '') !== 'granted') {
            throw new HttpException(403, 'Persetujuan biometrik aktif wajib diberikan sebelum enrollment wajah.');
        }

        $allowedMimes = (array) ($this->uploadConfig['allowed_image_mimes'] ?? ['image/jpeg', 'image/png']);
        $maxMb = (int) ($this->uploadConfig['max_image_mb'] ?? 5);
        $validated = UploadValidator::validateFile($file, $allowedMimes, $maxMb);

        $aiResult = $this->aiClient->enrollFace(
            $validated['tmp_name'],
            $validated['mime_type'],
            $validated['safe_name']
        );
        if (empty($aiResult['success']) || empty($aiResult['embedding']) || !is_array($aiResult['embedding'])) {
            throw new HttpException(422, (string) ($aiResult['error'] ?? 'Wajah tidak dapat diproses untuk enrollment.'));
        }

        $vector = array_map(static fn (mixed $v): float => (float) $v, $aiResult['embedding']);
        $encrypted = FaceEncryption::encryptEmbedding($vector, $this->biometricSecret);

        $saved = $this->attendance->upsertFaceEmbedding(
            $targetStudentId,
            (string) $latestConsent['id'],
            null,
            (string) ($aiResult['model_version'] ?? 'unknown'),
            $encrypted,
            (int) ($aiResult['embedding_dim'] ?? count($vector)),
            null,
            isset($aiResult['quality_score']) ? (float) $aiResult['quality_score'] : null,
            (string) $actor['id']
        );

        $this->audit->log(
            (string) $actor['id'],
            'biometric.face_enrolled',
            'face_embeddings',
            (string) $saved['id'],
            ['student_id' => $targetStudentId, 'model_version' => $saved['model_version']],
            $ip,
            $userAgent
        );

        return $saved;
    }

    /**
     * Evaluates a classroom camera frame against consented active templates in the class.
     * Always requires teacher confirmation before saving an attendance record.
     *
     * @param array<string, mixed>|null $file
     * @return array<string, mixed>
     */
    public function recognizeSessionFace(
        string $sessionId,
        ?array $file,
        array $teacher,
        string $ip,
        string $userAgent
    ): array {
        if ($this->aiClient === null) {
            throw new HttpException(503, 'Layanan AI Face Recognition belum dikonfigurasi.');
        }

        $session = $this->requireSessionWithAccess($sessionId, $teacher);
        if (($session['status'] ?? '') !== 'open') {
            throw new HttpException(409, 'Sesi presensi sudah ditutup.');
        }

        $allowedMimes = (array) ($this->uploadConfig['allowed_image_mimes'] ?? ['image/jpeg', 'image/png']);
        $maxMb = (int) ($this->uploadConfig['max_image_mb'] ?? 5);
        $validated = UploadValidator::validateFile($file, $allowedMimes, $maxMb);

        $rows = $this->attendance->listConsentedClassEmbeddings((string) $session['class_id']);
        $candidates = [];
        foreach ($rows as $row) {
            $vec = FaceEncryption::decryptEmbedding((string) $row['embedding_encrypted'], $this->biometricSecret);
            $candidates[] = [
                'student_id' => (string) $row['student_id'],
                'student_name' => (string) $row['student_name'],
                'embedding' => $vec,
            ];
        }

        $aiResult = $this->aiClient->recognizeFace(
            $validated['tmp_name'],
            $validated['mime_type'],
            $validated['safe_name'],
            $candidates
        );
        $aiResult['requires_teacher_verification'] = true;
        $aiResult['consented_templates_count'] = count($candidates);

        $this->audit->log(
            (string) $teacher['id'],
            'attendance.face_scanned',
            'attendance_sessions',
            $sessionId,
            [
                'match_status' => $aiResult['match_status'] ?? 'unknown',
                'confidence_score' => $aiResult['confidence_score'] ?? 0,
            ],
            $ip,
            $userAgent
        );

        return $aiResult;
    }

    /**
     * Records attendance after explicit Teacher Verification of a face recognition scan.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function confirmFaceRecord(
        string $sessionId,
        array $input,
        array $teacher,
        string $ip,
        string $userAgent
    ): array {
        $session = $this->requireSessionWithAccess($sessionId, $teacher);
        if (($session['status'] ?? '') !== 'open') {
            throw new HttpException(409, 'Sesi presensi sudah ditutup.');
        }

        $studentId = (string) ($input['student_id'] ?? '');
        if (!Crypto::isValidUuid($studentId)) {
            throw new HttpException(422, 'Validasi gagal.', ['student_id' => 'Format ID siswa tidak valid.']);
        }
        if (!$this->classes->userHasAccessToClass((string) $session['class_id'], $studentId, 'student')) {
            throw new HttpException(422, 'Siswa bukan anggota aktif pada kelas sesi presensi ini.');
        }

        if ($this->attendance->findRecordBySessionAndStudent($sessionId, $studentId) !== null) {
            throw new HttpException(409, 'Presensi untuk siswa ini pada sesi tersebut sudah tercatat.');
        }

        $status = (string) ($input['attendance_status'] ?? 'present');
        if (!in_array($status, ['present', 'late', 'absent', 'excused', 'sick'], true)) {
            throw new HttpException(422, 'Validasi gagal.', ['attendance_status' => 'Status presensi tidak valid.']);
        }

        $confidence = isset($input['confidence_score']) ? (float) $input['confidence_score'] : null;
        if ($confidence !== null && ($confidence < 0.0 || $confidence > 1.0)) {
            throw new HttpException(422, 'Validasi gagal.', ['confidence_score' => 'Confidence score harus 0..1.']);
        }

        $record = $this->attendance->createFaceVerifiedRecord(
            $sessionId,
            $studentId,
            $status,
            $confidence,
            null,
            (string) $teacher['id'],
            isset($input['notes']) ? trim((string) $input['notes']) : null
        );

        $this->audit->log(
            (string) $teacher['id'],
            'attendance.face_confirmed',
            'attendance_records',
            (string) $record['id'],
            ['session_id' => $sessionId, 'student_id' => $studentId, 'status' => $status],
            $ip,
            $userAgent
        );

        return $record;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireSessionWithAccess(string $sessionId, array $actor): array
    {
        if (!Crypto::isValidUuid($sessionId)) {
            throw new HttpException(400, 'Format ID sesi presensi tidak valid.');
        }
        $session = $this->attendance->findSessionById($sessionId);
        if ($session === null) {
            throw new HttpException(404, 'Sesi presensi tidak ditemukan.');
        }
        if (!$this->classes->userHasAccessToClass((string) $session['class_id'], (string) $actor['id'], (string) $actor['role'])) {
            throw new HttpException(403, 'Anda tidak memiliki izin untuk mengakses sesi presensi kelas ini.');
        }
        return $session;
    }
}
