<?php

declare(strict_types=1);

namespace EduSmart\services;

use DateTimeImmutable;
use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\AssignmentRepository;
use EduSmart\repositories\ClassRepository;
use EduSmart\validators\UploadValidator;
use PDO;
use Throwable;

/**
 * Business logic for Homework, Submissions, Resubmissions, Storage Uploads, Grading, and Feedback.
 */
final class AssignmentService
{
    /**
     * @param array<string, mixed> $uploadConfig
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly AssignmentRepository $assignments,
        private readonly ClassRepository $classes,
        private readonly StorageServiceInterface $storage,
        private readonly AuditLogger $audit,
        private readonly array $uploadConfig
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listAssignments(array $filters, array $actor, int $limit, int $offset): array
    {
        $filters['user_id'] = $actor['id'];
        $filters['role'] = $actor['role'];
        return $this->assignments->listAssignments($filters, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    public function getAssignmentDetail(string $assignmentId, array $actor): array
    {
        $assignment = $this->requireAssignmentWithAccess($assignmentId, $actor);
        if ($actor['role'] === 'student' && ($assignment['status'] ?? '') === 'draft') {
            throw new HttpException(403, 'Tugas belum dipublikasikan.');
        }

        $files = $this->assignments->listAssignmentFiles($assignmentId);
        $mySubmission = $actor['role'] === 'student'
            ? $this->assignments->findSubmissionByAssignmentAndStudent($assignmentId, (string) $actor['id'])
            : null;

        return [
            'assignment' => $assignment,
            'files' => $files,
            'my_submission' => $mySubmission,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createAssignment(array $input, array $teacher, string $ip, string $userAgent): array
    {
        $class = $this->classes->findById((string) $input['class_id']);
        if ($class === null) {
            throw new HttpException(404, 'Kelas tidak ditemukan.');
        }
        if (($class['status'] ?? '') !== 'active') {
            throw new HttpException(422, 'Tidak dapat membuat tugas pada kelas nonaktif.');
        }
        if (!$this->classes->userHasAccessToClass((string) $input['class_id'], (string) $teacher['id'], 'teacher')) {
            throw new HttpException(403, 'Anda tidak ditugaskan pada kelas ini.');
        }

        $input['teacher_id'] = (string) $teacher['id'];
        $created = $this->assignments->create($input);

        $this->audit->log(
            (string) $teacher['id'],
            'assignment.created',
            'assignments',
            (string) $created['id'],
            ['class_id' => $input['class_id'], 'status' => $created['status']],
            $ip,
            $userAgent
        );

        return $created;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function updateAssignment(string $assignmentId, array $fields, array $teacher, string $ip, string $userAgent): array
    {
        $assignment = $this->requireAssignmentWithAccess($assignmentId, $teacher);
        $updated = $this->assignments->update($assignmentId, $fields);

        $this->audit->log(
            (string) $teacher['id'],
            'assignment.updated',
            'assignments',
            $assignmentId,
            ['class_id' => $assignment['class_id']],
            $ip,
            $userAgent
        );

        /** @var array<string, mixed> */
        return $updated;
    }

    /**
     * @return array<string, mixed>
     */
    public function changeStatus(string $assignmentId, string $newStatus, array $teacher, string $ip, string $userAgent): array
    {
        $this->requireAssignmentWithAccess($assignmentId, $teacher);
        $updated = $this->assignments->update($assignmentId, ['status' => $newStatus]);

        $this->audit->log(
            (string) $teacher['id'],
            "assignment.{$newStatus}",
            'assignments',
            $assignmentId,
            [],
            $ip,
            $userAgent
        );

        /** @var array<string, mixed> */
        return $updated;
    }

    /**
     * @param array<string, mixed>|null $file
     * @return array<string, mixed>
     */
    public function uploadAssignmentFile(string $assignmentId, ?array $file, array $teacher, string $ip, string $userAgent): array
    {
        $this->requireAssignmentWithAccess($assignmentId, $teacher);

        $validated = UploadValidator::validateFile(
            $file,
            $this->uploadConfig['allowed_assignment_mimes'] ?? [],
            (int) ($this->uploadConfig['max_document_mb'] ?? 10)
        );

        $objectPath = "{$assignmentId}/{$validated['safe_name']}";
        $storedPath = $this->storage->upload('assignment-files', $objectPath, $validated['tmp_name'], $validated['mime_type']);

        $record = $this->assignments->addAssignmentFile(
            $assignmentId,
            $validated['original_name'],
            $storedPath,
            $validated['mime_type'],
            $validated['size']
        );

        $this->audit->log(
            (string) $teacher['id'],
            'assignment.file_uploaded',
            'assignment_files',
            (string) $record['id'],
            ['assignment_id' => $assignmentId],
            $ip,
            $userAgent
        );

        return $record;
    }

    /**
     * @return array{signed_url: string, expires_in: int, file_name: string}
     */
    public function getAssignmentFileSignedUrl(string $assignmentId, string $fileId, array $actor): array
    {
        if (!Crypto::isValidUuid($fileId)) {
            throw new HttpException(400, 'Format ID berkas tidak valid.');
        }
        $assignment = $this->requireAssignmentWithAccess($assignmentId, $actor);
        if ($actor['role'] === 'student' && ($assignment['status'] ?? '') === 'draft') {
            throw new HttpException(403, 'Tugas belum dipublikasikan.');
        }

        $file = $this->assignments->findAssignmentFile($assignmentId, $fileId);
        if ($file === null) {
            throw new HttpException(404, 'Lampiran tugas tidak ditemukan.');
        }

        $ttl = 300;
        return [
            'signed_url' => $this->storage->createSignedUrl('assignment-files', (string) $file['file_path'], $ttl),
            'expires_in' => $ttl,
            'file_name' => (string) $file['file_name'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function submitAssignment(
        string $assignmentId,
        ?string $submissionText,
        array $student,
        string $ip,
        string $userAgent
    ): array {
        $assignment = $this->requireAssignmentWithAccess($assignmentId, $student);
        if (($assignment['status'] ?? '') !== 'published') {
            throw new HttpException(409, 'Tugas belum dipublikasikan atau sudah ditutup.');
        }

        $textClean = $submissionText !== null ? trim($submissionText) : null;
        if ($textClean === '') {
            $textClean = null;
        }

        $isLate = false;
        if (!empty($assignment['deadline_at'])) {
            $deadline = new DateTimeImmutable((string) $assignment['deadline_at']);
            $isLate = new DateTimeImmutable('now') > $deadline;
        }
        $targetStatus = $isLate ? 'late' : 'submitted';

        $existing = $this->assignments->findSubmissionByAssignmentAndStudent($assignmentId, (string) $student['id']);

        if ($existing !== null) {
            if (($existing['status'] ?? '') !== 'returned' || empty($existing['allow_resubmission'])) {
                throw new HttpException(409, 'Anda sudah mengumpulkan tugas ini.');
            }

            $existingFiles = $this->assignments->listSubmissionFiles((string) $existing['id']);
            $startedTx = !$this->pdo->inTransaction();
            if ($startedTx) {
                $this->pdo->beginTransaction();
            }
            try {
                $updated = $this->assignments->resubmitWithRevision($existing, $existingFiles, $textClean, $targetStatus);
                if ($startedTx) {
                    $this->pdo->commit();
                }
            } catch (Throwable $e) {
                if ($startedTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }

            $this->audit->log(
                (string) $student['id'],
                'submission.resubmitted',
                'submissions',
                (string) $updated['id'],
                ['assignment_id' => $assignmentId, 'version' => $updated['submission_version'], 'status' => $targetStatus],
                $ip,
                $userAgent
            );

            return $updated;
        }

        $created = $this->assignments->createSubmission($assignmentId, (string) $student['id'], $textClean, $targetStatus);

        $this->audit->log(
            (string) $student['id'],
            'submission.created',
            'submissions',
            (string) $created['id'],
            ['assignment_id' => $assignmentId, 'status' => $targetStatus],
            $ip,
            $userAgent
        );

        return $created;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAssignmentSubmissions(string $assignmentId, array $actor): array
    {
        $this->requireAssignmentWithAccess($assignmentId, $actor);
        return $this->assignments->listSubmissionsByAssignment($assignmentId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getSubmissionDetail(string $submissionId, array $actor): array
    {
        $submission = $this->requireSubmissionWithAccess($submissionId, $actor);
        return [
            'submission' => $submission,
            'files' => $this->assignments->listSubmissionFiles($submissionId),
            'revisions' => $this->assignments->listRevisionsBySubmission($submissionId),
            'grade' => $this->assignments->findGradeBySubmission($submissionId),
            'feedback' => $this->assignments->listFeedbackBySubmission($submissionId),
        ];
    }

    /**
     * @param array<string, mixed>|null $file
     * @return array<string, mixed>
     */
    public function uploadSubmissionFile(string $submissionId, ?array $file, array $student, string $ip, string $userAgent): array
    {
        $submission = $this->requireSubmissionWithAccess($submissionId, $student);
        if ((string) $submission['student_id'] !== (string) $student['id']) {
            throw new HttpException(403, 'Anda tidak berhak mengunggah berkas ke pengumpulan ini.');
        }

        $maxFiles = (int) ($this->uploadConfig['max_files_per_submission'] ?? 5);
        $currentFiles = $this->assignments->listSubmissionFiles($submissionId);
        if (count($currentFiles) >= $maxFiles) {
            throw new HttpException(422, 'Validasi gagal.', [
                'file' => "Jumlah maksimal berkas per pengumpulan adalah {$maxFiles} berkas.",
            ]);
        }

        $validated = UploadValidator::validateFile(
            $file,
            $this->uploadConfig['allowed_assignment_mimes'] ?? [],
            (int) ($this->uploadConfig['max_document_mb'] ?? 10)
        );

        $objectPath = "{$submissionId}/{$validated['safe_name']}";
        $storedPath = $this->storage->upload('submission-files', $objectPath, $validated['tmp_name'], $validated['mime_type']);

        $record = $this->assignments->addSubmissionFile(
            $submissionId,
            $validated['original_name'],
            $storedPath,
            $validated['mime_type'],
            $validated['size']
        );

        $this->audit->log(
            (string) $student['id'],
            'submission.file_uploaded',
            'submission_files',
            (string) $record['id'],
            ['submission_id' => $submissionId],
            $ip,
            $userAgent
        );

        return $record;
    }

    /**
     * @return array{signed_url: string, expires_in: int, file_name: string}
     */
    public function getSubmissionFileSignedUrl(string $submissionId, string $fileId, array $actor): array
    {
        if (!Crypto::isValidUuid($fileId)) {
            throw new HttpException(400, 'Format ID berkas tidak valid.');
        }
        $this->requireSubmissionWithAccess($submissionId, $actor);

        $file = $this->assignments->findSubmissionFile($submissionId, $fileId);
        if ($file === null) {
            throw new HttpException(404, 'Berkas pengumpulan tidak ditemukan.');
        }

        $ttl = 300;
        return [
            'signed_url' => $this->storage->createSignedUrl('submission-files', (string) $file['file_path'], $ttl),
            'expires_in' => $ttl,
            'file_name' => (string) $file['file_name'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function gradeSubmission(
        string $submissionId,
        float $score,
        float $maxScore,
        array $teacher,
        string $ip,
        string $userAgent
    ): array {
        $submission = $this->requireSubmissionWithAccess($submissionId, $teacher);
        $grade = $this->assignments->upsertGrade($submissionId, (string) $teacher['id'], $score, $maxScore);

        $this->audit->log(
            (string) $teacher['id'],
            'submission.graded',
            'grades',
            (string) $grade['id'],
            ['submission_id' => $submissionId, 'student_id' => $submission['student_id'], 'score' => $score, 'max_score' => $maxScore],
            $ip,
            $userAgent
        );

        return $grade;
    }

    /**
     * @return array<string, mixed>
     */
    public function addFeedback(
        string $submissionId,
        string $feedbackText,
        array $teacher,
        string $ip,
        string $userAgent
    ): array {
        $this->requireSubmissionWithAccess($submissionId, $teacher);
        $fb = $this->assignments->addFeedback($submissionId, (string) $teacher['id'], $feedbackText);

        $this->audit->log(
            (string) $teacher['id'],
            'submission.feedback_added',
            'feedback',
            (string) $fb['id'],
            ['submission_id' => $submissionId],
            $ip,
            $userAgent
        );

        return $fb;
    }

    /**
     * @return array<string, mixed>
     */
    public function returnSubmission(
        string $submissionId,
        bool $allowResubmission,
        ?string $returnNotes,
        array $teacher,
        string $ip,
        string $userAgent
    ): array {
        $this->requireSubmissionWithAccess($submissionId, $teacher);
        $returned = $this->assignments->returnSubmission($submissionId, (string) $teacher['id'], $allowResubmission, $returnNotes);

        $this->audit->log(
            (string) $teacher['id'],
            'submission.returned',
            'submissions',
            $submissionId,
            ['allow_resubmission' => $allowResubmission],
            $ip,
            $userAgent
        );

        return $returned;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireAssignmentWithAccess(string $assignmentId, array $actor): array
    {
        if (!Crypto::isValidUuid($assignmentId)) {
            throw new HttpException(400, 'Format ID tugas tidak valid.');
        }
        $assignment = $this->assignments->findById($assignmentId);
        if ($assignment === null) {
            throw new HttpException(404, 'Tugas tidak ditemukan.');
        }
        if (!$this->classes->userHasAccessToClass((string) $assignment['class_id'], (string) $actor['id'], (string) $actor['role'])) {
            throw new HttpException(403, 'Anda tidak memiliki izin untuk mengakses tugas kelas ini.');
        }
        return $assignment;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireSubmissionWithAccess(string $submissionId, array $actor): array
    {
        if (!Crypto::isValidUuid($submissionId)) {
            throw new HttpException(400, 'Format ID pengumpulan tidak valid.');
        }
        $submission = $this->assignments->findSubmissionById($submissionId);
        if ($submission === null) {
            throw new HttpException(404, 'Pengumpulan tugas tidak ditemukan.');
        }

        $role = (string) $actor['role'];
        if ($role === 'student') {
            if ((string) $submission['student_id'] !== (string) $actor['id']) {
                throw new HttpException(403, 'Anda hanya dapat mengakses pengumpulan milik Anda sendiri.');
            }
            return $submission;
        }

        if (!$this->classes->userHasAccessToClass((string) $submission['class_id'], (string) $actor['id'], $role)) {
            throw new HttpException(403, 'Anda tidak memiliki izin untuk mengakses pengumpulan kelas ini.');
        }
        return $submission;
    }
}
