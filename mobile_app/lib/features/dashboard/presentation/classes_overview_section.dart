import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/theme/app_colors.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/app_card.dart';
import '../../../../core/widgets/state_views.dart';
import '../../../../core/widgets/status_badge.dart';
import '../../classes/data/class_repository.dart';

class ClassesOverviewSection extends StatefulWidget {
  const ClassesOverviewSection({super.key, required this.emptySubtitle});

  final String emptySubtitle;

  @override
  State<ClassesOverviewSection> createState() => _ClassesOverviewSectionState();
}

class _ClassesOverviewSectionState extends State<ClassesOverviewSection> {
  late Future<List<ClassSummary>> _future;

  @override
  void initState() {
    super.initState();
    _future = context.read<ClassRepository>().fetchMyClasses();
  }

  void _reload() {
    setState(() {
      _future = context.read<ClassRepository>().fetchMyClasses();
    });
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<List<ClassSummary>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const AppCard(
            child: LoadingStateView(message: 'Memuat daftar kelas...'),
          );
        }
        if (snapshot.hasError) {
          return AppCard(
            child: ErrorStateView(
              message: snapshot.error.toString(),
              onRetry: _reload,
            ),
          );
        }
        final classes = snapshot.data ?? const [];
        if (classes.isEmpty) {
          return AppCard(
            child: EmptyStateView(
              title: 'Belum Ada Kelas',
              description: widget.emptySubtitle,
              icon: Icons.class_outlined,
              action: OutlinedButton.icon(
                onPressed: _reload,
                icon: const Icon(Icons.refresh, size: 18),
                label: const Text('Muat Ulang'),
              ),
            ),
          );
        }

        return Column(
          children: classes
              .map(
                (cls) => Padding(
                  padding: const EdgeInsets.only(bottom: AppSpacing.md),
                  child: AppCard(
                    child: Row(
                      children: [
                        Container(
                          width: 44,
                          height: 44,
                          decoration: BoxDecoration(
                            color: AppColors.infoBackground,
                            borderRadius: BorderRadius.circular(10),
                          ),
                          alignment: Alignment.center,
                          child: const Icon(Icons.school_outlined, color: AppColors.primary),
                        ),
                        const SizedBox(width: AppSpacing.md),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(cls.className, style: AppTypography.heading3),
                              const SizedBox(height: 2),
                              Text(
                                'TA ${cls.academicYear} • ${cls.studentCount} Siswa',
                                style: AppTypography.bodySmall,
                              ),
                              if (cls.homeroomTeacherName != null)
                                Text(
                                  'Wali Kelas: ${cls.homeroomTeacherName}',
                                  style: AppTypography.caption,
                                ),
                            ],
                          ),
                        ),
                        StatusBadge(label: cls.status),
                      ],
                    ),
                  ),
                ),
              )
              .toList(),
        );
      },
    );
  }
}
