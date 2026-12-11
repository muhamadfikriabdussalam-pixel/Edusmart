import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/app_buttons.dart';
import '../../../../core/widgets/app_card.dart';
import '../../../../core/widgets/app_text_field.dart';
import '../../../../core/widgets/state_views.dart';
import 'auth_provider.dart';

class RecoveryResetScreen extends StatefulWidget {
  const RecoveryResetScreen({super.key});

  @override
  State<RecoveryResetScreen> createState() => _RecoveryResetScreenState();
}

class _RecoveryResetScreenState extends State<RecoveryResetScreen> {
  final _formKey = GlobalKey<FormState>();
  final _emailController = TextEditingController();
  final _tokenController = TextEditingController();
  final _newPasswordController = TextEditingController();

  @override
  void dispose() {
    _emailController.dispose();
    _tokenController.dispose();
    _newPasswordController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    final auth = context.read<AuthProvider>();
    final ok = await auth.completeRecoveryReset(
      email: _emailController.text,
      recoveryToken: _tokenController.text,
      newPassword: _newPasswordController.text,
    );
    if (!mounted) return;
    if (ok) {
      showAppSnackBar(
        context,
        'Password berhasil diatur ulang. Silakan login dengan password baru.',
      );
      Navigator.of(context).pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();

    return Scaffold(
      appBar: AppBar(title: const Text('Pemulihan Akses Akun')),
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
                      const Text(
                        'Atur Ulang Password',
                        style: AppTypography.heading2,
                      ),
                      const SizedBox(height: AppSpacing.xs),
                      const Text(
                        'Masukkan email dan token pemulihan sekali pakai yang diterbitkan oleh Admin.',
                        style: AppTypography.bodySmall,
                      ),
                      const SizedBox(height: AppSpacing.lg),
                      if (auth.errorMessage != null) ...[
                        FeedbackBanner(message: auth.errorMessage!, isError: true),
                        const SizedBox(height: AppSpacing.lg),
                      ],
                      AppTextField(
                        controller: _emailController,
                        label: 'Email',
                        prefixIcon: Icons.email_outlined,
                        keyboardType: TextInputType.emailAddress,
                        validator: (v) {
                          final s = (v ?? '').trim();
                          if (s.isEmpty || !s.contains('@')) {
                            return 'Masukkan email yang valid.';
                          }
                          return null;
                        },
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppTextField(
                        controller: _tokenController,
                        label: 'Token Pemulihan',
                        prefixIcon: Icons.key_outlined,
                        validator: (v) => (v ?? '').trim().isEmpty
                            ? 'Token pemulihan wajib diisi.'
                            : null,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppPasswordField(
                        controller: _newPasswordController,
                        label: 'Password Baru (minimal 8 karakter)',
                        validator: (v) => (v ?? '').length < 8
                            ? 'Password minimal 8 karakter.'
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
