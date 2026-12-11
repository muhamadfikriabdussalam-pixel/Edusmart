<?php
/** @var array $appConfig */
/** @var string $currentPage */
/** @var string $pageTitle */
$adminUser = currentAdminUser();
$flashes = consumeFlashes();

$navItems = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => '&#9638;'],
    ['key' => 'users', 'label' => 'Manajemen Pengguna', 'icon' => '&#128101;'],
    ['key' => 'teachers', 'label' => 'Manajemen Guru', 'icon' => '&#127891;'],
    ['key' => 'students', 'label' => 'Manajemen Siswa', 'icon' => '&#128218;'],
    ['key' => 'classes', 'label' => 'Manajemen Kelas', 'icon' => '&#127979;'],
    ['key' => 'academic', 'label' => 'Data Akademik', 'icon' => '&#128203;'],
    ['key' => 'attendance', 'label' => 'Smart Attendance', 'icon' => '&#128247;'],
    ['key' => 'assignments', 'label' => 'Manajemen Tugas', 'icon' => '&#128221;'],
    ['key' => 'ai-monitoring', 'label' => 'Monitoring AI', 'icon' => '&#129302;'],
    ['key' => 'reports', 'label' => 'Laporan', 'icon' => '&#128202;'],
    ['key' => 'settings', 'label' => 'Pengaturan & Audit', 'icon' => '&#9881;'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e($appConfig['name']) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="sidebar-header">
            <span class="brand-mark">E</span>
            <span class="brand-text">EduSmart Admin</span>
        </div>
        <nav class="nav">
            <?php foreach ($navItems as $item): ?>
                <a href="/?page=<?= e($item['key']) ?>" class="nav-item <?= $currentPage === $item['key'] ? 'active' : '' ?>">
                    <span class="nav-icon"><?= $item['icon'] ?></span>
                    <span class="nav-label"><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>
    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" id="sidebar-toggle" class="btn btn-secondary btn-sm">&#9776;</button>
                <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar-right">
                <?php if ($adminUser !== null): ?>
                    <a href="/?page=profile" class="user-pill">
                        <span><?= e($adminUser['full_name'] ?? 'Admin') ?></span>
                        <span class="status-badge badge-info">Admin</span>
                    </a>
                    <form method="post" action="/?page=logout" data-confirm="Keluar dari Admin Dashboard?">
                        <?= csrfField() ?>
                        <button type="submit" class="btn btn-secondary btn-sm">Logout</button>
                    </form>
                <?php endif; ?>
            </div>
        </header>
        <main class="content-area">
            <?php foreach ($flashes as $flash): ?>
                <div class="alert alert-<?= e($flash['type'] === 'error' ? 'error' : ($flash['type'] === 'warning' ? 'warning' : 'success')) ?>">
                    <div><?= e($flash['message']) ?></div>
                    <?php if (!empty($flash['extra']['code'])): ?>
                        <div class="code-box"><?= e($flash['extra']['code']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
