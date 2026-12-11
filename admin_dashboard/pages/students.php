<?php
/** @var BackendApiClient $api */
$search = trim((string) ($_GET['search'] ?? ''));
$res = $api->get('/users', ['role' => 'student', 'limit' => 50, 'search' => $search]);
$students = $res['ok'] ? ($res['data'] ?? []) : [];
?>
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Manajemen Siswa</h2>
        <a href="/?page=users" class="btn btn-primary btn-sm">+ Tambah / Pra-Registrasi Siswa</a>
    </div>
    <form method="get" action="/" class="filter-bar">
        <input type="hidden" name="page" value="students">
        <input name="search" class="form-control" style="max-width:280px;" value="<?= e($search) ?>" placeholder="Cari nama, email, atau NIS...">
        <button type="submit" class="btn btn-secondary">Cari</button>
    </form>

    <?php if (!$res['ok']): ?>
        <div class="alert alert-error"><?= e($res['message'] ?: 'Gagal memuat data siswa.') ?></div>
    <?php elseif ($students === []): ?>
        <div class="empty-state">Belum ada akun Siswa terdaftar.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Nama Siswa</th><th>Email</th><th>NIS</th><th>Telepon</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($students as $s): ?>
                    <tr>
                        <td><?= e($s['full_name']) ?></td>
                        <td><?= e($s['email']) ?></td>
                        <td><?= e($s['student_number'] ?? '-') ?></td>
                        <td><?= e($s['phone'] ?? '-') ?></td>
                        <td><?= statusBadge((string) $s['status']) ?></td>
                        <td>
                            <a href="/?page=users&edit=<?= e($s['id']) ?>" class="btn btn-secondary btn-sm">Kelola</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
