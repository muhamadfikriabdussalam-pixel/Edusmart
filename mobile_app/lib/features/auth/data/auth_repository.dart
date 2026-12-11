import '../../../core/network/api_client.dart';
import '../domain/auth_user.dart';

class LoginResult {
  const LoginResult({
    required this.accessToken,
    required this.refreshToken,
    required this.user,
  });

  final String accessToken;
  final String refreshToken;
  final AuthUser user;
}

class AuthRepository {
  AuthRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<LoginResult> login({
    required String email,
    required String password,
  }) async {
    final res = await _api.post(
      '/auth/login',
      body: {'email': email.trim(), 'password': password},
      authenticated: false,
    );
    final data = res.data as Map<String, dynamic>;
    return LoginResult(
      accessToken: (data['access_token'] ?? '').toString(),
      refreshToken: (data['refresh_token'] ?? '').toString(),
      user: AuthUser.fromJson(data['user'] as Map<String, dynamic>),
    );
  }

  /// Note: Role is NEVER sent by client; assigned automatically by backend from preregistration.
  Future<AuthUser> register({
    required String fullName,
    required String identityNumber,
    required String invitationCode,
    required String email,
    required String password,
    String? phone,
  }) async {
    final body = <String, dynamic>{
      'full_name': fullName.trim(),
      'identity_number': identityNumber.trim(),
      'invitation_code': invitationCode.trim(),
      'email': email.trim(),
      'password': password,
    };
    if (phone != null && phone.trim().isNotEmpty) {
      body['phone'] = phone.trim();
    }
    final res = await _api.post('/auth/register', body: body, authenticated: false);
    final data = res.data as Map<String, dynamic>;
    return AuthUser.fromJson(data['user'] as Map<String, dynamic>);
  }

  Future<AuthUser> getMe() async {
    final res = await _api.get('/auth/me');
    final data = res.data as Map<String, dynamic>;
    return AuthUser.fromJson(data['user'] as Map<String, dynamic>);
  }

  Future<AuthUser> updateMe({String? fullName, String? phone}) async {
    final body = <String, dynamic>{};
    if (fullName != null) body['full_name'] = fullName.trim();
    if (phone != null) body['phone'] = phone.trim();
    final res = await _api.patch('/auth/me', body: body);
    final data = res.data as Map<String, dynamic>;
    return AuthUser.fromJson(data['user'] as Map<String, dynamic>);
  }

  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
  }) async {
    await _api.post('/auth/change-password', body: {
      'current_password': currentPassword,
      'new_password': newPassword,
    });
  }

  Future<void> completeRecoveryReset({
    required String email,
    required String recoveryToken,
    required String newPassword,
  }) async {
    await _api.post(
      '/auth/recovery/reset',
      body: {
        'email': email.trim(),
        'recovery_token': recoveryToken.trim(),
        'new_password': newPassword,
      },
      authenticated: false,
    );
  }

  Future<void> logout() async {
    try {
      await _api.post('/auth/logout');
    } catch (_) {
      // Ignore network failure during logout; local session will still be cleared.
    }
  }
}
