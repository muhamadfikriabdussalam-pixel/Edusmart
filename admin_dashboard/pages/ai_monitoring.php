<?php
/** @var BackendApiClient $api */
$aiRes = $api->get('/admin/ai-monitoring');
$ai = $aiRes['ok'] ? ($aiRes['data'] ?? []) : [];
$ka = $ai['knowledge_assistant'] ?? [];
$ecoLabel = $ai['ecolens']['by_label'] ?? [];
$feedbackSummary = $ai['feedback_summary'] ?? [];

$kbRes = $api->get('/knowledge-documents', ['limit' => 30]);
$kbDocs = $kbRes['ok'] ? ($kbRes['data'] ?? []) : [];

$fbRes = $api->get('/ai-feedback', ['limit' => 30]);
$fbItems = $fbRes['ok'] ? ($fbRes['data'] ?? []) : [];

$modelsRes = $api->get('/ai-models');
$models = $modelsRes['ok'] ? ($modelsRes['data'] ?? []) : ($ai['models'] ?? []);
?>
<?php if (!$aiRes['ok']): ?>
    <div class="alert alert-error"><?= e($aiRes['message'] ?: 'Gagal memuat monitoring AI.') ?></div>
<?php endif; ?>

<div class="alert alert-info">
    Sesuai kebijakan privasi Dokumen 03 &amp; 05, halaman Monitoring AI hanya menampilkan ringkasan agregat dan tata kelola KB/Model/Feedback tanpa membuka isi percakapan pribadi pengguna.
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Percakapan AI</div>
        <div class="stat-value"><?= (int) ($ka['total_conversations'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Pesan Assistant</div>
        <div class="stat-value"><?= (int) ($ka['total_messages'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Dokumen KB Disetujui</div>
        <div class="stat-value"><?= (int) ($ka['approved_kb_documents'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Chunk KB Terindeks</div>
        <div class="stat-value"><?= (int) ($ka['indexed_kb_chunks'] ?? 0) ?></div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Ringkasan EcoLens AI</h2></div>
        <?php if ($ecoLabel === []): ?>
            <div class="empty-state">Belum ada riwayat pemindaian EcoLens AI.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead><tr><th>Kategori / Label</th><th>Jumlah</th></tr></thead>
                    <tbody>
                    <?php foreach ($ecoLabel as $row): ?>
                        <tr><td><?= e($row['label']) ?></td><td><?= (int) $row['total'] ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Ringkasan AI Feedback (Learning Loop)</h2></div>
        <?php if ($feedbackSummary === []): ?>
            <div class="empty-state">Belum ada feedback AI yang tercatat.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead><tr><th>Modul</th><th>Status Review</th><th>Jumlah</th></tr></thead>
                    <tbody>
                    <?php foreach ($feedbackSummary as $fb): ?>
                        <tr>
                            <td><?= e($fb['module_name']) ?></td>
                            <td><?= statusBadge((string) $fb['review_status']) ?></td>
                            <td><?= (int) $fb['total'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Manajemen Knowledge Base (Curated Sources &amp; Vector Indexing)</h2></div>
    <form method="post" action="/?page=ai-monitoring" style="margin-bottom: 1.5rem;">
        <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
        <input type="hidden" name="action" value="create_kb">
        <div class="grid-2">
            <div class="form-group">
                <label>Judul Dokumen</label>
                <input type="text" name="title" required placeholder="Contoh: Panduan Kompos Sekolah">
            </div>
            <div class="form-group">
                <label>Kategori</label>
                <input type="text" name="category" required placeholder="Waste Management / Waste Sorting / Environment">
            </div>
            <div class="form-group">
                <label>Sumber Informasi</label>
                <input type="text" name="source_name" required placeholder="KLHK RI / Kementerian Pendidikan">
            </div>
            <div class="form-group">
                <label>Lisensi / Izin Penggunaan</label>
                <input type="text" name="license" required placeholder="CC BY 4.0 / Public Domain / EduSmart Internal">
            </div>
        </div>
        <div class="form-group">
            <label>URL Sumber (Opsional)</label>
            <input type="url" name="source_url" placeholder="https://...">
        </div>
        <div class="form-group">
            <label>Isi Dokumen Pengetahuan</label>
            <textarea name="raw_content" rows="4" required placeholder="Tuliskan materi terkurasi..."></textarea>
        </div>
        <button type="submit" class="btn btn-primary">Tambah Dokumen (Pending Review)</button>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr><th>Judul</th><th>Kategori</th><th>Sumber &amp; Lisensi</th><th>Chunks</th><th>Status</th><th>Aksi</th></tr>
            </thead>
            <tbody>
            <?php foreach ($kbDocs as $doc): ?>
                <tr>
                    <td><?= e($doc['title']) ?></td>
                    <td><?= e($doc['category']) ?></td>
                    <td><?= e($doc['source_name']) ?><br><small><?= e($doc['license']) ?></small></td>
                    <td><?= (int) ($doc['chunks_count'] ?? 0) ?></td>
                    <td><?= statusBadge((string) $doc['validation_status']) ?></td>
                    <td style="white-space: nowrap;">
                        <?php if ($doc['validation_status'] !== 'approved'): ?>
                        <form method="post" action="/?page=ai-monitoring" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                            <input type="hidden" name="action" value="update_kb_status">
                            <input type="hidden" name="document_id" value="<?= e($doc['id']) ?>">
                            <input type="hidden" name="validation_status" value="approved">
                            <button type="submit" class="btn btn-sm btn-primary">Setujui</button>
                        </form>
                        <?php endif; ?>
                        <?php if ($doc['validation_status'] === 'approved'): ?>
                        <form method="post" action="/?page=ai-monitoring" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                            <input type="hidden" name="action" value="index_kb">
                            <input type="hidden" name="document_id" value="<?= e($doc['id']) ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">Index pgvector</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Human-in-the-Loop AI Feedback</h2></div>
    <?php if ($fbItems === []): ?>
        <div class="empty-state">Belum ada feedback pengguna.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Modul</th><th>Tipe</th><th>Pelapor</th><th>Catatan</th><th>Status</th><th>Tinjau</th></tr></thead>
                <tbody>
                <?php foreach ($fbItems as $fb): ?>
                    <tr>
                        <td><?= e($fb['module_name']) ?></td>
                        <td><code><?= e($fb['feedback_type']) ?></code></td>
                        <td><?= e($fb['submitted_by_name'] ?? '-') ?></td>
                        <td><?= e($fb['notes'] ?? '-') ?></td>
                        <td><?= statusBadge((string) $fb['review_status']) ?></td>
                        <td style="white-space: nowrap;">
                            <?php if (($fb['review_status'] ?? '') === 'pending'): ?>
                            <form method="post" action="/?page=ai-monitoring" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                <input type="hidden" name="action" value="review_feedback">
                                <input type="hidden" name="feedback_id" value="<?= e($fb['id']) ?>">
                                <input type="hidden" name="review_status" value="approved">
                                <button type="submit" class="btn btn-sm btn-primary">Setujui</button>
                            </form>
                            <form method="post" action="/?page=ai-monitoring" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                <input type="hidden" name="action" value="review_feedback">
                                <input type="hidden" name="feedback_id" value="<?= e($fb['id']) ?>">
                                <input type="hidden" name="review_status" value="rejected">
                                <button type="submit" class="btn btn-sm btn-danger">Tolak</button>
                            </form>
                            <?php else: ?>
                                <span><?= e($fb['review_notes'] ?? 'Selesai') ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">AI Model Registry &amp; Versioning</h2></div>
    <?php if ($models === []): ?>
        <div class="empty-state">Belum ada versi model AI yang terdaftar.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Modul</th><th>Nama Model</th><th>Versi</th><th>Arsitektur</th><th>Status</th><th>Rilis</th><th>Persetujuan</th></tr></thead>
                <tbody>
                <?php foreach ($models as $m): ?>
                    <tr>
                        <td><?= e($m['module_name']) ?></td>
                        <td><?= e($m['model_name']) ?></td>
                        <td><code><?= e($m['model_version']) ?></code></td>
                        <td><?= e($m['architecture'] ?? '-') ?></td>
                        <td><?= statusBadge((string) $m['deployment_status']) ?></td>
                        <td><?= e($m['released_at'] ?? '-') ?></td>
                        <td style="white-space: nowrap;">
                            <?php if (($m['deployment_status'] ?? '') !== 'active'): ?>
                            <form method="post" action="/?page=ai-monitoring" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                <input type="hidden" name="action" value="update_model_status">
                                <input type="hidden" name="model_id" value="<?= e($m['id']) ?>">
                                <input type="hidden" name="deployment_status" value="active">
                                <button type="submit" class="btn btn-sm btn-primary">Aktifkan</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
