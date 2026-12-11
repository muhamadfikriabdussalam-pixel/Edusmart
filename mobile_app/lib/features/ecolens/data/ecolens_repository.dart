import '../../../core/network/api_client.dart';

class EcolensScanModel {
  const EcolensScanModel({
    required this.id,
    required this.processingStatus,
    this.predictedLabel,
    this.confidenceScore,
    this.modelVersion,
    this.isUncertain = false,
    this.warning,
    this.knowledge,
    this.topCandidates = const [],
    this.createdAt,
  });

  final String id;
  final String processingStatus;
  final String? predictedLabel;
  final double? confidenceScore;
  final String? modelVersion;
  final bool isUncertain;
  final String? warning;
  final Map<String, dynamic>? knowledge;
  final List<Map<String, dynamic>> topCandidates;
  final String? createdAt;

  factory EcolensScanModel.fromJson(Map<String, dynamic> json) {
    final resultData = json['result_data'] is Map<String, dynamic>
        ? json['result_data'] as Map<String, dynamic>
        : const <String, dynamic>{};
    final rawCandidates = resultData['top_candidates'];
    return EcolensScanModel(
      id: (json['id'] ?? '').toString(),
      processingStatus: (json['processing_status'] ?? 'completed').toString(),
      predictedLabel: json['predicted_label']?.toString(),
      confidenceScore: json['confidence_score'] != null
          ? double.tryParse(json['confidence_score'].toString())
          : null,
      modelVersion: json['model_version']?.toString(),
      isUncertain: resultData['is_uncertain'] == true,
      warning: resultData['warning']?.toString(),
      knowledge: resultData['knowledge'] is Map<String, dynamic>
          ? resultData['knowledge'] as Map<String, dynamic>
          : null,
      topCandidates: rawCandidates is List
          ? rawCandidates.whereType<Map<String, dynamic>>().toList()
          : const [],
      createdAt: json['created_at']?.toString(),
    );
  }
}

class EcolensRepository {
  EcolensRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<EcolensScanModel> analyzeImage({
    required String filePath,
    required String fileName,
  }) async {
    final res = await _api.uploadFile(
      '/ecolens/analyze',
      fieldName: 'file',
      filePath: filePath,
      fileName: fileName,
    );
    return EcolensScanModel.fromJson(res.data as Map<String, dynamic>);
  }

  Future<List<EcolensScanModel>> fetchHistory() async {
    final res = await _api.get('/ecolens/history', query: {'limit': '30'});
    final list = res.data;
    if (list is! List) return const [];
    return list.whereType<Map<String, dynamic>>().map(EcolensScanModel.fromJson).toList();
  }

  Future<List<Map<String, dynamic>>> fetchKnowledgeBase() async {
    final res = await _api.get('/ecolens/knowledge-base');
    final list = res.data;
    if (list is! List) return const [];
    return list.whereType<Map<String, dynamic>>().toList();
  }

  Future<void> submitFeedback({
    required String referenceId,
    required String feedbackType,
    Map<String, dynamic>? originalOutput,
    Map<String, dynamic>? correctedOutput,
    String? notes,
  }) async {
    await _api.post('/ai-feedback', body: {
      'module_name': 'ecolens',
      'reference_id': referenceId,
      'feedback_type': feedbackType,
      'original_output': ?originalOutput,
      'corrected_output': ?correctedOutput,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
    });
  }
}
