<?php

declare(strict_types=1);

$pageTitle = $pageTitle ?? 'Portal Admin';
$pageSubtitle = $pageSubtitle ?? 'Ringkasan sistem, pintasan modul divisi, dan administrasi pengguna.';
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
            Autentikasi dan fondasi keamanan aktif. Pilih salah satu modul divisi atau buka pengaturan akun Anda di bawah ini.
        </p>
        <div class="row g-3">
            <div class="col-md-4">
                <a href="<?= $e($url('/pkp')) ?>" class="smv-mod-card is-pkp text-decoration-none d-block p-3 border rounded-3">
                    <div class="fw-bold mb-1">PKP — SiBlast</div>
                    <div class="small text-muted">Penagihan peserta &amp; rekap PPU BU/PN</div>
                </a>
            </div>
            <div class="col-md-4">
                <a href="<?= $e($url('/kepesertaan')) ?>" class="smv-mod-card is-kepesertaan text-decoration-none d-block p-3 border rounded-3">
                    <div class="fw-bold mb-1">Kepesertaan — PDTT</div>
                    <div class="small text-muted">Master Badan Usaha &amp; rekonsiliasi PDTT</div>
                </a>
            </div>
            <div class="col-md-4">
                <a href="<?= $e($url('/yanfaskes')) ?>" class="smv-mod-card is-yanfaskes text-decoration-none d-block p-3 border rounded-3">
                    <div class="fw-bold mb-1">Yanfaskes — Rekredensialing</div>
                    <div class="small text-muted">Checklist FKTP, FKRTL &amp; Faskes Penunjang</div>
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
