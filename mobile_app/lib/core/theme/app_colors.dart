import 'package:flutter/material.dart';

/// Centralized color tokens for EduSmart Mobile App.
/// Note (OD-09): Interim clean educational-tech palette; final HEX values
/// will be locked once Google AI Studio mockup assets are audited.
class AppColors {
  AppColors._();

  static const Color primary = Color(0xFF1D4ED8);
  static const Color primaryVariant = Color(0xFF1E40AF);
  static const Color secondary = Color(0xFF0F766E);

  static const Color background = Color(0xFFF8FAFC);
  static const Color surface = Color(0xFFFFFFFF);

  static const Color textPrimary = Color(0xFF0F172A);
  static const Color textSecondary = Color(0xFF475569);

  static const Color success = Color(0xFF15803D);
  static const Color successBackground = Color(0xFFDCFCE7);

  static const Color warning = Color(0xFFB45309);
  static const Color warningBackground = Color(0xFFFEF3C7);

  static const Color error = Color(0xFFDC2626);
  static const Color errorBackground = Color(0xFFFEE2E2);

  static const Color info = Color(0xFF1E40AF);
  static const Color infoBackground = Color(0xFFDBEAFE);

  static const Color border = Color(0xFFE2E8F0);
}
