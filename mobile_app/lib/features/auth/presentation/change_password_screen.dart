import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/theme/app_colors.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/app_buttons.dart';
import '../../../../core/widgets/app_card.dart';
import '../../../../core/widgets/app_text_field.dart';
import '../../../../core/widgets/state_views.dart';
import 'auth_provider.dart';

class ChangePasswordScreen extends StatefulWidget {
  const ChangePasswordScreen({super.key, this.isMandatory = false});

  final bool isMandatory;

  @override
  State<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends State<ChangePasswordScreen> {
  final _formKey = GlobalKey<FormState>();
  final _currentController = TextEditingController();
  final _newController = TextEditingController();
  final _confirmController = TextEditingController();

  @override
  void dispose() {
    _currentController.dispose();
    _newController.dispose();
    _confirmController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    final auth = context.read<AuthProvider>();
    final ok = await auth.changePassword(
      currentPassword: _currentController.text,
      newPassword: _newController.text,
    );
    if (!mounted) return;
    if (ok) {
      showAppSnackBar(context, 'Password berhasil diperbarui.');
      if (!widget.isMandatory && Navigator.of(context).canPop()) {
        Navigator.of(context).pop();
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();

    return Scaffold(
      appBar: AppBar(
        title: const Text('Ganti Password'),
        automaticallyImplyLeading: !widget.isMandatory,
        actions: widget.isMandatory
            ? [
                TextButton(
                  onPressed: auth.isBusy ? null : () => auth.logout(),
                  child: const Text('Logout'),
                ),
              ]
            : null,
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(AppSpacing.lg),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: AppCard(
                padding: const EdgeInsets.all(AppSpacing.xl),
                child: Form(
                  key: _formKey,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      if (widget.isMandatory) ...[
                        Container(
                          padding: const EdgeInsets.all(AppSpacing.md),
                          decoration: BoxDecoration(
                            color: AppColors.warningBackground,
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: const Text(
                            'Anda menggunakan password awal. Demi keamanan, ganti password sebelum mengakses fitur EduSmart.',
                            style: AppTypography.bodySmall,
                          ),
                        ),
                        const SizedBox(height: AppSpacing.lg),
                      ],
                      if (auth.errorMessage != null) ...[
                        FeedbackBanner(message: auth.errorMessage!, isError: true),
                        const SizedBox(height: AppSpacing.lg),
                      ],
                      AppPasswordField(
                        controller: _currentController,
                        label: 'Password Saat Ini',
                        validator: (v) => (v ?? '').isEmpty
                            ? 'Password saat ini wajib diisi.'
                            : null,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppPasswordField(
                        controller: _newController,
                        label: 'Password Baru (minimal 8 karakter)',
                        validator: (v) => (v ?? '').length < 8
                            ? 'Password baru minimal 8 karakter.'
                            : null,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppPasswordField(
                        controller: _confirmController,
                        label: 'Konfirmasi Password Baru',
                        validator: (v) => v != _newController.text
                            ? 'Konfirmasi password tidak cocok.'
                            : null,
                      ),
                      const SizedBox(height: AppSpacing.xl),
                      PrimaryButton(
                        label: 'Simpan Password Baru',
                        isLoading: auth.isBusy,
                        onPressed: _submit,
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
