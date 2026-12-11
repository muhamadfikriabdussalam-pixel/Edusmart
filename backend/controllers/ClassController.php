<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Pagination;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\ClassService;
use EduSmart\validators\ClassValidator;

/**
 * HTTP controller for /api/v1/classes/* endpoints.
 */
final class ClassController
{
    public function __construct(private readonly ClassService $classes)
    {
    }

    public function index(Request $request): Response
    {
        $pg = Pagination::parse($request);
        $filters = [];

        $status = trim((string) $request->queryParam('status', ''));
        if (in_array($status, ['active', 'inactive'], true)) {
            $filters['status'] = $status;
        }
        $academicYear = trim((string) $request->queryParam('academic_year', ''));
        if ($academicYear !== '') {
            $filters['academic_year'] = $academicYear;
        }
        $search = trim((string) $request->queryParam('search', ''));
        if ($search !== '') {
            $filters['search'] = $search;
        }

        $result = $this->classes->listClasses($filters, (array) $request->user(), $pg['limit'], $pg['offset']);
        return Response::makeSuccess(
            'Daftar kelas berhasil diambil.',
            $result['items'],
            Pagination::meta($pg['page'], $pg['limit'], $result['total'])
        );
    }

    public function show(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $class = $this->classes->getClass($id, (array) $request->user());
        return Response::makeSuccess('Detail kelas berhasil diambil.', $class);
    }

    public function store(Request $request): Response
    {
        $admin = (array) $request->user();
        $input = ClassValidator::validateCreateClass($request->json());
        $created = $this->classes->createClass($input, (string) $admin['id'], $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Kelas berhasil dibuat.', $created, null, 201);
    }

    public function update(Request $request): Response
    {
        $admin = (array) $request->user();
        $id = (string) $request->routeParam('id');
        $fields = ClassValidator::validateUpdateClass($request->json());
        $updated = $this->classes->updateClass($id, $fields, (string) $admin['id'], $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Data kelas berhasil diperbarui.', $updated);
    }

    public function destroy(Request $request): Response
    {
        $admin = (array) $request->user();
        $id = (string) $request->routeParam('id');
        $deactivated = $this->classes->deactivateClass($id, (string) $admin['id'], $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Kelas berhasil dinonaktifkan.', $deactivated);
    }

    public function members(Request $request): Response
    {
        $id = (string) $request->routeParam('id');
        $status = trim((string) $request->queryParam('status', 'active'));
        if (!in_array($status, ['active', 'inactive', 'all'], true)) {
            $status = 'active';
        }
        $members = $this->classes->listMembers($id, (array) $request->user(), $status === 'all' ? null : $status);
        return Response::makeSuccess('Daftar anggota kelas berhasil diambil.', $members);
    }

    public function addMember(Request $request): Response
    {
        $admin = (array) $request->user();
        $id = (string) $request->routeParam('id');
        $input = ClassValidator::validateAddMember($request->json());
        $member = $this->classes->addMember(
            $id,
            $input['user_id'],
            $input['membership_role'],
            (string) $admin['id'],
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Anggota kelas berhasil ditambahkan.', $member, null, 201);
    }

    public function removeMember(Request $request): Response
    {
        $admin = (array) $request->user();
        $classId = (string) $request->routeParam('id');
        $userId = (string) $request->routeParam('user_id');
        $this->classes->removeMember($classId, $userId, (string) $admin['id'], $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Keanggotaan kelas berhasil dinonaktifkan.');
    }
}
