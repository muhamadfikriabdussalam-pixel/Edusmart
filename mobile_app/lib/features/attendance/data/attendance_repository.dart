import '../../../core/network/api_client.dart';

class AttendanceSessionModel {
  const AttendanceSessionModel({
    required this.id,
    required this.classId,
    required this.className,
    required this.title,
    required this.attendanceDate,
    required this.status,
    this.recordedCount = 0,
  });

  final String id;
  final String classId;
  final String className;
  final String title;
  final String attendanceDate;
  final String status;
  final int recordedCount;

  factory AttendanceSessionModel.fromJson(Map<String, dynamic> json) {
    return AttendanceSessionModel(
      id: (json['id'] ?? '').toString(),
      classId: (json['class_id'] ?? '').toString(),
      className: (json['class_name'] ?? '').toString(),
      title: (json['title'] ?? '').toString(),
      attendanceDate: (json['attendance_date'] ?? '').toString(),
      status: (json['status'] ?? 'open').toString(),
      recordedCount: int.tryParse((json['recorded_count'] ?? '0').toString()) ?? 0,
    );
  }
}

class AttendanceRecordModel {
  const AttendanceRecordModel({
    required this.id,
    required this.sessionId,
    required this.studentId,
    required this.studentName,
    required this.attendanceStatus,
    required this.attendanceMethod,
    required this.verificationStatus,
    this.sessionTitle,
    this.className,
    this.attendanceDate,
    this.notes,
  });

  final String id;
  final String sessionId;
  final String studentId;
  final String studentName;
  final String attendanceStatus;
  final String attendanceMethod;
  final String verificationStatus;
  final String? sessionTitle;
  final String? className;
  final String? attendanceDate;
  final String? notes;

  factory AttendanceRecordModel.fromJson(Map<String, dynamic> json) {
    return AttendanceRecordModel(
      id: (json['id'] ?? '').toString(),
      sessionId: (json['session_id'] ?? '').toString(),
      studentId: (json['student_id'] ?? '').toString(),
      studentName: (json['student_name'] ?? '').toString(),
      attendanceStatus: (json['attendance_status'] ?? '').toString(),
      attendanceMethod: (json['attendance_method'] ?? 'manual').toString(),
      verificationStatus: (json['verification_status'] ?? 'verified').toString(),
      sessionTitle: json['session_title']?.toString(),
      className: json['class_name']?.toString(),
      attendanceDate: json['attendance_date']?.toString(),
      notes: json['notes']?.toString(),
    );
  }
}

class ClassStudentRosterItem {
  const ClassStudentRosterItem({
    required this.studentId,
    required this.fullName,
    this.studentNumber,
    this.hasBiometricConsent = false,
  });

  final String studentId;
  final String fullName;
  final String? studentNumber;
  final bool hasBiometricConsent;

  factory ClassStudentRosterItem.fromJson(Map<String, dynamic> json) {
    return ClassStudentRosterItem(
      studentId: (json['student_id'] ?? '').toString(),
      fullName: (json['full_name'] ?? '').toString(),
      studentNumber: json['student_number']?.toString(),
      hasBiometricConsent: json['has_biometric_consent'] == true,
    );
  }
}

class AttendanceSessionDetail {
  const AttendanceSessionDetail({
    required this.session,
    required this.students,
    required this.records,
  });

  final AttendanceSessionModel session;
  final List<ClassStudentRosterItem> students;
  final List<AttendanceRecordModel> records;
}

class AttendanceRepository {
  AttendanceRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<List<AttendanceSessionModel>> fetchSessions({String? classId}) async {
    final query = <String, String>{'limit': '50'};
    if (classId != null && classId.isNotEmpty) {
      query['class_id'] = classId;
    }
    final res = await _api.get('/attendance/sessions', query: query);
    final list = res.data;
    if (list is! List) return const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(AttendanceSessionModel.fromJson)
        .toList();
  }

  Future<AttendanceSessionModel> createSession({
    required String classId,
    required String title,
    required String attendanceDate,
  }) async {
    final res = await _api.post('/attendance/sessions', body: {
      'class_id': classId,
      'title': title.trim(),
      'attendance_date': attendanceDate,
    });
    return AttendanceSessionModel.fromJson(res.data as Map<String, dynamic>);
  }

  Future<AttendanceSessionDetail> fetchSessionDetail(String sessionId) async {
    final res = await _api.get('/attendance/sessions/$sessionId');
    final data = res.data as Map<String, dynamic>;
    final students = (data['students'] as List? ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(ClassStudentRosterItem.fromJson)
        .toList();
    final records = (data['records'] as List? ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(AttendanceRecordModel.fromJson)
        .toList();
    return AttendanceSessionDetail(
      session: AttendanceSessionModel.fromJson(data['session'] as Map<String, dynamic>),
      students: students,
      records: records,
    );
  }

  Future<void> closeSession(String sessionId) async {
    await _api.patch('/attendance/sessions/$sessionId/close', body: {});
  }

  Future<AttendanceRecordModel> recordManual({
    required String sessionId,
    required String studentId,
    required String status,
    String? notes,
  }) async {
    final res = await _api.post('/attendance/sessions/$sessionId/records/manual', body: {
      'student_id': studentId,
      'attendance_status': status,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
    });
    return AttendanceRecordModel.fromJson(res.data as Map<String, dynamic>);
  }

  Future<AttendanceRecordModel> correctRecord({
    required String recordId,
    required String status,
    String? notes,
  }) async {
    final res = await _api.patch('/attendance/records/$recordId', body: {
      'attendance_status': status,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
    });
    return AttendanceRecordModel.fromJson(res.data as Map<String, dynamic>);
  }

  Future<List<AttendanceRecordModel>> fetchHistory({String? classId}) async {
    final query = <String, String>{'limit': '50'};
    if (classId != null && classId.isNotEmpty) {
      query['class_id'] = classId;
    }
    final res = await _api.get('/attendance/history', query: query);
    final list = res.data;
    if (list is! List) return const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(AttendanceRecordModel.fromJson)
        .toList();
  }

  Future<Map<String, dynamic>?> fetchMyConsent() async {
    final res = await _api.get('/attendance/consents/me');
    return res.data is Map<String, dynamic> ? res.data as Map<String, dynamic> : null;
  }

  Future<Map<String, dynamic>> grantConsent({
    required String consentSource,
    String? guardianName,
    String policyVersion = '1.0',
  }) async {
    final res = await _api.post('/attendance/consents', body: {
      'consent_source': consentSource,
      if (guardianName != null && guardianName.trim().isNotEmpty) 'guardian_name': guardianName.trim(),
      'policy_version': policyVersion,
    });
    return res.data as Map<String, dynamic>;
  }

  Future<void> withdrawConsent({required String studentId, String? reason}) async {
    await _api.post('/attendance/consents/withdraw', body: {
      'student_id': studentId,
      if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
    });
  }

  Future<List<Map<String, dynamic>>> fetchMyFaceEmbeddings() async {
    final res = await _api.get('/attendance/face/embeddings/me');
    final list = res.data;
    if (list is! List) return const [];
    return list.whereType<Map<String, dynamic>>().toList();
  }

  Future<Map<String, dynamic>> enrollFace({
    required String filePath,
    required String fileName,
  }) async {
    final res = await _api.uploadFile(
      '/attendance/face/enroll',
      fieldName: 'file',
      filePath: filePath,
      fileName: fileName,
    );
    return res.data as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> recognizeSessionFace({
    required String sessionId,
    required String filePath,
    required String fileName,
  }) async {
    final res = await _api.uploadFile(
      '/attendance/sessions/$sessionId/recognize',
      fieldName: 'file',
      filePath: filePath,
      fileName: fileName,
    );
    return res.data as Map<String, dynamic>;
  }

  Future<AttendanceRecordModel> confirmFaceRecord({
    required String sessionId,
    required String studentId,
    required String status,
    double? confidenceScore,
    String? notes,
  }) async {
    final res = await _api.post('/attendance/sessions/$sessionId/records/face-confirm', body: {
      'student_id': studentId,
      'attendance_status': status,
      'confidence_score': ?confidenceScore,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
    });
    return AttendanceRecordModel.fromJson(res.data as Map<String, dynamic>);
  }
}
