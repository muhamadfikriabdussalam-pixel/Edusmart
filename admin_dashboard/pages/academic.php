<?php
/** @var BackendApiClient $api */
$classesRes = $api->get('/classes', ['limit' => 100]);
$classes = $classesRes['ok'] ? ($classesRes['data'] ?? []) : [];
?>
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Data Akademik — Kelas & Keanggotaan Aktif</h2>
        <a href="/?page=classes" class="btn btn-secondary btn-sm">Kelola Kelas</a>
    </div>
    <p style="color:#475569;margin-bottom:16px;">
        Menampilkan rekap data kelas, tahun ajaran, wali kelas, dan jumlah keanggotaan aktif yang didukung oleh sistem.
    </p>
    <?php if (!$classesRes['ok']): ?>
        <div class="alert alert-error"><?= e($classesRes['message'] ?: 'Gagal memuat data akademik.') ?></div>
    <?php elseif ($classes === []): ?>
        <div class="empty-state">Belum ada data kelas akademik.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Tahun Ajaran</th><th>Kelas</th><th>Tingkat</th><th>Wali Kelas</th><th>Guru Aktif</th><th>Siswa Aktif</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($classes as $c): ?>
                    <tr>
                        <td><?= e($c['academic_year']) ?></td>
                        <td><a href="/?page=classes&id=<?= e($c['id']) ?>"><strong><?= e($c['class_name']) ?></strong></a></td>
                        <td><?= e($c['grade_level'] ?? '-') ?></td>
                        <td><?= e($c['homeroom_teacher_name'] ?? '-') ?></td>
                        <td><?= (int) ($c['teacher_count'] ?? 0) ?></td>
                        <td><?= (int) ($c['student_count'] ?? 0) ?></td>
                        <td><?= statusBadge((string) $c['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
