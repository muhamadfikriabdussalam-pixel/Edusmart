import 'dart:async';
import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;
import '../config/api_config.dart';
import 'token_storage.dart';

class ApiException implements Exception {
  ApiException({
    required this.message,
    this.statusCode = 0,
    this.errors = const {},
  });

  final String message;
  final int statusCode;
  final Map<String, String> errors;

  @override
  String toString() => message;
}

class ApiResponse {
  ApiResponse({
    required this.success,
    required this.message,
    this.data,
    this.meta,
  });

  final bool success;
  final String message;
  final dynamic data;
  final dynamic meta;
}

/// Centralized REST API client with Bearer token attachment, auto-refresh on 401,
/// and standardized error normalization.
class ApiClient {
  ApiClient({
    required this.tokenStorage,
    String? baseUrl,
    http.Client? httpClient,
    this.onSessionExpired,
  })  : baseUrl = (baseUrl ?? ApiConfig.baseUrl).replaceAll(RegExp(r'/+$'), ''),
        _client = httpClient ?? http.Client();

  final TokenStorage tokenStorage;
  final String baseUrl;
  final http.Client _client;
  final VoidCallback? onSessionExpired;

  Completer<bool>? _refreshCompleter;

  Future<ApiResponse> get(
    String path, {
    Map<String, String>? query,
    bool authenticated = true,
  }) {
    return _send('GET', path, query: query, authenticated: authenticated);
  }

  Future<ApiResponse> post(
    String path, {
    Map<String, dynamic>? body,
    bool authenticated = true,
  }) {
    return _send('POST', path, body: body, authenticated: authenticated);
  }

  Future<ApiResponse> patch(
    String path, {
    Map<String, dynamic>? body,
    bool authenticated = true,
  }) {
    return _send('PATCH', path, body: body, authenticated: authenticated);
  }

  Future<ApiResponse> delete(
    String path, {
    bool authenticated = true,
  }) {
    return _send('DELETE', path, authenticated: authenticated);
  }

  Future<ApiResponse> uploadFile(
    String path, {
    required String fieldName,
    required String filePath,
    String? fileName,
    bool authenticated = true,
    bool isRetry = false,
  }) async {
    final cleanPath = path.startsWith('/') ? path : '/$path';
    final uri = Uri.parse('$baseUrl$cleanPath');
    final request = http.MultipartRequest('POST', uri);
    request.headers['Accept'] = 'application/json';

    if (authenticated) {
      final token = await tokenStorage.getAccessToken();
      if (token != null && token.isNotEmpty) {
        request.headers['Authorization'] = 'Bearer $token';
      }
    }

    request.files.add(
      await http.MultipartFile.fromPath(
        fieldName,
        filePath,
        filename: fileName,
      ),
    );

    http.Response raw;
    try {
      final streamed = await _client.send(request).timeout(const Duration(seconds: 30));
      raw = await http.Response.fromStream(streamed);
    } on TimeoutException {
      throw ApiException(message: 'Unggahan melebihi batas waktu. Periksa koneksi Anda.');
    } catch (_) {
      throw ApiException(message: 'Gagal mengunggah berkas ke server EduSmart.');
    }

    if (raw.statusCode == 401 && authenticated && !isRetry) {
      final refreshed = await _tryRefreshToken();
      if (refreshed) {
        return uploadFile(
          path,
          fieldName: fieldName,
          filePath: filePath,
          fileName: fileName,
          authenticated: authenticated,
          isRetry: true,
        );
      }
      await tokenStorage.clearTokens();
      onSessionExpired?.call();
    }

    final decoded = jsonDecode(raw.body) as Map<String, dynamic>;
    final isSuccess = decoded['success'] == true && raw.statusCode >= 200 && raw.statusCode < 300;
    if (!isSuccess) {
      throw ApiException(
        statusCode: raw.statusCode,
        message: (decoded['message'] ?? 'Gagal mengunggah berkas.').toString(),
      );
    }

    return ApiResponse(
      success: true,
      message: (decoded['message'] ?? '').toString(),
      data: decoded['data'],
      meta: decoded['meta'],
    );
  }

  Future<ApiResponse> _send(
    String method,
    String path, {
    Map<String, String>? query,
    Map<String, dynamic>? body,
    bool authenticated = true,
    bool isRetry = false,
  }) async {
    final cleanPath = path.startsWith('/') ? path : '/$path';
    var uri = Uri.parse('$baseUrl$cleanPath');
    if (query != null && query.isNotEmpty) {
      uri = uri.replace(queryParameters: query);
    }

    final headers = <String, String>{
      'Accept': 'application/json',
      'Content-Type': 'application/json',
    };

    if (authenticated) {
      final token = await tokenStorage.getAccessToken();
      if (token != null && token.isNotEmpty) {
        headers['Authorization'] = 'Bearer $token';
      }
    }

    http.Response raw;
    try {
      final encodedBody = body != null ? jsonEncode(body) : null;
      final future = switch (method) {
        'GET' => _client.get(uri, headers: headers),
        'POST' => _client.post(uri, headers: headers, body: encodedBody),
        'PATCH' => _client.patch(uri, headers: headers, body: encodedBody),
        'DELETE' => _client.delete(uri, headers: headers),
        _ => throw UnsupportedError('Unsupported method $method'),
      };
      raw = await future.timeout(ApiConfig.requestTimeout);
    } on TimeoutException {
      throw ApiException(
        message: 'Koneksi ke server melebihi batas waktu. Periksa jaringan Anda.',
      );
    } catch (_) {
      throw ApiException(
        message: 'Tidak dapat terhubung ke server EduSmart. Periksa koneksi internet Anda.',
      );
    }

    if (raw.statusCode == 401 && authenticated && !isRetry && cleanPath != '/auth/refresh') {
      final refreshed = await _tryRefreshToken();
      if (refreshed) {
        return _send(
          method,
          path,
          query: query,
          body: body,
          authenticated: authenticated,
          isRetry: true,
        );
      }
      await tokenStorage.clearTokens();
      onSessionExpired?.call();
    }

    Map<String, dynamic> decoded;
    try {
      final parsed = jsonDecode(raw.body);
      if (parsed is! Map<String, dynamic>) {
        throw const FormatException('Unexpected JSON root');
      }
      decoded = parsed;
    } catch (_) {
      throw ApiException(
        statusCode: raw.statusCode,
        message: 'Respons server tidak valid (HTTP ${raw.statusCode}).',
      );
    }

    final isSuccess = decoded['success'] == true && raw.statusCode >= 200 && raw.statusCode < 300;
    if (!isSuccess) {
      final rawErrors = decoded['errors'];
      final fieldErrors = <String, String>{};
      if (rawErrors is Map) {
        rawErrors.forEach((key, value) {
          fieldErrors[key.toString()] = value.toString();
        });
      }
      throw ApiException(
        statusCode: raw.statusCode,
        message: (decoded['message'] ?? 'Terjadi kesalahan.').toString(),
        errors: fieldErrors,
      );
    }

    return ApiResponse(
      success: true,
      message: (decoded['message'] ?? '').toString(),
      data: decoded['data'],
      meta: decoded['meta'],
    );
  }

  Future<bool> _tryRefreshToken() async {
    if (_refreshCompleter != null) {
      return _refreshCompleter!.future;
    }

    final completer = Completer<bool>();
    _refreshCompleter = completer;

    try {
      final refreshToken = await tokenStorage.getRefreshToken();
      if (refreshToken == null || refreshToken.isEmpty) {
        completer.complete(false);
        return false;
      }

      final uri = Uri.parse('$baseUrl/auth/refresh');
      final res = await _client
          .post(
            uri,
            headers: const {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
            },
            body: jsonEncode({'refresh_token': refreshToken}),
          )
          .timeout(ApiConfig.requestTimeout);

      if (res.statusCode >= 200 && res.statusCode < 300) {
        final decoded = jsonDecode(res.body);
        if (decoded is Map<String, dynamic> && decoded['success'] == true) {
          final data = decoded['data'];
          if (data is Map<String, dynamic> &&
              data['access_token'] is String &&
              data['refresh_token'] is String) {
            await tokenStorage.saveTokens(
              accessToken: data['access_token'] as String,
              refreshToken: data['refresh_token'] as String,
            );
            completer.complete(true);
            return true;
          }
        }
      }
      completer.complete(false);
      return false;
    } catch (_) {
      completer.complete(false);
      return false;
    } finally {
      _refreshCompleter = null;
    }
  }
}
