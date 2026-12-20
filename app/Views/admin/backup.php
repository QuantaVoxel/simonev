<?php

declare(strict_types=1);

/**
 * View: Backup Database & Lampiran Web (GET/POST /admin/backup).
 * Variabel: $summary, $error, $adminUsername.
 */

$summary = is_array($summary ?? null) ? $summary : [];
$error = (string) ($error ?? '');
$zipAvailable = (bool) ($summary['zip_available'] ?? false);
$backupDirWritable = (bool) ($summary['backup_dir_writable'] ?? false);
$canDownload = $zipAvailable && $backupDirWritable;
?>

<?php if ($error !== ''): ?>
    <div class="smv-alert smv-alert-danger mb-3" role="alert" aria-live="assertive">
        <div class="smv-alert-body">
            <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
            <span><?= $e($error) ?></span>
        </div>
        <button type="button" class="smv-alert-close" aria-label="Tutup">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="smv-stat-card">
            <div class="smv-stat-icon is-blue" aria-hidden="true">
                <i class="fa-solid fa-database"></i>
            </div>
            <div>
                <div class="smv-stat-label">Basis Data Aktif</div>
                <div class="smv-stat-value smv-num"><?= (int) ($summary['table_count'] ?? 0) ?> tabel</div>
                <div class="smv-stat-sub">
                    <?= $e($summary['database_name'] ?? 'simonev_bpjs') ?>
                    (estimasi <?= number_format((int) ($summary['total_rows'] ?? 0), 0, ',', '.') ?> baris)
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="smv-stat-card">
            <div class="smv-stat-icon is-green" aria-hidden="true">
                <i class="fa-solid fa-folder-open"></i>
            </div>
            <div>
                <div class="smv-stat-label">Lampiran Tersimpan</div>
                <div class="smv-stat-value smv-num"><?= (int) ($summary['uploads_count'] ?? 0) ?> berkas</div>
                <div class="smv-stat-sub">
                    Total ukuran <?= $e($summary['uploads_size_human'] ?? '0 B') ?> di storage/uploads
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="smv-stat-card">
            <div class="smv-stat-icon is-blue" aria-hidden="true">
                <i class="fa-solid fa-file-zipper"></i>
            </div>
            <div>
                <div class="smv-stat-label">Metode Ekspor SQL</div>
                <div class="smv-stat-value" style="font-size: 1rem;">
                    <?= $e(($summary['export_method'] ?? 'pdo') === 'mysqldump' ? 'Binary mysqldump' : 'PDO Streaming PHP') ?>
                </div>
                <div class="smv-stat-sub">
                    <?= $zipAvailable ? 'Ekstensi ZIP siap digunakan' : 'Ekstensi PHP ext-zip belum aktif' ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="smv-card mb-0">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
                    <span>Konfirmasi &amp; Unduh Paket Backup</span>
                </h2>
                <span class="smv-badge smv-badge-info">Khusus Admin</span>
            </div>
            <div class="smv-card-body">
                <div class="smv-alert smv-alert-warning mb-4" role="note">
                    <div class="smv-alert-body">
                        <i class="fa-solid fa-triangle-exclamation mt-1" aria-hidden="true"></i>
                        <div>
                            <strong>Data Sensitif:</strong> Paket backup berisi seluruh tabel basis data (termasuk akun pengguna, peserta PKP, data badan usaha PDTT, dan berkas lampiran Yanfaskes). Simpan arsip pada lokasi internal yang aman dan jangan bagikan ke pihak yang tidak berwenang.
                        </div>
                    </div>
                </div>

                <?php if (!$zipAvailable): ?>
                    <div class="smv-alert smv-alert-danger mb-3" role="alert">
                        <div class="smv-alert-body">
                            <i class="fa-solid fa-circle-xmark mt-1" aria-hidden="true"></i>
                            <span>Ekstensi PHP <code>ext-zip</code> belum aktif. Aktifkan <code>extension=zip</code> pada <code>php.ini</code> lalu muat ulang server web.</span>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!$backupDirWritable): ?>
                    <div class="smv-alert smv-alert-danger mb-3" role="alert">
                        <div class="smv-alert-body">
                            <i class="fa-solid fa-circle-xmark mt-1" aria-hidden="true"></i>
                            <span>Direktori sementara <code>storage/backups/</code> tidak dapat ditulis oleh PHP. Periksa izin tulis folder tersebut.</span>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= $e($url('/admin/backup')) ?>" data-validate novalidate>
                    <?= $csrfField() ?>

                    <div class="mb-3">
                        <label class="smv-label" for="backup_admin_username">Akun Administrator</label>
                        <input
                            id="backup_admin_username"
                            type="text"
                            class="form-control"
                            value="@<?= $e($adminUsername ?? 'admin') ?>"
                            readonly
                            disabled
                        >
                    </div>

                    <div class="mb-4">
                        <label class="smv-label" for="backup_password">
                            Konfirmasi Password Admin <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <div class="input-group">
                            <input
                                id="backup_password"
                                name="password"
                                type="password"
                                class="form-control"
                                required
                                autocomplete="current-password"
                                placeholder="Masukkan ulang password akun admin Anda"
                                data-msg-required="Password konfirmasi wajib diisi untuk mengunduh backup."
                            >
                            <button
                                type="button"
                                class="btn btn-outline-secondary smv-toggle-pw"
                                data-target="backup_password"
                                aria-pressed="false"
                                aria-label="Tampilkan password konfirmasi"
                            >
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="smv-help">
                            Verifikasi ulang password diperlukan setiap kali membuat arsip cadangan. Aktivitas unduhan akan dicatat ke log audit sistem.
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button
                            type="submit"
                            class="smv-btn smv-btn-primary"
                            <?= $canDownload ? '' : 'disabled' ?>
                        >
                            <i class="fa-solid fa-download" aria-hidden="true"></i>
                            <span>Unduh Paket Backup (.zip)</span>
                        </button>
                        <a href="<?= $e($url('/admin/portal')) ?>" class="smv-btn smv-btn-ghost">
                            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                            <span>Kembali ke Portal Admin</span>
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="smv-card mb-3">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-box-archive" aria-hidden="true"></i></span>
                    <span>Isi Paket Arsip (.zip)</span>
                </h2>
            </div>
            <div class="smv-card-body">
                <ul class="list-unstyled mb-0 small d-grid gap-3">
                    <li class="d-flex align-items-start gap-2">
                        <i class="fa-solid fa-file-code text-primary mt-1 fa-fw" aria-hidden="true"></i>
                        <div>
                            <div class="fw-semibold"><code>database.sql</code></div>
                            <div class="text-muted">
                                Dump lengkap seluruh struktur tabel, view, dan baris data pada database <code><?= $e($summary['database_name'] ?? 'simonev_bpjs') ?></code> menggunakan <?= $e($summary['export_method_label'] ?? 'Eksportir PDO Streaming PHP Murni') ?>.
                            </div>
                        </div>
                    </li>
                    <li class="d-flex align-items-start gap-2">
                        <i class="fa-solid fa-folder-tree text-success mt-1 fa-fw" aria-hidden="true"></i>
                        <div>
                            <div class="fw-semibold"><code>uploads/</code></div>
                            <div class="text-muted">
                                Salinan utuh seluruh berkas dan subdirektori di <code>storage/uploads/</code> (lampiran FKTP, FKRTL, dan Faskes Penunjang).
                            </div>
                        </div>
                    </li>
                    <li class="d-flex align-items-start gap-2">
                        <i class="fa-solid fa-clipboard-check text-secondary mt-1 fa-fw" aria-hidden="true"></i>
                        <div>
                            <div class="fw-semibold"><code>manifest.json</code></div>
                            <div class="text-muted">
                                Informasi waktu pembuatan backup, akun administrator pembuat, metode ekspor, serta jumlah tabel dan berkas.
                            </div>
                        </div>
                    </li>
                </ul>
            </div>
        </div>

        <div class="smv-card mb-0">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></span>
                    <span>Catatan Pemulihan (Restore)</span>
                </h2>
            </div>
            <div class="smv-card-body small text-muted">
                <p class="mb-2">
                    Arsip ZIP langsung dialirkan ke browser dan berkas sementara dihapus otomatis dari server begitu proses selesai.
                </p>
                <p class="mb-0">
                    Demi keamanan sistem, pemulihan (<em>restore</em>) SQL tidak dilakukan melalui antarmuka web. Jika diperlukan pemulihan, ekstrak berkas <code>database.sql</code> lalu impor melalui MySQL CLI atau phpMyAdmin pada server tujuan, dan salin folder <code>uploads/</code> kembali ke <code>storage/uploads/</code>.
                </p>
            </div>
        </div>
    </div>
</div>
