import '../../../core/network/api_client.dart';

class AssignmentModel {
  const AssignmentModel({
    required this.id,
    required this.classId,
    required this.className,
    required this.title,
    required this.status,
    this.description,
    this.teacherName,
    this.deadlineAt,
    this.mySubmissionStatus,
    this.myAssessmentStatus,
    this.mySubmissionId,
  });

  final String id;
  final String classId;
  final String className;
  final String title;
  final String status;
  final String? description;
  final String? teacherName;
  final String? deadlineAt;
  final String? mySubmissionStatus;
  final String? myAssessmentStatus;
  final String? mySubmissionId;

  factory AssignmentModel.fromJson(Map<String, dynamic> json) {
    return AssignmentModel(
      id: (json['id'] ?? '').toString(),
      classId: (json['class_id'] ?? '').toString(),
      className: (json['class_name'] ?? '').toString(),
      title: (json['title'] ?? '').toString(),
      status: (json['status'] ?? 'draft').toString(),
      description: json['description']?.toString(),
      teacherName: json['teacher_name']?.toString(),
      deadlineAt: json['deadline_at']?.toString(),
      mySubmissionStatus: json['my_submission_status']?.toString(),
      myAssessmentStatus: json['my_assessment_status']?.toString(),
      mySubmissionId: json['my_submission_id']?.toString(),
    );
  }
}

class SubmissionSummary {
  const SubmissionSummary({
    required this.id,
    required this.assignmentId,
    required this.studentId,
    required this.studentName,
    required this.status,
    required this.assessmentStatus,
    this.submissionVersion = 1,
    this.allowResubmission = false,
    this.submissionText,
    this.returnNotes,
    this.submittedAt,
    this.score,
    this.maxScore,
    this.filesCount = 0,
  });

  final String id;
  final String assignmentId;
  final String studentId;
  final String studentName;
  final String status;
  final String assessmentStatus;
  final int submissionVersion;
  final bool allowResubmission;
  final String? submissionText;
  final String? returnNotes;
  final String? submittedAt;
  final double? score;
  final double? maxScore;
  final int filesCount;

  factory SubmissionSummary.fromJson(Map<String, dynamic> json) {
    return SubmissionSummary(
      id: (json['id'] ?? '').toString(),
      assignmentId: (json['assignment_id'] ?? '').toString(),
      studentId: (json['student_id'] ?? '').toString(),
      studentName: (json['student_name'] ?? '').toString(),
      status: (json['status'] ?? 'submitted').toString(),
      assessmentStatus: (json['assessment_status'] ?? 'pending_review').toString(),
      submissionVersion: int.tryParse((json['submission_version'] ?? '1').toString()) ?? 1,
      allowResubmission: json['allow_resubmission'] == true,
      submissionText: json['submission_text']?.toString(),
      returnNotes: json['return_notes']?.toString(),
      submittedAt: json['submitted_at']?.toString(),
      score: json['score'] != null ? double.tryParse(json['score'].toString()) : null,
      maxScore: json['max_score'] != null ? double.tryParse(json['max_score'].toString()) : null,
      filesCount: int.tryParse((json['files_count'] ?? '0').toString()) ?? 0,
    );
  }
}

class SubmissionResultDetail {
  const SubmissionResultDetail({
    required this.submission,
    required this.files,
    required this.feedbackList,
    this.score,
    this.maxScore,
  });

  final SubmissionSummary submission;
  final List<Map<String, dynamic>> files;
  final List<Map<String, dynamic>> feedbackList;
  final double? score;
  final double? maxScore;
}

class AssignmentRepository {
  AssignmentRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<List<AssignmentModel>> fetchAssignments({String? classId, String? status}) async {
    final query = <String, String>{'limit': '50'};
    if (classId != null && classId.isNotEmpty) query['class_id'] = classId;
    if (status != null && status.isNotEmpty) query['status'] = status;
    final res = await _api.get('/assignments', query: query);
    final list = res.data;
    if (list is! List) return const [];
    return list.whereType<Map<String, dynamic>>().map(AssignmentModel.fromJson).toList();
  }

  Future<Map<String, dynamic>> fetchAssignmentDetail(String assignmentId) async {
    final res = await _api.get('/assignments/$assignmentId');
    return res.data as Map<String, dynamic>;
  }

  Future<AssignmentModel> createAssignment({
    required String classId,
    required String title,
    required String description,
    String? deadlineAt,
    String status = 'published',
  }) async {
    final res = await _api.post('/assignments', body: {
      'class_id': classId,
      'title': title.trim(),
      'description': description.trim(),
      if (deadlineAt != null && deadlineAt.isNotEmpty) 'deadline_at': deadlineAt,
      'status': status,
    });
    return AssignmentModel.fromJson(res.data as Map<String, dynamic>);
  }

  Future<void> publishAssignment(String id) async {
    await _api.patch('/assignments/$id/publish', body: {});
  }

  Future<void> closeAssignment(String id) async {
    await _api.patch('/assignments/$id/close', body: {});
  }

  Future<SubmissionSummary> submitAssignment({
    required String assignmentId,
    String? submissionText,
  }) async {
    final res = await _api.post('/assignments/$assignmentId/submissions', body: {
      if (submissionText != null && submissionText.trim().isNotEmpty) 'submission_text': submissionText.trim(),
    });
    return SubmissionSummary.fromJson(res.data as Map<String, dynamic>);
  }

  Future<void> uploadSubmissionFile({
    required String submissionId,
    required String filePath,
    required String fileName,
  }) async {
    await _api.uploadFile(
      '/submissions/$submissionId/files',
      fieldName: 'file',
      filePath: filePath,
      fileName: fileName,
    );
  }

  Future<List<SubmissionSummary>> fetchSubmissions(String assignmentId) async {
    final res = await _api.get('/assignments/$assignmentId/submissions');
    final list = res.data;
    if (list is! List) return const [];
    return list.whereType<Map<String, dynamic>>().map(SubmissionSummary.fromJson).toList();
  }

  Future<SubmissionResultDetail> fetchSubmissionResult(String submissionId) async {
    final res = await _api.get('/submissions/$submissionId/result');
    final data = res.data as Map<String, dynamic>;
    final grade = data['grade'] as Map<String, dynamic>?;
    return SubmissionResultDetail(
      submission: SubmissionSummary.fromJson(data['submission'] as Map<String, dynamic>),
      files: (data['files'] as List? ?? const []).whereType<Map<String, dynamic>>().toList(),
      feedbackList: (data['feedback'] as List? ?? const []).whereType<Map<String, dynamic>>().toList(),
      score: grade != null ? double.tryParse(grade['score'].toString()) : null,
      maxScore: grade != null ? double.tryParse(grade['max_score'].toString()) : null,
    );
  }

  Future<void> gradeSubmission({
    required String submissionId,
    required double score,
    double maxScore = 100,
  }) async {
    await _api.post('/submissions/$submissionId/grade', body: {
      'score': score,
      'max_score': maxScore,
    });
  }

  Future<void> addFeedback({
    required String submissionId,
    required String feedbackText,
  }) async {
    await _api.post('/submissions/$submissionId/feedback', body: {
      'feedback_text': feedbackText.trim(),
    });
  }

  Future<void> returnSubmission({
    required String submissionId,
    bool allowResubmission = true,
    String? returnNotes,
  }) async {
    await _api.post('/submissions/$submissionId/return', body: {
      'allow_resubmission': allowResubmission,
      if (returnNotes != null && returnNotes.trim().isNotEmpty) 'return_notes': returnNotes.trim(),
    });
  }
}
