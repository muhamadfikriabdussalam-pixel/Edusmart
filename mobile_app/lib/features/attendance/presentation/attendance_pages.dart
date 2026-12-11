import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import '../../../../core/theme/app_colors.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/app_buttons.dart';
import '../../../../core/widgets/app_card.dart';
import '../../../../core/widgets/state_views.dart';
import '../../../../core/widgets/status_badge.dart';
import '../../auth/presentation/auth_provider.dart';
import '../../classes/data/class_repository.dart';
import '../data/attendance_repository.dart';

class TeacherAttendancePage extends StatefulWidget {
  const TeacherAttendancePage({super.key});

  @override
  State<TeacherAttendancePage> createState() => _TeacherAttendancePageState();
}

class _TeacherAttendancePageState extends State<TeacherAttendancePage> {
  bool _loading = true;
  String? _error;
  List<AttendanceSessionModel> _sessions = const [];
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
      final attRepo = context.read<AttendanceRepository>();
      final classes = await classRepo.fetchMyClasses();
      final sessions = await attRepo.fetchSessions();
      if (!mounted) return;
      setState(() {
        _classes = classes;
        _sessions = sessions;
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

  Future<void> _openNewSessionDialog() async {
    if (_classes.isEmpty) {
      showAppSnackBar(context, 'Anda belum memiliki kelas aktif.', isError: true);
      return;
    }

    String selectedClassId = _classes.first.id;
    final titleCtrl = TextEditingController(text: 'Presensi Harian');
    final today = DateTime.now().toIso8601String().split('T').first;
    final dateCtrl = TextEditingController(text: today);

    final created = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlgState) => AlertDialog(
          title: const Text('Buka Sesi Presensi'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: selectedClassId,
                decoration: const InputDecoration(labelText: 'Kelas'),
                items: _classes
                    .map((c) => DropdownMenuItem(value: c.id, child: Text(c.className)))
                    .toList(),
                onChanged: (val) => setDlgState(() => selectedClassId = val ?? selectedClassId),
              ),
              const SizedBox(height: AppSpacing.md),
              TextField(
                controller: titleCtrl,
                decoration: const InputDecoration(labelText: 'Nama Sesi'),
              ),
              const SizedBox(height: AppSpacing.md),
              TextField(
                controller: dateCtrl,
                decoration: const InputDecoration(labelText: 'Tanggal (YYYY-MM-DD)'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
            ElevatedButton(
              onPressed: () async {
                try {
                  await context.read<AttendanceRepository>().createSession(
                        classId: selectedClassId,
                        title: titleCtrl.text,
                        attendanceDate: dateCtrl.text.trim(),
                      );
                  if (ctx.mounted) Navigator.of(ctx).pop(true);
                } catch (e) {
                  if (ctx.mounted) showAppSnackBar(ctx, e.toString(), isError: true);
                }
              },
              child: const Text('Buka Sesi'),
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
        title: const Text('Presensi Kelas'),
        actions: [
          IconButton(onPressed: _load, icon: const Icon(Icons.refresh)),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        heroTag: 'fab-attendance-session',
        onPressed: _openNewSessionDialog,
        icon: const Icon(Icons.add),
        label: const Text('Buka Sesi'),
      ),
      body: _loading
          ? const LoadingStateView(message: 'Memuat sesi presensi...')
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : _sessions.isEmpty
                  ? EmptyStateView(
                      title: 'Belum Ada Sesi Presensi',
                      description: 'Tekan tombol "Buka Sesi" untuk memulai presensi manual atau verifikasi.',
                      icon: Icons.fact_check_outlined,
                      action: PrimaryButton(label: 'Buka Sesi Presensi', onPressed: _openNewSessionDialog),
                    )
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.separated(
                        padding: const EdgeInsets.all(AppSpacing.lg),
                        itemCount: _sessions.length,
                        separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                        itemBuilder: (context, idx) {
                          final s = _sessions[idx];
                          return AppCard(
                            onTap: () async {
                              await Navigator.of(context).push(
                                MaterialPageRoute<void>(
                                  builder: (_) => TeacherAttendanceSessionPage(sessionId: s.id),
                                ),
                              );
                              _load();
                            },
                            child: Row(
                              children: [
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(s.title, style: AppTypography.heading3),
                                      const SizedBox(height: 2),
                                      Text(
                                        '${s.className} • ${s.attendanceDate} • ${s.recordedCount} tercatat',
                                        style: AppTypography.bodySmall,
                                      ),
                                    ],
                                  ),
                                ),
                                StatusBadge(label: s.status),
                              ],
                            ),
                          );
                        },
                      ),
                    ),
    );
  }
}

class TeacherAttendanceSessionPage extends StatefulWidget {
  const TeacherAttendanceSessionPage({super.key, required this.sessionId});

  final String sessionId;

  @override
  State<TeacherAttendanceSessionPage> createState() => _TeacherAttendanceSessionPageState();
}

class _TeacherAttendanceSessionPageState extends State<TeacherAttendanceSessionPage> {
  static const List<String> _statuses = ['present', 'late', 'absent', 'excused', 'sick'];

  final ImagePicker _picker = ImagePicker();
  bool _loading = true;
  bool _scanning = false;
  String? _error;
  AttendanceSessionDetail? _detail;
  Map<String, dynamic>? _scanResult;

  Future<void> _scanFace(ImageSource source) async {
    try {
      final xfile = await _picker.pickImage(source: source, imageQuality: 85, maxWidth: 1024);
      if (xfile == null || !mounted) return;
      setState(() {
        _scanning = true;
        _scanResult = null;
      });
      final res = await context.read<AttendanceRepository>().recognizeSessionFace(
            sessionId: widget.sessionId,
            filePath: xfile.path,
            fileName: xfile.name,
          );
      if (!mounted) return;
      setState(() => _scanResult = res);
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _scanning = false);
    }
  }

  Future<void> _confirmFace(String studentId, String status, double? confidence) async {
    try {
      await context.read<AttendanceRepository>().confirmFaceRecord(
            sessionId: widget.sessionId,
            studentId: studentId,
            status: status,
            confidenceScore: confidence,
          );
      if (!mounted) return;
      setState(() => _scanResult = null);
      showAppSnackBar(context, 'Presensi wajah dikonfirmasi dan disimpan ($status).');
      await _load();
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    }
  }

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
      final detail = await context.read<AttendanceRepository>().fetchSessionDetail(widget.sessionId);
      if (!mounted) return;
      setState(() {
        _detail = detail;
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

  Future<void> _markStudent(ClassStudentRosterItem student, AttendanceRecordModel? existing, String status) async {
    try {
      final repo = context.read<AttendanceRepository>();
      if (existing == null) {
        await repo.recordManual(
          sessionId: widget.sessionId,
          studentId: student.studentId,
          status: status,
        );
      } else {
        await repo.correctRecord(recordId: existing.id, status: status);
      }
      if (!mounted) return;
      showAppSnackBar(context, 'Presensi ${student.fullName} disimpan ($status).');
      await _load();
    } catch (e) {
      if (!mounted) return;
      showAppSnackBar(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final detail = _detail;

    return Scaffold(
      appBar: AppBar(
        title: Text(detail?.session.title ?? 'Detail Sesi Presensi'),
        actions: [
          if (detail?.session.status == 'open')
            TextButton(
              onPressed: () async {
                await context.read<AttendanceRepository>().closeSession(widget.sessionId);
                if (mounted) _load();
              },
              child: const Text('Tutup Sesi'),
            ),
        ],
      ),
      body: _loading
          ? const LoadingStateView()
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : detail == null
                  ? const EmptyStateView(title: 'Data tidak ditemukan')
                  : ListView(
                      padding: const EdgeInsets.all(AppSpacing.lg),
                      children: [
                        AppCard(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Expanded(
                                    child: Text(
                                      '${detail.session.className} • ${detail.session.attendanceDate}',
                                      style: AppTypography.heading3,
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  StatusBadge(label: detail.session.status),
                                ],
                              ),
                              const SizedBox(height: AppSpacing.sm),
                              if (detail.session.status == 'open') ...[
                                Row(
                                  children: [
                                    Expanded(
                                      child: PrimaryButton(
                                        label: 'Pindai Wajah (Kamera)',
                                        icon: Icons.face_retouching_natural,
                                        isLoading: _scanning,
                                        onPressed: _scanning ? null : () => _scanFace(ImageSource.camera),
                                      ),
                                    ),
                                    const SizedBox(width: AppSpacing.sm),
                                    Expanded(
                                      child: SecondaryButton(
                                        label: 'Unggah Foto',
                                        icon: Icons.photo_outlined,
                                        onPressed: _scanning ? null : () => _scanFace(ImageSource.gallery),
                                      ),
                                    ),
                                  ],
                                ),
                                const SizedBox(height: AppSpacing.sm),
                              ],
                              Container(
                                padding: const EdgeInsets.all(AppSpacing.sm),
                                decoration: BoxDecoration(
                                  color: AppColors.infoBackground,
                                  borderRadius: BorderRadius.circular(8),
                                ),
                                child: const Text(
                                  'Hasil pengenalan wajah wajib diverifikasi Guru sebelum disimpan. Checklist manual 5 status selalu tersedia.',
                                  style: AppTypography.caption,
                                ),
                              ),
                            ],
                          ),
                        ),
                        if (_scanResult != null) ...[
                          const SizedBox(height: AppSpacing.md),
                          AppCard(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    const Expanded(
                                      child: Text('Verifikasi Hasil Pemindaian Wajah', style: AppTypography.heading3),
                                    ),
                                    StatusBadge(label: (_scanResult!['match_status'] ?? 'unknown').toString()),
                                  ],
                                ),
                                const SizedBox(height: AppSpacing.xs),
                                Text(
                                  'Kandidat: ${_scanResult!['matched_student_name'] ?? 'Tidak Dikenal'} • Skor: ${_scanResult!['confidence_score'] ?? 0}',
                                  style: AppTypography.body,
                                ),
                                Text(
                                  'Model: ${_scanResult!['model_version'] ?? '-'}',
                                  style: AppTypography.caption,
                                ),
                                const SizedBox(height: AppSpacing.sm),
                                if (_scanResult!['matched_student_id'] != null)
                                  Wrap(
                                    spacing: 8,
                                    runSpacing: 8,
                                    children: [
                                      ElevatedButton(
                                        onPressed: () => _confirmFace(
                                          _scanResult!['matched_student_id'].toString(),
                                          'present',
                                          double.tryParse((_scanResult!['confidence_score'] ?? '').toString()),
                                        ),
                                        child: const Text('Konfirmasi Hadir'),
                                      ),
                                      OutlinedButton(
                                        onPressed: () => _confirmFace(
                                          _scanResult!['matched_student_id'].toString(),
                                          'late',
                                          double.tryParse((_scanResult!['confidence_score'] ?? '').toString()),
                                        ),
                                        child: const Text('Tandai Terlambat'),
                                      ),
                                      TextButton(
                                        onPressed: () => setState(() => _scanResult = null),
                                        child: const Text('Tolak / Manual'),
                                      ),
                                    ],
                                  )
                                else
                                  TextButton(
                                    onPressed: () => setState(() => _scanResult = null),
                                    child: const Text('Tutup & Gunakan Presensi Manual'),
                                  ),
                              ],
                            ),
                          ),
                        ],
                        const SizedBox(height: AppSpacing.lg),
                        const Text('Daftar Siswa (Checklist Manual 5 Status)', style: AppTypography.heading3),
                        const SizedBox(height: AppSpacing.sm),
                        if (detail.students.isEmpty)
                          const EmptyStateView(title: 'Belum ada siswa aktif di kelas ini.')
                        else
                          ...detail.students.map((stu) {
                            final existing = detail.records
                                .where((r) => r.studentId == stu.studentId)
                                .firstOrNull;
                            return Padding(
                              padding: const EdgeInsets.only(bottom: AppSpacing.md),
                              child: AppCard(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                      children: [
                                        Expanded(
                                          child: Column(
                                            crossAxisAlignment: CrossAxisAlignment.start,
                                            children: [
                                              Text(stu.fullName, style: AppTypography.heading3),
                                              Text(
                                                'NIS: ${stu.studentNumber ?? '-'} • Consent Face: ${stu.hasBiometricConsent ? 'Ya' : 'Tidak'}',
                                                style: AppTypography.caption,
                                              ),
                                            ],
                                          ),
                                        ),
                                        if (existing != null) StatusBadge(label: existing.attendanceStatus),
                                      ],
                                    ),
                                    const SizedBox(height: AppSpacing.sm),
                                    Wrap(
                                      spacing: 6,
                                      runSpacing: 6,
                                      children: _statuses.map((st) {
                                        final selected = existing?.attendanceStatus == st;
                                        return ChoiceChip(
                                          label: Text(st.toUpperCase()),
                                          selected: selected,
                                          onSelected: detail.session.status == 'open' || existing != null
                                              ? (_) => _markStudent(stu, existing, st)
                                              : null,
                                        );
                                      }).toList(),
                                    ),
                                  ],
                                ),
                              ),
                            );
                          }),
                      ],
                    ),
    );
  }
}

class StudentAttendanceHistoryPage extends StatefulWidget {
  const StudentAttendanceHistoryPage({super.key});

  @override
  State<StudentAttendanceHistoryPage> createState() => _StudentAttendanceHistoryPageState();
}

class _StudentAttendanceHistoryPageState extends State<StudentAttendanceHistoryPage> {
  bool _loading = true;
  String? _error;
  List<AttendanceRecordModel> _records = const [];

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
      final list = await context.read<AttendanceRepository>().fetchHistory();
      if (!mounted) return;
      setState(() {
        _records = list;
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
    return Scaffold(
      appBar: AppBar(title: const Text('Riwayat Presensi Saya')),
      body: _loading
          ? const LoadingStateView()
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : _records.isEmpty
                  ? const EmptyStateView(
                      title: 'Belum Ada Catatan Presensi',
                      description: 'Riwayat kehadiran Anda akan muncul di sini setelah Guru mencatat presensi.',
                    )
                  : ListView.separated(
                      padding: const EdgeInsets.all(AppSpacing.lg),
                      itemCount: _records.length,
                      separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                      itemBuilder: (context, idx) {
                        final r = _records[idx];
                        return AppCard(
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(r.sessionTitle ?? 'Sesi Presensi', style: AppTypography.heading3),
                                    Text('${r.className ?? '-'} • ${r.attendanceDate ?? '-'}', style: AppTypography.bodySmall),
                                    if (r.notes != null && r.notes!.isNotEmpty)
                                      Text('Catatan: ${r.notes}', style: AppTypography.caption),
                                  ],
                                ),
                              ),
                              StatusBadge(label: r.attendanceStatus),
                            ],
                          ),
                        );
                      },
                    ),
    );
  }
}

class BiometricPrivacyPage extends StatefulWidget {
  const BiometricPrivacyPage({super.key});

  @override
  State<BiometricPrivacyPage> createState() => _BiometricPrivacyPageState();
}

class _BiometricPrivacyPageState extends State<BiometricPrivacyPage> {
  final ImagePicker _picker = ImagePicker();
  bool _loading = true;
  bool _busy = false;
  String? _error;
  Map<String, dynamic>? _consent;
  List<Map<String, dynamic>> _embeddings = const [];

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
      final repo = context.read<AttendanceRepository>();
      final consent = await repo.fetchMyConsent();
      final embeddings = await repo.fetchMyFaceEmbeddings();
      if (!mounted) return;
      setState(() {
        _consent = consent;
        _embeddings = embeddings;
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

  Future<void> _grantConsent() async {
    String source = 'student';
    final guardianCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlgState) => AlertDialog(
          title: const Text('Persetujuan Pemrosesan Biometrik'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Text(
                'Template wajah hanya digunakan untuk pendukung presensi Smart Attendance, dienkripsi, dan persetujuan dapat ditarik kapan saja.',
              ),
              const SizedBox(height: AppSpacing.md),
              DropdownButtonFormField<String>(
                initialValue: source,
                decoration: const InputDecoration(labelText: 'Sumber Persetujuan'),
                items: const [
                  DropdownMenuItem(value: 'student', child: Text('Siswa Langsung')),
                  DropdownMenuItem(value: 'parent_guardian', child: Text('Orang Tua / Wali')),
                ],
                onChanged: (v) => setDlgState(() => source = v ?? 'student'),
              ),
              if (source == 'parent_guardian') ...[
                const SizedBox(height: AppSpacing.sm),
                TextField(
                  controller: guardianCtrl,
                  decoration: const InputDecoration(labelText: 'Nama Orang Tua / Wali'),
                ),
              ],
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
            ElevatedButton(onPressed: () => Navigator.of(ctx).pop(true), child: const Text('Setujui')),
          ],
        ),
      ),
    );
    if (ok != true || !mounted) return;
    setState(() => _busy = true);
    try {
      await context.read<AttendanceRepository>().grantConsent(
            consentSource: source,
            guardianName: guardianCtrl.text,
          );
      if (mounted) {
        showAppSnackBar(context, 'Persetujuan biometrik berhasil dicatat.');
        await _load();
      }
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _withdrawConsent() async {
    final uid = context.read<AuthProvider>().user?.id ?? '';
    if (uid.isEmpty) return;
    setState(() => _busy = true);
    try {
      await context.read<AttendanceRepository>().withdrawConsent(
            studentId: uid,
            reason: 'Penarikan persetujuan oleh pengguna melalui aplikasi',
          );
      if (mounted) {
        showAppSnackBar(context, 'Persetujuan ditarik dan template wajah aktif dinonaktifkan.');
        await _load();
      }
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _enrollFace(ImageSource source) async {
    try {
      final xfile = await _picker.pickImage(source: source, imageQuality: 85, maxWidth: 1024);
      if (xfile == null || !mounted) return;
      setState(() => _busy = true);
      await context.read<AttendanceRepository>().enrollFace(
            filePath: xfile.path,
            fileName: xfile.name,
          );
      if (mounted) {
        showAppSnackBar(context, 'Template wajah berhasil didaftarkan secara terenkripsi.');
        await _load();
      }
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final isGranted = (_consent?['consent_status'] ?? '') == 'granted';
    final activeTemplates = _embeddings.where((e) => e['status'] == 'active').toList();

    return Scaffold(
      appBar: AppBar(title: const Text('Privasi Biometrik & Wajah')),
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
                          Row(
                            children: [
                              const Expanded(child: Text('Status Persetujuan Biometrik', style: AppTypography.heading3)),
                              StatusBadge(label: (_consent?['consent_status'] ?? 'pending').toString()),
                            ],
                          ),
                          const SizedBox(height: AppSpacing.sm),
                          const Text(
                            'Pendaftaran wajah bersifat opsional. Presensi manual tetap tersedia jika Anda tidak memberikan persetujuan.',
                            style: AppTypography.bodySmall,
                          ),
                          const SizedBox(height: AppSpacing.md),
                          if (!isGranted)
                            PrimaryButton(
                              label: 'Berikan Persetujuan Biometrik',
                              isLoading: _busy,
                              onPressed: _busy ? null : _grantConsent,
                            )
                          else
                            SecondaryButton(
                              label: 'Tarik Persetujuan & Nonaktifkan Template',
                              onPressed: _busy ? null : _withdrawConsent,
                            ),
                        ],
                      ),
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    AppCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('Pendaftaran Wajah (Face Enrollment)', style: AppTypography.heading3),
                          const SizedBox(height: AppSpacing.xs),
                          Text(
                            'Template aktif saat ini: ${activeTemplates.length}',
                            style: AppTypography.bodySmall,
                          ),
                          const SizedBox(height: AppSpacing.md),
                          Row(
                            children: [
                              Expanded(
                                child: PrimaryButton(
                                  label: 'Foto Wajah',
                                  icon: Icons.camera_alt_outlined,
                                  isLoading: _busy,
                                  onPressed: (isGranted && !_busy) ? () => _enrollFace(ImageSource.camera) : null,
                                ),
                              ),
                              const SizedBox(width: AppSpacing.sm),
                              Expanded(
                                child: SecondaryButton(
                                  label: 'Galeri',
                                  icon: Icons.photo_outlined,
                                  onPressed: (isGranted && !_busy) ? () => _enrollFace(ImageSource.gallery) : null,
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
    );
  }
}
