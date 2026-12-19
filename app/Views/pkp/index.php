<?php

declare(strict_types=1);

/**
 * View: Beranda Modul PKP — SiBlast (GET /pkp).
 * Variabel dari PkpController: $modules.
 */
?>

<section class="smv-hero-banner mb-4" aria-labelledby="pkpHeroHeading">
    <span class="smv-hero-pill">
        <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
        <span>Portal Divisi PKP — SiPinter / SiBlast</span>
    </span>
    <h2 id="pkpHeroHeading">Pilih Modul Layanan &amp; Blast Penagihan</h2>
    <p>
        Kelola data peserta menunggak, sesuaikan template pesan per layanan, kirim pengingat melalui WhatsApp atau Email,
        serta pantau status pelunasan dan capaian petugas telekolekting.
    </p>
</section>

<div class="d-flex align-items-center justify-content-between mb-3">
    <h2 class="h6 fw-bold mb-0">Sub-Modul Blast Penagihan</h2>
    <span class="small text-muted">Pilih salah satu modul di bawah untuk membuka ruang kerja</span>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($modules as $mod): ?>
        <div class="col-md-6 col-xl-4">
            <a href="<?= $e($url((string) $mod['url'])) ?>" class="smv-mod-card <?= $e($mod['card_class']) ?>">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="smv-chip" aria-hidden="true">
                            <i class="<?= $e($mod['icon']) ?>"></i>
                        </span>
                        <span class="smv-badge <?= $e($mod['badge_class']) ?>">
                            <?= $e($mod['number']) ?>
                        </span>
                    </div>
                    <h3><?= $e($mod['title']) ?></h3>
                    <p><?= $e($mod['description']) ?></p>
                </div>
                <div class="smv-mod-foot">
                    <span>Buka Menu Blast</span>
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="smv-card">
    <div class="smv-card-head">
        <h2>
            <span class="smv-chip"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></span>
            <span>Panduan Ringkas Operasional PKP</span>
        </h2>
    </div>
    <div class="smv-card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="p-3 rounded-3 border bg-light h-100">
                    <div class="fw-bold mb-1">1. Siapkan Data Peserta</div>
                    <p class="small text-muted mb-0">
                        Unggah berkas Excel (<span class="smv-mono">.xlsx/.xls</span>) sesuai template contoh atau tambahkan peserta secara manual. Sistem otomatis mencegah duplikasi berdasarkan identitas peserta.
                    </p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded-3 border bg-light h-100">
                    <div class="fw-bold mb-1">2. Pilih Petugas &amp; Kirim Blast</div>
                    <p class="small text-muted mb-0">
                        Pilih nama petugas pengirim (telekolekting), sesuaikan template pesan bila diperlukan, lalu klik <strong>WA</strong> atau <strong>Email</strong> untuk mengirim sekaligus mencatat capaian.
                    </p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded-3 border bg-light h-100">
                    <div class="fw-bold mb-1">3. Pantau Pelunasan &amp; Rekap</div>
                    <p class="small text-muted mb-0">
                        Tandai peserta yang sudah melunasi iuran untuk memperbarui metrik piutang secara instan, ekspor laporan <span class="smv-mono">.xlsx</span>, dan pantau menu Rekap PPU BU, PPU PN, serta LUNAS di sidebar.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
