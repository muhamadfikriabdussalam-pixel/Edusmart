<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\AttendanceService;
use EduSmart\validators\AttendanceValidator;

/**
 * HTTP controller for /api/v1/attendance/* endpoints.
 */
final class AttendanceController
{
    public function __construct(private readonly AttendanceService $attendance)
    {
    }

    public function indexSessions(Request $request): Response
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
        if (in_array($status, ['open', 'closed', 'cancelled'], true)) {
            $filters['status'] = $status;
        }
        $date = trim((string) $request->queryParam('date', ''));
        if ($date !== '') {
            $filters['date'] = $date;
        }

        $res = $this->attendance->listSessions($filters, (array) $request->user(), $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Daftar sesi presensi berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }

    public function createSession(Request $request): Response
    {
        $input = AttendanceValidator::validateCreateSession($request->json());
        $session = $this->attendance->createSession(
            $input,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Sesi presensi berhasil dibuka.', $session, null, 201);
    }

    public function showSession(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $detail = $this->attendance->getSessionDetail($id, (array) $request->user());
        return Response::makeSuccess('Detail sesi presensi berhasil diambil.', $detail);
    }

    public function closeSession(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $closed = $this->attendance->closeSession(
            $id,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Sesi presensi berhasil ditutup.', $closed);
    }

    public function listSessionRecords(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $records = $this->attendance->listSessionRecords($id, (array) $request->user());
        return Response::makeSuccess('Catatan presensi sesi berhasil diambil.', $records);
    }

    public function recordManual(Request $request): Response
    {
        $sessionId = (string) $request->routeParam('id');
        $input = AttendanceValidator::validateManualRecord($request->json());
        $record = $this->attendance->recordManual(
            $sessionId,
            $input,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Presensi manual berhasil dicatat.', $record, null, 201);
    }

    public function verifyRecord(Request $request): Response
    {
        $recordId = (string) $request->routeParam('id');
        $input = AttendanceValidator::validateVerify($request->json());
        $updated = $this->attendance->verifyRecord(
            $recordId,
            $input,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Verifikasi presensi berhasil disimpan.', $updated);
    }

    public function correctRecord(Request $request): Response
    {
        $recordId = (string) $request->routeParam('id');
        $input = AttendanceValidator::validateCorrect($request->json());
        $updated = $this->attendance->correctRecord(
            $recordId,
            $input,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Koreksi presensi berhasil disimpan.', $updated);
    }

    public function history(Request $request): Response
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
        $date = trim((string) $request->queryParam('date', ''));
        if ($date !== '') {
            $filters['date'] = $date;
        }

        $res = $this->attendance->listHistory($filters, (array) $request->user(), $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Riwayat presensi berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }

    public function myConsent(Request $request): Response
    {
        $user = (array) $request->user();
        $consent = $this->attendance->getMyConsent((string) $user['id']);
        return Response::makeSuccess('Status persetujuan biometrik berhasil diambil.', $consent);
    }

    public function grantConsent(Request $request): Response
    {
        $input = AttendanceValidator::validateGrantConsent($request->json());
        $consent = $this->attendance->grantConsent(
            $input,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Persetujuan biometrik berhasil dicatat.', $consent, null, 201);
    }

    public function withdrawConsent(Request $request): Response
    {
        $user = (array) $request->user();
        $body = $request->json();
        $reason = isset($body['reason']) ? trim((string) $body['reason']) : null;
        $targetId = $user['role'] === 'student'
            ? (string) $user['id']
            : trim((string) ($body['student_id'] ?? ''));

        if ($targetId === '' || !Crypto::isValidUuid($targetId)) {
            throw new HttpException(422, 'Validasi gagal.', ['student_id' => 'ID siswa tidak valid.']);
        }

        $this->attendance->withdrawConsent(
            $targetId,
            $reason === '' ? null : $reason,
            (string) $user['id'],
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Persetujuan biometrik telah ditarik dan template wajah aktif dinonaktifkan.');
    }

    public function myFaceEmbeddings(Request $request): Response
    {
        $user = (array) $request->user();
        $list = $this->attendance->listMyFaceEmbeddings((string) $user['id']);
        return Response::makeSuccess('Status pendaftaran wajah berhasil diambil.', $list);
    }

    public function enrollFace(Request $request): Response
    {
        $user = (array) $request->user();
        $studentId = trim((string) ($request->formFields['student_id'] ?? $user['id']));
        $saved = $this->attendance->enrollFace(
            $studentId,
            $request->uploadedFile('file'),
            $user,
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Pendaftaran template wajah berhasil disimpan.', $saved, null, 201);
    }

    public function recognizeFace(Request $request): Response
    {
        $sessionId = (string) $request->routeParam('id');
        $res = $this->attendance->recognizeSessionFace(
            $sessionId,
            $request->uploadedFile('file'),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Pemindaian wajah diproses. Silakan verifikasi identitas sebelum menyimpan presensi.', $res);
    }

    public function confirmFaceRecord(Request $request): Response
    {
        $sessionId = (string) $request->routeParam('id');
        $record = $this->attendance->confirmFaceRecord(
            $sessionId,
            $request->json(),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Presensi berbasis verifikasi wajah berhasil disimpan.', $record, null, 201);
    }
}
