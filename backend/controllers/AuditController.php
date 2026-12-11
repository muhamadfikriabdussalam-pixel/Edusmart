<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Crypto;
use EduSmart\helpers\HttpException;
use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\repositories\AuditLogRepository;

/**
 * HTTP controller for Admin audit log retrieval.
 */
final class AuditController
{
    public function __construct(private readonly AuditLogRepository $logs)
    {
    }

    public function index(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $filters = [];

        $userId = trim((string) $request->queryParam('user_id', ''));
        if ($userId !== '') {
            if (!Crypto::isValidUuid($userId)) {
                throw new HttpException(400, 'Format parameter user_id tidak valid.');
            }
            $filters['user_id'] = $userId;
        }

        $action = trim((string) $request->queryParam('action', ''));
        if ($action !== '') {
            $filters['action'] = $action;
        }

        $entityType = trim((string) $request->queryParam('entity_type', ''));
        if ($entityType !== '') {
            $filters['entity_type'] = $entityType;
        }

        $result = $this->logs->listPaginated($filters, $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Audit log berhasil diambil.',
            $result['items'],
            Pagination::meta($pg['page'], $pg['limit'], $result['total'])
        );
    }
}
