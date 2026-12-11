<?php
/** @var BackendApiClient $api */
$meRes = $api->get('/auth/me');
$me = $meRes['ok'] ? ($meRes['data']['user'] ?? currentAdminUser()) : currentAdminUser();
?>
<div class="card" style="max-width:560px;">
    <div class="card-header">
        <h2 class="card-title">Profil Admin</h2>
        <a href="/?page=change-password" class="btn btn-secondary btn-sm">Ganti Password</a>
    </div>
    <form method="post" action="/?page=profile">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_profile">
        <div class="form-group">
            <label>Nama Lengkap</label>
            <input name="full_name" class="form-control" required value="<?= e($me['full_name'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Email</label>
            <input class="form-control" disabled value="<?= e($me['email'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Nomor Telepon</label>
            <input name="phone" class="form-control" value="<?= e($me['phone'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Role</label>
            <input class="form-control" disabled value="<?= e($me['role'] ?? 'admin') ?>">
        </div>
        <button type="submit" class="btn btn-primary">Simpan Profil</button>
    </form>
</div>
