<?php
/** @var BackendApiClient $api */
$classId = trim((string) ($_GET['class_id'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));

$classesRes = $api->get('/classes', ['limit' => 100]);
$classes = $classesRes['ok'] ? ($classesRes['data'] ?? []) : [];

$assignRes = $api->get('/admin/assignments', [
    'class_id' => $classId,
    'status' => $status,
    'limit' => 30,
]);
$assignments = $assignRes['ok'] ? ($assignRes['data'] ?? []) : [];
?>
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Monitoring Tugas & Pengumpulan</h2>
    </div>
    <form method="get" action="/" class="filter-bar">
        <input type="hidden" name="page" value="assignments">
        <div>
            <label style="font-size:12px;display:block;">Kelas</label>
            <select name="class_id" class="form-control">
                <option value="">Semua Kelas</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= e($c['id']) ?>" <?= $classId === $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['class_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label style="font-size:12px;display:block;">Status Tugas</label>
            <select name="status" class="form-control">
                <option value="">Semua</option>
                <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Draft</option>
                <option value="published" <?= $status === 'published' ? 'selected' : '' ?>>Published</option>
                <option value="closed" <?= $status === 'closed' ? 'selected' : '' ?>>Closed</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Filter</button>
    </form>

    <?php if (!$assignRes['ok']): ?>
        <div class="alert alert-error"><?= e($assignRes['message'] ?: 'Gagal memuat monitoring tugas.') ?></div>
    <?php elseif ($assignments === []): ?>
        <div class="empty-state">Belum ada tugas yang dibuat oleh Guru.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Judul Tugas</th><th>Kelas</th><th>Guru</th><th>Tenggat</th><th>Status</th><th>Terkumpul</th><th>Terlambat</th><th>Dinilai</th></tr></thead>
                <tbody>
                <?php foreach ($assignments as $a): ?>
                    <tr>
                        <td><?= e($a['title']) ?></td>
                        <td><?= e($a['class_name']) ?></td>
                        <td><?= e($a['teacher_name']) ?></td>
                        <td><?= e($a['deadline_at'] ?? '-') ?></td>
                        <td><?= statusBadge((string) $a['status']) ?></td>
                        <td><?= (int) ($a['submission_count'] ?? 0) ?></td>
                        <td><?= (int) ($a['late_count'] ?? 0) ?></td>
                        <td><?= (int) ($a['graded_count'] ?? 0) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
