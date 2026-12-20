<?php

declare(strict_types=1);

$pageTitle = $pageTitle ?? 'Portal Admin';
$pageSubtitle = $pageSubtitle ?? 'Ringkasan sistem, administrasi pengguna, pengaturan, dan backup database.';
$breadcrumbs = $breadcrumbs ?? ['Administrasi' => null, 'Portal Admin' => null];
$activeDivisi = 'admin';
$nama = (string) ($_SESSION['nama'] ?? 'Administrator');
?>

<div class="smv-card">
    <div class="smv-card-head">
        <h2>
            <span class="smv-chip"><i class="fa-solid fa-gauge-high" aria-hidden="true"></i></span>
            <span>Selamat Datang, <?= $e($nama) ?></span>
        </h2>
        <span class="smv-badge smv-badge-info">Administrator</span>
    </div>
    <div class="smv-card-body">
        <p class="text-muted mb-4">
            Autentikasi dan fondasi keamanan aktif. Pilih menu administrasi atau buka pengaturan akun Anda di bawah ini.
        </p>
        <div class="row g-3">
            <div class="col-md-4">
                <a href="<?= $e($url('/pengguna')) ?>" class="smv-mod-card is-admin text-decoration-none d-block p-3 border rounded-3">
                    <div class="fw-bold mb-1">Kelola Pengguna</div>
                    <div class="small text-muted">Tambah akun, ubah divisi &amp; reset password</div>
                </a>
            </div>
            <div class="col-md-4">
                <a href="<?= $e($url('/pengaturan')) ?>" class="smv-mod-card is-admin text-decoration-none d-block p-3 border rounded-3">
                    <div class="fw-bold mb-1">Pengaturan Iuran &amp; BAR</div>
                    <div class="small text-muted">UMK, batas atas upah, tarif iuran &amp; header BAR</div>
                </a>
            </div>
            <div class="col-md-4">
                <a href="<?= $e($url('/admin/backup')) ?>" class="smv-mod-card is-admin text-decoration-none d-block p-3 border rounded-3">
                    <div class="fw-bold mb-1">Backup Database &amp; Lampiran</div>
                    <div class="small text-muted">Unduh arsip ZIP SQL &amp; lampiran sistem</div>
                </a>
            </div>
        </div>
        <div class="mt-4 d-flex gap-2 flex-wrap">
            <a href="<?= $e($url('/akun')) ?>" class="smv-btn smv-btn-outline">
                <i class="fa-solid fa-key" aria-hidden="true"></i>
                <span>Ganti Password</span>
            </a>
        </div>
    </div>
</div>
