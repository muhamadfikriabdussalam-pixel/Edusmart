import '../../../core/network/api_client.dart';

class ConversationModel {
  const ConversationModel({
    required this.id,
    required this.title,
    this.relatedEcolensId,
    this.messageCount = 0,
    this.updatedAt,
  });

  final String id;
  final String title;
  final String? relatedEcolensId;
  final int messageCount;
  final String? updatedAt;

  factory ConversationModel.fromJson(Map<String, dynamic> json) {
    return ConversationModel(
      id: (json['id'] ?? '').toString(),
      title: (json['title'] ?? 'Percakapan').toString(),
      relatedEcolensId: json['related_ecolens_id']?.toString(),
      messageCount: int.tryParse((json['message_count'] ?? '0').toString()) ?? 0,
      updatedAt: json['updated_at']?.toString(),
    );
  }
}

class ChatMessageModel {
  const ChatMessageModel({
    required this.id,
    required this.senderType,
    required this.messageText,
    this.references = const [],
    this.modelName,
    this.createdAt,
  });

  final String id;
  final String senderType;
  final String messageText;
  final List<Map<String, dynamic>> references;
  final String? modelName;
  final String? createdAt;

  bool get isUser => senderType == 'user';

  factory ChatMessageModel.fromJson(Map<String, dynamic> json) {
    final rawRefs = json['references_data'];
    return ChatMessageModel(
      id: (json['id'] ?? '').toString(),
      senderType: (json['sender_type'] ?? 'assistant').toString(),
      messageText: (json['message_text'] ?? '').toString(),
      references: rawRefs is List
          ? rawRefs.whereType<Map<String, dynamic>>().toList()
          : const [],
      modelName: json['model_name']?.toString(),
      createdAt: json['created_at']?.toString(),
    );
  }
}

class AssistantRepository {
  AssistantRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<List<ConversationModel>> fetchConversations() async {
    final res = await _api.get('/assistant/conversations', query: {'limit': '30'});
    final list = res.data;
    if (list is! List) return const [];
    return list.whereType<Map<String, dynamic>>().map(ConversationModel.fromJson).toList();
  }

  Future<ConversationModel> createConversation({
    String? title,
    String? relatedEcolensId,
  }) async {
    final res = await _api.post('/assistant/conversations', body: {
      if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
      if (relatedEcolensId != null && relatedEcolensId.isNotEmpty) 'related_ecolens_id': relatedEcolensId,
    });
    return ConversationModel.fromJson(res.data as Map<String, dynamic>);
  }

  Future<List<ChatMessageModel>> fetchMessages(String conversationId) async {
    final res = await _api.get('/assistant/conversations/$conversationId');
    final data = res.data as Map<String, dynamic>;
    final raw = data['messages'];
    if (raw is! List) return const [];
    return raw.whereType<Map<String, dynamic>>().map(ChatMessageModel.fromJson).toList();
  }

  Future<({ChatMessageModel userMessage, ChatMessageModel assistantMessage, bool insufficientContext})>
      sendMessage({
    required String conversationId,
    required String messageText,
  }) async {
    final res = await _api.post('/assistant/conversations/$conversationId/messages', body: {
      'message_text': messageText.trim(),
    });
    final data = res.data as Map<String, dynamic>;
    return (
      userMessage: ChatMessageModel.fromJson(data['user_message'] as Map<String, dynamic>),
      assistantMessage: ChatMessageModel.fromJson(data['assistant_message'] as Map<String, dynamic>),
      insufficientContext: data['insufficient_context'] == true,
    );
  }

  Future<void> submitFeedback({
    required String messageId,
    required String feedbackType,
    String? notes,
  }) async {
    await _api.post('/ai-feedback', body: {
      'module_name': 'knowledge_assistant',
      'reference_id': messageId,
      'feedback_type': feedbackType,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
    });
  }
}
