import 'dart:convert';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:provider/provider.dart';

import 'package:edusmart_mobile/app.dart';
import 'package:edusmart_mobile/core/network/api_client.dart';
import 'package:edusmart_mobile/core/network/token_storage.dart';
import 'package:edusmart_mobile/features/assistant/data/assistant_repository.dart';
import 'package:edusmart_mobile/features/ecolens/data/ecolens_repository.dart';
import 'package:edusmart_mobile/features/ecolens/presentation/ecolens_page.dart';

void main() {
  testWidgets('Student navigates AI Assistant chat and sees KB citations', (WidgetTester tester) async {
    final storage = MemoryTokenStorage();
    await storage.saveTokens(accessToken: 'tok-stu', refreshToken: 'ref-stu');

    bool messageSent = false;
    final mockClient = MockClient((request) async {
      final path = request.url.path;
      if (path.endsWith('/auth/me')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'user': {
                'id': 'stu-1',
                'full_name': 'Sari Siswa',
                'email': 'sari@edusmart.test',
                'role': 'student',
                'must_change_password': false,
              },
            },
          }),
          200,
        );
      }
      if (path.endsWith('/classes')) {
        return http.Response(jsonEncode({'success': true, 'data': []}), 200);
      }
      if (path.endsWith('/assistant/conversations') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': [
              {'id': 'conv-1', 'title': 'Belajar Pemilahan 3R', 'message_count': 0},
            ],
          }),
          200,
        );
      }
      if (path.endsWith('/assistant/conversations/conv-1') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'conversation': {'id': 'conv-1', 'title': 'Belajar Pemilahan 3R'},
              'messages': messageSent
                  ? [
                      {'id': 'm1', 'sender_type': 'user', 'message_text': 'Apa itu Reduce?'},
                      {
                        'id': 'm2',
                        'sender_type': 'assistant',
                        'message_text': 'Reduce berarti mengurangi timbulan sampah.',
                        'references_data': [
                          {'title': 'Prinsip 3R Sekolah', 'source_name': 'KLHK Adiwiyata'}
                        ],
                        'model_name': 'gemini-2.5-flash',
                      },
                    ]
                  : [],
            },
          }),
          200,
        );
      }
      if (path.endsWith('/assistant/conversations/conv-1/messages') && request.method == 'POST') {
        messageSent = true;
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'user_message': {'id': 'm1', 'sender_type': 'user', 'message_text': 'Apa itu Reduce?'},
              'assistant_message': {
                'id': 'm2',
                'sender_type': 'assistant',
                'message_text': 'Reduce berarti mengurangi timbulan sampah.',
                'references_data': [
                  {'title': 'Prinsip 3R Sekolah', 'source_name': 'KLHK Adiwiyata'}
                ],
                'model_name': 'gemini-2.5-flash',
              },
              'insufficient_context': false,
            },
          }),
          201,
        );
      }
      return http.Response(jsonEncode({'success': true, 'data': []}), 200);
    });

    await tester.pumpWidget(
      EduSmartApp(
        tokenStorage: storage,
        httpClient: mockClient,
        baseUrl: 'http://127.0.0.1:8000/api/v1',
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.text('AI Assistant').last);
    await tester.pumpAndSettle();

    expect(find.text('Belajar Pemilahan 3R'), findsOneWidget);
    await tester.tap(find.text('Belajar Pemilahan 3R'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField), 'Apa itu Reduce?');
    await tester.tap(find.byTooltip('Kirim'));
    await tester.pumpAndSettle();

    expect(messageSent, isTrue);
    expect(find.text('Reduce berarti mengurangi timbulan sampah.'), findsOneWidget);
    expect(find.textContaining('Prinsip 3R Sekolah'), findsOneWidget);
  });

  testWidgets('EcoLensPage picks image, analyzes, and renders Knowledge Base guidance', (WidgetTester tester) async {
    final tmpFile = File('${Directory.systemTemp.path}/ecolens_widget_test.png');
    tmpFile.writeAsBytesSync(
      base64Decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='),
    );
    addTearDown(() {
      PaintingBinding.instance.imageCache.clear();
      try {
        if (tmpFile.existsSync()) tmpFile.deleteSync();
      } catch (_) {}
    });

    final storage = MemoryTokenStorage();
    await storage.saveTokens(accessToken: 'tok-eco', refreshToken: 'ref-eco');

    final mockClient = MockClient((request) async {
      final path = request.url.path;
      if (path.endsWith('/ecolens/history')) {
        return http.Response(jsonEncode({'success': true, 'data': []}), 200);
      }
      if (path.endsWith('/ecolens/knowledge-base')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': [
              {
                'category_key': 'plastic',
                'display_name': 'Plastik (Plastic)',
                'sorting_guide': 'Bilas botol PET sebelum didaur ulang.',
              }
            ],
          }),
          200,
        );
      }
      if (path.endsWith('/ecolens/analyze')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'id': 'scan-1',
              'processing_status': 'completed',
              'predicted_label': 'plastic',
              'confidence_score': 0.935,
              'model_version': '1.0.0-mobilenetv2-trashnet',
              'result_data': {
                'is_uncertain': false,
                'knowledge': {
                  'display_name': 'Plastik (Plastic)',
                  'characteristics': 'Polimer sintetis ringan dan tahan air.',
                  'sorting_guide': 'Kosongkan cairan lalu pipihkan botol PET.',
                  'management_recommendation': 'Setorkan ke Bank Sampah Sekolah.',
                  'source_reference': 'KLHK RI',
                },
              },
            },
          }),
          201,
        );
      }
      return http.Response(jsonEncode({'success': true, 'data': []}), 200);
    });

    final apiClient = ApiClient(
      tokenStorage: storage,
      httpClient: mockClient,
      baseUrl: 'http://127.0.0.1:8000/api/v1',
    );

    await tester.pumpWidget(
      MultiProvider(
        providers: [
          Provider<EcolensRepository>(
            create: (_) => EcolensRepository(apiClient: apiClient),
          ),
          Provider<AssistantRepository>(
            create: (_) => AssistantRepository(apiClient: apiClient),
          ),
        ],
        child: MaterialApp(
          home: EcoLensPage(
            onPickImageOverride: (_) async => (path: tmpFile.path, name: 'bottle.png'),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.text('Galeri'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 100));

    await tester.runAsync(() async {
      await tester.tap(find.text('Analisis Gambar'));
      await Future<void>.delayed(const Duration(milliseconds: 100));
    });
    await tester.pumpAndSettle();

    expect(find.text('Kategori: PLASTIC'), findsOneWidget);
    expect(find.textContaining('Kosongkan cairan lalu pipihkan botol PET.'), findsOneWidget);
  });
}
