<?php
/** @var BackendApiClient $api */
$search = trim((string) ($_GET['search'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$pageNum = max(1, (int) ($_GET['p'] ?? 1));
$editUserId = trim((string) ($_GET['edit'] ?? ''));

$usersRes = $api->get('/users', [
    'page' => $pageNum,
    'limit' => 20,
    'role' => $roleFilter,
    'status' => $statusFilter,
    'search' => $search,
]);
$users = $usersRes['ok'] ? ($usersRes['data'] ?? []) : [];
$meta = $usersRes['meta'] ?? ['page' => 1, 'total_pages' => 1];

$preregRes = $api->get('/users/preregistrations', ['page' => 1, 'limit' => 20]);
$preregs = $preregRes['ok'] ? ($preregRes['data'] ?? []) : [];

$editUser = null;
if ($editUserId !== '') {
    $detailRes = $api->get('/users/' . rawurlencode($editUserId));
    if ($detailRes['ok']) {
        $editUser = $detailRes['data'];
    }
}
?>

<?php if ($editUser !== null): ?>
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Edit Pengguna: <?= e($editUser['full_name']) ?></h2>
        <a href="/?page=users" class="btn btn-secondary btn-sm">Tutup</a>
    </div>
    <form method="post" action="/?page=users">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_user">
        <input type="hidden" name="user_id" value="<?= e($editUser['id']) ?>">
        <div class="form-grid">
            <div class="form-group">
                <label>Nama Lengkap</label>
                <input name="full_name" class="form-control" required value="<?= e($editUser['full_name']) ?>">
            </div>
            <div class="form-group">
                <label>Telepon</label>
                <input name="phone" class="form-control" value="<?= e($editUser['phone'] ?? '') ?>">
            </div>
            <?php if (($editUser['role'] ?? '') === 'student'): ?>
            <div class="form-group">
                <label>Nomor Induk Siswa (NIS)</label>
                <input name="student_number" class="form-control" value="<?= e($editUser['student_number'] ?? '') ?>">
            </div>
            <?php elseif (($editUser['role'] ?? '') === 'teacher'): ?>
            <div class="form-group">
                <label>Nomor Identitas Guru (NIP)</label>
                <input name="employee_number" class="form-control" value="<?= e($editUser['employee_number'] ?? '') ?>">
            </div>
            <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
    </form>
</div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Buat Identitas Pra-Registrasi (Auto-Role)</h2>
        </div>
        <form method="post" action="/?page=users">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create_prereg">
            <div class="form-grid">
                <div class="form-group">
                    <label>Nama Lengkap</label>
                    <input name="full_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>NIS / NIP Unik</label>
                    <input name="identity_number" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Role</label>
                    <select name="role" class="form-control" required>
                        <option value="student">Siswa (student)</option>
                        <option value="teacher">Guru (teacher)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Email Diharapkan (Opsional)</label>
                    <input name="email" type="email" class="form-control">
                </div>
                <div class="form-group">
                    <label>Kedaluwarsa (Opsional)</label>
                    <input name="expires_at" type="datetime-local" class="form-control">
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Buat Kode Pra-Registrasi</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Tambah Pengguna Manual (FR-ADM-005)</h2>
        </div>
        <form method="post" action="/?page=users">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create_user">
            <div class="form-grid">
                <div class="form-group">
                    <label>Nama Lengkap</label>
                    <input name="full_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input name="email" type="email" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Role</label>
                    <select name="role" class="form-control" required>
                        <option value="student">Siswa (student)</option>
                        <option value="teacher">Guru (teacher)</option>
                        <option value="admin">Admin (admin)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>NIS (jika Siswa) / NIP (jika Guru)</label>
                    <input name="identity_code" class="form-control" placeholder="Opsional">
                </div>
            </div>
            <p style="font-size:12px;color:#475569;margin-bottom:10px;">
                Password sementara dibuat otomatis secara acak oleh backend dan wajib diganti saat login pertama.
            </p>
            <button type="submit" class="btn btn-secondary">Buat Akun Manual</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Pengguna Terdaftar</h2>
    </div>
    <form method="get" action="/" class="filter-bar">
        <input type="hidden" name="page" value="users">
        <div>
            <label style="font-size:12px;display:block;">Pencarian</label>
            <input name="search" class="form-control" value="<?= e($search) ?>" placeholder="Nama, email, NIS/NIP">
        </div>
        <div>
            <label style="font-size:12px;display:block;">Role</label>
            <select name="role" class="form-control">
                <option value="">Semua Role</option>
                <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
                <option value="teacher" <?= $roleFilter === 'teacher' ? 'selected' : '' ?>>Guru</option>
                <option value="student" <?= $roleFilter === 'student' ? 'selected' : '' ?>>Siswa</option>
            </select>
        </div>
        <div>
            <label style="font-size:12px;display:block;">Status</label>
            <select name="status" class="form-control">
                <option value="">Semua Status</option>
                <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Filter</button>
    </form>

    <?php if (!$usersRes['ok']): ?>
        <div class="alert alert-error"><?= e($usersRes['message'] ?: 'Gagal memuat data pengguna.') ?></div>
    <?php elseif ($users === []): ?>
        <div class="empty-state">Tidak ada pengguna ditemukan.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                <tr>
                    <th>Nama</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>NIS / NIP</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= e($u['full_name']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td><?= statusBadge((string) $u['role']) ?></td>
                        <td><?= e($u['student_number'] ?? $u['employee_number'] ?? '-') ?></td>
                        <td><?= statusBadge((string) $u['status']) ?></td>
                        <td>
                            <div class="btn-group">
                                <a href="/?page=users&edit=<?= e($u['id']) ?>" class="btn btn-secondary btn-sm">Edit</a>
                                <?php if (($u['status'] ?? '') === 'active'): ?>
                                    <form method="post" action="/?page=users" data-confirm="Nonaktifkan akun ini?">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="user_id" value="<?= e($u['id']) ?>">
                                        <input type="hidden" name="status" value="inactive">
                                        <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" action="/?page=users">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="user_id" value="<?= e($u['id']) ?>">
                                        <input type="hidden" name="status" value="active">
                                        <button type="submit" class="btn btn-primary btn-sm">Aktifkan</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="/?page=users" data-confirm="Terbitkan token pemulihan akses sekali pakai untuk pengguna ini?">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="issue_recovery">
                                    <input type="hidden" name="user_id" value="<?= e($u['id']) ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">Recovery</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="pagination">
            <span>Halaman <?= (int) ($meta['page'] ?? 1) ?> dari <?= max(1, (int) ($meta['total_pages'] ?? 1)) ?></span>
            <?php if ($pageNum > 1): ?>
                <a class="btn btn-secondary btn-sm" href="/?page=users&p=<?= $pageNum - 1 ?>&role=<?= e($roleFilter) ?>&status=<?= e($statusFilter) ?>&search=<?= e($search) ?>">Sebelumnya</a>
            <?php endif; ?>
            <?php if ($pageNum < (int) ($meta['total_pages'] ?? 1)): ?>
                <a class="btn btn-secondary btn-sm" href="/?page=users&p=<?= $pageNum + 1 ?>&role=<?= e($roleFilter) ?>&status=<?= e($statusFilter) ?>&search=<?= e($search) ?>">Berikutnya</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Pra-Registrasi</h2>
    </div>
    <?php if ($preregs === []): ?>
        <div class="empty-state">Belum ada data pra-registrasi.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Nama</th><th>NIS / NIP</th><th>Role</th><th>Email</th><th>Status</th><th>Kedaluwarsa</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($preregs as $p): ?>
                    <tr>
                        <td><?= e($p['full_name']) ?></td>
                        <td><?= e($p['identity_number']) ?></td>
                        <td><?= statusBadge((string) $p['role']) ?></td>
                        <td><?= e($p['email'] ?? '-') ?></td>
                        <td><?= statusBadge((string) $p['status']) ?></td>
                        <td><?= e($p['expires_at'] ?? '-') ?></td>
                        <td>
                            <?php if (($p['status'] ?? '') === 'pending'): ?>
                                <form method="post" action="/?page=users" data-confirm="Cabut kode pra-registrasi ini?">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="revoke_prereg">
                                    <input type="hidden" name="prereg_id" value="<?= e($p['id']) ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Cabut</button>
                                </form>
                            <?php else: ?>
                                <span>-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
