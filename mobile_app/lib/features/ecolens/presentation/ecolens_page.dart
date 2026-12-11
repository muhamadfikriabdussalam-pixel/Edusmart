import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';

import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/widgets/app_buttons.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/widgets/status_badge.dart';
import '../../assistant/data/assistant_repository.dart';
import '../../assistant/presentation/assistant_pages.dart';
import '../data/ecolens_repository.dart';

class EcoLensPage extends StatefulWidget {
  const EcoLensPage({super.key, this.onPickImageOverride});

  final Future<({String path, String name})?> Function(ImageSource source)? onPickImageOverride;

  @override
  State<EcoLensPage> createState() => _EcoLensPageState();
}

class _EcoLensPageState extends State<EcoLensPage> {
  final ImagePicker _picker = ImagePicker();
  bool _loading = true;
  bool _analyzing = false;
  String? _error;

  String? _selectedPath;
  String? _selectedName;
  EcolensScanModel? _latestResult;
  List<EcolensScanModel> _history = const [];
  List<Map<String, dynamic>> _kbCategories = const [];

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
      final repo = context.read<EcolensRepository>();
      final history = await repo.fetchHistory();
      final kb = await repo.fetchKnowledgeBase();
      if (!mounted) return;
      setState(() {
        _history = history;
        _kbCategories = kb;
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

  Future<void> _pickImage(ImageSource source) async {
    try {
      if (widget.onPickImageOverride != null) {
        final picked = await widget.onPickImageOverride!(source);
        if (picked != null && mounted) {
          setState(() {
            _selectedPath = picked.path;
            _selectedName = picked.name;
          });
        }
        return;
      }

      final xfile = await _picker.pickImage(source: source, imageQuality: 85, maxWidth: 1280);
      if (xfile != null && mounted) {
        setState(() {
          _selectedPath = xfile.path;
          _selectedName = xfile.name;
        });
      }
    } catch (e) {
      if (mounted) showAppSnackBar(context, 'Gagal memilih gambar: $e', isError: true);
    }
  }

  Future<void> _analyze() async {
    final path = _selectedPath;
    final name = _selectedName;
    if (path == null || name == null) return;
    setState(() => _analyzing = true);
    try {
      final repo = context.read<EcolensRepository>();
      final res = await repo.analyzeImage(filePath: path, fileName: name);
      if (!mounted) return;
      setState(() {
        _latestResult = res;
      });
      await _load();
      if (mounted) {
        showAppSnackBar(
          context,
          res.isUncertain
              ? 'Hasil belum meyakinkan. Silakan periksa peringatan pada hasil.'
              : 'Analisis selesai: ${res.predictedLabel?.toUpperCase() ?? '-'}',
        );
      }
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _analyzing = false);
    }
  }

  Future<void> _askFollowUp(EcolensScanModel scan) async {
    try {
      final assistantRepo = context.read<AssistantRepository>();
      final nav = Navigator.of(context);
      final conv = await assistantRepo.createConversation(
        title: 'EcoLens: ${scan.predictedLabel ?? 'Analisis Sampah'}',
        relatedEcolensId: scan.id,
      );
      if (!mounted) return;
      await nav.push(
        MaterialPageRoute<void>(
          builder: (_) => AssistantChatPage(
            conversationId: conv.id,
            initialTitle: conv.title,
            suggestedPrompt: scan.predictedLabel != null && scan.predictedLabel != 'unknown'
                ? 'Bagaimana cara memilah dan mengelola sampah kategori ${scan.predictedLabel} dengan benar?'
                : 'Bagaimana cara memfoto sampah agar klasifikasi lebih akurat?',
          ),
        ),
      );
    } catch (e) {
      if (mounted) showAppSnackBar(context, e.toString(), isError: true);
    }
  }

  Future<void> _openFeedbackDialog(EcolensScanModel scan) async {
    String selectedLabel = 'plastic';
    final notesCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlgState) => AlertDialog(
          title: const Text('Koreksi / Feedback EcoLens'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: selectedLabel,
                decoration: const InputDecoration(labelText: 'Kategori Sebenarnya'),
                items: const ['cardboard', 'glass', 'metal', 'paper', 'plastic', 'trash']
                    .map((k) => DropdownMenuItem(value: k, child: Text(k.toUpperCase())))
                    .toList(),
                onChanged: (val) => setDlgState(() => selectedLabel = val ?? selectedLabel),
              ),
              const SizedBox(height: AppSpacing.md),
              TextField(
                controller: notesCtrl,
                decoration: const InputDecoration(labelText: 'Catatan Koreksi'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
            ElevatedButton(
              onPressed: () async {
                final repo = context.read<EcolensRepository>();
                final nav = Navigator.of(ctx);
                await repo.submitFeedback(
                  referenceId: scan.id,
                  feedbackType: scan.isUncertain ? 'low_confidence_report' : 'label_correction',
                  originalOutput: {'predicted_label': scan.predictedLabel, 'confidence': scan.confidenceScore},
                  correctedOutput: {'label': selectedLabel},
                  notes: notesCtrl.text,
                );
                nav.pop(true);
              },
              child: const Text('Kirim Feedback'),
            ),
          ],
        ),
      ),
    );
    if (ok == true && mounted) {
      showAppSnackBar(context, 'Feedback dikirim ke Admin untuk peninjauan Learning Loop.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final res = _latestResult;

    return Scaffold(
      appBar: AppBar(title: const Text('EcoLens AI')),
      body: _loading
          ? const LoadingStateView(message: 'Memuat EcoLens AI...')
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(AppSpacing.lg),
                    children: [
                      AppCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            const Text('Pindai atau Unggah Foto Sampah', style: AppTypography.heading3),
                            const SizedBox(height: AppSpacing.xs),
                            const Text(
                              'Mendukung 6 kategori: Cardboard, Glass, Metal, Paper, Plastic, dan Trash.',
                              style: AppTypography.bodySmall,
                            ),
                            const SizedBox(height: AppSpacing.md),
                            if (_selectedPath != null && File(_selectedPath!).existsSync()) ...[
                              ClipRRect(
                                borderRadius: BorderRadius.circular(10),
                                child: Image.file(
                                  File(_selectedPath!),
                                  height: 180,
                                  fit: BoxFit.cover,
                                ),
                              ),
                              const SizedBox(height: AppSpacing.sm),
                            ] else if (_selectedName != null) ...[
                              Text('Berkas dipilih: $_selectedName', style: AppTypography.caption),
                              const SizedBox(height: AppSpacing.sm),
                            ],
                            Row(
                              children: [
                                Expanded(
                                  child: SecondaryButton(
                                    label: 'Kamera',
                                    icon: Icons.camera_alt_outlined,
                                    onPressed: _analyzing ? null : () => _pickImage(ImageSource.camera),
                                  ),
                                ),
                                const SizedBox(width: AppSpacing.sm),
                                Expanded(
                                  child: SecondaryButton(
                                    label: 'Galeri',
                                    icon: Icons.photo_library_outlined,
                                    onPressed: _analyzing ? null : () => _pickImage(ImageSource.gallery),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: AppSpacing.md),
                            PrimaryButton(
                              label: 'Analisis Gambar',
                              icon: Icons.eco,
                              isLoading: _analyzing,
                              onPressed: (_selectedPath != null && !_analyzing) ? _analyze : null,
                            ),
                          ],
                        ),
                      ),
                      if (res != null) ...[
                        const SizedBox(height: AppSpacing.lg),
                        _ScanResultCard(
                          scan: res,
                          onAskFollowUp: () => _askFollowUp(res),
                          onFeedback: () => _openFeedbackDialog(res),
                        ),
                      ],
                      const SizedBox(height: AppSpacing.xl),
                      const Text('Panduan 6 Kategori Sampah', style: AppTypography.heading3),
                      const SizedBox(height: AppSpacing.sm),
                      SizedBox(
                        height: 132,
                        child: ListView.separated(
                          scrollDirection: Axis.horizontal,
                          itemCount: _kbCategories.length,
                          separatorBuilder: (_, _) => const SizedBox(width: AppSpacing.sm),
                          itemBuilder: (ctx, idx) {
                            final item = _kbCategories[idx];
                            return SizedBox(
                              width: 210,
                              child: AppCard(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      (item['display_name'] ?? item['category_key'] ?? '').toString(),
                                      style: AppTypography.heading3,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                    const SizedBox(height: AppSpacing.xs),
                                    Text(
                                      (item['sorting_guide'] ?? '').toString(),
                                      style: AppTypography.caption,
                                      maxLines: 3,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  ],
                                ),
                              ),
                            );
                          },
                        ),
                      ),
                      const SizedBox(height: AppSpacing.xl),
                      const Text('Riwayat Pemindaian Saya', style: AppTypography.heading3),
                      const SizedBox(height: AppSpacing.sm),
                      if (_history.isEmpty)
                        const EmptyStateView(
                          title: 'Belum Ada Riwayat EcoLens',
                          description: 'Unggah atau foto sampah untuk melihat hasil klasifikasi & edukasi.',
                          icon: Icons.eco_outlined,
                        )
                      else
                        ..._history.take(10).map(
                          (item) => Padding(
                            padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                            child: AppCard(
                              onTap: () => setState(() => _latestResult = item),
                              child: Row(
                                children: [
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          (item.predictedLabel ?? 'unknown').toUpperCase(),
                                          style: AppTypography.heading3,
                                        ),
                                        Text(
                                          item.confidenceScore != null
                                              ? 'Confidence: ${(item.confidenceScore! * 100).toStringAsFixed(1)}% • ${item.modelVersion ?? '-'}'
                                              : 'Status: ${item.processingStatus}',
                                          style: AppTypography.caption,
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                        ),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(width: AppSpacing.sm),
                                  StatusBadge(
                                    label: item.isUncertain ? 'pending' : item.processingStatus,
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
    );
  }
}

class _ScanResultCard extends StatelessWidget {
  const _ScanResultCard({
    required this.scan,
    required this.onAskFollowUp,
    required this.onFeedback,
  });

  final EcolensScanModel scan;
  final VoidCallback onAskFollowUp;
  final VoidCallback onFeedback;

  @override
  Widget build(BuildContext context) {
    final kb = scan.knowledge;
    final confPct = scan.confidenceScore != null
        ? '${(scan.confidenceScore! * 100).toStringAsFixed(1)}%'
        : '-';

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  scan.isUncertain
                      ? 'Hasil Belum Meyakinkan (${scan.predictedLabel ?? 'unknown'})'
                      : 'Kategori: ${(scan.predictedLabel ?? '-').toUpperCase()}',
                  style: AppTypography.heading2,
                ),
              ),
              StatusBadge(label: scan.isUncertain ? 'pending' : 'completed'),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(
            'Confidence Score: $confPct • Model: ${scan.modelVersion ?? '-'}',
            style: AppTypography.caption,
          ),
          if (scan.isUncertain && scan.warning != null) ...[
            const SizedBox(height: AppSpacing.md),
            FeedbackBanner(message: scan.warning!, isError: true),
          ],
          if (!scan.isUncertain && kb != null) ...[
            const Divider(height: AppSpacing.lg),
            Text('Karakteristik (${kb['display_name'] ?? ''})', style: AppTypography.heading3),
            const SizedBox(height: AppSpacing.xs),
            Text((kb['characteristics'] ?? '').toString(), style: AppTypography.body),
            const SizedBox(height: AppSpacing.md),
            const Text('Panduan Pemilahan & Pengelolaan', style: AppTypography.heading3),
            const SizedBox(height: AppSpacing.xs),
            Text((kb['sorting_guide'] ?? '').toString(), style: AppTypography.body),
            const SizedBox(height: AppSpacing.xs),
            Text((kb['management_recommendation'] ?? '').toString(), style: AppTypography.bodySmall),
            if (kb['source_reference'] != null) ...[
              const SizedBox(height: AppSpacing.sm),
              Text('Sumber: ${kb['source_reference']}', style: AppTypography.caption),
            ],
          ],
          const SizedBox(height: AppSpacing.md),
          Row(
            children: [
              Expanded(
                child: PrimaryButton(
                  label: 'Tanya AI Lanjutan',
                  icon: Icons.auto_awesome_outlined,
                  onPressed: onAskFollowUp,
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: SecondaryButton(
                  label: 'Koreksi Label',
                  icon: Icons.flag_outlined,
                  onPressed: onFeedback,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
