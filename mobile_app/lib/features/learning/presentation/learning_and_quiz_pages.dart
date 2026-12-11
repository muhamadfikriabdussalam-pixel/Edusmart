import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/widgets/app_buttons.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/widgets/status_badge.dart';
import '../../auth/presentation/auth_provider.dart';
import '../../classes/data/class_repository.dart';
import '../data/learning_repository.dart';

class MaterialsPage extends StatefulWidget {
  const MaterialsPage({super.key});

  @override
  State<MaterialsPage> createState() => _MaterialsPageState();
}

class _MaterialsPageState extends State<MaterialsPage> {
  bool _loading = true;
  String? _error;
  List<MaterialModel> _materials = const [];
  List<ClassSummary> _classes = const [];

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
      final isTeacher = context.read<AuthProvider>().user?.isTeacher ?? false;
      final learningRepo = context.read<LearningRepository>();
      final classRepo = context.read<ClassRepository>();

      final materials = await learningRepo.fetchMaterials();
      final classes = isTeacher ? await classRepo.fetchMyClasses() : const <ClassSummary>[];
      if (!mounted) return;
      setState(() {
        _materials = materials;
        _classes = classes;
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

  Future<void> _openCreateDialog() async {
    String? selectedClassId;
    final titleCtrl = TextEditingController();
    final categoryCtrl = TextEditingController(text: 'Lingkungan');
    final descCtrl = TextEditingController();
    final contentCtrl = TextEditingController();

    final created = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlgState) => AlertDialog(
          title: const Text('Tambah Materi Belajar'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String?>(
                  initialValue: selectedClassId,
                  decoration: const InputDecoration(labelText: 'Cakupan Kelas'),
                  items: [
                    const DropdownMenuItem<String?>(
                      value: null,
                      child: Text('Umum (Semua Siswa)'),
                    ),
                    ..._classes.map(
                      (c) => DropdownMenuItem<String?>(
                        value: c.id,
                        child: Text(c.className),
                      ),
                    ),
                  ],
                  onChanged: (val) => setDlgState(() => selectedClassId = val),
                ),
                const SizedBox(height: AppSpacing.md),
                TextField(
                  controller: titleCtrl,
                  decoration: const InputDecoration(labelText: 'Judul Materi'),
                ),
                const SizedBox(height: AppSpacing.md),
                TextField(
                  controller: categoryCtrl,
                  decoration: const InputDecoration(labelText: 'Kategori'),
                ),
                const SizedBox(height: AppSpacing.md),
                TextField(
                  controller: descCtrl,
                  decoration: const InputDecoration(labelText: 'Ringkasan Singkat'),
                ),
                const SizedBox(height: AppSpacing.md),
                TextField(
                  controller: contentCtrl,
                  maxLines: 4,
                  decoration: const InputDecoration(labelText: 'Isi Materi'),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(ctx).pop(false),
              child: const Text('Batal'),
            ),
            ElevatedButton(
              onPressed: () async {
                if (titleCtrl.text.trim().isEmpty) return;
                final repo = context.read<LearningRepository>();
                final nav = Navigator.of(ctx);
                try {
                  await repo.createMaterial(
                    classId: selectedClassId,
                    title: titleCtrl.text,
                    category: categoryCtrl.text,
                    description: descCtrl.text,
                    content: contentCtrl.text,
                  );
                  nav.pop(true);
                } catch (e) {
                  if (mounted) {
                    showAppSnackBar(context, e.toString(), isError: true);
                  }
                }
              },
              child: const Text('Publikasikan'),
            ),
          ],
        ),
      ),
    );

    if (created == true && mounted) {
      showAppSnackBar(context, 'Materi berhasil dipublikasikan.');
      _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final isTeacher = context.watch<AuthProvider>().user?.isTeacher ?? false;

    return Scaffold(
      appBar: AppBar(title: const Text('Materi Pembelajaran')),
      floatingActionButton: isTeacher
          ? FloatingActionButton.extended(
              heroTag: 'fab-material-create',
              onPressed: _openCreateDialog,
              icon: const Icon(Icons.add),
              label: const Text('Materi Baru'),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const LoadingStateView(message: 'Memuat materi pembelajaran...')
            : _error != null
                ? ErrorStateView(message: _error!, onRetry: _load)
                : _materials.isEmpty
                    ? ListView(
                        children: const [
                          SizedBox(height: AppSpacing.xxl),
                          EmptyStateView(
                            title: 'Belum Ada Materi',
                            description: 'Materi pembelajaran akan muncul di sini setelah dipublikasikan.',
                            icon: Icons.menu_book_outlined,
                          ),
                        ],
                      )
                    : ListView.separated(
                        padding: const EdgeInsets.all(AppSpacing.lg),
                        itemCount: _materials.length,
                        separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                        itemBuilder: (ctx, idx) {
                          final m = _materials[idx];
                          final scopeLabel = (m.className != null && m.className!.isNotEmpty)
                              ? m.className!
                              : 'Umum';
                          return AppCard(
                            onTap: () async {
                              await Navigator.of(context).push(
                                MaterialPageRoute(
                                  builder: (_) => MaterialDetailPage(materialId: m.id),
                                ),
                              );
                              if (mounted) _load();
                            },
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    Expanded(
                                      child: Text(
                                        m.title,
                                        style: AppTypography.heading3,
                                        maxLines: 2,
                                        overflow: TextOverflow.ellipsis,
                                      ),
                                    ),
                                    const SizedBox(width: AppSpacing.sm),
                                    StatusBadge(label: m.progressStatus == 'completed' ? 'completed' : m.status),
                                  ],
                                ),
                                const SizedBox(height: AppSpacing.xs),
                                Text(
                                  '${m.category ?? 'Materi'} • $scopeLabel',
                                  style: AppTypography.caption,
                                ),
                                if (m.description != null && m.description!.isNotEmpty) ...[
                                  const SizedBox(height: AppSpacing.xs),
                                  Text(
                                    m.description!,
                                    style: AppTypography.bodySmall,
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ],
                              ],
                            ),
                          );
                        },
                      ),
      ),
    );
  }
}

class MaterialDetailPage extends StatefulWidget {
  const MaterialDetailPage({super.key, required this.materialId});

  final String materialId;

  @override
  State<MaterialDetailPage> createState() => _MaterialDetailPageState();
}

class _MaterialDetailPageState extends State<MaterialDetailPage> {
  bool _loading = true;
  bool _submitting = false;
  String? _error;
  MaterialModel? _material;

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
      final detail = await context.read<LearningRepository>().fetchMaterialDetail(widget.materialId);
      if (!mounted) return;
      setState(() {
        _material = detail;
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

  Future<void> _markCompleted() async {
    setState(() => _submitting = true);
    try {
      final result = await context.read<LearningRepository>().markMaterialCompleted(widget.materialId);
      if (!mounted) return;
      final awarded = int.tryParse((result['points_awarded'] ?? '0').toString()) ?? 0;
      await _load();
      if (!mounted) return;
      final msg = awarded > 0
          ? 'Materi selesai! Anda mendapatkan +$awarded Eco Points.'
          : 'Materi ditandai selesai.';
      showAppSnackBar(context, msg);
    } catch (e) {
      if (mounted) {
        showAppSnackBar(context, e.toString(), isError: true);
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final isStudent = context.watch<AuthProvider>().user?.isStudent ?? false;
    final m = _material;
    final isCompleted = m?.progressStatus == 'completed';

    return Scaffold(
      appBar: AppBar(title: const Text('Detail Materi')),
      body: _loading
          ? const LoadingStateView(message: 'Memuat isi materi...')
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : m == null
                  ? const EmptyStateView(title: 'Materi tidak ditemukan')
                  : ListView(
                      padding: const EdgeInsets.all(AppSpacing.lg),
                      children: [
                        AppCard(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Expanded(child: Text(m.title, style: AppTypography.heading2)),
                                  const SizedBox(width: AppSpacing.sm),
                                  StatusBadge(label: isCompleted ? 'completed' : m.status),
                                ],
                              ),
                              const SizedBox(height: AppSpacing.xs),
                              Text(
                                '${m.category ?? 'Umum'} • ${(m.className != null && m.className!.isNotEmpty) ? m.className! : 'Konten Umum'}',
                                style: AppTypography.caption,
                              ),
                              if (m.description != null && m.description!.isNotEmpty) ...[
                                const SizedBox(height: AppSpacing.md),
                                Text(m.description!, style: AppTypography.body),
                              ],
                              const Divider(height: AppSpacing.xl),
                              Text(
                                (m.content != null && m.content!.isNotEmpty)
                                    ? m.content!
                                    : 'Belum ada konten teks untuk materi ini.',
                                style: AppTypography.body,
                              ),
                            ],
                          ),
                        ),
                        if (isStudent) ...[
                          const SizedBox(height: AppSpacing.lg),
                          PrimaryButton(
                            label: isCompleted ? 'Materi Sudah Diselesaikan' : 'Tandai Selesai (+10 Eco Points)',
                            icon: isCompleted ? Icons.check_circle : Icons.eco_outlined,
                            isLoading: _submitting,
                            onPressed: isCompleted ? null : _markCompleted,
                          ),
                        ],
                      ],
                    ),
    );
  }
}

class QuizzesAndPointsPage extends StatefulWidget {
  const QuizzesAndPointsPage({super.key});

  @override
  State<QuizzesAndPointsPage> createState() => _QuizzesAndPointsPageState();
}

class _QuizzesAndPointsPageState extends State<QuizzesAndPointsPage> {
  bool _loading = true;
  String? _error;
  int _balance = 0;
  List<Map<String, dynamic>> _history = const [];
  List<QuizSummary> _quizzes = const [];
  List<ClassSummary> _classes = const [];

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
      final isTeacher = context.read<AuthProvider>().user?.isTeacher ?? false;
      final learningRepo = context.read<LearningRepository>();
      final classRepo = context.read<ClassRepository>();

      final balance = await learningRepo.fetchPointsBalance();
      final history = await learningRepo.fetchPointsHistory();
      final quizzes = await learningRepo.fetchQuizzes();
      final classes = isTeacher ? await classRepo.fetchMyClasses() : const <ClassSummary>[];
      if (!mounted) return;
      setState(() {
        _balance = balance;
        _history = history;
        _quizzes = quizzes;
        _classes = classes;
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

  Future<void> _openCreateQuizDialog() async {
    String? selectedClassId;
    final titleCtrl = TextEditingController();
    final questionCtrl = TextEditingController();
    final optACtrl = TextEditingController();
    final optBCtrl = TextEditingController();
    final optCCtrl = TextEditingController();
    int correctIndex = 0;

    final created = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlgState) => AlertDialog(
          title: const Text('Buat Kuis Baru'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String?>(
                  initialValue: selectedClassId,
                  decoration: const InputDecoration(labelText: 'Cakupan Kelas'),
                  items: [
                    const DropdownMenuItem<String?>(value: null, child: Text('Umum (Semua Siswa)')),
                    ..._classes.map(
                      (c) => DropdownMenuItem<String?>(value: c.id, child: Text(c.className)),
                    ),
                  ],
                  onChanged: (val) => setDlgState(() => selectedClassId = val),
                ),
                const SizedBox(height: AppSpacing.sm),
                TextField(
                  controller: titleCtrl,
                  decoration: const InputDecoration(labelText: 'Judul Kuis'),
                ),
                const SizedBox(height: AppSpacing.sm),
                TextField(
                  controller: questionCtrl,
                  decoration: const InputDecoration(labelText: 'Pertanyaan'),
                ),
                const SizedBox(height: AppSpacing.sm),
                TextField(
                  controller: optACtrl,
                  decoration: const InputDecoration(labelText: 'Opsi A'),
                ),
                const SizedBox(height: AppSpacing.sm),
                TextField(
                  controller: optBCtrl,
                  decoration: const InputDecoration(labelText: 'Opsi B'),
                ),
                const SizedBox(height: AppSpacing.sm),
                TextField(
                  controller: optCCtrl,
                  decoration: const InputDecoration(labelText: 'Opsi C'),
                ),
                const SizedBox(height: AppSpacing.sm),
                DropdownButtonFormField<int>(
                  initialValue: correctIndex,
                  decoration: const InputDecoration(labelText: 'Kunci Jawaban'),
                  items: const [
                    DropdownMenuItem(value: 0, child: Text('Opsi A')),
                    DropdownMenuItem(value: 1, child: Text('Opsi B')),
                    DropdownMenuItem(value: 2, child: Text('Opsi C')),
                  ],
                  onChanged: (val) => setDlgState(() => correctIndex = val ?? 0),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(ctx).pop(false),
              child: const Text('Batal'),
            ),
            ElevatedButton(
              onPressed: () async {
                if (titleCtrl.text.trim().isEmpty ||
                    questionCtrl.text.trim().isEmpty ||
                    optACtrl.text.trim().isEmpty ||
                    optBCtrl.text.trim().isEmpty) {
                  return;
                }
                final options = [
                  optACtrl.text.trim(),
                  optBCtrl.text.trim(),
                  if (optCCtrl.text.trim().isNotEmpty) optCCtrl.text.trim(),
                ];
                final safeCorrect = correctIndex < options.length ? correctIndex : 0;
                final repo = context.read<LearningRepository>();
                final nav = Navigator.of(ctx);
                try {
                  await repo.createSimpleQuiz(
                    classId: selectedClassId,
                    title: titleCtrl.text,
                    questionText: questionCtrl.text,
                    options: options,
                    correctIndex: safeCorrect,
                  );
                  nav.pop(true);
                } catch (e) {
                  if (mounted) showAppSnackBar(context, e.toString(), isError: true);
                }
              },
              child: const Text('Simpan & Publikasikan'),
            ),
          ],
        ),
      ),
    );

    if (created == true && mounted) {
      showAppSnackBar(context, 'Kuis berhasil dibuat dan dipublikasikan.');
      _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = context.watch<AuthProvider>().user;
    final isTeacher = user?.isTeacher ?? false;

    return Scaffold(
      appBar: AppBar(title: const Text('Kuis & Eco Points')),
      floatingActionButton: isTeacher
          ? FloatingActionButton.extended(
              heroTag: 'fab-quiz-create',
              onPressed: _openCreateQuizDialog,
              icon: const Icon(Icons.quiz_outlined),
              label: const Text('Buat Kuis'),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const LoadingStateView(message: 'Memuat kuis & poin...')
            : _error != null
                ? ErrorStateView(message: _error!, onRetry: _load)
                : ListView(
                    padding: const EdgeInsets.all(AppSpacing.lg),
                    children: [
                      AppCard(
                        child: Row(
                          children: [
                            Container(
                              width: 48,
                              height: 48,
                              decoration: BoxDecoration(
                                color: AppColors.successBackground,
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: const Icon(Icons.eco, color: AppColors.primary, size: 28),
                            ),
                            const SizedBox(width: AppSpacing.md),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text('Total Eco Points', style: AppTypography.bodySmall),
                                  Text('$_balance Poin', style: AppTypography.heading2),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: AppSpacing.lg),
                      Text('Daftar Kuis', style: AppTypography.heading3),
                      const SizedBox(height: AppSpacing.sm),
                      if (_quizzes.isEmpty)
                        const EmptyStateView(
                          title: 'Belum Ada Kuis',
                          description: 'Kuis yang dipublikasikan akan tampil di sini.',
                          icon: Icons.quiz_outlined,
                        )
                      else
                        ..._quizzes.map(
                          (q) => Padding(
                            padding: const EdgeInsets.only(bottom: AppSpacing.md),
                            child: AppCard(
                              onTap: () async {
                                await Navigator.of(context).push(
                                  MaterialPageRoute(
                                    builder: (_) => QuizAttemptPage(quizId: q.id, isTeacher: isTeacher),
                                  ),
                                );
                                if (mounted) _load();
                              },
                              child: Row(
                                children: [
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(q.title, style: AppTypography.heading3),
                                        const SizedBox(height: AppSpacing.xs),
                                        Text(
                                          '${q.questionCount} soal • ${(q.className != null && q.className!.isNotEmpty) ? q.className! : 'Umum'}',
                                          style: AppTypography.caption,
                                        ),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(width: AppSpacing.sm),
                                  StatusBadge(label: q.status),
                                ],
                              ),
                            ),
                          ),
                        ),
                      if (_history.isNotEmpty) ...[
                        const SizedBox(height: AppSpacing.lg),
                        Text('Riwayat Poin Terbaru', style: AppTypography.heading3),
                        const SizedBox(height: AppSpacing.sm),
                        ..._history.take(5).map(
                          (tx) => Padding(
                            padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                            child: AppCard(
                              child: Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      (tx['description'] ?? tx['activity_type'] ?? 'Aktivitas').toString(),
                                      style: AppTypography.body,
                                      maxLines: 2,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  ),
                                  const SizedBox(width: AppSpacing.sm),
                                  Text(
                                    '+${tx['points'] ?? 0} Poin',
                                    style: AppTypography.heading3.copyWith(color: AppColors.primary),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
      ),
    );
  }
}

class QuizAttemptPage extends StatefulWidget {
  const QuizAttemptPage({
    super.key,
    required this.quizId,
    required this.isTeacher,
  });

  final String quizId;
  final bool isTeacher;

  @override
  State<QuizAttemptPage> createState() => _QuizAttemptPageState();
}

class _QuizAttemptPageState extends State<QuizAttemptPage> {
  bool _loading = true;
  bool _submitting = false;
  String? _error;
  Map<String, dynamic>? _quiz;
  List<Map<String, dynamic>> _questions = const [];
  String? _attemptId;
  final Map<String, String> _selectedOptionByQuestion = {};
  Map<String, dynamic>? _submittedResult;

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
      final data = await context.read<LearningRepository>().fetchQuizDetail(widget.quizId);
      if (!mounted) return;
      final rawQuestions = data['questions'];
      setState(() {
        _quiz = data['quiz'] as Map<String, dynamic>?;
        _questions = rawQuestions is List
            ? rawQuestions.whereType<Map<String, dynamic>>().toList()
            : const [];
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

  Future<void> _startAttempt() async {
    setState(() => _submitting = true);
    try {
      final id = await context.read<LearningRepository>().startQuizAttempt(widget.quizId);
      if (!mounted) return;
      setState(() {
        _attemptId = id;
        _submittedResult = null;
      });
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  Future<void> _selectOption(String questionId, String optionId) async {
    setState(() => _selectedOptionByQuestion[questionId] = optionId);
    final attemptId = _attemptId;
    if (attemptId == null) return;
    try {
      await context.read<LearningRepository>().saveQuizAnswer(
            attemptId: attemptId,
            questionId: questionId,
            selectedOptionId: optionId,
          );
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    }
  }

  Future<void> _submitAttempt() async {
    final attemptId = _attemptId;
    if (attemptId == null) return;
    setState(() => _submitting = true);
    try {
      final res = await context.read<LearningRepository>().submitQuizAttempt(attemptId);
      if (!mounted) return;
      setState(() => _submittedResult = res);
      final awarded = int.tryParse((res['points_awarded'] ?? '0').toString()) ?? 0;
      showAppSnackBar(context, 'Kuis dikirim! Anda mendapatkan +$awarded Eco Points.');
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final quiz = _quiz;

    return Scaffold(
      appBar: AppBar(title: Text((quiz?['title'] ?? 'Detail Kuis').toString())),
      body: _loading
          ? const LoadingStateView(message: 'Memuat pertanyaan kuis...')
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : ListView(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  children: [
                    AppCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text((quiz?['title'] ?? '').toString(), style: AppTypography.heading2),
                          if (quiz?['description'] != null &&
                              quiz!['description'].toString().isNotEmpty) ...[
                            const SizedBox(height: AppSpacing.xs),
                            Text(quiz['description'].toString(), style: AppTypography.bodySmall),
                          ],
                          const SizedBox(height: AppSpacing.sm),
                          Text('${_questions.length} Pertanyaan', style: AppTypography.caption),
                        ],
                      ),
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    if (_submittedResult != null) ...[
                      AppCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Hasil Kuis', style: AppTypography.heading3),
                            const SizedBox(height: AppSpacing.sm),
                            Text('Skor: ${_submittedResult!['score'] ?? 0}%', style: AppTypography.heading2),
                            const SizedBox(height: AppSpacing.xs),
                            Text(
                              'Eco Points Diperoleh: +${_submittedResult!['points_awarded'] ?? 0}',
                              style: AppTypography.heading3.copyWith(color: AppColors.primary),
                            ),
                          ],
                        ),
                      ),
                    ] else if (!widget.isTeacher && _attemptId == null) ...[
                      PrimaryButton(
                        label: 'Mulai Kuis',
                        icon: Icons.play_arrow,
                        isLoading: _submitting,
                        onPressed: _questions.isEmpty ? null : _startAttempt,
                      ),
                    ] else ...[
                      ..._questions.asMap().entries.map((entry) {
                        final idx = entry.key;
                        final q = entry.value;
                        final qId = (q['id'] ?? '').toString();
                        final opts = q['options'] is List
                            ? (q['options'] as List).whereType<Map<String, dynamic>>().toList()
                            : const <Map<String, dynamic>>[];

                        return Padding(
                          padding: const EdgeInsets.only(bottom: AppSpacing.md),
                          child: AppCard(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${idx + 1}. ${(q['question_text'] ?? '').toString()}',
                                  style: AppTypography.heading3,
                                ),
                                const SizedBox(height: AppSpacing.xs),
                                Text('${q['points'] ?? 10} poin', style: AppTypography.caption),
                                const SizedBox(height: AppSpacing.sm),
                                ...opts.map((opt) {
                                  final optId = (opt['id'] ?? '').toString();
                                  final label = (opt['option_text'] ?? '').toString();
                                  final selected = _selectedOptionByQuestion[qId] == optId;
                                  final isCorrectFlag = widget.isTeacher && opt['is_correct'] == true;
                                  return ListTile(
                                    contentPadding: EdgeInsets.zero,
                                    leading: Icon(
                                      selected ? Icons.radio_button_checked : Icons.radio_button_unchecked,
                                      color: selected ? AppColors.primary : AppColors.textSecondary,
                                    ),
                                    title: Text(
                                      isCorrectFlag ? '$label (Benar)' : label,
                                      style: AppTypography.body,
                                    ),
                                    onTap: widget.isTeacher ? null : () => _selectOption(qId, optId),
                                  );
                                }),
                              ],
                            ),
                          ),
                        );
                      }),
                      if (!widget.isTeacher) ...[
                        const SizedBox(height: AppSpacing.md),
                        PrimaryButton(
                          label: 'Kirim Jawaban',
                          icon: Icons.send,
                          isLoading: _submitting,
                          onPressed: _submitAttempt,
                        ),
                      ],
                    ],
                  ],
                ),
    );
  }
}
