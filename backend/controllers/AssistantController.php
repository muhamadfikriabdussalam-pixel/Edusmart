<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\AssistantService;

/**
 * HTTP controller for /api/v1/assistant/* endpoints.
 */
final class AssistantController
{
    public function __construct(private readonly AssistantService $assistant)
    {
    }

    public function listConversations(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $user = (array) $request->user();
        $res = $this->assistant->listMyConversations((string) $user['id'], $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Daftar percakapan berhasil diambil.',
            $res['items'],
            Pagination::meta($pg['page'], $pg['limit'], $res['total'])
        );
    }

    public function createConversation(Request $request): Response
    {
        $body = $request->json();
        $conv = $this->assistant->createConversation(
            isset($body['title']) ? (string) $body['title'] : null,
            isset($body['related_ecolens_id']) ? (string) $body['related_ecolens_id'] : null,
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Percakapan baru berhasil dibuat.', $conv, null, 201);
    }

    public function showConversation(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $detail = $this->assistant->getConversationDetail($id, (array) $request->user());
        return Response::makeSuccess('Detail percakapan berhasil diambil.', $detail);
    }

    public function sendMessage(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $body = $request->json();
        $res = $this->assistant->sendMessage(
            $id,
            (string) ($body['message_text'] ?? ''),
            (array) $request->user(),
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Jawaban AI Assistant berhasil dibuat.', $res, null, 201);
    }
}
