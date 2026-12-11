class AuthUser {
  const AuthUser({
    required this.id,
    required this.fullName,
    required this.email,
    required this.role,
    this.phone,
    this.studentNumber,
    this.employeeNumber,
    this.status = 'active',
    this.mustChangePassword = false,
  });

  final String id;
  final String fullName;
  final String email;
  final String role;
  final String? phone;
  final String? studentNumber;
  final String? employeeNumber;
  final String status;
  final bool mustChangePassword;

  bool get isTeacher => role == 'teacher';
  bool get isStudent => role == 'student';
  bool get isAdmin => role == 'admin';

  factory AuthUser.fromJson(Map<String, dynamic> json) {
    return AuthUser(
      id: (json['id'] ?? '').toString(),
      fullName: (json['full_name'] ?? '').toString(),
      email: (json['email'] ?? '').toString(),
      role: (json['role'] ?? '').toString(),
      phone: json['phone']?.toString(),
      studentNumber: json['student_number']?.toString(),
      employeeNumber: json['employee_number']?.toString(),
      status: (json['status'] ?? 'active').toString(),
      mustChangePassword: json['must_change_password'] == true,
    );
  }
}
