<?php
/** @var BackendApiClient $api */
/** @var array $appConfig */
$actionFilter = trim((string) ($_GET['action_filter'] ?? ''));
$pageNum = max(1, (int) ($_GET['p'] ?? 1));

$healthRes = $api->getHealth();
$logsRes = $api->get('/audit-logs', [
    'page' => $pageNum,
    'limit' => 20,
    'action' => $actionFilter,
]);
$logs = $logsRes['ok'] ? ($logsRes['data'] ?? []) : [];
$meta = $logsRes['meta'] ?? ['page' => 1, 'total_pages' => 1];
?>
<div class="grid-2">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Informasi & Keamanan Sistem</h2></div>
        <ul style="list-style:none;display:grid;gap:8px;">
            <li><strong>Versi Admin Web:</strong> <?= e($appConfig['version']) ?></li>
            <li><strong>Zona Waktu Sekolah:</strong> <?= e($appConfig['timezone']) ?></li>
            <li><strong>Status Backend REST API:</strong>
                <?= $healthRes['ok'] ? statusBadge('active') : statusBadge('inactive') ?>
            </li>
            <li><strong>Penyimpanan Token:</strong> PHP Server-Side Session (<code>HttpOnly</code>, <code>SameSite=Lax</code>)</li>
        </ul>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Pengaturan Akun Admin</h2></div>
        <p style="color:#475569;margin-bottom:14px;">Kelola profil atau perbarui password akun Admin secara berkala.</p>
        <div class="btn-group">
            <a href="/?page=profile" class="btn btn-secondary">Buka Profil Admin</a>
            <a href="/?page=change-password" class="btn btn-primary">Ganti Password</a>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Audit Log Aktivitas Sistem</h2></div>
    <form method="get" action="/" class="filter-bar">
        <input type="hidden" name="page" value="settings">
        <input name="action_filter" class="form-control" style="max-width:260px;" value="<?= e($actionFilter) ?>" placeholder="Filter aksi (mis. auth.login_success)">
        <button type="submit" class="btn btn-secondary">Filter</button>
    </form>

    <?php if (!$logsRes['ok']): ?>
        <div class="alert alert-error"><?= e($logsRes['message'] ?: 'Gagal memuat audit log.') ?></div>
    <?php elseif ($logs === []): ?>
        <div class="empty-state">Belum ada catatan audit.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Waktu</th><th>Aksi</th><th>Pelaku</th><th>Entitas</th><th>IP</th><th>Detail</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= e($log['created_at']) ?></td>
                        <td><code><?= e($log['action']) ?></code></td>
                        <td><?= e($log['actor_name'] ?? 'Sistem') ?> (<?= e($log['actor_role'] ?? '-') ?>)</td>
                        <td><?= e($log['entity_type'] ?? '-') ?></td>
                        <td><?= e($log['ip_address'] ?? '-') ?></td>
                        <td><code><?= e(is_string($log['details']) ? $log['details'] : json_encode($log['details'])) ?></code></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="pagination">
            <span>Halaman <?= (int) ($meta['page'] ?? 1) ?> dari <?= max(1, (int) ($meta['total_pages'] ?? 1)) ?></span>
            <?php if ($pageNum > 1): ?>
                <a class="btn btn-secondary btn-sm" href="/?page=settings&p=<?= $pageNum - 1 ?>&action_filter=<?= e($actionFilter) ?>">Sebelumnya</a>
            <?php endif; ?>
            <?php if ($pageNum < (int) ($meta['total_pages'] ?? 1)): ?>
                <a class="btn btn-secondary btn-sm" href="/?page=settings&p=<?= $pageNum + 1 ?>&action_filter=<?= e($actionFilter) ?>">Berikutnya</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
