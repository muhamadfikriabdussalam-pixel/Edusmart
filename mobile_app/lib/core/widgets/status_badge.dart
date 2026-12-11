import 'package:flutter/material.dart';
import '../theme/app_colors.dart';
import '../theme/app_spacing.dart';

class StatusBadge extends StatelessWidget {
  const StatusBadge({super.key, required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    final normalized = label.toLowerCase().trim();
    final (Color bg, Color fg) = switch (normalized) {
      'active' || 'present' || 'published' || 'verified' || 'graded' || 'completed' => (
        AppColors.successBackground,
        AppColors.success,
      ),
      'pending' || 'pending_review' || 'late' || 'reviewed' || 'open' || 'draft' => (
        AppColors.warningBackground,
        AppColors.warning,
      ),
      'inactive' || 'suspended' || 'absent' || 'rejected' || 'closed' || 'cancelled' => (
        AppColors.errorBackground,
        AppColors.error,
      ),
      'excused' || 'sick' || 'returned' || 'teacher' || 'student' => (
        AppColors.infoBackground,
        AppColors.info,
      ),
      _ => (AppColors.border, AppColors.textSecondary),
    };

    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.sm,
        vertical: AppSpacing.xs,
      ),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        label.toUpperCase(),
        style: TextStyle(
          color: fg,
          fontSize: 11,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }
}
