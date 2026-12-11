<?php
/** @var BackendApiClient $api */
$overviewRes = $api->get('/admin/overview');
$overview = $overviewRes['ok'] ? ($overviewRes['data'] ?? []) : [];
$counts = $overview['counts'] ?? [];
$attBreakdown = $overview['attendance_breakdown'] ?? [];
$recentActivity = $overview['recent_activity'] ?? [];
?>
<?php if (!$overviewRes['ok']): ?>
    <div class="alert alert-error"><?= e($overviewRes['message'] ?: 'Gagal memuat ringkasan dashboard.') ?></div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Pengguna</div>
        <div class="stat-value"><?= (int) ($counts['total_users'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Guru</div>
        <div class="stat-value"><?= (int) ($counts['total_teachers'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Siswa</div>
        <div class="stat-value"><?= (int) ($counts['total_students'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Kelas Aktif</div>
        <div class="stat-value"><?= (int) ($counts['active_classes'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Pra-Registrasi Pending</div>
        <div class="stat-value"><?= (int) ($counts['pending_preregistrations'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Sesi Presensi</div>
        <div class="stat-value"><?= (int) ($counts['total_attendance_sessions'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Tugas</div>
        <div class="stat-value"><?= (int) ($counts['total_assignments'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Scan EcoLens & Chat AI</div>
        <div class="stat-value"><?= (int) ($counts['total_ecolens_scans'] ?? 0) ?> / <?= (int) ($counts['total_ai_conversations'] ?? 0) ?></div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Ringkasan Status Presensi</h2>
            <a href="/?page=attendance" class="btn btn-secondary btn-sm">Monitoring Presensi</a>
        </div>
        <?php if ($attBreakdown === []): ?>
            <div class="empty-state">Belum ada catatan presensi.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead><tr><th>Status</th><th>Jumlah</th></tr></thead>
                    <tbody>
                    <?php foreach ($attBreakdown as $row): ?>
                        <tr>
                            <td><?= statusBadge((string) ($row['attendance_status'] ?? '')) ?></td>
                            <td><?= (int) ($row['total'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Aktivitas Terbaru (Audit Log)</h2>
            <a href="/?page=settings" class="btn btn-secondary btn-sm">Lihat Semua Log</a>
        </div>
        <?php if ($recentActivity === []): ?>
            <div class="empty-state">Belum ada aktivitas tercatat.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead><tr><th>Aksi</th><th>Pelaku</th><th>Waktu</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentActivity as $act): ?>
                        <tr>
                            <td><code><?= e($act['action'] ?? '') ?></code></td>
                            <td><?= e($act['actor_name'] ?? 'Sistem') ?></td>
                            <td><?= e($act['created_at'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
