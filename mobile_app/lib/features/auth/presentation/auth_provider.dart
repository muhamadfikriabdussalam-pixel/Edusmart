import 'package:flutter/foundation.dart';
import '../../../core/network/api_client.dart';
import '../../../core/network/token_storage.dart';
import '../data/auth_repository.dart';
import '../domain/auth_user.dart';

enum AuthStatus {
  initializing,
  unauthenticated,
  mustChangePassword,
  authenticated,
}

class AuthProvider extends ChangeNotifier {
  AuthProvider({
    required AuthRepository repository,
    required TokenStorage storage,
  })  : _repo = repository,
        _tokenStorage = storage;

  final AuthRepository _repo;
  final TokenStorage _tokenStorage;

  AuthStatus _status = AuthStatus.initializing;
  AuthUser? _user;
  bool _isBusy = false;
  String? _errorMessage;

  AuthStatus get status => _status;
  AuthUser? get user => _user;
  bool get isBusy => _isBusy;
  String? get errorMessage => _errorMessage;

  Future<void> restoreSession() async {
    _status = AuthStatus.initializing;
    _errorMessage = null;
    notifyListeners();

    final token = await _tokenStorage.getAccessToken();
    if (token == null || token.isEmpty) {
      _status = AuthStatus.unauthenticated;
      notifyListeners();
      return;
    }

    try {
      final me = await _repo.getMe();
      if (me.isAdmin) {
        await _repo.logout();
        await _tokenStorage.clearTokens();
        _user = null;
        _status = AuthStatus.unauthenticated;
        notifyListeners();
        return;
      }
      _user = me;
      _status = me.mustChangePassword
          ? AuthStatus.mustChangePassword
          : AuthStatus.authenticated;
    } catch (_) {
      await _tokenStorage.clearTokens();
      _user = null;
      _status = AuthStatus.unauthenticated;
    }
    notifyListeners();
  }

  Future<bool> login({required String email, required String password}) async {
    _setBusy(true);
    _errorMessage = null;
    try {
      final result = await _repo.login(email: email, password: password);
      await _tokenStorage.saveTokens(
        accessToken: result.accessToken,
        refreshToken: result.refreshToken,
      );

      // Admin uses Web Dashboard only (LD-11).
      if (result.user.isAdmin) {
        await _repo.logout();
        await _tokenStorage.clearTokens();
        _errorMessage = 'Akun Admin hanya dapat digunakan melalui Web Dashboard.';
        _setBusy(false);
        return false;
      }

      _user = result.user;
      _status = result.user.mustChangePassword
          ? AuthStatus.mustChangePassword
          : AuthStatus.authenticated;
      _setBusy(false);
      return true;
    } on ApiException catch (e) {
      _errorMessage = e.message;
      _setBusy(false);
      return false;
    }
  }

  Future<AuthUser?> register({
    required String fullName,
    required String identityNumber,
    required String invitationCode,
    required String email,
    required String password,
    String? phone,
  }) async {
    _setBusy(true);
    _errorMessage = null;
    try {
      final created = await _repo.register(
        fullName: fullName,
        identityNumber: identityNumber,
        invitationCode: invitationCode,
        email: email,
        password: password,
        phone: phone,
      );
      _setBusy(false);
      return created;
    } on ApiException catch (e) {
      _errorMessage = e.errors.isNotEmpty
          ? '${e.message} ${e.errors.values.join(', ')}'
          : e.message;
      _setBusy(false);
      return null;
    }
  }

  Future<bool> changePassword({
    required String currentPassword,
    required String newPassword,
  }) async {
    _setBusy(true);
    _errorMessage = null;
    try {
      await _repo.changePassword(
        currentPassword: currentPassword,
        newPassword: newPassword,
      );
      final refreshedMe = await _repo.getMe();
      _user = refreshedMe;
      _status = AuthStatus.authenticated;
      _setBusy(false);
      return true;
    } on ApiException catch (e) {
      _errorMessage = e.errors.isNotEmpty
          ? '${e.message} ${e.errors.values.join(', ')}'
          : e.message;
      _setBusy(false);
      return false;
    }
  }

  Future<bool> updateProfile({String? fullName, String? phone}) async {
    _setBusy(true);
    _errorMessage = null;
    try {
      _user = await _repo.updateMe(fullName: fullName, phone: phone);
      _setBusy(false);
      return true;
    } on ApiException catch (e) {
      _errorMessage = e.message;
      _setBusy(false);
      return false;
    }
  }

  Future<bool> completeRecoveryReset({
    required String email,
    required String recoveryToken,
    required String newPassword,
  }) async {
    _setBusy(true);
    _errorMessage = null;
    try {
      await _repo.completeRecoveryReset(
        email: email,
        recoveryToken: recoveryToken,
        newPassword: newPassword,
      );
      _setBusy(false);
      return true;
    } on ApiException catch (e) {
      _errorMessage = e.errors.isNotEmpty
          ? '${e.message} ${e.errors.values.join(', ')}'
          : e.message;
      _setBusy(false);
      return false;
    }
  }

  Future<void> logout() async {
    _setBusy(true);
    await _repo.logout();
    await _tokenStorage.clearTokens();
    _user = null;
    _errorMessage = null;
    _status = AuthStatus.unauthenticated;
    _setBusy(false);
  }

  void handleSessionExpired() {
    _user = null;
    _errorMessage = 'Sesi Anda telah berakhir. Silakan login kembali.';
    _status = AuthStatus.unauthenticated;
    notifyListeners();
  }

  void clearError() {
    _errorMessage = null;
    notifyListeners();
  }

  void _setBusy(bool value) {
    _isBusy = value;
    notifyListeners();
  }
}
