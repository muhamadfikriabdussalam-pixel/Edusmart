<?php
/** @var BackendApiClient $api */
$search = trim((string) ($_GET['search'] ?? ''));
$res = $api->get('/users', ['role' => 'teacher', 'limit' => 50, 'search' => $search]);
$teachers = $res['ok'] ? ($res['data'] ?? []) : [];
?>
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Manajemen Guru</h2>
        <a href="/?page=users" class="btn btn-primary btn-sm">+ Tambah / Pra-Registrasi Guru</a>
    </div>
    <form method="get" action="/" class="filter-bar">
        <input type="hidden" name="page" value="teachers">
        <input name="search" class="form-control" style="max-width:280px;" value="<?= e($search) ?>" placeholder="Cari nama, email, atau NIP...">
        <button type="submit" class="btn btn-secondary">Cari</button>
    </form>

    <?php if (!$res['ok']): ?>
        <div class="alert alert-error"><?= e($res['message'] ?: 'Gagal memuat data guru.') ?></div>
    <?php elseif ($teachers === []): ?>
        <div class="empty-state">Belum ada akun Guru terdaftar.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Nama Guru</th><th>Email</th><th>NIP</th><th>Telepon</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($teachers as $t): ?>
                    <tr>
                        <td><?= e($t['full_name']) ?></td>
                        <td><?= e($t['email']) ?></td>
                        <td><?= e($t['employee_number'] ?? '-') ?></td>
                        <td><?= e($t['phone'] ?? '-') ?></td>
                        <td><?= statusBadge((string) $t['status']) ?></td>
                        <td>
                            <a href="/?page=users&edit=<?= e($t['id']) ?>" class="btn btn-secondary btn-sm">Kelola</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
