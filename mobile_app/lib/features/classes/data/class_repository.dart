import '../../../core/network/api_client.dart';

class ClassSummary {
  const ClassSummary({
    required this.id,
    required this.className,
    required this.academicYear,
    this.gradeLevel,
    this.homeroomTeacherName,
    this.studentCount = 0,
    this.teacherCount = 0,
    this.status = 'active',
  });

  final String id;
  final String className;
  final String academicYear;
  final String? gradeLevel;
  final String? homeroomTeacherName;
  final int studentCount;
  final int teacherCount;
  final String status;

  factory ClassSummary.fromJson(Map<String, dynamic> json) {
    return ClassSummary(
      id: (json['id'] ?? '').toString(),
      className: (json['class_name'] ?? '').toString(),
      academicYear: (json['academic_year'] ?? '').toString(),
      gradeLevel: json['grade_level']?.toString(),
      homeroomTeacherName: json['homeroom_teacher_name']?.toString(),
      studentCount: int.tryParse((json['student_count'] ?? '0').toString()) ?? 0,
      teacherCount: int.tryParse((json['teacher_count'] ?? '0').toString()) ?? 0,
      status: (json['status'] ?? 'active').toString(),
    );
  }
}

class ClassRepository {
  ClassRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<List<ClassSummary>> fetchMyClasses() async {
    final res = await _api.get('/classes', query: {'status': 'active', 'limit': '50'});
    final list = res.data;
    if (list is! List) return const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(ClassSummary.fromJson)
        .toList();
  }
}
