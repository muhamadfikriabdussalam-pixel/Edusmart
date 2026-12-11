import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'package:edusmart_mobile/app.dart';
import 'package:edusmart_mobile/core/network/token_storage.dart';

void main() {
  testWidgets('Teacher Smart Attendance opens session and shows 5-status manual checklist', (WidgetTester tester) async {
    String recordedStatus = '';
    final storage = MemoryTokenStorage();
    await storage.saveTokens(accessToken: 'tok-teacher', refreshToken: 'ref-teacher');

    final mockClient = MockClient((request) async {
      final path = request.url.path;
      if (path.endsWith('/auth/me')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'user': {
                'id': 't-1',
                'full_name': 'Ibu Siti',
                'email': 'siti@edusmart.test',
                'role': 'teacher',
                'must_change_password': false,
              },
            },
          }),
          200,
        );
      }
      if (path.endsWith('/classes')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': [
              {
                'id': 'c-1',
                'class_name': 'X IPA 1',
                'subject_name': 'Biologi',
                'academic_year': '2026/2027',
                'status': 'active',
                'student_count': 1,
              },
            ],
          }),
          200,
        );
      }
      if (path.endsWith('/attendance/sessions') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': [
              {
                'id': 'sess-1',
                'class_id': 'c-1',
                'class_name': 'X IPA 1',
                'title': 'Presensi Pagi',
                'attendance_date': '2026-12-11',
                'status': 'open',
                'recorded_count': recordedStatus.isEmpty ? 0 : 1,
              },
            ],
          }),
          200,
        );
      }
      if (path.endsWith('/attendance/sessions/sess-1') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'session': {
                'id': 'sess-1',
                'class_id': 'c-1',
                'class_name': 'X IPA 1',
                'title': 'Presensi Pagi',
                'attendance_date': '2026-12-11',
                'status': 'open',
                'recorded_count': recordedStatus.isEmpty ? 0 : 1,
              },
              'students': [
                {
                  'student_id': 'stu-1',
                  'full_name': 'Budi Santoso',
                  'student_number': '1001',
                  'has_biometric_consent': false,
                },
              ],
              'records': recordedStatus.isEmpty
                  ? []
                  : [
                      {
                        'id': 'rec-1',
                        'session_id': 'sess-1',
                        'student_id': 'stu-1',
                        'student_name': 'Budi Santoso',
                        'attendance_status': recordedStatus,
                        'attendance_method': 'manual',
                        'verification_status': 'verified',
                      },
                    ],
            },
          }),
          200,
        );
      }
      if (path.endsWith('/attendance/sessions/sess-1/records/manual') && request.method == 'POST') {
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        recordedStatus = body['attendance_status'].toString();
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'id': 'rec-1',
              'session_id': 'sess-1',
              'student_id': 'stu-1',
              'student_name': 'Budi Santoso',
              'attendance_status': recordedStatus,
              'attendance_method': 'manual',
              'verification_status': 'verified',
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

    expect(find.text('Selamat datang, Ibu Siti'), findsOneWidget);
    await tester.tap(find.text('Presensi'));
    await tester.pumpAndSettle();

    expect(find.text('Presensi Pagi'), findsOneWidget);
    await tester.tap(find.text('Presensi Pagi'));
    await tester.pumpAndSettle();

    expect(find.text('Budi Santoso'), findsOneWidget);
    expect(find.text('PRESENT'), findsOneWidget);
    expect(find.text('LATE'), findsOneWidget);
    expect(find.text('ABSENT'), findsOneWidget);
    expect(find.text('EXCUSED'), findsOneWidget);
    expect(find.text('SICK'), findsOneWidget);

    await tester.tap(find.text('SICK'));
    await tester.pumpAndSettle();
    expect(recordedStatus, equals('sick'));
  });

  testWidgets('Student submits assignment, completes material (+10 pts), and finishes quiz', (WidgetTester tester) async {
    int ecoPoints = 0;
    bool materialDone = false;
    bool submittedHomework = false;
    final storage = MemoryTokenStorage();
    await storage.saveTokens(accessToken: 'tok-student', refreshToken: 'ref-student');

    final mockClient = MockClient((request) async {
      final path = request.url.path;
      if (path.endsWith('/auth/me')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'user': {
                'id': 's-1',
                'full_name': 'Budi Siswa',
                'email': 'budi@edusmart.test',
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
      if (path.endsWith('/assignments') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': [
              {
                'id': 'asg-1',
                'class_id': 'c-1',
                'class_name': 'X IPA 1',
                'title': 'Tugas Daur Ulang',
                'status': 'published',
                'my_submission_status': submittedHomework ? 'submitted' : null,
                'my_assessment_status': submittedHomework ? 'pending_review' : null,
                'my_submission_id': submittedHomework ? 'sub-1' : null,
              },
            ],
          }),
          200,
        );
      }
      if (path.endsWith('/assignments/asg-1') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'assignment': {
                'id': 'asg-1',
                'class_id': 'c-1',
                'class_name': 'X IPA 1',
                'title': 'Tugas Daur Ulang',
                'description': 'Jelaskan pemilahan plastik.',
                'status': 'published',
                'teacher_name': 'Ibu Siti',
              },
              'files': [],
              'my_submission': submittedHomework
                  ? {
                      'id': 'sub-1',
                      'assignment_id': 'asg-1',
                      'student_id': 's-1',
                      'student_name': 'Budi Siswa',
                      'status': 'submitted',
                      'assessment_status': 'pending_review',
                      'submission_version': 1,
                    }
                  : null,
            },
          }),
          200,
        );
      }
      if (path.endsWith('/assignments/asg-1/submissions') && request.method == 'POST') {
        submittedHomework = true;
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'id': 'sub-1',
              'assignment_id': 'asg-1',
              'student_id': 's-1',
              'student_name': 'Budi Siswa',
              'status': 'submitted',
              'assessment_status': 'pending_review',
              'submission_version': 1,
            },
          }),
          201,
        );
      }
      if (path.endsWith('/submissions/sub-1/result')) {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'submission': {
                'id': 'sub-1',
                'assignment_id': 'asg-1',
                'student_id': 's-1',
                'student_name': 'Budi Siswa',
                'status': 'submitted',
                'assessment_status': 'pending_review',
                'submission_version': 1,
              },
              'files': [],
              'grade': null,
              'feedback': [],
            },
          }),
          200,
        );
      }
      if (path.endsWith('/materials') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': [
              {
                'id': 'mat-1',
                'title': 'Pengenalan Bank Sampah',
                'category': 'Ekologi',
                'status': 'published',
                'progress_status': materialDone ? 'completed' : null,
              },
            ],
          }),
          200,
        );
      }
      if (path.endsWith('/materials/mat-1') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'id': 'mat-1',
              'title': 'Pengenalan Bank Sampah',
              'category': 'Ekologi',
              'status': 'published',
              'content': 'Pemilahan 3R sangat penting.',
              'progress_status': materialDone ? 'completed' : null,
            },
          }),
          200,
        );
      }
      if (path.endsWith('/learning/progress') && request.method == 'POST') {
        materialDone = true;
        ecoPoints += 10;
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {'id': 'prog-1', 'progress_status': 'completed', 'points_awarded': 10},
          }),
          200,
        );
      }
      if (path.endsWith('/points/balance')) {
        return http.Response(jsonEncode({'success': true, 'data': {'balance': ecoPoints}}), 200);
      }
      if (path.endsWith('/points/history')) {
        return http.Response(jsonEncode({'success': true, 'data': []}), 200);
      }
      if (path.endsWith('/quizzes') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': [
              {
                'id': 'quiz-1',
                'title': 'Kuis Daur Ulang',
                'status': 'published',
                'question_count': 1,
              },
            ],
          }),
          200,
        );
      }
      if (path.endsWith('/quizzes/quiz-1') && request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {
              'quiz': {'id': 'quiz-1', 'title': 'Kuis Daur Ulang', 'status': 'published'},
              'questions': [
                {
                  'id': 'q-1',
                  'question_text': 'Warna tempat sampah organik?',
                  'question_type': 'multiple_choice',
                  'points': 10,
                  'options': [
                    {'id': 'opt-1', 'option_text': 'Hijau'},
                    {'id': 'opt-2', 'option_text': 'Merah'},
                  ],
                },
              ],
            },
          }),
          200,
        );
      }
      if (path.endsWith('/quizzes/quiz-1/attempts') && request.method == 'POST') {
        return http.Response(jsonEncode({'success': true, 'data': {'id': 'att-1'}}), 201);
      }
      if (path.endsWith('/quiz-attempts/att-1/answers') && request.method == 'POST') {
        return http.Response(jsonEncode({'success': true, 'data': {'id': 'ans-1'}}), 200);
      }
      if (path.endsWith('/quiz-attempts/att-1/submit') && request.method == 'POST') {
        ecoPoints += 10;
        return http.Response(
          jsonEncode({
            'success': true,
            'data': {'id': 'att-1', 'score': 100, 'points_awarded': 10},
          }),
          200,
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

    // 1) Student submits homework via Tugas tab
    await tester.tap(find.text('Tugas').last);
    await tester.pumpAndSettle();
    expect(find.text('Tugas Daur Ulang'), findsOneWidget);

    await tester.tap(find.text('Tugas Daur Ulang'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'Plastik harus dipilah sesuai kode resin.');
    await tester.tap(find.text('Kirim Tugas'));
    await tester.pumpAndSettle();
    expect(submittedHomework, isTrue);

    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.tap(find.text('Beranda'));
    await tester.pumpAndSettle();

    // 2) Student completes material and earns +10 Eco Points
    await tester.tap(find.text('Materi Belajar'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pengenalan Bank Sampah'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tandai Selesai (+10 Eco Points)'));
    await tester.pumpAndSettle();
    expect(ecoPoints, equals(10));

    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.pageBack();
    await tester.pumpAndSettle();

    // 3) Student takes quiz and sees backend-computed score
    await tester.tap(find.text('Kuis & Poin'));
    await tester.pumpAndSettle();
    expect(find.text('10 Poin'), findsOneWidget);

    await tester.tap(find.text('Kuis Daur Ulang'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Mulai Kuis'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Hijau'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kirim Jawaban'));
    await tester.pumpAndSettle();

    expect(find.text('Hasil Kuis'), findsOneWidget);
    expect(find.text('Skor: 100%'), findsOneWidget);
    expect(ecoPoints, equals(20));
  });
}
