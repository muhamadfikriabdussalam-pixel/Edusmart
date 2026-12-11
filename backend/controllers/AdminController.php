<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\repositories\AdminMonitoringRepository;

/**
 * HTTP controller for Admin dashboard overview, monitoring, and reports.
 */
final class AdminController
{
    public function __construct(private readonly AdminMonitoringRepository $monitoring)
    {
    }

    public function overview(Request $request): Response
    {
        $stats = $this->monitoring->getOverviewStats();
        return Response::makeSuccess('Ringkasan dashboard admin berhasil diambil.', $stats);
    }

    public function attendance(Request $request): Response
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
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw new HttpException(400, 'Format tanggal harus YYYY-MM-DD.');
            }
            $filters['date'] = $date;
        }

        $status = trim((string) $request->queryParam('status', ''));
        if (in_array($status, ['open', 'closed', 'cancelled'], true)) {
            $filters['status'] = $status;
        }

        $result = $this->monitoring->listAttendanceMonitoring($filters, $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Data monitoring presensi berhasil diambil.',
            $result['items'],
            Pagination::meta($pg['page'], $pg['limit'], $result['total'])
        );
    }

    public function assignments(Request $request): Response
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

        $teacherId = trim((string) $request->queryParam('teacher_id', ''));
        if ($teacherId !== '') {
            if (!Crypto::isValidUuid($teacherId)) {
                throw new HttpException(400, 'Format teacher_id tidak valid.');
            }
            $filters['teacher_id'] = $teacherId;
        }

        $status = trim((string) $request->queryParam('status', ''));
        if (in_array($status, ['draft', 'published', 'closed'], true)) {
            $filters['status'] = $status;
        }

        $result = $this->monitoring->listAssignmentMonitoring($filters, $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Data monitoring tugas berhasil diambil.',
            $result['items'],
            Pagination::meta($pg['page'], $pg['limit'], $result['total'])
        );
    }

    public function aiMonitoring(Request $request): Response
    {
        $summary = $this->monitoring->getAiMonitoringSummary();
        return Response::makeSuccess('Ringkasan monitoring AI berhasil diambil.', $summary);
    }

    public function reports(Request $request): Response
    {
        $filters = [];

        $classId = trim((string) $request->queryParam('class_id', ''));
        if ($classId !== '') {
            if (!Crypto::isValidUuid($classId)) {
                throw new HttpException(400, 'Format class_id tidak valid.');
            }
            $filters['class_id'] = $classId;
        }

        $dateFrom = trim((string) $request->queryParam('date_from', ''));
        if ($dateFrom !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                throw new HttpException(400, 'Format date_from harus YYYY-MM-DD.');
            }
            $filters['date_from'] = $dateFrom;
        }

        $dateTo = trim((string) $request->queryParam('date_to', ''));
        if ($dateTo !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                throw new HttpException(400, 'Format date_to harus YYYY-MM-DD.');
            }
            $filters['date_to'] = $dateTo;
        }

        $report = $this->monitoring->getReports($filters);
        return Response::makeSuccess('Laporan berhasil diambil.', $report);
    }
}
