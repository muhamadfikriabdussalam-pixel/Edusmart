<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\QuizService;

/**
 * HTTP controller for /api/v1/quizzes/*, /api/v1/quiz-attempts/*, and /api/v1/points/*.
 */
final class QuizController
{
    public function __construct(private readonly QuizService $quizzes)
    {
    }

    public function index(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $filters = [];

        $classId = trim((string) $request->queryParam('class_id', ''));
        if ($classId !== '') {
            if (!Crypto::isValidUuid($classId)) {
                throw new HttpException(400, 'Format class_id tidak valid.');
            }
            $filters['class_id'] = $classId;
        }
        $status = trim((string) $request->queryParam('status', ''));
        if (in_array($status, ['draft', 'published', 'closed'], true)) {
            $filters['status'] = $status;
        }

        $res = $this->quizzes->listQuizzes($filters, (array) $request->user(), $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Daftar kuis berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }

    public function show(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $detail = $this->quizzes->getQuizDetail($id, (array) $request->user());
        return Response::makeSuccess('Detail kuis berhasil diambil.', $detail);
    }

    public function store(Request $request): Response
    {
        $body = $request->json();
        $errors = [];

        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) {
            $errors['title'] = 'Judul kuis wajib diisi (maksimal 200 karakter).';
        }
        $status = trim((string) ($body['status'] ?? 'draft'));
        if (!in_array($status, ['draft', 'published'], true)) {
            $errors['status'] = 'Status awal kuis harus draft atau published.';
        }

        $questions = $body['questions'] ?? [];
        if (!is_array($questions) || $questions === []) {
            $errors['questions'] = 'Minimal harus ada 1 pertanyaan.';
        } else {
            foreach ($questions as $idx => &$q) {
                if (!is_array($q)) {
                    $errors["questions.{$idx}"] = 'Format pertanyaan tidak valid.';
                    continue;
                }
                $qText = trim((string) ($q['question_text'] ?? ''));
                $qType = trim((string) ($q['question_type'] ?? 'multiple_choice'));
                $qPoints = isset($q['points']) ? (int) $q['points'] : 10;
                $opts = $q['options'] ?? [];

                if ($qText === '') {
                    $errors["questions.{$idx}.question_text"] = 'Teks pertanyaan wajib diisi.';
                }
                if (!in_array($qType, ['multiple_choice', 'short_answer'], true)) {
                    $errors["questions.{$idx}.question_type"] = 'Tipe pertanyaan harus multiple_choice atau short_answer.';
                }
                if ($qPoints < 0) {
                    $errors["questions.{$idx}.points"] = 'Bobot pertanyaan harus >= 0.';
                }
                if ($qType === 'multiple_choice' && (!is_array($opts) || count($opts) < 2)) {
                    $errors["questions.{$idx}.options"] = 'Pilihan ganda minimal memiliki 2 opsi.';
                }

                $cleanOpts = [];
                if (is_array($opts)) {
                    foreach ($opts as $opt) {
                        if (is_array($opt) && trim((string) ($opt['option_text'] ?? '')) !== '') {
                            $cleanOpts[] = [
                                'option_text' => trim((string) $opt['option_text']),
                                'is_correct' => !empty($opt['is_correct']),
                            ];
                        }
                    }
                }
                $q = [
                    'question_text' => $qText,
                    'question_type' => $qType,
                    'points' => $qPoints,
                    'options' => $cleanOpts,
                ];
            }
            unset($q);
        }

        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }

        $classIdRaw = isset($body['class_id']) ? trim((string) $body['class_id']) : '';
        $created = $this->quizzes->createQuiz([
            'class_id' => $classIdRaw === '' ? null : $classIdRaw,
            'title' => $title,
            'description' => isset($body['description']) ? trim((string) $body['description']) : null,
            'status' => $status,
            'questions' => $questions,
        ], (array) $request->user(), $request->ipAddress, $request->userAgent);

        return Response::makeSuccess('Kuis berhasil dibuat.', $created, null, 201);
    }

    public function publish(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $published = $this->quizzes->publishQuiz($id, (array) $request->user(), $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Kuis berhasil dipublikasikan.', $published);
    }

    public function startAttempt(Request $request): Response
    {
        $quizId = (string) $request->routeParam('id');
        $attempt = $this->quizzes->startAttempt($quizId, (array) $request->user(), $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Percobaan kuis dimulai.', $attempt, null, 201);
    }

    public function saveAnswer(Request $request): Response
    {
        $attemptId = (string) $request->routeParam('id');
        $body = $request->json();
        $questionId = trim((string) ($body['question_id'] ?? ''));

        if ($questionId === '' || !Crypto::isValidUuid($questionId)) {
            throw new HttpException(422, 'Validasi gagal.', ['question_id' => 'Format ID pertanyaan tidak valid.']);
        }

        $selectedOpt = isset($body['selected_option_id']) && trim((string) $body['selected_option_id']) !== ''
            ? trim((string) $body['selected_option_id'])
            : null;
        $answerText = isset($body['answer_text']) ? (string) $body['answer_text'] : null;

        $saved = $this->quizzes->saveAnswer($attemptId, $questionId, $selectedOpt, $answerText, (array) $request->user());
        return Response::makeSuccess('Jawaban berhasil disimpan.', $saved);
    }

    public function submitAttempt(Request $request): Response
    {
        $attemptId = (string) $request->routeParam('id');
        $result = $this->quizzes->submitAttempt($attemptId, (array) $request->user(), $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Kuis berhasil diselesaikan.', $result);
    }

    public function pointsBalance(Request $request): Response
    {
        $user = (array) $request->user();
        $balance = $this->quizzes->getPointsBalance((string) $user['id']);
        return Response::makeSuccess('Saldo Eco Points berhasil diambil.', ['balance' => $balance]);
    }

    public function pointsHistory(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $user = (array) $request->user();
        $res = $this->quizzes->listPointsHistory((string) $user['id'], $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Riwayat Eco Points berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }
}
