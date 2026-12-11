<?php
/** @var array $appConfig */
/** @var array $apiHealth */
?>
<div class="card">
    <h2>Status Lingkungan Admin Web (CP-01)</h2>
    <p>Admin Web menggunakan PHP server-side session dan berkomunikasi ke PHP REST API dari sisi server.</p>
    <ul>
        <li><strong>Versi Skeleton:</strong> <?= e($appConfig['version']) ?></li>
        <li><strong>PHP Version:</strong> <?= e(PHP_VERSION) ?></li>
        <li><strong>Backend API Base URL:</strong> <code><?= e($appConfig['backend_api_base_url']) ?></code></li>
        <li><strong>Session ID Active:</strong> <?= session_status() === PHP_SESSION_ACTIVE ? 'Ya' : 'Tidak' ?></li>
        <li><strong>CSRF Token Ready:</strong> <?= csrfToken() !== '' ? 'Ya' : 'Tidak' ?></li>
        <li><strong>Koneksi Backend API (/health):</strong>
            <?php if (!empty($apiHealth['reachable'])): ?>
                <span class="status-ok">Terhubung (HTTP <?= (int) $apiHealth['status'] ?>)</span>
            <?php else: ?>
                <span class="status-warn">Belum aktif / tidak terjangkau saat ini</span>
            <?php endif; ?>
        </li>
    </ul>
</div>
