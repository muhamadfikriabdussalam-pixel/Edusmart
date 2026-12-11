<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\AiGovernanceService;

/**
 * HTTP controller for /api/v1/ai-feedback*, /api/v1/knowledge-documents*, and /api/v1/ai-models*.
 */
final class AiGovernanceController
{
    public function __construct(private readonly AiGovernanceService $governance)
    {
    }

    public function listFeedback(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $status = trim((string) $request->queryParam('review_status', ''));
        $res = $this->governance->listFeedback(
            $status === '' ? null : $status,
            (array) $request->user(),
            $pg['limit'],
            $pg['offset']
        );
        return Response::makeSuccess(
            'Daftar AI feedback berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }

    public function submitFeedback(Request $request): Response
    {
        $created = $this->governance->submitFeedback(
            $request->json(),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Feedback AI berhasil dicatat untuk ditinjau.', $created, null, 201);
    }

    public function reviewFeedback(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $body = $request->json();
        $updated = $this->governance->reviewFeedback(
            $id,
            (string) ($body['review_status'] ?? ''),
            isset($body['review_notes']) ? (string) $body['review_notes'] : null,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Review feedback AI berhasil disimpan.', $updated);
    }

    public function listKnowledgeDocuments(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $res = $this->governance->listKnowledgeDocuments((array) $request->user(), $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Daftar dokumen Knowledge Base berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }

    public function createKnowledgeDocument(Request $request): Response
    {
        $created = $this->governance->createKnowledgeDocument(
            $request->json(),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Dokumen Knowledge Base berhasil ditambahkan (status pending).', $created, null, 201);
    }

    public function updateKnowledgeDocumentStatus(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $body = $request->json();
        $updated = $this->governance->updateKnowledgeDocumentStatus(
            $id,
            (string) ($body['validation_status'] ?? ''),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Status dokumen Knowledge Base berhasil diperbarui.', $updated);
    }

    public function indexKnowledgeDocument(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $res = $this->governance->indexKnowledgeDocument(
            $id,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Dokumen Knowledge Base berhasil diindeks ke vector retrieval.', $res);
    }

    public function listAiModels(Request $request): Response
    {
        $module = trim((string) $request->queryParam('module_name', ''));
        $list = $this->governance->listAiModels($module === '' ? null : $module);
        return Response::makeSuccess('Daftar AI Model Registry berhasil diambil.', $list);
    }

    public function registerAiModel(Request $request): Response
    {
        $saved = $this->governance->registerAiModel(
            $request->json(),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Versi model AI berhasil didaftarkan.', $saved, null, 201);
    }

    public function updateAiModelStatus(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $body = $request->json();
        $updated = $this->governance->updateAiModelStatus(
            $id,
            (string) ($body['deployment_status'] ?? ''),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Status deployment model AI berhasil diperbarui.', $updated);
    }
}
