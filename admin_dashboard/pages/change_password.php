<?php
/** @var array $appConfig */
$adminUser = currentAdminUser();
$mustChange = !empty($adminUser['must_change_password']);
?>
<div class="card" style="max-width:520px;">
    <div class="card-header">
        <h2 class="card-title">Ganti Password Admin</h2>
    </div>
    <?php if ($mustChange): ?>
        <div class="alert alert-warning">
            Untuk keamanan, Anda wajib mengganti password awal sebelum mengakses menu Admin lainnya.
        </div>
    <?php endif; ?>

    <form method="post" action="/?page=change-password">
        <?= csrfField() ?>
        <div class="form-group">
            <label for="current_password">Password Saat Ini</label>
            <div class="password-wrap">
                <input id="current_password" name="current_password" type="password" class="form-control" required>
                <button type="button" class="password-toggle" data-toggle-password="current_password">Tampilkan</button>
            </div>
        </div>
        <div class="form-group">
            <label for="new_password">Password Baru (minimal 8 karakter)</label>
            <div class="password-wrap">
                <input id="new_password" name="new_password" type="password" class="form-control" required minlength="8">
                <button type="button" class="password-toggle" data-toggle-password="new_password">Tampilkan</button>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Password Baru</button>
    </form>
</div>
