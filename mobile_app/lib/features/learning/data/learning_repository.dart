import '../../../core/network/api_client.dart';

class MaterialModel {
  const MaterialModel({
    required this.id,
    required this.title,
    required this.status,
    this.classId,
    this.className,
    this.description,
    this.category,
    this.content,
    this.progressStatus,
    this.progressPercentage = 0,
  });

  final String id;
  final String? classId;
  final String? className;
  final String title;
  final String? description;
  final String? category;
  final String? content;
  final String status;
  final String? progressStatus;
  final double progressPercentage;

  factory MaterialModel.fromJson(Map<String, dynamic> json) {
    return MaterialModel(
      id: (json['id'] ?? '').toString(),
      classId: json['class_id']?.toString(),
      className: json['class_name']?.toString(),
      title: (json['title'] ?? '').toString(),
      description: json['description']?.toString(),
      category: json['category']?.toString(),
      content: json['content']?.toString(),
      status: (json['status'] ?? 'draft').toString(),
      progressStatus: json['progress_status']?.toString(),
      progressPercentage: double.tryParse((json['progress_percentage'] ?? '0').toString()) ?? 0,
    );
  }
}

class QuizSummary {
  const QuizSummary({
    required this.id,
    required this.title,
    required this.status,
    this.classId,
    this.className,
    this.description,
    this.questionCount = 0,
  });

  final String id;
  final String? classId;
  final String? className;
  final String title;
  final String? description;
  final String status;
  final int questionCount;

  factory QuizSummary.fromJson(Map<String, dynamic> json) {
    return QuizSummary(
      id: (json['id'] ?? '').toString(),
      classId: json['class_id']?.toString(),
      className: json['class_name']?.toString(),
      title: (json['title'] ?? '').toString(),
      description: json['description']?.toString(),
      status: (json['status'] ?? 'draft').toString(),
      questionCount: int.tryParse((json['question_count'] ?? '0').toString()) ?? 0,
    );
  }
}

class LearningRepository {
  LearningRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<List<MaterialModel>> fetchMaterials() async {
    final res = await _api.get('/materials', query: {'limit': '50'});
    final list = res.data;
    if (list is! List) return const [];
    return list.whereType<Map<String, dynamic>>().map(MaterialModel.fromJson).toList();
  }

  Future<MaterialModel> fetchMaterialDetail(String id) async {
    final res = await _api.get('/materials/$id');
    return MaterialModel.fromJson(res.data as Map<String, dynamic>);
  }

  Future<MaterialModel> createMaterial({
    String? classId,
    required String title,
    String? category,
    String? description,
    String? content,
    String status = 'published',
  }) async {
    final res = await _api.post('/materials', body: {
      if (classId != null && classId.isNotEmpty) 'class_id': classId,
      'title': title.trim(),
      if (category != null && category.trim().isNotEmpty) 'category': category.trim(),
      if (description != null && description.trim().isNotEmpty) 'description': description.trim(),
      if (content != null && content.trim().isNotEmpty) 'content': content.trim(),
      'status': status,
    });
    return MaterialModel.fromJson(res.data as Map<String, dynamic>);
  }

  Future<Map<String, dynamic>> markMaterialCompleted(String materialId) async {
    final res = await _api.post('/learning/progress', body: {
      'material_id': materialId,
      'progress_status': 'completed',
      'progress_percentage': 100,
    });
    return res.data as Map<String, dynamic>;
  }

  Future<List<QuizSummary>> fetchQuizzes() async {
    final res = await _api.get('/quizzes', query: {'limit': '50'});
    final list = res.data;
    if (list is! List) return const [];
    return list.whereType<Map<String, dynamic>>().map(QuizSummary.fromJson).toList();
  }

  Future<Map<String, dynamic>> fetchQuizDetail(String quizId) async {
    final res = await _api.get('/quizzes/$quizId');
    return res.data as Map<String, dynamic>;
  }

  Future<QuizSummary> createSimpleQuiz({
    String? classId,
    required String title,
    required String questionText,
    required List<String> options,
    required int correctIndex,
    int points = 10,
  }) async {
    final res = await _api.post('/quizzes', body: {
      if (classId != null && classId.isNotEmpty) 'class_id': classId,
      'title': title.trim(),
      'status': 'published',
      'questions': [
        {
          'question_text': questionText.trim(),
          'question_type': 'multiple_choice',
          'points': points,
          'options': [
            for (int i = 0; i < options.length; i++)
              {'option_text': options[i].trim(), 'is_correct': i == correctIndex},
          ],
        }
      ],
    });
    final data = res.data as Map<String, dynamic>;
    return QuizSummary.fromJson(data['quiz'] as Map<String, dynamic>);
  }

  Future<String> startQuizAttempt(String quizId) async {
    final res = await _api.post('/quizzes/$quizId/attempts', body: {});
    final data = res.data as Map<String, dynamic>;
    return (data['id'] ?? '').toString();
  }

  Future<void> saveQuizAnswer({
    required String attemptId,
    required String questionId,
    String? selectedOptionId,
    String? answerText,
  }) async {
    await _api.post('/quiz-attempts/$attemptId/answers', body: {
      'question_id': questionId,
      'selected_option_id': ?selectedOptionId,
      'answer_text': ?answerText,
    });
  }

  Future<Map<String, dynamic>> submitQuizAttempt(String attemptId) async {
    final res = await _api.post('/quiz-attempts/$attemptId/submit', body: {});
    return res.data as Map<String, dynamic>;
  }

  Future<int> fetchPointsBalance() async {
    final res = await _api.get('/points/balance');
    final data = res.data as Map<String, dynamic>;
    return int.tryParse((data['balance'] ?? '0').toString()) ?? 0;
  }

  Future<List<Map<String, dynamic>>> fetchPointsHistory() async {
    final res = await _api.get('/points/history', query: {'limit': '30'});
    final list = res.data;
    if (list is! List) return const [];
    return list.whereType<Map<String, dynamic>>().toList();
  }
}
