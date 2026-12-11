<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\AssignmentService;
use EduSmart\validators\AssignmentValidator;

/**
 * HTTP controller for /api/v1/assignments/* and /api/v1/submissions/* endpoints.
 */
final class AssignmentController
{
    public function __construct(private readonly AssignmentService $assignments)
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

        $res = $this->assignments->listAssignments($filters, (array) $request->user(), $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Daftar tugas berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }

    public function show(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $detail = $this->assignments->getAssignmentDetail($id, (array) $request->user());
        return Response::makeSuccess('Detail tugas berhasil diambil.', $detail);
    }

    public function store(Request $request): Response
    {
        $input = AssignmentValidator::validateCreateAssignment($request->json());
        $created = $this->assignments->createAssignment(
            $input,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Tugas berhasil dibuat.', $created, null, 201);
    }

    public function update(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $fields = AssignmentValidator::validateUpdateAssignment($request->json());
        $updated = $this->assignments->updateAssignment(
            $id,
            $fields,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Tugas berhasil diperbarui.', $updated);
    }

    public function publish(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $updated = $this->assignments->changeStatus(
            $id,
            'published',
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Tugas berhasil dipublikasikan.', $updated);
    }

    public function close(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $updated = $this->assignments->changeStatus(
            $id,
            'closed',
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Tugas berhasil ditutup.', $updated);
    }

    public function uploadAttachment(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $record = $this->assignments->uploadAssignmentFile(
            $id,
            $request->uploadedFile('file'),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Lampiran tugas berhasil diunggah.', $record, null, 201);
    }

    public function getAttachmentUrl(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $fileId = (string) $request->routeParam('file_id');
        $res = $this->assignments->getAssignmentFileSignedUrl($id, $fileId, (array) $request->user());
        return Response::makeSuccess('Signed URL lampiran berhasil dibuat.', $res);
    }

    public function submit(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $body = $request->json();
        $text = isset($body['submission_text']) ? (string) $body['submission_text'] : null;

        $sub = $this->assignments->submitAssignment(
            $id,
            $text,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Tugas berhasil dikumpulkan.', $sub, null, 201);
    }

    public function listSubmissions(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $items = $this->assignments->listAssignmentSubmissions($id, (array) $request->user());
        return Response::makeSuccess('Daftar pengumpulan tugas berhasil diambil.', $items);
    }

    public function showSubmission(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $detail = $this->assignments->getSubmissionDetail($id, (array) $request->user());
        return Response::makeSuccess('Detail pengumpulan tugas berhasil diambil.', $detail);
    }

    public function uploadSubmissionFile(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $record = $this->assignments->uploadSubmissionFile(
            $id,
            $request->uploadedFile('file'),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Berkas jawaban berhasil diunggah.', $record, null, 201);
    }

    public function getSubmissionFileUrl(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $fileId = (string) $request->routeParam('file_id');
        $res = $this->assignments->getSubmissionFileSignedUrl($id, $fileId, (array) $request->user());
        return Response::makeSuccess('Signed URL berkas jawaban berhasil dibuat.', $res);
    }

    public function grade(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $input = AssignmentValidator::validateGrade($request->json());
        $grade = $this->assignments->gradeSubmission(
            $id,
            $input['score'],
            $input['max_score'],
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Nilai berhasil disimpan.', $grade);
    }

    public function feedback(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $text = AssignmentValidator::validateFeedback($request->json());
        $fb = $this->assignments->addFeedback(
            $id,
            $text,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Umpan balik berhasil disimpan.', $fb, null, 201);
    }

    public function returnSubmission(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $input = AssignmentValidator::validateReturn($request->json());
        $returned = $this->assignments->returnSubmission(
            $id,
            $input['allow_resubmission'],
            $input['return_notes'],
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Pengumpulan berhasil dikembalikan kepada siswa.', $returned);
    }

    public function result(Request $request): Response
    {
        return $this->showSubmission($request);
    }
}
