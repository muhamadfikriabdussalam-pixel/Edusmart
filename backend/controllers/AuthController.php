<?php

declare(strict_types=1);

namespace EduSmart\controllers;

use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\AuthService;
use EduSmart\validators\AuthValidator;

/**
 * HTTP controller for /api/v1/auth/* endpoints.
 */
final class AuthController
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function login(Request $request): Response
    {
        $input = AuthValidator::validateLogin($request->json());
        $result = $this->auth->login($input['email'], $input['password'], $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Login berhasil.', $result);
    }

    public function register(Request $request): Response
    {
        $input = AuthValidator::validateRegister($request->json());
        $result = $this->auth->register($input, $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Registrasi berhasil.', $result, null, 201);
    }

    public function refresh(Request $request): Response
    {
        $refreshToken = AuthValidator::validateRefresh($request->json());
        $result = $this->auth->refresh($refreshToken, $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Sesi berhasil diperbarui.', $result);
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        $sessionId = $request->sessionId();
        $this->auth->logout((string) $user['id'], (string) $sessionId, $request->ipAddress, $request->userAgent);
        return Response::makeSuccess('Logout berhasil.');
    }

    public function me(Request $request): Response
    {
        return Response::makeSuccess('Profil pengguna berhasil diambil.', [
            'user' => $request->user(),
        ]);
    }

    public function updateMe(Request $request): Response
    {
        $user = $request->user();
        $fields = AuthValidator::validateUpdateOwnProfile($request->json());
        $updated = $this->auth->updateOwnProfile(
            (string) $user['id'],
            $fields,
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Profil berhasil diperbarui.', ['user' => $updated]);
    }

    public function changePassword(Request $request): Response
    {
        $user = $request->user();
        $sessionId = (string) $request->sessionId();
        $input = AuthValidator::validateChangePassword($request->json());

        $this->auth->changePassword(
            (string) $user['id'],
            $sessionId,
            $input['current_password'],
            $input['new_password'],
            $request->ipAddress,
            $request->userAgent
        );

        return Response::makeSuccess('Password berhasil diubah.');
    }

    public function completeRecovery(Request $request): Response
    {
        $input = AuthValidator::validateRecoveryReset($request->json());
        $this->auth->completeRecoveryReset(
            $input['email'],
            $input['recovery_token'],
            $input['new_password'],
            $request->ipAddress,
            $request->userAgent
        );
        return Response::makeSuccess('Password berhasil diatur ulang. Silakan login kembali.');
    }
}
