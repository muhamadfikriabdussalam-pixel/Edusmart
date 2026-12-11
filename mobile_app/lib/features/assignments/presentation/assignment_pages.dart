import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/theme/app_colors.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/app_buttons.dart';
import '../../../../core/widgets/app_card.dart';
import '../../../../core/widgets/state_views.dart';
import '../../../../core/widgets/status_badge.dart';
import '../../classes/data/class_repository.dart';
import '../data/assignment_repository.dart';

class TeacherAssignmentsPage extends StatefulWidget {
  const TeacherAssignmentsPage({super.key});

  @override
  State<TeacherAssignmentsPage> createState() => _TeacherAssignmentsPageState();
}

class _TeacherAssignmentsPageState extends State<TeacherAssignmentsPage> {
  bool _loading = true;
  String? _error;
  List<AssignmentModel> _assignments = const [];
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
      final classRepo = context.read<ClassRepository>();
      final assignRepo = context.read<AssignmentRepository>();
      final classes = await classRepo.fetchMyClasses();
      final list = await assignRepo.fetchAssignments();
      if (!mounted) return;
      setState(() {
        _classes = classes;
        _assignments = list;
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

  Future<void> _createDialog() async {
    if (_classes.isEmpty) {
      showAppSnackBar(context, 'Anda belum memiliki kelas aktif.', isError: true);
      return;
    }

    String classId = _classes.first.id;
    final titleCtrl = TextEditingController();
    final descCtrl = TextEditingController();
    final deadlineCtrl = TextEditingController();

    final created = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlgState) => AlertDialog(
          title: const Text('Buat Tugas Baru'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String>(
                  initialValue: classId,
                  decoration: const InputDecoration(labelText: 'Kelas Tujuan'),
                  items: _classes
                      .map((c) => DropdownMenuItem(value: c.id, child: Text(c.className)))
                      .toList(),
                  onChanged: (v) => setDlgState(() => classId = v ?? classId),
                ),
                const SizedBox(height: AppSpacing.md),
                TextField(controller: titleCtrl, decoration: const InputDecoration(labelText: 'Judul Tugas')),
                const SizedBox(height: AppSpacing.md),
                TextField(
                  controller: descCtrl,
                  maxLines: 3,
                  decoration: const InputDecoration(labelText: 'Instruksi Tugas'),
                ),
                const SizedBox(height: AppSpacing.md),
                TextField(
                  controller: deadlineCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Tenggat ISO-8601 (Opsional)',
                    hintText: '2026-12-20T23:59:00Z',
                  ),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
            ElevatedButton(
              onPressed: () async {
                try {
                  await context.read<AssignmentRepository>().createAssignment(
                        classId: classId,
                        title: titleCtrl.text,
                        description: descCtrl.text,
                        deadlineAt: deadlineCtrl.text.trim(),
                        status: 'published',
                      );
                  if (ctx.mounted) Navigator.of(ctx).pop(true);
                } catch (e) {
                  if (ctx.mounted) showAppSnackBar(ctx, e.toString(), isError: true);
                }
              },
              child: const Text('Terbitkan'),
            ),
          ],
        ),
      ),
    );

    if (created == true) {
      _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Tugas & Penilaian'),
        actions: [IconButton(onPressed: _load, icon: const Icon(Icons.refresh))],
      ),
      floatingActionButton: FloatingActionButton.extended(
        heroTag: 'fab-assignment-create',
        onPressed: _createDialog,
        icon: const Icon(Icons.add),
        label: const Text('Tambah Tugas'),
      ),
      body: _loading
          ? const LoadingStateView(message: 'Memuat daftar tugas...')
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : _assignments.isEmpty
                  ? EmptyStateView(
                      title: 'Belum Ada Tugas',
                      description: 'Buat tugas pertama untuk kelas yang Anda kelola.',
                      icon: Icons.assignment_outlined,
                      action: PrimaryButton(label: 'Buat Tugas', onPressed: _createDialog),
                    )
                  : ListView.separated(
                      padding: const EdgeInsets.all(AppSpacing.lg),
                      itemCount: _assignments.length,
                      separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                      itemBuilder: (context, idx) {
                        final a = _assignments[idx];
                        return AppCard(
                          onTap: () async {
                            await Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => TeacherAssignmentSubmissionsPage(assignment: a),
                              ),
                            );
                            _load();
                          },
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Expanded(child: Text(a.title, style: AppTypography.heading3)),
                                  StatusBadge(label: a.status),
                                ],
                              ),
                              const SizedBox(height: 4),
                              Text('${a.className} • Tenggat: ${a.deadlineAt ?? 'Tidak dibatasi'}', style: AppTypography.bodySmall),
                            ],
                          ),
                        );
                      },
                    ),
    );
  }
}

class TeacherAssignmentSubmissionsPage extends StatefulWidget {
  const TeacherAssignmentSubmissionsPage({super.key, required this.assignment});

  final AssignmentModel assignment;

  @override
  State<TeacherAssignmentSubmissionsPage> createState() => _TeacherAssignmentSubmissionsPageState();
}

class _TeacherAssignmentSubmissionsPageState extends State<TeacherAssignmentSubmissionsPage> {
  bool _loading = true;
  String? _error;
  List<SubmissionSummary> _submissions = const [];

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
      final list = await context.read<AssignmentRepository>().fetchSubmissions(widget.assignment.id);
      if (!mounted) return;
      setState(() {
        _submissions = list;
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

  Future<void> _gradeDialog(SubmissionSummary sub) async {
    final scoreCtrl = TextEditingController(text: sub.score?.toString() ?? '');
    final feedbackCtrl = TextEditingController();

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Nilai: ${sub.studentName}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: scoreCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Nilai (0 - 100)'),
            ),
            const SizedBox(height: AppSpacing.md),
            TextField(
              controller: feedbackCtrl,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'Feedback (Opsional)'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
          TextButton(
            onPressed: () async {
              try {
                await context.read<AssignmentRepository>().returnSubmission(
                      submissionId: sub.id,
                      allowResubmission: true,
                      returnNotes: feedbackCtrl.text,
                    );
                if (ctx.mounted) Navigator.of(ctx).pop(true);
              } catch (e) {
                if (ctx.mounted) showAppSnackBar(ctx, e.toString(), isError: true);
              }
            },
            child: const Text('Kembalikan'),
          ),
          ElevatedButton(
            onPressed: () async {
              final score = double.tryParse(scoreCtrl.text.trim());
              if (score == null) {
                showAppSnackBar(ctx, 'Masukkan angka nilai yang valid.', isError: true);
                return;
              }
              try {
                final repo = context.read<AssignmentRepository>();
                await repo.gradeSubmission(submissionId: sub.id, score: score);
                if (feedbackCtrl.text.trim().isNotEmpty) {
                  await repo.addFeedback(submissionId: sub.id, feedbackText: feedbackCtrl.text);
                }
                if (ctx.mounted) Navigator.of(ctx).pop(true);
              } catch (e) {
                if (ctx.mounted) showAppSnackBar(ctx, e.toString(), isError: true);
              }
            },
            child: const Text('Simpan Nilai'),
          ),
        ],
      ),
    );

    if (saved == true) _load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.assignment.title)),
      body: _loading
          ? const LoadingStateView()
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : _submissions.isEmpty
                  ? const EmptyStateView(title: 'Belum Ada Pengumpulan', description: 'Belum ada siswa yang mengumpulkan tugas ini.')
                  : ListView.separated(
                      padding: const EdgeInsets.all(AppSpacing.lg),
                      itemCount: _submissions.length,
                      separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                      itemBuilder: (context, idx) {
                        final s = _submissions[idx];
                        return AppCard(
                          onTap: () => _gradeDialog(s),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Expanded(child: Text(s.studentName, style: AppTypography.heading3)),
                                  StatusBadge(label: s.assessmentStatus),
                                ],
                              ),
                              const SizedBox(height: 4),
                              Text(
                                'Status Kirim: ${s.status} • Versi ${s.submissionVersion} • ${s.filesCount} berkas',
                                style: AppTypography.bodySmall,
                              ),
                              if (s.score != null)
                                Padding(
                                  padding: const EdgeInsets.only(top: 4),
                                  child: Text('Nilai: ${s.score} / ${s.maxScore ?? 100}', style: AppTypography.caption),
                                ),
                            ],
                          ),
                        );
                      },
                    ),
    );
  }
}

class StudentAssignmentsPage extends StatefulWidget {
  const StudentAssignmentsPage({super.key});

  @override
  State<StudentAssignmentsPage> createState() => _StudentAssignmentsPageState();
}

class _StudentAssignmentsPageState extends State<StudentAssignmentsPage> {
  bool _loading = true;
  String? _error;
  List<AssignmentModel> _assignments = const [];
  String _filter = 'all';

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
      final list = await context.read<AssignmentRepository>().fetchAssignments();
      if (!mounted) return;
      setState(() {
        _assignments = list;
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

  @override
  Widget build(BuildContext context) {
    final filtered = _assignments.where((a) {
      if (_filter == 'pending') return a.mySubmissionStatus == null;
      if (_filter == 'submitted') return a.mySubmissionStatus != null && a.myAssessmentStatus != 'graded';
      if (_filter == 'graded') return a.myAssessmentStatus == 'graded';
      return true;
    }).toList();

    return Scaffold(
      appBar: AppBar(
        title: const Text('Tugas Saya'),
        actions: [IconButton(onPressed: _load, icon: const Icon(Icons.refresh))],
      ),
      body: _loading
          ? const LoadingStateView(message: 'Memuat daftar tugas...')
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : Column(
                  children: [
                    SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg, vertical: AppSpacing.sm),
                      child: Row(
                        children: [
                          for (final (key, label) in const [
                            ('all', 'Semua'),
                            ('pending', 'Belum Dikerjakan'),
                            ('submitted', 'Sudah Dikumpulkan'),
                            ('graded', 'Sudah Dinilai'),
                          ])
                            Padding(
                              padding: const EdgeInsets.only(right: AppSpacing.sm),
                              child: ChoiceChip(
                                label: Text(label),
                                selected: _filter == key,
                                onSelected: (_) => setState(() => _filter = key),
                              ),
                            ),
                        ],
                      ),
                    ),
                    Expanded(
                      child: filtered.isEmpty
                          ? const EmptyStateView(title: 'Tidak Ada Tugas', description: 'Belum ada tugas pada kategori ini.')
                          : ListView.separated(
                              padding: const EdgeInsets.all(AppSpacing.lg),
                              itemCount: filtered.length,
                              separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                              itemBuilder: (context, idx) {
                                final a = filtered[idx];
                                final badge = a.myAssessmentStatus ?? a.mySubmissionStatus ?? 'belum';
                                return AppCard(
                                  onTap: () async {
                                    await Navigator.of(context).push(
                                      MaterialPageRoute<void>(
                                        builder: (_) => StudentAssignmentDetailPage(assignmentId: a.id),
                                      ),
                                    );
                                    _load();
                                  },
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                        children: [
                                          Expanded(child: Text(a.title, style: AppTypography.heading3)),
                                          StatusBadge(label: badge),
                                        ],
                                      ),
                                      const SizedBox(height: 4),
                                      Text('${a.className} • Tenggat: ${a.deadlineAt ?? 'Tidak dibatasi'}', style: AppTypography.bodySmall),
                                    ],
                                  ),
                                );
                              },
                            ),
                    ),
                  ],
                ),
    );
  }
}

class StudentAssignmentDetailPage extends StatefulWidget {
  const StudentAssignmentDetailPage({super.key, required this.assignmentId});

  final String assignmentId;

  @override
  State<StudentAssignmentDetailPage> createState() => _StudentAssignmentDetailPageState();
}

class _StudentAssignmentDetailPageState extends State<StudentAssignmentDetailPage> {
  final _textCtrl = TextEditingController();
  bool _loading = true;
  bool _submitting = false;
  String? _error;
  Map<String, dynamic>? _detail;
  SubmissionResultDetail? _resultDetail;
  PlatformFile? _pickedFile;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _textCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final repo = context.read<AssignmentRepository>();
      final detail = await repo.fetchAssignmentDetail(widget.assignmentId);
      SubmissionResultDetail? resDetail;
      final sub = detail['my_submission'];
      if (sub is Map<String, dynamic> && sub['id'] != null) {
        resDetail = await repo.fetchSubmissionResult(sub['id'].toString());
        _textCtrl.text = resDetail.submission.submissionText ?? '';
      }
      if (!mounted) return;
      setState(() {
        _detail = detail;
        _resultDetail = resDetail;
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

  Future<void> _pickFile() async {
    final result = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'],
    );
    if (result.isNotEmpty) {
      setState(() => _pickedFile = result.first);
    }
  }

  Future<void> _submit() async {
    setState(() => _submitting = true);
    try {
      final repo = context.read<AssignmentRepository>();
      final sub = await repo.submitAssignment(
        assignmentId: widget.assignmentId,
        submissionText: _textCtrl.text,
      );
      if (_pickedFile != null && _pickedFile!.path != null) {
        await repo.uploadSubmissionFile(
          submissionId: sub.id,
          filePath: _pickedFile!.path!,
          fileName: _pickedFile!.name,
        );
      }
      if (!mounted) return;
      _pickedFile = null;
      showAppSnackBar(context, 'Tugas berhasil dikumpulkan.');
      await _load();
    } catch (e) {
      if (!mounted) return;
      showAppSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final assign = _detail?['assignment'] as Map<String, dynamic>?;
    final sub = _resultDetail?.submission;
    final canSubmit = assign?['status'] == 'published' &&
        (sub == null || (sub.status == 'returned' && sub.allowResubmission));

    return Scaffold(
      appBar: AppBar(title: Text(assign?['title']?.toString() ?? 'Detail Tugas')),
      body: _loading
          ? const LoadingStateView()
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : ListView(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  children: [
                    AppCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(assign?['title']?.toString() ?? '', style: AppTypography.heading2),
                          const SizedBox(height: AppSpacing.xs),
                          Text(
                            '${assign?['class_name'] ?? ''} • Guru: ${assign?['teacher_name'] ?? '-'}',
                            style: AppTypography.caption,
                          ),
                          const SizedBox(height: AppSpacing.md),
                          Text(assign?['description']?.toString() ?? '-', style: AppTypography.body),
                        ],
                      ),
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    if (_resultDetail != null) ...[
                      AppCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                const Text('Status & Hasil Penilaian', style: AppTypography.heading3),
                                StatusBadge(label: _resultDetail!.submission.assessmentStatus),
                              ],
                            ),
                            const SizedBox(height: AppSpacing.sm),
                            Text(
                              'Status Pengumpulan: ${_resultDetail!.submission.status} (Versi ${_resultDetail!.submission.submissionVersion})',
                              style: AppTypography.bodySmall,
                            ),
                            if (_resultDetail!.score != null)
                              Padding(
                                padding: const EdgeInsets.only(top: AppSpacing.sm),
                                child: Text(
                                  'Nilai: ${_resultDetail!.score} / ${_resultDetail!.maxScore ?? 100}',
                                  style: AppTypography.heading3.copyWith(color: AppColors.success),
                                ),
                              ),
                            if (_resultDetail!.submission.returnNotes != null)
                              Padding(
                                padding: const EdgeInsets.only(top: AppSpacing.sm),
                                child: Text(
                                  'Catatan Pengembalian: ${_resultDetail!.submission.returnNotes}',
                                  style: AppTypography.bodySmall.copyWith(color: AppColors.warning),
                                ),
                              ),
                            for (final fb in _resultDetail!.feedbackList)
                              Padding(
                                padding: const EdgeInsets.only(top: AppSpacing.sm),
                                child: Text('Feedback Guru: ${fb['feedback_text']}', style: AppTypography.bodySmall),
                              ),
                          ],
                        ),
                      ),
                      const SizedBox(height: AppSpacing.lg),
                    ],
                    if (canSubmit)
                      AppCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Text(
                              sub == null ? 'Kumpulkan Jawaban' : 'Kumpulkan Ulang (Revisi)',
                              style: AppTypography.heading3,
                            ),
                            const SizedBox(height: AppSpacing.md),
                            TextField(
                              controller: _textCtrl,
                              maxLines: 4,
                              decoration: const InputDecoration(
                                labelText: 'Jawaban Teks',
                                hintText: 'Tulis jawaban atau ringkasan tugas...',
                              ),
                            ),
                            const SizedBox(height: AppSpacing.md),
                            SecondaryButton(
                              label: _pickedFile != null ? 'Berkas: ${_pickedFile!.name}' : 'Pilih Berkas (PDF/DOC/Gambar)',
                              icon: Icons.attach_file,
                              onPressed: _pickFile,
                            ),
                            const SizedBox(height: AppSpacing.md),
                            PrimaryButton(
                              label: sub == null ? 'Kirim Tugas' : 'Kirim Ulang Revisi',
                              isLoading: _submitting,
                              onPressed: _submit,
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
    );
  }
}
