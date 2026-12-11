import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:provider/provider.dart';
import 'core/network/api_client.dart';
import 'core/network/token_storage.dart';
import 'core/theme/app_theme.dart';
import 'features/assignments/data/assignment_repository.dart';
import 'features/assistant/data/assistant_repository.dart';
import 'features/attendance/data/attendance_repository.dart';
import 'features/auth/data/auth_repository.dart';
import 'features/auth/presentation/auth_provider.dart';
import 'features/auth/presentation/change_password_screen.dart';
import 'features/auth/presentation/login_screen.dart';
import 'features/auth/presentation/splash_screen.dart';
import 'features/classes/data/class_repository.dart';
import 'features/dashboard/presentation/student_shell.dart';
import 'features/dashboard/presentation/teacher_shell.dart';
import 'features/ecolens/data/ecolens_repository.dart';
import 'features/learning/data/learning_repository.dart';

class EduSmartApp extends StatefulWidget {
  const EduSmartApp({
    super.key,
    this.tokenStorage,
    this.httpClient,
    this.baseUrl,
  });

  final TokenStorage? tokenStorage;
  final http.Client? httpClient;
  final String? baseUrl;

  @override
  State<EduSmartApp> createState() => _EduSmartAppState();
}

class _EduSmartAppState extends State<EduSmartApp> {
  late final TokenStorage _tokenStorage;
  late final ApiClient _apiClient;
  late final AuthProvider _authProvider;
  late final ClassRepository _classRepository;
  late final AttendanceRepository _attendanceRepository;
  late final AssignmentRepository _assignmentRepository;
  late final LearningRepository _learningRepository;
  late final EcolensRepository _ecolensRepository;
  late final AssistantRepository _assistantRepository;

  @override
  void initState() {
    super.initState();
    _tokenStorage = widget.tokenStorage ?? SecureTokenStorage();
    _apiClient = ApiClient(
      tokenStorage: _tokenStorage,
      httpClient: widget.httpClient,
      baseUrl: widget.baseUrl,
      onSessionExpired: () => _authProvider.handleSessionExpired(),
    );
    _authProvider = AuthProvider(
      repository: AuthRepository(apiClient: _apiClient),
      storage: _tokenStorage,
    );
    _classRepository = ClassRepository(apiClient: _apiClient);
    _attendanceRepository = AttendanceRepository(apiClient: _apiClient);
    _assignmentRepository = AssignmentRepository(apiClient: _apiClient);
    _learningRepository = LearningRepository(apiClient: _apiClient);
    _ecolensRepository = EcolensRepository(apiClient: _apiClient);
    _assistantRepository = AssistantRepository(apiClient: _apiClient);

    WidgetsBinding.instance.addPostFrameCallback((_) {
      _authProvider.restoreSession();
    });
  }

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        Provider<ApiClient>.value(value: _apiClient),
        Provider<ClassRepository>.value(value: _classRepository),
        Provider<AttendanceRepository>.value(value: _attendanceRepository),
        Provider<AssignmentRepository>.value(value: _assignmentRepository),
        Provider<LearningRepository>.value(value: _learningRepository),
        Provider<EcolensRepository>.value(value: _ecolensRepository),
        Provider<AssistantRepository>.value(value: _assistantRepository),
        ChangeNotifierProvider<AuthProvider>.value(value: _authProvider),
      ],
      child: MaterialApp(
        title: 'EduSmart',
        debugShowCheckedModeBanner: false,
        theme: AppTheme.lightTheme,
        home: const _RootGate(),
      ),
    );
  }
}

class _RootGate extends StatelessWidget {
  const _RootGate();

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();

    return switch (auth.status) {
      AuthStatus.initializing => const SplashScreen(),
      AuthStatus.unauthenticated => const LoginScreen(),
      AuthStatus.mustChangePassword => const ChangePasswordScreen(isMandatory: true),
      AuthStatus.authenticated => auth.user?.isTeacher == true
          ? const TeacherShell()
          : const StudentShell(),
    };
  }
}
