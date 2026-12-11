import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/app_buttons.dart';
import '../../../../core/widgets/app_card.dart';
import '../../../../core/widgets/app_text_field.dart';
import '../../../../core/widgets/state_views.dart';
import 'auth_provider.dart';

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _formKey = GlobalKey<FormState>();
  final _nameController = TextEditingController();
  final _identityController = TextEditingController();
  final _codeController = TextEditingController();
  final _emailController = TextEditingController();
  final _phoneController = TextEditingController();
  final _passwordController = TextEditingController();
  final _confirmController = TextEditingController();
  bool _acceptedPolicy = false;
  String? _localError;

  @override
  void dispose() {
    _nameController.dispose();
    _identityController.dispose();
    _codeController.dispose();
    _emailController.dispose();
    _phoneController.dispose();
    _passwordController.dispose();
    _confirmController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _localError = null);
    if (!_formKey.currentState!.validate()) return;
    if (!_acceptedPolicy) {
      setState(() {
        _localError = 'Anda harus menyetujui ketentuan penggunaan dan privasi.';
      });
      return;
    }

    final auth = context.read<AuthProvider>();
    final created = await auth.register(
      fullName: _nameController.text,
      identityNumber: _identityController.text,
      invitationCode: _codeController.text,
      email: _emailController.text,
      password: _passwordController.text,
      phone: _phoneController.text,
    );

    if (!mounted) return;
    if (created != null) {
      showAppSnackBar(
        context,
        'Registrasi berhasil sebagai ${created.role}. Silakan login.',
      );
      Navigator.of(context).pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final displayError = _localError ?? auth.errorMessage;

    return Scaffold(
      appBar: AppBar(title: const Text('Registrasi Pengguna')),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(AppSpacing.lg),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 460),
              child: AppCard(
                padding: const EdgeInsets.all(AppSpacing.xl),
                child: Form(
                  key: _formKey,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const Text(
                        'Aktivasi Identitas Pra-Registrasi',
                        style: AppTypography.heading2,
                      ),
                      const SizedBox(height: AppSpacing.xs),
                      const Text(
                        'Masukkan NIS/NIP dan kode registrasi dari Admin. Role akun ditetapkan otomatis oleh sistem.',
                        style: AppTypography.bodySmall,
                      ),
                      const SizedBox(height: AppSpacing.lg),
                      if (displayError != null) ...[
                        FeedbackBanner(message: displayError, isError: true),
                        const SizedBox(height: AppSpacing.lg),
                      ],
                      AppTextField(
                        controller: _nameController,
                        label: 'Nama Lengkap',
                        prefixIcon: Icons.person_outline,
                        textInputAction: TextInputAction.next,
                        validator: (v) => (v ?? '').trim().length < 2
                            ? 'Nama lengkap minimal 2 karakter.'
                            : null,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppTextField(
                        controller: _identityController,
                        label: 'Nomor Identitas (NIS / NIP)',
                        prefixIcon: Icons.badge_outlined,
                        textInputAction: TextInputAction.next,
                        validator: (v) => (v ?? '').trim().isEmpty
                            ? 'Nomor identitas wajib diisi.'
                            : null,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppTextField(
                        controller: _codeController,
                        label: 'Kode Registrasi dari Admin',
                        hint: 'EDU-XXXX-XXXX-XXXX',
                        prefixIcon: Icons.vpn_key_outlined,
                        textInputAction: TextInputAction.next,
                        validator: (v) => (v ?? '').trim().isEmpty
                            ? 'Kode registrasi wajib diisi.'
                            : null,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppTextField(
                        controller: _emailController,
                        label: 'Email',
                        prefixIcon: Icons.email_outlined,
                        keyboardType: TextInputType.emailAddress,
                        textInputAction: TextInputAction.next,
                        validator: (v) {
                          final s = (v ?? '').trim();
                          if (s.isEmpty || !s.contains('@')) {
                            return 'Masukkan alamat email yang valid.';
                          }
                          return null;
                        },
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppTextField(
                        controller: _phoneController,
                        label: 'Nomor Telepon (Opsional)',
                        prefixIcon: Icons.phone_outlined,
                        keyboardType: TextInputType.phone,
                        textInputAction: TextInputAction.next,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppPasswordField(
                        controller: _passwordController,
                        label: 'Password (minimal 8 karakter)',
                        textInputAction: TextInputAction.next,
                        validator: (v) => (v ?? '').length < 8
                            ? 'Password minimal 8 karakter.'
                            : null,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      AppPasswordField(
                        controller: _confirmController,
                        label: 'Konfirmasi Password',
                        textInputAction: TextInputAction.done,
                        validator: (v) => v != _passwordController.text
                            ? 'Konfirmasi password tidak cocok.'
                            : null,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      CheckboxListTile(
                        contentPadding: EdgeInsets.zero,
                        controlAffinity: ListTileControlAffinity.leading,
                        value: _acceptedPolicy,
                        onChanged: (val) =>
                            setState(() => _acceptedPolicy = val ?? false),
                        title: const Text(
                          'Saya menyetujui ketentuan penggunaan dan kebijakan privasi EduSmart.',
                          style: AppTypography.bodySmall,
                        ),
                      ),
                      const SizedBox(height: AppSpacing.lg),
                      PrimaryButton(
                        label: 'Daftar & Aktifkan Akun',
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
