import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'package:edusmart_mobile/app.dart';
import 'package:edusmart_mobile/core/network/token_storage.dart';

void main() {
  testWidgets('Shows LoginScreen when no session token is stored', (WidgetTester tester) async {
    final mockClient = MockClient((request) async {
      return http.Response(jsonEncode({'success': false, 'message': 'Unauthorized'}), 401);
    });

    await tester.pumpWidget(
      EduSmartApp(
        tokenStorage: MemoryTokenStorage(),
        httpClient: mockClient,
        baseUrl: 'http://127.0.0.1:8000/api/v1',
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Masuk Akun'), findsOneWidget);
    expect(find.text('Aktivasi Akun (Pra-Registrasi)'), findsOneWidget);
    expect(find.byType(TextFormField), findsNWidgets(2));
  });
}
