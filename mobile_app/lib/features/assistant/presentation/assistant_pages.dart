import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/widgets/app_buttons.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/state_views.dart';
import '../data/assistant_repository.dart';

class AssistantConversationsPage extends StatefulWidget {
  const AssistantConversationsPage({super.key});

  @override
  State<AssistantConversationsPage> createState() => _AssistantConversationsPageState();
}

class _AssistantConversationsPageState extends State<AssistantConversationsPage> {
  bool _loading = true;
  String? _error;
  List<ConversationModel> _conversations = const [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final list = await context.read<AssistantRepository>().fetchConversations();
      if (!mounted) return;
      setState(() {
        _conversations = list;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  Future<void> _startNewConversation() async {
    final titleCtrl = TextEditingController(text: 'Tanya Materi & Lingkungan');
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Percakapan Baru'),
        content: TextField(
          controller: titleCtrl,
          decoration: const InputDecoration(labelText: 'Topik / Judul'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
          ElevatedButton(onPressed: () => Navigator.of(ctx).pop(true), child: const Text('Mulai')),
        ],
      ),
    );
    if (ok != true || !mounted) return;

    try {
      final repo = context.read<AssistantRepository>();
      final nav = Navigator.of(context);
      final conv = await repo.createConversation(title: titleCtrl.text);
      if (!mounted) return;
      await nav.push(
        MaterialPageRoute<void>(
          builder: (_) => AssistantChatPage(conversationId: conv.id, initialTitle: conv.title),
        ),
      );
      if (mounted) _load();
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('AI Knowledge Assistant')),
      floatingActionButton: FloatingActionButton.extended(
        heroTag: 'fab-assistant-new',
        onPressed: _startNewConversation,
        icon: const Icon(Icons.add_comment_outlined),
        label: const Text('Chat Baru'),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const LoadingStateView(message: 'Memuat riwayat percakapan...')
            : _error != null
                ? ErrorStateView(message: _error!, onRetry: _load)
                : _conversations.isEmpty
                    ? ListView(
                        padding: const EdgeInsets.all(AppSpacing.lg),
                        children: [
                          const SizedBox(height: AppSpacing.xl),
                          EmptyStateView(
                            title: 'Mulai Percakapan Pertama',
                            description:
                                'Tanyakan materi pembelajaran, panduan pemilahan 3R, atau hasil EcoLens berdasarkan Knowledge Base EduSmart.',
                            icon: Icons.auto_awesome_outlined,
                            action: PrimaryButton(
                              label: 'Mulai Percakapan Baru',
                              onPressed: _startNewConversation,
                            ),
                          ),
                        ],
                      )
                    : ListView.separated(
                        padding: const EdgeInsets.all(AppSpacing.lg),
                        itemCount: _conversations.length,
                        separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                        itemBuilder: (ctx, idx) {
                          final c = _conversations[idx];
                          return AppCard(
                            onTap: () async {
                              await Navigator.of(context).push(
                                MaterialPageRoute<void>(
                                  builder: (_) => AssistantChatPage(
                                    conversationId: c.id,
                                    initialTitle: c.title,
                                  ),
                                ),
                              );
                              if (mounted) _load();
                            },
                            child: Row(
                              children: [
                                const Icon(Icons.forum_outlined, color: AppColors.primary),
                                const SizedBox(width: AppSpacing.md),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(c.title, style: AppTypography.heading3, maxLines: 1, overflow: TextOverflow.ellipsis),
                                      Text('${c.messageCount} pesan', style: AppTypography.caption),
                                    ],
                                  ),
                                ),
                                const Icon(Icons.chevron_right),
                              ],
                            ),
                          );
                        },
                      ),
      ),
    );
  }
}

class AssistantChatPage extends StatefulWidget {
  const AssistantChatPage({
    super.key,
    required this.conversationId,
    required this.initialTitle,
    this.suggestedPrompt,
  });

  final String conversationId;
  final String initialTitle;
  final String? suggestedPrompt;

  @override
  State<AssistantChatPage> createState() => _AssistantChatPageState();
}

class _AssistantChatPageState extends State<AssistantChatPage> {
  final TextEditingController _inputCtrl = TextEditingController();
  bool _loading = true;
  bool _sending = false;
  String? _error;
  List<ChatMessageModel> _messages = const [];

  @override
  void initState() {
    super.initState();
    if (widget.suggestedPrompt != null) {
      _inputCtrl.text = widget.suggestedPrompt!;
    }
    _load();
  }

  @override
  void dispose() {
    _inputCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final msgs = await context.read<AssistantRepository>().fetchMessages(widget.conversationId);
      if (!mounted) return;
      setState(() {
        _messages = msgs;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  Future<void> _send() async {
    final text = _inputCtrl.text.trim();
    if (text.isEmpty || _sending) return;
    _inputCtrl.clear();
    setState(() => _sending = true);
    try {
      final res = await context.read<AssistantRepository>().sendMessage(
            conversationId: widget.conversationId,
            messageText: text,
          );
      if (!mounted) return;
      setState(() {
        _messages = [..._messages, res.userMessage, res.assistantMessage];
      });
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _reportAnswer(ChatMessageModel msg) async {
    final notesCtrl = TextEditingController();
    String type = 'irrelevant_answer';
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlgState) => AlertDialog(
          title: const Text('Beri Feedback Jawaban AI'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: type,
                decoration: const InputDecoration(labelText: 'Jenis Feedback'),
                items: const [
                  DropdownMenuItem(value: 'irrelevant_answer', child: Text('Jawaban Tidak Relevan')),
                  DropdownMenuItem(value: 'inaccurate_source', child: Text('Sumber Tidak Akurat')),
                ],
                onChanged: (v) => setDlgState(() => type = v ?? type),
              ),
              const SizedBox(height: AppSpacing.md),
              TextField(
                controller: notesCtrl,
                decoration: const InputDecoration(labelText: 'Keterangan'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
            ElevatedButton(
              onPressed: () async {
                final repo = context.read<AssistantRepository>();
                final nav = Navigator.of(ctx);
                await repo.submitFeedback(
                  messageId: msg.id,
                  feedbackType: type,
                  notes: notesCtrl.text,
                );
                nav.pop(true);
              },
              child: const Text('Kirim'),
            ),
          ],
        ),
      ),
    );
    if (ok == true && mounted) {
      showAppSnackBar(context, 'Feedback jawaban dikirim untuk peninjauan Admin.');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.initialTitle)),
      body: Column(
        children: [
          Expanded(
            child: _loading
                ? const LoadingStateView()
                : _error != null
                    ? ErrorStateView(message: _error!, onRetry: _load)
                    : _messages.isEmpty
                        ? const EmptyStateView(
                            title: 'Belum Ada Pesan',
                            description: 'Ajukan pertanyaan tentang materi pelajaran atau pengelolaan sampah EduSmart.',
                            icon: Icons.chat_bubble_outline,
                          )
                        : ListView.separated(
                            padding: const EdgeInsets.all(AppSpacing.lg),
                            itemCount: _messages.length,
                            separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                            itemBuilder: (ctx, idx) {
                              final m = _messages[idx];
                              return Align(
                                alignment: m.isUser ? Alignment.centerRight : Alignment.centerLeft,
                                child: Container(
                                  constraints: const BoxConstraints(maxWidth: 340),
                                  padding: const EdgeInsets.all(AppSpacing.md),
                                  decoration: BoxDecoration(
                                    color: m.isUser ? AppColors.primary : Colors.white,
                                    borderRadius: BorderRadius.circular(12),
                                    border: m.isUser ? null : Border.all(color: AppColors.border),
                                  ),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        m.messageText,
                                        style: AppTypography.body.copyWith(
                                          color: m.isUser ? Colors.white : AppColors.textPrimary,
                                        ),
                                      ),
                                      if (!m.isUser && m.references.isNotEmpty) ...[
                                        const SizedBox(height: AppSpacing.sm),
                                        Text('Sumber Referensi:', style: AppTypography.caption),
                                        ...m.references.map(
                                          (r) => Text(
                                            '• ${r['title'] ?? 'Dokumen'} (${r['source_name'] ?? ''})',
                                            style: AppTypography.caption,
                                            maxLines: 2,
                                            overflow: TextOverflow.ellipsis,
                                          ),
                                        ),
                                      ],
                                      if (!m.isUser) ...[
                                        const SizedBox(height: AppSpacing.xs),
                                        Row(
                                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                          children: [
                                            Flexible(
                                              child: Text(
                                                m.modelName ?? '',
                                                style: AppTypography.caption,
                                                overflow: TextOverflow.ellipsis,
                                              ),
                                            ),
                                            TextButton(
                                              onPressed: () => _reportAnswer(m),
                                              child: const Text('Feedback'),
                                            ),
                                          ],
                                        ),
                                      ],
                                    ],
                                  ),
                                ),
                              );
                            },
                          ),
          ),
          if (_sending)
            const Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpacing.lg, vertical: AppSpacing.xs),
              child: LinearProgressIndicator(),
            ),
          SafeArea(
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: _inputCtrl,
                      decoration: const InputDecoration(
                        hintText: 'Tulis pertanyaan Anda...',
                        border: OutlineInputBorder(),
                      ),
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  IconButton.filled(
                    onPressed: _sending ? null : _send,
                    icon: const Icon(Icons.send),
                    tooltip: 'Kirim',
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
