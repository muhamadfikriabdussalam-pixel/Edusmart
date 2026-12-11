<?php

declare(strict_types=1);

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Serve only /assets/* static files directly under PHP built-in server
if (PHP_SAPI === 'cli-server' && str_starts_with($uriPath, '/assets/')) {
    $assetFile = realpath(__DIR__ . $uriPath);
    $assetsRoot = realpath(__DIR__ . '/assets');
    if ($assetFile !== false && $assetsRoot !== false && str_starts_with($assetFile, $assetsRoot) && is_file($assetFile)) {
        return false;
    }
    http_response_code(404);
    exit('Asset not found');
}

require_once __DIR__ . '/services/Security.php';
require_once __DIR__ . '/services/BackendApiClient.php';

loadEnvFile(__DIR__ . '/.env');
$appConfig = require __DIR__ . '/config/app.php';
date_default_timezone_set((string) $appConfig['timezone']);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store');

initSecureSession($appConfig);

$api = new BackendApiClient($appConfig['backend_api_base_url']);
$page = trim((string) ($_GET['page'] ?? 'dashboard'));
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// Handle POST login
if ($page === 'login' && $method === 'POST') {
    if (!verifyCsrfToken()) {
        setFlash('error', 'Token keamanan (CSRF) tidak valid. Silakan muat ulang halaman.');
        redirectTo('/?page=login');
    }

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $loginRes = $api->post('/auth/login', ['email' => $email, 'password' => $password], false);
    if (!$loginRes['ok'] || empty($loginRes['data']['access_token'])) {
        setFlash('error', $loginRes['message'] ?: 'Login gagal.');
        redirectTo('/?page=login');
    }

    $user = $loginRes['data']['user'] ?? [];
    if (($user['role'] ?? '') !== 'admin') {
        // Immediately revoke non-admin token on backend
        $_SESSION['access_token'] = $loginRes['data']['access_token'];
        $api->post('/auth/logout', []);
        clearAdminAuthSession();
        setFlash('error', 'Akses ditolak. Web Dashboard hanya diperuntukkan bagi Admin.');
        redirectTo('/?page=login');
    }

    session_regenerate_id(true);
    $_SESSION['access_token'] = $loginRes['data']['access_token'];
    $_SESSION['refresh_token'] = $loginRes['data']['refresh_token'] ?? null;
    $_SESSION['admin_user'] = $user;

    if (!empty($user['must_change_password'])) {
        setFlash('warning', 'Silakan ganti password awal Anda sebelum melanjutkan.');
        redirectTo('/?page=change-password');
    }

    redirectTo('/?page=dashboard');
}

// Show login page if unauthenticated
if (!isAdminAuthenticated()) {
    require __DIR__ . '/pages/login.php';
    exit;
}

// Handle logout
if ($page === 'logout' && $method === 'POST') {
    if (!verifyCsrfToken()) {
        setFlash('error', 'Token keamanan (CSRF) tidak valid.');
        redirectTo('/?page=dashboard');
    }
    $api->post('/auth/logout', []);
    clearAdminAuthSession();
    session_regenerate_id(true);
    setFlash('success', 'Anda telah keluar dari sistem.');
    redirectTo('/?page=login');
}

// Enforce mandatory first-login password change
$adminUser = currentAdminUser();
if (!empty($adminUser['must_change_password']) && $page !== 'change-password') {
    redirectTo('/?page=change-password');
}

// Handle authenticated POST actions (with CSRF check + PRG redirect)
if ($method === 'POST') {
    if (!verifyCsrfToken()) {
        setFlash('error', 'Token keamanan (CSRF) tidak valid.');
        redirectTo('/?page=' . rawurlencode($page));
    }

    if ($page === 'change-password') {
        $res = $api->post('/auth/change-password', [
            'current_password' => (string) ($_POST['current_password'] ?? ''),
            'new_password' => (string) ($_POST['new_password'] ?? ''),
        ]);
        if ($res['ok']) {
            $_SESSION['admin_user']['must_change_password'] = false;
            setFlash('success', 'Password berhasil diperbarui.');
            redirectTo('/?page=dashboard');
        }
        $errDetail = $res['errors'] !== [] ? ' (' . implode(', ', $res['errors']) . ')' : '';
        setFlash('error', ($res['message'] ?: 'Gagal mengganti password.') . $errDetail);
        redirectTo('/?page=change-password');
    }

    if ($page === 'profile' && ($_POST['action'] ?? '') === 'update_profile') {
        $res = $api->patch('/auth/me', [
            'full_name' => trim((string) ($_POST['full_name'] ?? '')),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
        ]);
        if ($res['ok'] && !empty($res['data']['user'])) {
            $_SESSION['admin_user'] = $res['data']['user'];
            setFlash('success', 'Profil berhasil diperbarui.');
        } else {
            setFlash('error', $res['message'] ?: 'Gagal memperbarui profil.');
        }
        redirectTo('/?page=profile');
    }

    if ($page === 'users') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'create_prereg') {
            $payload = [
                'full_name' => trim((string) ($_POST['full_name'] ?? '')),
                'identity_number' => trim((string) ($_POST['identity_number'] ?? '')),
                'role' => trim((string) ($_POST['role'] ?? '')),
                'email' => trim((string) ($_POST['email'] ?? '')),
            ];
            $exp = trim((string) ($_POST['expires_at'] ?? ''));
            if ($exp !== '') {
                $payload['expires_at'] = date(DATE_ATOM, strtotime($exp));
            }
            $res = $api->post('/users/preregistrations', $payload);
            if ($res['ok']) {
                setFlash('success', 'Pra-registrasi berhasil dibuat. Salin kode registrasi sekali pakai berikut:', [
                    'code' => $res['data']['invitation_code'] ?? '',
                ]);
            } else {
                setFlash('error', $res['message'] ?: 'Gagal membuat pra-registrasi.');
            }
        } elseif ($action === 'create_user') {
            $role = trim((string) ($_POST['role'] ?? 'student'));
            $identityCode = trim((string) ($_POST['identity_code'] ?? ''));
            $payload = [
                'full_name' => trim((string) ($_POST['full_name'] ?? '')),
                'email' => trim((string) ($_POST['email'] ?? '')),
                'role' => $role,
            ];
            if ($identityCode !== '') {
                if ($role === 'student') {
                    $payload['student_number'] = $identityCode;
                } elseif ($role === 'teacher') {
                    $payload['employee_number'] = $identityCode;
                }
            }
            $res = $api->post('/users', $payload);
            if ($res['ok']) {
                setFlash('success', 'Pengguna berhasil dibuat. Berikan password sementara berikut (wajib diganti saat login pertama):', [
                    'code' => $res['data']['temporary_password'] ?? '',
                ]);
            } else {
                setFlash('error', $res['message'] ?: 'Gagal membuat pengguna.');
            }
        } elseif ($action === 'update_user') {
            $uid = trim((string) ($_POST['user_id'] ?? ''));
            $payload = [
                'full_name' => trim((string) ($_POST['full_name'] ?? '')),
                'phone' => trim((string) ($_POST['phone'] ?? '')),
            ];
            if (array_key_exists('student_number', $_POST)) {
                $payload['student_number'] = trim((string) $_POST['student_number']);
            }
            if (array_key_exists('employee_number', $_POST)) {
                $payload['employee_number'] = trim((string) $_POST['employee_number']);
            }
            $res = $api->patch('/users/' . rawurlencode($uid), $payload);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Operasi selesai.');
        } elseif ($action === 'update_status') {
            $uid = trim((string) ($_POST['user_id'] ?? ''));
            $res = $api->patch('/users/' . rawurlencode($uid) . '/status', [
                'status' => trim((string) ($_POST['status'] ?? '')),
            ]);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Status diperbarui.');
        } elseif ($action === 'revoke_prereg') {
            $pid = trim((string) ($_POST['prereg_id'] ?? ''));
            $res = $api->post('/users/preregistrations/' . rawurlencode($pid) . '/revoke', []);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Pra-registrasi dicabut.');
        } elseif ($action === 'issue_recovery') {
            $uid = trim((string) ($_POST['user_id'] ?? ''));
            $res = $api->post('/users/' . rawurlencode($uid) . '/recovery', []);
            if ($res['ok']) {
                setFlash('success', 'Token pemulihan sekali pakai dibuat (berlaku 1 jam):', [
                    'code' => $res['data']['recovery_token'] ?? '',
                ]);
            } else {
                setFlash('error', $res['message'] ?: 'Gagal membuat token pemulihan.');
            }
        }
        redirectTo('/?page=users');
    }

    if ($page === 'classes') {
        $action = (string) ($_POST['action'] ?? '');
        $cid = trim((string) ($_POST['class_id'] ?? ''));
        $redirectTarget = $cid !== '' ? '/?page=classes&id=' . rawurlencode($cid) : '/?page=classes';

        if ($action === 'create_class') {
            $res = $api->post('/classes', [
                'class_name' => trim((string) ($_POST['class_name'] ?? '')),
                'grade_level' => trim((string) ($_POST['grade_level'] ?? '')),
                'academic_year' => trim((string) ($_POST['academic_year'] ?? '')),
                'homeroom_teacher_id' => trim((string) ($_POST['homeroom_teacher_id'] ?? '')),
            ]);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Kelas diproses.');
            $redirectTarget = '/?page=classes';
        } elseif ($action === 'update_class') {
            $res = $api->patch('/classes/' . rawurlencode($cid), [
                'class_name' => trim((string) ($_POST['class_name'] ?? '')),
                'grade_level' => trim((string) ($_POST['grade_level'] ?? '')),
                'academic_year' => trim((string) ($_POST['academic_year'] ?? '')),
                'homeroom_teacher_id' => trim((string) ($_POST['homeroom_teacher_id'] ?? '')),
            ]);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Kelas diperbarui.');
        } elseif ($action === 'deactivate_class') {
            $res = $api->delete('/classes/' . rawurlencode($cid));
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Kelas dinonaktifkan.');
            $redirectTarget = '/?page=classes';
        } elseif ($action === 'add_member') {
            $res = $api->post('/classes/' . rawurlencode($cid) . '/members', [
                'user_id' => trim((string) ($_POST['user_id'] ?? '')),
                'membership_role' => trim((string) ($_POST['membership_role'] ?? '')),
            ]);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Anggota ditambahkan.');
        } elseif ($action === 'remove_member') {
            $uid = trim((string) ($_POST['user_id'] ?? ''));
            $res = $api->delete('/classes/' . rawurlencode($cid) . '/members/' . rawurlencode($uid));
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Anggota dinonaktifkan.');
        }
        redirectTo($redirectTarget);
    }

    if ($page === 'ai-monitoring') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'create_kb') {
            $res = $api->post('/knowledge-documents', [
                'title' => trim((string) ($_POST['title'] ?? '')),
                'source_name' => trim((string) ($_POST['source_name'] ?? '')),
                'source_url' => trim((string) ($_POST['source_url'] ?? '')),
                'license' => trim((string) ($_POST['license'] ?? '')),
                'category' => trim((string) ($_POST['category'] ?? '')),
                'raw_content' => trim((string) ($_POST['raw_content'] ?? '')),
            ]);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Dokumen KB diproses.');
        } elseif ($action === 'update_kb_status') {
            $docId = trim((string) ($_POST['document_id'] ?? ''));
            $res = $api->patch('/knowledge-documents/' . rawurlencode($docId) . '/status', [
                'validation_status' => trim((string) ($_POST['validation_status'] ?? '')),
            ]);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Status dokumen diperbarui.');
        } elseif ($action === 'index_kb') {
            $docId = trim((string) ($_POST['document_id'] ?? ''));
            $res = $api->post('/knowledge-documents/' . rawurlencode($docId) . '/index', []);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Dokumen KB diindeks.');
        } elseif ($action === 'review_feedback') {
            $fbId = trim((string) ($_POST['feedback_id'] ?? ''));
            $res = $api->patch('/ai-feedback/' . rawurlencode($fbId) . '/review', [
                'review_status' => trim((string) ($_POST['review_status'] ?? '')),
                'review_notes' => trim((string) ($_POST['review_notes'] ?? '')),
            ]);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Feedback ditinjau.');
        } elseif ($action === 'update_model_status') {
            $modelId = trim((string) ($_POST['model_id'] ?? ''));
            $res = $api->patch('/ai-models/' . rawurlencode($modelId) . '/status', [
                'deployment_status' => trim((string) ($_POST['deployment_status'] ?? '')),
            ]);
            setFlash($res['ok'] ? 'success' : 'error', $res['message'] ?: 'Status model diperbarui.');
        }
        redirectTo('/?page=ai-monitoring');
    }
}

// Handle CSV export for Reports
if ($page === 'reports' && ($_GET['export'] ?? '') === 'csv') {
    $repRes = $api->get('/admin/reports', [
        'class_id' => trim((string) ($_GET['class_id'] ?? '')),
        'date_from' => trim((string) ($_GET['date_from'] ?? '')),
        'date_to' => trim((string) ($_GET['date_to'] ?? '')),
    ]);
    $rows = $repRes['ok'] ? ($repRes['data']['class_summary'] ?? []) : [];

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="edusmart_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($out !== false) {
        fputcsv($out, ['Kelas', 'Tahun Ajaran', 'Siswa Aktif', 'Sesi Presensi', 'Present', 'Late', 'Absent', 'Excused', 'Sick', 'Tugas', 'Pengumpulan']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['class_name'] ?? '',
                $r['academic_year'] ?? '',
                $r['active_students'] ?? 0,
                $r['attendance_sessions'] ?? 0,
                $r['present_total'] ?? 0,
                $r['late_total'] ?? 0,
                $r['absent_total'] ?? 0,
                $r['excused_total'] ?? 0,
                $r['sick_total'] ?? 0,
                $r['assignments_total'] ?? 0,
                $r['submissions_total'] ?? 0,
            ]);
        }
        fclose($out);
    }
    exit;
}

// Map allowed pages
$pageMap = [
    'dashboard' => ['title' => 'Dashboard Overview', 'file' => __DIR__ . '/pages/dashboard.php'],
    'users' => ['title' => 'Manajemen Pengguna & Pra-Registrasi', 'file' => __DIR__ . '/pages/users.php'],
    'teachers' => ['title' => 'Manajemen Guru', 'file' => __DIR__ . '/pages/teachers.php'],
    'students' => ['title' => 'Manajemen Siswa', 'file' => __DIR__ . '/pages/students.php'],
    'classes' => ['title' => 'Manajemen Kelas', 'file' => __DIR__ . '/pages/classes.php'],
    'academic' => ['title' => 'Data Akademik', 'file' => __DIR__ . '/pages/academic.php'],
    'attendance' => ['title' => 'Monitoring Smart Attendance', 'file' => __DIR__ . '/pages/attendance.php'],
    'assignments' => ['title' => 'Monitoring Tugas', 'file' => __DIR__ . '/pages/assignments.php'],
    'ai-monitoring' => ['title' => 'Monitoring AI', 'file' => __DIR__ . '/pages/ai_monitoring.php'],
    'reports' => ['title' => 'Laporan', 'file' => __DIR__ . '/pages/reports.php'],
    'settings' => ['title' => 'Pengaturan & Audit Log', 'file' => __DIR__ . '/pages/settings.php'],
    'profile' => ['title' => 'Profil Admin', 'file' => __DIR__ . '/pages/profile.php'],
    'change-password' => ['title' => 'Ganti Password Admin', 'file' => __DIR__ . '/pages/change_password.php'],
];

$currentPage = array_key_exists($page, $pageMap) ? $page : 'dashboard';
$pageTitle = $pageMap[$currentPage]['title'];

require __DIR__ . '/components/header.php';
require $pageMap[$currentPage]['file'];
require __DIR__ . '/components/footer.php';
