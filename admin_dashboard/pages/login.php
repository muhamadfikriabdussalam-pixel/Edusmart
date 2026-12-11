<?php
/** @var array $appConfig */
$flashes = consumeFlashes();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin — <?= e($appConfig['name']) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-brand">
            <span class="brand-mark">E</span>
            <div>
                <div class="auth-title">EduSmart Admin</div>
                <div style="font-size:12px;color:#475569;">Web Dashboard Administrasi Sekolah</div>
            </div>
        </div>
        <p class="auth-subtitle">Masuk menggunakan akun Admin yang telah terdaftar.</p>

        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type'] === 'error' ? 'error' : 'success') ?>">
                <?= e($flash['message']) ?>
            </div>
        <?php endforeach; ?>

        <form method="post" action="/?page=login">
            <?= csrfField() ?>
            <div class="form-group">
                <label for="login-email">Email</label>
                <input id="login-email" name="email" type="email" class="form-control" required autofocus placeholder="admin@sekolah.sch.id">
            </div>
            <div class="form-group">
                <label for="login-password">Password</label>
                <div class="password-wrap">
                    <input id="login-password" name="password" type="password" class="form-control" required placeholder="Masukkan password">
                    <button type="button" class="password-toggle" data-toggle-password="login-password">Tampilkan</button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;">Masuk ke Dashboard</button>
        </form>
    </div>
</div>
<script src="/assets/js/app.js"></script>
</body>
</html>
