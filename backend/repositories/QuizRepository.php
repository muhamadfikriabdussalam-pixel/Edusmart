<?php

declare(strict_types=1);

namespace EduSmart\repositories;

use PDO;

/**
 * Data access layer for Quizzes, Questions, Options, Attempts, Answers, and Eco Points.
 */
final class QuizRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{class_id?: string, status?: string, user_id: string, role: string} $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listQuizzes(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['class_id'])) {
            $where[] = 'q.class_id = :class_id';
            $params['class_id'] = $filters['class_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'q.status = :status';
            $params['status'] = $filters['status'];
        }

        $role = $filters['role'];
        $uid = $filters['user_id'];
        if ($role === 'student') {
            $where[] = "q.status = 'published' AND (
                q.class_id IS NULL
                OR EXISTS (
                    SELECT 1 FROM class_members cm
                    WHERE cm.class_id = q.class_id AND cm.user_id = :uid AND cm.membership_role = 'student' AND cm.status = 'active'
                )
            )";
            $params['uid'] = $uid;
        } elseif ($role === 'teacher') {
            $where[] = "(
                q.class_id IS NULL AND (q.status = 'published' OR q.created_by = :uid_owner)
                OR EXISTS (
                    SELECT 1 FROM classes c
                    WHERE c.id = q.class_id AND (
                        c.homeroom_teacher_id = :uid1
                        OR EXISTS (
                            SELECT 1 FROM class_members cm
                            WHERE cm.class_id = c.id AND cm.user_id = :uid2 AND cm.membership_role = 'teacher' AND cm.status = 'active'
                        )
                    )
                )
            )";
            $params['uid_owner'] = $uid;
            $params['uid1'] = $uid;
            $params['uid2'] = $uid;
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM quizzes q {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT q.id, q.class_id, c.class_name, q.title, q.description, q.created_by,
                   u.full_name AS author_name, q.status, q.created_at, q.updated_at,
                   (SELECT COUNT(*)::int FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count
            FROM quizzes q
            LEFT JOIN classes c ON c.id = q.class_id
            LEFT JOIN users u ON u.id = q.created_by
            {$whereSql}
            ORDER BY q.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findQuizById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT q.*, c.class_name, u.full_name AS author_name
            FROM quizzes q
            LEFT JOIN classes c ON c.id = q.class_id
            LEFT JOIN users u ON u.id = q.created_by
            WHERE q.id = :id
            LIMIT 1
        ');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param array<int, array<string, mixed>> $questions
     * @return array<string, mixed>
     */
    public function createQuizWithQuestions(
        ?string $classId,
        string $title,
        ?string $description,
        string $createdBy,
        string $status,
        array $questions
    ): array {
        $qStmt = $this->pdo->prepare('
            INSERT INTO quizzes (class_id, title, description, created_by, status)
            VALUES (:class_id, :title, :description, :created_by, :status)
            RETURNING id
        ');
        $qStmt->execute([
            'class_id' => $classId,
            'title' => $title,
            'description' => $description,
            'created_by' => $createdBy,
            'status' => $status,
        ]);
        $quizId = (string) $qStmt->fetchColumn();

        $insQuestion = $this->pdo->prepare('
            INSERT INTO quiz_questions (quiz_id, question_text, question_type, points)
            VALUES (:quiz_id, :question_text, :question_type, :points)
            RETURNING id
        ');
        $insOption = $this->pdo->prepare('
            INSERT INTO quiz_options (question_id, option_text, is_correct)
            VALUES (:question_id, :option_text, :is_correct)
        ');

        foreach ($questions as $q) {
            $insQuestion->execute([
                'quiz_id' => $quizId,
                'question_text' => $q['question_text'],
                'question_type' => $q['question_type'],
                'points' => $q['points'],
            ]);
            $questionId = (string) $insQuestion->fetchColumn();

            foreach ($q['options'] as $opt) {
                $insOption->execute([
                    'question_id' => $questionId,
                    'option_text' => $opt['option_text'],
                    'is_correct' => !empty($opt['is_correct']) ? 'true' : 'false',
                ]);
            }
        }

        /** @var array<string, mixed> */
        return $this->findQuizById($quizId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listQuestionsWithOptions(string $quizId, bool $includeCorrectFlag): array
    {
        $qStmt = $this->pdo->prepare('
            SELECT id, quiz_id, question_text, question_type, points, created_at
            FROM quiz_questions
            WHERE quiz_id = :quiz_id
            ORDER BY created_at ASC
        ');
        $qStmt->execute(['quiz_id' => $quizId]);
        $questions = $qStmt->fetchAll();

        $cols = $includeCorrectFlag ? 'id, question_id, option_text, is_correct' : 'id, question_id, option_text';
        $optStmt = $this->pdo->prepare("
            SELECT {$cols}
            FROM quiz_options
            WHERE question_id = :question_id
        ");

        foreach ($questions as &$q) {
            $optStmt->execute(['question_id' => $q['id']]);
            $q['options'] = $optStmt->fetchAll();
        }
        unset($q);

        return $questions;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function publishQuiz(string $quizId): ?array
    {
        $stmt = $this->pdo->prepare("
            UPDATE quizzes SET status = 'published'
            WHERE id = :id
            RETURNING id
        ");
        $stmt->execute(['id' => $quizId]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : $this->findQuizById((string) $id);
    }

    /**
     * @return array<string, mixed>
     */
    public function createAttempt(string $quizId, string $userId): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO quiz_attempts (quiz_id, user_id)
            VALUES (:quiz_id, :user_id)
            RETURNING *
        ');
        $stmt->execute(['quiz_id' => $quizId, 'user_id' => $userId]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAttemptById(string $attemptId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT qa.*, q.class_id, q.title AS quiz_title
            FROM quiz_attempts qa
            JOIN quizzes q ON q.id = qa.quiz_id
            WHERE qa.id = :id
            LIMIT 1
        ');
        $stmt->execute(['id' => $attemptId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findQuestionInQuiz(string $questionId, string $quizId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM quiz_questions
            WHERE id = :question_id AND quiz_id = :quiz_id
            LIMIT 1
        ');
        $stmt->execute(['question_id' => $questionId, 'quiz_id' => $quizId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function optionBelongsToQuestion(string $optionId, string $questionId): bool
    {
        $stmt = $this->pdo->prepare('
            SELECT 1 FROM quiz_options WHERE id = :option_id AND question_id = :question_id LIMIT 1
        ');
        $stmt->execute(['option_id' => $optionId, 'question_id' => $questionId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return array<string, mixed>
     */
    public function upsertAnswer(string $attemptId, string $questionId, ?string $selectedOptionId, ?string $answerText): array
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO quiz_answers (attempt_id, question_id, selected_option_id, answer_text)
            VALUES (:attempt_id, :question_id, :selected_option_id, :answer_text)
            ON CONFLICT (attempt_id, question_id)
            DO UPDATE SET selected_option_id = EXCLUDED.selected_option_id, answer_text = EXCLUDED.answer_text
            RETURNING *
        ');
        $stmt->execute([
            'attempt_id' => $attemptId,
            'question_id' => $questionId,
            'selected_option_id' => $selectedOptionId,
            'answer_text' => $answerText,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    /**
     * Grades an attempt strictly on the backend and marks completed_at.
     *
     * @return array<string, mixed>
     */
    public function gradeAndCompleteAttempt(string $attemptId, string $quizId): array
    {
        $questions = $this->listQuestionsWithOptions($quizId, true);
        $ansStmt = $this->pdo->prepare('SELECT * FROM quiz_answers WHERE attempt_id = :attempt_id');
        $ansStmt->execute(['attempt_id' => $attemptId]);
        $answersByQuestion = [];
        foreach ($ansStmt->fetchAll() as $ans) {
            $answersByQuestion[(string) $ans['question_id']] = $ans;
        }

        $totalEarned = 0.0;
        $totalPossible = 0.0;
        $updAns = $this->pdo->prepare('UPDATE quiz_answers SET is_correct = :is_correct WHERE id = :id');

        foreach ($questions as $q) {
            $qId = (string) $q['id'];
            $qPoints = (float) $q['points'];
            $totalPossible += $qPoints;

            $ans = $answersByQuestion[$qId] ?? null;
            if ($ans === null) {
                continue;
            }

            $isCorrect = false;
            if ($q['question_type'] === 'multiple_choice' && !empty($ans['selected_option_id'])) {
                foreach ($q['options'] as $opt) {
                    if ((string) $opt['id'] === (string) $ans['selected_option_id'] && !empty($opt['is_correct'])) {
                        $isCorrect = true;
                        break;
                    }
                }
            } elseif ($q['question_type'] === 'short_answer' && !empty($ans['answer_text'])) {
                $submitted = strtolower(trim((string) $ans['answer_text']));
                foreach ($q['options'] as $opt) {
                    if (!empty($opt['is_correct']) && strtolower(trim((string) $opt['option_text'])) === $submitted) {
                        $isCorrect = true;
                        break;
                    }
                }
            }

            if ($isCorrect) {
                $totalEarned += $qPoints;
            }
            $updAns->execute([
                'id' => $ans['id'],
                'is_correct' => $isCorrect ? 'true' : 'false',
            ]);
        }

        $percentageScore = $totalPossible > 0 ? round(($totalEarned / $totalPossible) * 100, 2) : 0.0;

        $updAttempt = $this->pdo->prepare('
            UPDATE quiz_attempts
            SET score = :score, completed_at = NOW()
            WHERE id = :id
            RETURNING *
        ');
        $updAttempt->execute(['id' => $attemptId, 'score' => $percentageScore]);
        /** @var array<string, mixed> */
        $completed = $updAttempt->fetch();
        $completed['earned_points'] = (int) round($totalEarned);
        $completed['max_points'] = (int) round($totalPossible);
        return $completed;
    }

    public function hasPointsTransaction(string $userId, string $activityType, string $referenceId): bool
    {
        $stmt = $this->pdo->prepare('
            SELECT 1 FROM points_transactions
            WHERE user_id = :user_id AND activity_type = :activity_type AND reference_id = :reference_id
            LIMIT 1
        ');
        $stmt->execute([
            'user_id' => $userId,
            'activity_type' => $activityType,
            'reference_id' => $referenceId,
        ]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return array<string, mixed>
     */
    public function addPointsTransaction(
        string $userId,
        string $activityType,
        ?string $referenceId,
        int $points,
        string $description
    ): array {
        $stmt = $this->pdo->prepare('
            INSERT INTO points_transactions (user_id, activity_type, reference_id, points, description)
            VALUES (:user_id, :activity_type, :reference_id, :points, :description)
            RETURNING *
        ');
        $stmt->execute([
            'user_id' => $userId,
            'activity_type' => $activityType,
            'reference_id' => $referenceId,
            'points' => $points,
            'description' => $description,
        ]);
        /** @var array<string, mixed> */
        return $stmt->fetch();
    }

    public function getPointsBalance(string $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(points), 0)::int FROM points_transactions WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listPointsHistory(string $userId, int $limit, int $offset): array
    {
        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM points_transactions WHERE user_id = :user_id');
        $countStmt->execute(['user_id' => $userId]);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare('
            SELECT id, user_id, activity_type, reference_id, points, description, created_at
            FROM points_transactions
            WHERE user_id = :user_id
            ORDER BY created_at DESC
            LIMIT :limit OFFSET :offset
        ');
        $stmt->bindValue(':user_id', $userId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }
}
