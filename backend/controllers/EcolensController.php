<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\EcolensService;

/**
 * HTTP controller for /api/v1/ecolens/* endpoints.
 */
final class EcolensController
{
    public function __construct(private readonly EcolensService $ecolens)
    {
    }

    public function analyze(Request $request): Response
    {
        $result = $this->ecolens->analyzeImage(
            $request->uploadedFile('file'),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Analisis gambar EcoLens selesai.', $result, null, 201);
    }

    public function history(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $user = (array) $request->user();
        $res = $this->ecolens->listMyHistory((string) $user['id'], $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Riwayat EcoLens berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }

    public function showHistory(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $row = $this->ecolens->getHistoryDetail($id, (array) $request->user());
        return Response::makeSuccess('Detail riwayat EcoLens berhasil diambil.', $row);
    }

    public function imageUrl(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $url = $this->ecolens->getHistoryImageSignedUrl($id, (array) $request->user());
        return Response::makeSuccess('Tautan gambar sementara berhasil dibuat.', $url);
    }

    public function knowledgeBase(Request $request): Response
    {
        $list = $this->ecolens->listKnowledgeBase();
        return Response::makeSuccess('EcoLens Knowledge Base berhasil diambil.', $list);
    }
}
