<?php
/** @var BackendApiClient $api */
$classId = trim((string) ($_GET['class_id'] ?? ''));
$date = trim((string) ($_GET['date'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));

$classesRes = $api->get('/classes', ['limit' => 100]);
$classes = $classesRes['ok'] ? ($classesRes['data'] ?? []) : [];

$attRes = $api->get('/admin/attendance', [
    'class_id' => $classId,
    'date' => $date,
    'status' => $status,
    'limit' => 30,
]);
$sessions = $attRes['ok'] ? ($attRes['data'] ?? []) : [];
?>
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Monitoring Smart Attendance</h2>
    </div>
    <form method="get" action="/" class="filter-bar">
        <input type="hidden" name="page" value="attendance">
        <div>
            <label style="font-size:12px;display:block;">Kelas</label>
            <select name="class_id" class="form-control">
                <option value="">Semua Kelas</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= e($c['id']) ?>" <?= $classId === $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['class_name']) ?> (<?= e($c['academic_year']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label style="font-size:12px;display:block;">Tanggal</label>
            <input type="date" name="date" class="form-control" value="<?= e($date) ?>">
        </div>
        <div>
            <label style="font-size:12px;display:block;">Status Sesi</label>
            <select name="status" class="form-control">
                <option value="">Semua</option>
                <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Open</option>
                <option value="closed" <?= $status === 'closed' ? 'selected' : '' ?>>Closed</option>
                <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Terapkan Filter</button>
    </form>

    <?php if (!$attRes['ok']): ?>
        <div class="alert alert-error"><?= e($attRes['message'] ?: 'Gagal memuat monitoring presensi.') ?></div>
    <?php elseif ($sessions === []): ?>
        <div class="empty-state">Belum ada sesi presensi yang tercatat.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Sesi</th>
                    <th>Kelas</th>
                    <th>Guru</th>
                    <th>Status</th>
                    <th>Present</th>
                    <th>Late</th>
                    <th>Absent</th>
                    <th>Excused</th>
                    <th>Sick</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($sessions as $s): ?>
                    <tr>
                        <td><?= e($s['attendance_date']) ?></td>
                        <td><?= e($s['title']) ?></td>
                        <td><?= e($s['class_name']) ?></td>
                        <td><?= e($s['teacher_name']) ?></td>
                        <td><?= statusBadge((string) $s['status']) ?></td>
                        <td><?= (int) ($s['present_count'] ?? 0) ?></td>
                        <td><?= (int) ($s['late_count'] ?? 0) ?></td>
                        <td><?= (int) ($s['absent_count'] ?? 0) ?></td>
                        <td><?= (int) ($s['excused_count'] ?? 0) ?></td>
                        <td><?= (int) ($s['sick_count'] ?? 0) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
