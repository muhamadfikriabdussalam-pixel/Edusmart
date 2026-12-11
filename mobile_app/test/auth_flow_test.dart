import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'package:edusmart_mobile/app.dart';
import 'package:edusmart_mobile/core/network/api_client.dart';
import 'package:edusmart_mobile/core/network/token_storage.dart';

void main() {
  test('ApiClient automatically refreshes token on 401 and retries request', () async {
    final storage = MemoryTokenStorage();
    await storage.saveTokens(
      accessToken: 'expired-access',
      refreshToken: 'valid-refresh',
    );

    int meAttempts = 0;
    final mockClient = MockClient((request) async {
      if (request.url.path.endsWith('/auth/me')) {
        meAttempts++;
        if (request.headers['Authorization'] == 'Bearer expired-access') {
          return http.Response(
            jsonEncode({'success': false, 'message': 'Expired'}),
            401,
          );
        }
        if (request.headers['Authorization'] == 'Bearer fresh-access') {
          return http.Response(
            jsonEncode({
              'success': true,
              'message': 'OK',
              'data': {
                'user': {
                  'id': 'u-1',
                  'full_name': 'Guru Uji',
                  'email': 'guru@example.com',
                  'role': 'teacher',
                },
              },
            }),
            200,
          );
        }
      }

      if (request.url.path.endsWith('/auth/refresh')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'message': 'Refreshed',
            'data': {
              'access_token': 'fresh-access',
              'refresh_token': 'fresh-refresh',
            },
          }),
          200,
        );
      }

      return http.Response(jsonEncode({'success': false, 'message': 'Not Found'}), 404);
    });

    final client = ApiClient(
      tokenStorage: storage,
      httpClient: mockClient,
      baseUrl: 'http://127.0.0.1:8000/api/v1',
    );

    final res = await client.get('/auth/me');
    expect(res.success, isTrue);
    expect(meAttempts, 2);
    expect(await storage.getAccessToken(), 'fresh-access');
    expect(await storage.getRefreshToken(), 'fresh-refresh');
  });

  testWidgets('Teacher login routes to TeacherShell and Student login routes to StudentShell', (tester) async {
    Future<void> runRoleFlow(String role, String expectedTitle) async {
      final storage = MemoryTokenStorage();
      final mockClient = MockClient((request) async {
        if (request.url.path.endsWith('/auth/login')) {
          return http.Response(
            jsonEncode({
              'success': true,
              'message': 'Login berhasil.',
              'data': {
                'access_token': 'tok-1',
                'refresh_token': 'ref-1',
                'user': {
                  'id': 'u-role',
                  'full_name': 'Pengguna $role',
                  'email': '$role@example.com',
                  'role': role,
                  'must_change_password': false,
                },
              },
            }),
            200,
          );
        }
        if (request.url.path.endsWith('/classes')) {
          return http.Response(
            jsonEncode({'success': true, 'message': 'OK', 'data': []}),
            200,
          );
        }
        return http.Response(jsonEncode({'success': true, 'message': 'OK', 'data': null}), 200);
      });

      await tester.pumpWidget(
        EduSmartApp(
          key: UniqueKey(),
          tokenStorage: storage,
          httpClient: mockClient,
          baseUrl: 'http://127.0.0.1:8000/api/v1',
        ),
      );
      await tester.pumpAndSettle();

      await tester.enterText(find.byType(TextFormField).at(0), '$role@example.com');
      await tester.enterText(find.byType(TextFormField).at(1), 'Password!123');
      await tester.tap(find.text('Masuk'));
      await tester.pumpAndSettle();

      expect(find.text(expectedTitle), findsOneWidget);
    }

    await runRoleFlow('teacher', 'Beranda Guru');
    await runRoleFlow('student', 'Beranda Siswa');
  });

  testWidgets('Admin role is rejected on mobile app login', (tester) async {
    final storage = MemoryTokenStorage();
    final mockClient = MockClient((request) async {
      if (request.url.path.endsWith('/auth/login')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'message': 'Login berhasil.',
            'data': {
              'access_token': 'tok-admin',
              'refresh_token': 'ref-admin',
              'user': {
                'id': 'u-admin',
                'full_name': 'Admin',
                'email': 'admin@example.com',
                'role': 'admin',
                'must_change_password': false,
              },
            },
          }),
          200,
        );
      }
      return http.Response(jsonEncode({'success': true, 'message': 'OK', 'data': null}), 200);
    });

    await tester.pumpWidget(
      EduSmartApp(
        tokenStorage: storage,
        httpClient: mockClient,
        baseUrl: 'http://127.0.0.1:8000/api/v1',
      ),
    );
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextFormField).at(0), 'admin@example.com');
    await tester.enterText(find.byType(TextFormField).at(1), 'AdminPass!123');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(find.text('Akun Admin hanya dapat digunakan melalui Web Dashboard.'), findsOneWidget);
    expect(await storage.getAccessToken(), isNull);
  });

  testWidgets('Must-change-password flag forces ChangePasswordScreen', (tester) async {
    final storage = MemoryTokenStorage();
    final mockClient = MockClient((request) async {
      if (request.url.path.endsWith('/auth/login')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'message': 'Login berhasil.',
            'data': {
              'access_token': 'tok-tmp',
              'refresh_token': 'ref-tmp',
              'user': {
                'id': 'u-tmp',
                'full_name': 'Guru Baru',
                'email': 'guru.baru@example.com',
                'role': 'teacher',
                'must_change_password': true,
              },
            },
          }),
          200,
        );
      }
      return http.Response(jsonEncode({'success': true, 'message': 'OK', 'data': null}), 200);
    });

    await tester.pumpWidget(
      EduSmartApp(
        tokenStorage: storage,
        httpClient: mockClient,
        baseUrl: 'http://127.0.0.1:8000/api/v1',
      ),
    );
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextFormField).at(0), 'guru.baru@example.com');
    await tester.enterText(find.byType(TextFormField).at(1), 'TempPass!123');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(find.text('Ganti Password'), findsOneWidget);
    expect(find.textContaining('Anda menggunakan password awal'), findsOneWidget);
  });

  testWidgets('RegisterScreen does not send role field and requires policy consent', (tester) async {
    final storage = MemoryTokenStorage();
    Map<String, dynamic>? capturedBody;

    final mockClient = MockClient((request) async {
      if (request.url.path.endsWith('/auth/register')) {
        capturedBody = jsonDecode(request.body) as Map<String, dynamic>;
        return http.Response(
          jsonEncode({
            'success': true,
            'message': 'Registrasi berhasil.',
            'data': {
              'user': {
                'id': 'u-reg',
                'full_name': 'Siswa Baru',
                'email': 'siswa.baru@example.com',
                'role': 'student',
              },
            },
          }),
          201,
        );
      }
      return http.Response(jsonEncode({'success': false, 'message': 'Unauthorized'}), 401);
    });

    await tester.pumpWidget(
      EduSmartApp(
        tokenStorage: storage,
        httpClient: mockClient,
        baseUrl: 'http://127.0.0.1:8000/api/v1',
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.text('Aktivasi Akun (Pra-Registrasi)'));
    await tester.pumpAndSettle();

    expect(find.text('Registrasi Pengguna'), findsOneWidget);
    final fields = find.byType(TextFormField);
    await tester.enterText(fields.at(0), 'Siswa Baru');
    await tester.enterText(fields.at(1), '20260099');
    await tester.enterText(fields.at(2), 'EDU-ABCD-EFGH-JKLM');
    await tester.enterText(fields.at(3), 'siswa.baru@example.com');
    await tester.enterText(fields.at(5), 'Password!123');
    await tester.enterText(fields.at(6), 'Password!123');

    // Scroll to checkbox & submit button
    await tester.ensureVisible(find.byType(CheckboxListTile));
    await tester.tap(find.byType(CheckboxListTile));
    await tester.ensureVisible(find.text('Daftar & Aktifkan Akun'));
    await tester.tap(find.text('Daftar & Aktifkan Akun'));
    await tester.pumpAndSettle();

    expect(capturedBody, isNotNull);
    expect(capturedBody!.containsKey('role'), isFalse);
    expect(capturedBody!['identity_number'], '20260099');
  });
}
