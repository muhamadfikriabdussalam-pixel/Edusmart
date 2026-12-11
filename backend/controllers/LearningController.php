<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\LearningService;

/**
 * HTTP controller for /api/v1/materials/* and /api/v1/learning/progress/* endpoints.
 */
final class LearningController
{
    public function __construct(private readonly LearningService $learning)
    {
    }

    public function indexMaterials(Request $request): Response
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
        $category = trim((string) $request->queryParam('category', ''));
        if ($category !== '') {
            $filters['category'] = $category;
        }
        $status = trim((string) $request->queryParam('status', ''));
        if (in_array($status, ['draft', 'published', 'archived'], true)) {
            $filters['status'] = $status;
        }

        $res = $this->learning->listMaterials($filters, (array) $request->user(), $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Daftar materi berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }

    public function showMaterial(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $material = $this->learning->getMaterial($id, (array) $request->user());
        return Response::makeSuccess('Detail materi berhasil diambil.', $material);
    }

    public function storeMaterial(Request $request): Response
    {
        $body = $request->json();
        $errors = [];

        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) {
            $errors['title'] = 'Judul materi wajib diisi (maksimal 200 karakter).';
        }
        $status = trim((string) ($body['status'] ?? 'draft'));
        if (!in_array($status, ['draft', 'published'], true)) {
            $errors['status'] = 'Status awal materi harus draft atau published.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }

        $classIdRaw = isset($body['class_id']) ? trim((string) $body['class_id']) : '';
        $input = [
            'class_id' => $classIdRaw === '' ? null : $classIdRaw,
            'title' => $title,
            'description' => isset($body['description']) ? trim((string) $body['description']) : null,
            'category' => isset($body['category']) ? trim((string) $body['category']) : null,
            'content' => isset($body['content']) ? (string) $body['content'] : null,
            'status' => $status,
        ];

        $created = $this->learning->createMaterial($input, (array) $request->user(), $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Materi pembelajaran berhasil dibuat.', $created, null, 201);
    }

    public function updateMaterial(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $body = $request->json();
        $fields = [];

        foreach (['title', 'description', 'category', 'content'] as $col) {
            if (array_key_exists($col, $body)) {
                $fields[$col] = $body[$col] !== null ? (string) $body[$col] : null;
            }
        }
        if (array_key_exists('status', $body)) {
            $st = trim((string) $body['status']);
            if (!in_array($st, ['draft', 'published', 'archived'], true)) {
                throw new HttpException(422, 'Validasi gagal.', ['status' => 'Status materi tidak valid.']);
            }
            $fields['status'] = $st;
        }

        $updated = $this->learning->updateMaterial($id, $fields, (array) $request->user(), $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Materi berhasil diperbarui.', $updated);
    }

    public function publishMaterial(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $updated = $this->learning->publishMaterial($id, (array) $request->user(), $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Materi berhasil dipublikasikan.', $updated);
    }

    public function uploadMaterialFile(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $updated = $this->learning->uploadMaterialFile(
            $id,
            $request->uploadedFile('file'),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Berkas materi berhasil diunggah.', $updated);
    }

    public function getMaterialFileUrl(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $res = $this->learning->getMaterialFileSignedUrl($id, (array) $request->user());
        return Response::makeSuccess('Signed URL berkas materi berhasil dibuat.', $res);
    }

    public function listProgress(Request $request): Response
    {
        $user = (array) $request->user();
        $items = $this->learning->listMyProgress((string) $user['id']);
        return Response::makeSuccess('Progres belajar berhasil diambil.', $items);
    }

    public function storeProgress(Request $request): Response
    {
        $body = $request->json();
        $materialId = trim((string) ($body['material_id'] ?? ''));
        $status = trim((string) ($body['progress_status'] ?? 'in_progress'));
        $pct = $body['progress_percentage'] ?? ($status === 'completed' ? 100 : 0);

        $errors = [];
        if ($materialId === '' || !Crypto::isValidUuid($materialId)) {
            $errors['material_id'] = 'Format ID materi tidak valid.';
        }
        if (!in_array($status, ['not_started', 'in_progress', 'completed'], true)) {
            $errors['progress_status'] = 'Status progres tidak valid.';
        }
        if (!is_numeric($pct) || (float) $pct < 0 || (float) $pct > 100) {
            $errors['progress_percentage'] = 'Persentase progres harus 0 sampai 100.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }

        $res = $this->learning->recordProgress(
            $materialId,
            $status,
            (float) $pct,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Progres belajar berhasil disimpan.', $res, null, 201);
    }

    public function updateProgress(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $body = $request->json();
        $status = trim((string) ($body['progress_status'] ?? ''));
        $pct = $body['progress_percentage'] ?? ($status === 'completed' ? 100 : 0);

        $errors = [];
        if (!in_array($status, ['not_started', 'in_progress', 'completed'], true)) {
            $errors['progress_status'] = 'Status progres tidak valid.';
        }
        if (!is_numeric($pct) || (float) $pct < 0 || (float) $pct > 100) {
            $errors['progress_percentage'] = 'Persentase progres harus 0 sampai 100.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Validasi gagal.', $errors);
        }

        $res = $this->learning->updateProgressById(
            $id,
            $status,
            (float) $pct,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Progres belajar berhasil diperbarui.', $res);
    }
}
