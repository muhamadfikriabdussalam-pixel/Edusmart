import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/theme/app_colors.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/app_card.dart';
import '../../assignments/presentation/assignment_pages.dart';
import '../../assistant/presentation/assistant_pages.dart';
import '../../attendance/presentation/attendance_pages.dart';
import '../../auth/presentation/auth_provider.dart';
import '../../ecolens/presentation/ecolens_page.dart';
import '../../learning/presentation/learning_and_quiz_pages.dart';
import '../../profile/presentation/profile_page.dart';
import 'classes_overview_section.dart';

class StudentShell extends StatefulWidget {
  const StudentShell({super.key});

  @override
  State<StudentShell> createState() => _StudentShellState();
}

class _StudentShellState extends State<StudentShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final pages = [
      _StudentHomeTab(onSelectTab: (idx) => setState(() => _index = idx)),
      const StudentAssignmentsPage(),
      const EcoLensPage(),
      const AssistantConversationsPage(),
      const ProfilePage(),
    ];

    return Scaffold(
      body: IndexedStack(index: _index, children: pages),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home), label: 'Beranda'),
          NavigationDestination(icon: Icon(Icons.assignment_outlined), selectedIcon: Icon(Icons.assignment), label: 'Tugas'),
          NavigationDestination(icon: Icon(Icons.eco_outlined), selectedIcon: Icon(Icons.eco), label: 'EcoLens AI'),
          NavigationDestination(icon: Icon(Icons.auto_awesome_outlined), selectedIcon: Icon(Icons.auto_awesome), label: 'AI Assistant'),
          NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Profil'),
        ],
      ),
    );
  }
}

class _StudentHomeTab extends StatelessWidget {
  const _StudentHomeTab({required this.onSelectTab});

  final ValueChanged<int> onSelectTab;

  @override
  Widget build(BuildContext context) {
    final user = context.watch<AuthProvider>().user;

    return Scaffold(
      appBar: AppBar(title: const Text('Beranda Siswa')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AppCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Halo, ${user?.fullName ?? 'Siswa'}', style: AppTypography.heading2),
                  const SizedBox(height: AppSpacing.xs),
                  const Text(
                    'Pantau kelas Anda, kerjakan tugas tepat waktu, dan jelajahi EcoLens AI.',
                    style: AppTypography.bodySmall,
                  ),
                ],
              ),
            ),
            const SizedBox(height: AppSpacing.lg),
            const Text('Fitur Belajar Cepat', style: AppTypography.heading3),
            const SizedBox(height: AppSpacing.sm),
            Row(
              children: [
                Expanded(
                  child: _StudentActionCard(
                    icon: Icons.eco_outlined,
                    label: 'EcoLens AI',
                    onTap: () => onSelectTab(2),
                  ),
                ),
                const SizedBox(width: AppSpacing.md),
                Expanded(
                  child: _StudentActionCard(
                    icon: Icons.auto_awesome_outlined,
                    label: 'AI Assistant',
                    onTap: () => onSelectTab(3),
                  ),
                ),
                const SizedBox(width: AppSpacing.md),
                Expanded(
                  child: _StudentActionCard(
                    icon: Icons.assignment_outlined,
                    label: 'Tugas',
                    onTap: () => onSelectTab(1),
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.md),
            Row(
              children: [
                Expanded(
                  child: _StudentActionCard(
                    icon: Icons.fact_check_outlined,
                    label: 'Presensi Saya',
                    onTap: () {
                      Navigator.of(context).push(
                        MaterialPageRoute<void>(
                          builder: (_) => const StudentAttendanceHistoryPage(),
                        ),
                      );
                    },
                  ),
                ),
                const SizedBox(width: AppSpacing.md),
                Expanded(
                  child: _StudentActionCard(
                    icon: Icons.menu_book_outlined,
                    label: 'Materi Belajar',
                    onTap: () {
                      Navigator.of(context).push(
                        MaterialPageRoute<void>(builder: (_) => const MaterialsPage()),
                      );
                    },
                  ),
                ),
                const SizedBox(width: AppSpacing.md),
                Expanded(
                  child: _StudentActionCard(
                    icon: Icons.quiz_outlined,
                    label: 'Kuis & Poin',
                    onTap: () {
                      Navigator.of(context).push(
                        MaterialPageRoute<void>(builder: (_) => const QuizzesAndPointsPage()),
                      );
                    },
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.xl),
            const Text('Kelas Saya', style: AppTypography.heading3),
            const SizedBox(height: AppSpacing.sm),
            const ClassesOverviewSection(
              emptySubtitle: 'Anda belum terdaftar pada kelas aktif mana pun oleh Admin.',
            ),
          ],
        ),
      ),
    );
  }
}

class _StudentActionCard extends StatelessWidget {
  const _StudentActionCard({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.lg, horizontal: AppSpacing.sm),
      onTap: onTap,
      child: Column(
        children: [
          Icon(icon, color: AppColors.secondary, size: 26),
          const SizedBox(height: AppSpacing.sm),
          Text(
            label,
            style: AppTypography.caption.copyWith(color: AppColors.textPrimary),
            textAlign: TextAlign.center,
            maxLines: 2,
          ),
        ],
      ),
    );
  }
}
