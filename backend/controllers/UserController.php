<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\UserService;
use EduSmart\validators\UserValidator;

/**
 * HTTP controller for Admin user management, preregistrations, and access recovery.
 */
final class UserController
{
    public function __construct(private readonly UserService $users)
    {
    }

    public function index(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $filters = [];
        $role = trim((string) $request->queryParam('role', ''));
        $status = trim((string) $request->queryParam('status', ''));
        $search = trim((string) $request->queryParam('search', ''));

        if (in_array($role, ['admin', 'teacher', 'student'], true)) {
            $filters['role'] = $role;
        }
        if (in_array($status, ['active', 'inactive', 'suspended'], true)) {
            $filters['status'] = $status;
        }
        if ($search !== '') {
            $filters['search'] = $search;
        }

        $result = $this->users->listUsers($filters, $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Data pengguna berhasil diambil.',
            $result['items'],
            Pagination::meta($pg['page'], $pg['limit'], $result['total'])
        );
    }

    public function show(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $user = $this->users->getUser($id);
        return Response::makeSuccess('Detail pengguna berhasil diambil.', $user);
    }

    public function store(Request $request): Response
    {
        $admin = $request->user();
        $input = UserValidator::validateCreateUser($request->json());
        $result = $this->users->createUserByAdmin(
            $input,
            (string) $admin['id'],
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Pengguna berhasil dibuat.', $result, null, 201);
    }

    public function update(Request $request): Response
    {
        $admin = $request->user();
        $id = (string) $request->routeParam('id');
        $fields = UserValidator::validateUpdateUser($request->json());
        $updated = $this->users->updateUser(
            $id,
            $fields,
            (string) $admin['id'],
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Data pengguna berhasil diperbarui.', $updated);
    }

    public function updateStatus(Request $request): Response
    {
        $admin = $request->user();
        $id = (string) $request->routeParam('id');
        $status = UserValidator::validateUpdateStatus($request->json());
        $updated = $this->users->updateUserStatus(
            $id,
            $status,
            (string) $admin['id'],
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Status akun berhasil diperbarui.', $updated);
    }

    public function createPreregistration(Request $request): Response
    {
        $admin = $request->user();
        $input = UserValidator::validateCreatePreregistration($request->json());
        $created = $this->users->createPreregistration(
            $input,
            (string) $admin['id'],
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Pra-registrasi berhasil dibuat.', $created, null, 201);
    }

    public function listPreregistrations(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $filters = [];
        $status = trim((string) $request->queryParam('status', ''));
        $role = trim((string) $request->queryParam('role', ''));

        if (in_array($status, ['pending', 'used', 'revoked', 'expired'], true)) {
            $filters['status'] = $status;
        }
        if (in_array($role, ['teacher', 'student'], true)) {
            $filters['role'] = $role;
        }

        $result = $this->users->listPreregistrations($filters, $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Daftar pra-registrasi berhasil diambil.',
            $result['items'],
            Pagination::meta($pg['page'], $pg['limit'], $result['total'])
        );
    }

    public function revokePreregistration(Request $request): Response
    {
        $admin = $request->user();
        $id = (string) $request->routeParam('id');
        $revoked = $this->users->revokePreregistration(
            $id,
            (string) $admin['id'],
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Kode pra-registrasi berhasil dicabut.', $revoked);
    }

    public function issueRecovery(Request $request): Response
    {
        $admin = $request->user();
        $targetUserId = (string) $request->routeParam('id');
        $recovery = $this->users->issueAccessRecovery(
            $targetUserId,
            (string) $admin['id'],
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Token pemulihan akses berhasil dibuat.', $recovery, null, 201);
    }
}
