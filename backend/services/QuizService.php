<?php

declare(strict_types=1);

namespace EduSmart\services;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\repositories\ClassRepository;
use EduSmart\repositories\QuizRepository;
use PDO;
use Throwable;

/**
 * Business logic for Quizzes, Attempts, backend score evaluation, and validated Eco Points.
 */
final class QuizService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly QuizRepository $quizzes,
        private readonly ClassRepository $classes,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listQuizzes(array $filters, array $actor, int $limit, int $offset): array
    {
        $filters['user_id'] = $actor['id'];
        $filters['role'] = $actor['role'];
        return $this->quizzes->listQuizzes($filters, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    public function getQuizDetail(string $quizId, array $actor): array
    {
        $quiz = $this->requireQuizReadAccess($quizId, $actor);
        $includeCorrect = in_array($actor['role'], ['admin', 'teacher'], true);
        $questions = $this->quizzes->listQuestionsWithOptions($quizId, $includeCorrect);

        return [
            'quiz' => $quiz,
            'questions' => $questions,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createQuiz(array $input, array $actor, string $ip, string $userAgent): array
    {
        $classId = $input['class_id'] ?? null;
        if ($classId !== null) {
            if (!Crypto::isValidUuid((string) $classId)) {
                throw new HttpException(422, 'Validasi gagal.', ['class_id' => 'Format ID kelas tidak valid.']);
            }
            $cls = $this->classes->findById((string) $classId);
            if ($cls === null) {
                throw new HttpException(404, 'Kelas tidak ditemukan.');
            }
            if ($actor['role'] === 'teacher' && !$this->classes->userHasAccessToClass((string) $classId, (string) $actor['id'], 'teacher')) {
                throw new HttpException(403, 'Anda tidak ditugaskan pada kelas ini.');
            }
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $created = $this->quizzes->createQuizWithQuestions(
                $classId !== null ? (string) $classId : null,
                (string) $input['title'],
                $input['description'] ?? null,
                (string) $actor['id'],
                (string) ($input['status'] ?? 'draft'),
                $input['questions']
            );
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
            (string) $actor['id'],
            'quiz.created',
            'quizzes',
            (string) $created['id'],
            ['class_id' => $classId, 'status' => $created['status']],
            $ip,
            $userAgent
        );

        return [
            'quiz' => $created,
            'questions' => $this->quizzes->listQuestionsWithOptions((string) $created['id'], true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function publishQuiz(string $quizId, array $actor, string $ip, string $userAgent): array
    {
        if (!Crypto::isValidUuid($quizId)) {
            throw new HttpException(400, 'Format ID kuis tidak valid.');
        }
        $quiz = $this->quizzes->findQuizById($quizId);
        if ($quiz === null) {
            throw new HttpException(404, 'Kuis tidak ditemukan.');
        }
        if ($actor['role'] === 'teacher') {
            $classId = $quiz['class_id'] ?? null;
            if ($classId !== null && !$this->classes->userHasAccessToClass((string) $classId, (string) $actor['id'], 'teacher')) {
                throw new HttpException(403, 'Anda tidak berwenang mempublikasikan kuis kelas ini.');
            }
            if ($classId === null && (string) ($quiz['created_by'] ?? '') !== (string) $actor['id']) {
                throw new HttpException(403, 'Anda hanya dapat mempublikasikan kuis umum yang Anda buat.');
            }
        }

        $published = $this->quizzes->publishQuiz($quizId);
        $this->audit->log((string) $actor['id'], 'quiz.published', 'quizzes', $quizId, [], $ip, $userAgent);
        /** @var array<string, mixed> */
        return $published;
    }

    /**
     * @return array<string, mixed>
     */
    public function startAttempt(string $quizId, array $student, string $ip, string $userAgent): array
    {
        $quiz = $this->requireQuizReadAccess($quizId, $student);
        if (($quiz['status'] ?? '') !== 'published') {
            throw new HttpException(409, 'Kuis belum dipublikasikan.');
        }

        $attempt = $this->quizzes->createAttempt($quizId, (string) $student['id']);
        $this->audit->log(
            (string) $student['id'],
            'quiz.attempt_started',
            'quiz_attempts',
            (string) $attempt['id'],
            ['quiz_id' => $quizId],
            $ip,
            $userAgent
        );

        return $attempt;
    }

    /**
     * @return array<string, mixed>
     */
    public function saveAnswer(
        string $attemptId,
        string $questionId,
        ?string $selectedOptionId,
        ?string $answerText,
        array $student
    ): array {
        $attempt = $this->requireOwnPendingAttempt($attemptId, (string) $student['id']);
        $question = $this->quizzes->findQuestionInQuiz($questionId, (string) $attempt['quiz_id']);
        if ($question === null) {
            throw new HttpException(404, 'Pertanyaan tidak ditemukan dalam kuis ini.');
        }

        if ($question['question_type'] === 'multiple_choice') {
            if ($selectedOptionId === null || !Crypto::isValidUuid($selectedOptionId)) {
                throw new HttpException(422, 'Validasi gagal.', ['selected_option_id' => 'Pilihan jawaban wajib dipilih.']);
            }
            if (!$this->quizzes->optionBelongsToQuestion($selectedOptionId, $questionId)) {
                throw new HttpException(422, 'Validasi gagal.', ['selected_option_id' => 'Pilihan jawaban tidak sesuai dengan pertanyaan.']);
            }
        } else {
            if ($answerText === null || trim($answerText) === '') {
                throw new HttpException(422, 'Validasi gagal.', ['answer_text' => 'Jawaban teks wajib diisi.']);
            }
        }

        return $this->quizzes->upsertAnswer($attemptId, $questionId, $selectedOptionId, $answerText);
    }

    /**
     * @return array<string, mixed>
     */
    public function submitAttempt(string $attemptId, array $student, string $ip, string $userAgent): array
    {
        $attempt = $this->requireOwnPendingAttempt($attemptId, (string) $student['id']);
        $userId = (string) $student['id'];

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $completed = $this->quizzes->gradeAndCompleteAttempt($attemptId, (string) $attempt['quiz_id']);
            $earnedPoints = (int) ($completed['earned_points'] ?? 0);
            $pointsAwarded = 0;

            if ($earnedPoints > 0 && !$this->quizzes->hasPointsTransaction($userId, 'quiz_completed', $attemptId)) {
                $this->quizzes->addPointsTransaction(
                    $userId,
                    'quiz_completed',
                    $attemptId,
                    $earnedPoints,
                    'Menyelesaikan kuis: ' . (string) $attempt['quiz_title']
                );
                $pointsAwarded = $earnedPoints;
            }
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
            $userId,
            'quiz.attempt_submitted',
            'quiz_attempts',
            $attemptId,
            ['score' => $completed['score'], 'points_awarded' => $pointsAwarded],
            $ip,
            $userAgent
        );

        $completed['points_awarded'] = $pointsAwarded;
        return $completed;
    }

    public function getPointsBalance(string $userId): int
    {
        return $this->quizzes->getPointsBalance($userId);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listPointsHistory(string $userId, int $limit, int $offset): array
    {
        return $this->quizzes->listPointsHistory($userId, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireQuizReadAccess(string $quizId, array $actor): array
    {
        if (!Crypto::isValidUuid($quizId)) {
            throw new HttpException(400, 'Format ID kuis tidak valid.');
        }
        $quiz = $this->quizzes->findQuizById($quizId);
        if ($quiz === null) {
            throw new HttpException(404, 'Kuis tidak ditemukan.');
        }

        $role = (string) $actor['role'];
        $classId = $quiz['class_id'] ?? null;
        if ($role === 'admin') {
            return $quiz;
        }

        if ($role === 'student') {
            if (($quiz['status'] ?? '') !== 'published') {
                throw new HttpException(403, 'Kuis belum dipublikasikan.');
            }
            if ($classId !== null && !$this->classes->userHasAccessToClass((string) $classId, (string) $actor['id'], 'student')) {
                throw new HttpException(403, 'Anda tidak memiliki akses ke kuis kelas ini.');
            }
            return $quiz;
        }

        if ($classId !== null && !$this->classes->userHasAccessToClass((string) $classId, (string) $actor['id'], 'teacher')) {
            throw new HttpException(403, 'Anda tidak memiliki akses ke kuis kelas ini.');
        }
        return $quiz;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireOwnPendingAttempt(string $attemptId, string $studentId): array
    {
        if (!Crypto::isValidUuid($attemptId)) {
            throw new HttpException(400, 'Format ID percobaan kuis tidak valid.');
        }
        $attempt = $this->quizzes->findAttemptById($attemptId);
        if ($attempt === null) {
            throw new HttpException(404, 'Percobaan kuis tidak ditemukan.');
        }
        if ((string) $attempt['user_id'] !== $studentId) {
            throw new HttpException(403, 'Anda tidak memiliki izin atas percobaan kuis ini.');
        }
        if (!empty($attempt['completed_at'])) {
            throw new HttpException(409, 'Kuis ini sudah diselesaikan.');
        }
        return $attempt;
    }
}
