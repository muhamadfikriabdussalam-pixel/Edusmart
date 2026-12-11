<?php
/** @var BackendApiClient $api */
$classId = trim((string) ($_GET['class_id'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));

$classesRes = $api->get('/classes', ['limit' => 100]);
$classes = $classesRes['ok'] ? ($classesRes['data'] ?? []) : [];

$repRes = $api->get('/admin/reports', [
    'class_id' => $classId,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
]);
$summary = $repRes['ok'] ? ($repRes['data']['class_summary'] ?? []) : [];
?>
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Laporan Rekapitulasi Sekolah</h2>
        <a href="/?page=reports&export=csv&class_id=<?= e($classId) ?>&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>" class="btn btn-secondary btn-sm">Ekspor CSV</a>
    </div>
    <form method="get" action="/" class="filter-bar">
        <input type="hidden" name="page" value="reports">
        <div>
            <label style="font-size:12px;display:block;">Kelas</label>
            <select name="class_id" class="form-control">
                <option value="">Semua Kelas Aktif</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= e($c['id']) ?>" <?= $classId === $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['class_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label style="font-size:12px;display:block;">Dari Tanggal</label>
            <input type="date" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
        </div>
        <div>
            <label style="font-size:12px;display:block;">Sampai Tanggal</label>
            <input type="date" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
        </div>
        <button type="submit" class="btn btn-primary">Tampilkan Laporan</button>
    </form>

    <?php if (!$repRes['ok']): ?>
        <div class="alert alert-error"><?= e($repRes['message'] ?: 'Gagal memuat laporan.') ?></div>
    <?php elseif ($summary === []): ?>
        <div class="empty-state">Tidak ada data kelas aktif untuk periode ini.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                <tr>
                    <th>Kelas</th>
                    <th>Tahun</th>
                    <th>Siswa</th>
                    <th>Sesi Presensi</th>
                    <th>Present</th>
                    <th>Late</th>
                    <th>Absent</th>
                    <th>Excused</th>
                    <th>Sick</th>
                    <th>Tugas</th>
                    <th>Pengumpulan</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($summary as $row): ?>
                    <tr>
                        <td><strong><?= e($row['class_name']) ?></strong></td>
                        <td><?= e($row['academic_year']) ?></td>
                        <td><?= (int) $row['active_students'] ?></td>
                        <td><?= (int) $row['attendance_sessions'] ?></td>
                        <td><?= (int) $row['present_total'] ?></td>
                        <td><?= (int) $row['late_total'] ?></td>
                        <td><?= (int) $row['absent_total'] ?></td>
                        <td><?= (int) $row['excused_total'] ?></td>
                        <td><?= (int) $row['sick_total'] ?></td>
                        <td><?= (int) $row['assignments_total'] ?></td>
                        <td><?= (int) $row['submissions_total'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
