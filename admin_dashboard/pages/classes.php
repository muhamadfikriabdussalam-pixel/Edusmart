<?php
/** @var BackendApiClient $api */
$detailId = trim((string) ($_GET['id'] ?? ''));

$classesRes = $api->get('/classes', ['limit' => 50]);
$classes = $classesRes['ok'] ? ($classesRes['data'] ?? []) : [];

$teachersRes = $api->get('/users', ['role' => 'teacher', 'status' => 'active', 'limit' => 100]);
$teachers = $teachersRes['ok'] ? ($teachersRes['data'] ?? []) : [];

$studentsRes = $api->get('/users', ['role' => 'student', 'status' => 'active', 'limit' => 100]);
$students = $studentsRes['ok'] ? ($studentsRes['data'] ?? []) : [];

$selectedClass = null;
$members = [];
if ($detailId !== '') {
    $clsDetailRes = $api->get('/classes/' . rawurlencode($detailId));
    if ($clsDetailRes['ok']) {
        $selectedClass = $clsDetailRes['data'];
        $memRes = $api->get('/classes/' . rawurlencode($detailId) . '/members');
        $members = $memRes['ok'] ? ($memRes['data'] ?? []) : [];
    }
}
?>

<?php if ($selectedClass !== null): ?>
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Detail Kelas: <?= e($selectedClass['class_name']) ?> (<?= e($selectedClass['academic_year']) ?>)</h2>
        <a href="/?page=classes" class="btn btn-secondary btn-sm">Kembali ke Daftar</a>
    </div>
    <form method="post" action="/?page=classes&id=<?= e($selectedClass['id']) ?>" style="margin-bottom:20px;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_class">
        <input type="hidden" name="class_id" value="<?= e($selectedClass['id']) ?>">
        <div class="form-grid">
            <div class="form-group">
                <label>Nama Kelas</label>
                <input name="class_name" class="form-control" required value="<?= e($selectedClass['class_name']) ?>">
            </div>
            <div class="form-group">
                <label>Tingkat</label>
                <input name="grade_level" class="form-control" value="<?= e($selectedClass['grade_level'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Tahun Ajaran</label>
                <input name="academic_year" class="form-control" required value="<?= e($selectedClass['academic_year']) ?>">
            </div>
            <div class="form-group">
                <label>Wali Kelas</label>
                <select name="homeroom_teacher_id" class="form-control">
                    <option value="">-- Belum ditentukan --</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= e($t['id']) ?>" <?= ($selectedClass['homeroom_teacher_id'] ?? '') === $t['id'] ? 'selected' : '' ?>>
                            <?= e($t['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Perubahan Kelas</button>
    </form>

    <hr style="border:none;border-top:1px solid #e2e8f0;margin:20px 0;">
    <h3 style="font-size:15px;margin-bottom:12px;">Tambah Anggota Kelas</h3>
    <div class="grid-2">
        <form method="post" action="/?page=classes&id=<?= e($selectedClass['id']) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="add_member">
            <input type="hidden" name="class_id" value="<?= e($selectedClass['id']) ?>">
            <input type="hidden" name="membership_role" value="teacher">
            <div class="filter-bar">
                <div style="flex:1;">
                    <label style="font-size:12px;">Tambahkan Guru</label>
                    <select name="user_id" class="form-control" required>
                        <option value="">-- Pilih Guru --</option>
                        <?php foreach ($teachers as $t): ?>
                            <option value="<?= e($t['id']) ?>"><?= e($t['full_name']) ?> (<?= e($t['email']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Tambah Guru</button>
            </div>
        </form>

        <form method="post" action="/?page=classes&id=<?= e($selectedClass['id']) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="add_member">
            <input type="hidden" name="class_id" value="<?= e($selectedClass['id']) ?>">
            <input type="hidden" name="membership_role" value="student">
            <div class="filter-bar">
                <div style="flex:1;">
                    <label style="font-size:12px;">Tambahkan Siswa</label>
                    <select name="user_id" class="form-control" required>
                        <option value="">-- Pilih Siswa --</option>
                        <?php foreach ($students as $s): ?>
                            <option value="<?= e($s['id']) ?>"><?= e($s['full_name']) ?> (<?= e($s['student_number'] ?? $s['email']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Tambah Siswa</button>
            </div>
        </form>
    </div>

    <h3 style="font-size:15px;margin:16px 0 10px;">Anggota Aktif (<?= count($members) ?>)</h3>
    <?php if ($members === []): ?>
        <div class="empty-state">Belum ada anggota pada kelas ini.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Nama</th><th>Email</th><th>Role</th><th>NIS / NIP</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($members as $m): ?>
                    <tr>
                        <td><?= e($m['full_name']) ?></td>
                        <td><?= e($m['email']) ?></td>
                        <td><?= statusBadge((string) $m['membership_role']) ?></td>
                        <td><?= e($m['student_number'] ?? $m['employee_number'] ?? '-') ?></td>
                        <td>
                            <form method="post" action="/?page=classes&id=<?= e($selectedClass['id']) ?>" data-confirm="Keluarkan anggota dari kelas ini?">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="remove_member">
                                <input type="hidden" name="class_id" value="<?= e($selectedClass['id']) ?>">
                                <input type="hidden" name="user_id" value="<?= e($m['user_id']) ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Buat Kelas Baru</h2>
    </div>
    <form method="post" action="/?page=classes">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create_class">
        <div class="form-grid">
            <div class="form-group">
                <label>Nama Kelas</label>
                <input name="class_name" class="form-control" required placeholder="Contoh: VII A">
            </div>
            <div class="form-group">
                <label>Tingkat</label>
                <input name="grade_level" class="form-control" placeholder="Contoh: 7">
            </div>
            <div class="form-group">
                <label>Tahun Ajaran</label>
                <input name="academic_year" class="form-control" required placeholder="Contoh: 2026/2027">
            </div>
            <div class="form-group">
                <label>Wali Kelas (Opsional)</label>
                <select name="homeroom_teacher_id" class="form-control">
                    <option value="">-- Pilih Guru --</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= e($t['id']) ?>"><?= e($t['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Tambah Kelas</button>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Kelas</h2>
    </div>
    <?php if (!$classesRes['ok']): ?>
        <div class="alert alert-error"><?= e($classesRes['message'] ?: 'Gagal memuat daftar kelas.') ?></div>
    <?php elseif ($classes === []): ?>
        <div class="empty-state">Belum ada kelas terdaftar.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Kelas</th><th>Tingkat</th><th>Tahun Ajaran</th><th>Wali Kelas</th><th>Guru / Siswa</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($classes as $c): ?>
                    <tr>
                        <td><strong><?= e($c['class_name']) ?></strong></td>
                        <td><?= e($c['grade_level'] ?? '-') ?></td>
                        <td><?= e($c['academic_year']) ?></td>
                        <td><?= e($c['homeroom_teacher_name'] ?? '-') ?></td>
                        <td><?= (int) ($c['teacher_count'] ?? 0) ?> Guru / <?= (int) ($c['student_count'] ?? 0) ?> Siswa</td>
                        <td><?= statusBadge((string) $c['status']) ?></td>
                        <td>
                            <div class="btn-group">
                                <a href="/?page=classes&id=<?= e($c['id']) ?>" class="btn btn-secondary btn-sm">Detail & Anggota</a>
                                <?php if (($c['status'] ?? '') === 'active'): ?>
                                    <form method="post" action="/?page=classes" data-confirm="Nonaktifkan kelas ini?">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="deactivate_class">
                                        <input type="hidden" name="class_id" value="<?= e($c['id']) ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
