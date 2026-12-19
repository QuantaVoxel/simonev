<?php
// Kerangka tampilan modul Kepesertaan (sidebar + topbar). Hanya presentasi; logika ada di tiap halaman.
// Dipakai setelah koneksi.php (sesi, e(), csrf_field(), app_url(), is_admin()).

/**
 * @param string $judul  judul tab browser & header halaman
 * @param string $aktif  'dashboard' | 'master' | 'rekon' (menu yang ditandai aktif)
 * @param string $extraHead  tag tambahan di <head> (mis. script pustaka)
 */
function kp_head(string $judul, string $aktif = 'dashboard', string $extraHead = ''): void {
    $nama   = (string)($_SESSION['nama_lengkap'] ?? '');
    $divisi = (string)($_SESSION['divisi'] ?? 'Kepesertaan');
    $inisial = strtoupper(function_exists('mb_substr') ? mb_substr(trim($nama) !== '' ? trim($nama) : 'U', 0, 1) : substr(trim($nama) !== '' ? trim($nama) : 'U', 0, 1));
    $grupBuAktif = in_array($aktif, ['master', 'rekon'], true);
    $cls = fn(string $k) => $aktif === $k ? ' active' : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul) ?> - SIMONEV BPJS</title>
    <link rel="icon" type="image/png" href="assets/logo-bpjs.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/kepesertaan.css?v=5">
    <?= $extraHead ?>
</head>
<body class="kp">

<!-- SIDEBAR -->
<aside class="kp-sidebar" id="kpSidebar" aria-label="Navigasi utama">
    <a class="kp-brand" href="dashboard_kepesertaan.php">
        <span class="kp-brand-mark"><img src="assets/logo-bpjs.png" alt="Logo BPJS Kesehatan"></span>
        <span class="kp-brand-text"><strong>BPJS Kesehatan</strong><span>Cabang Makassar</span></span>
    </a>
    <nav class="kp-nav">
        <div class="kp-nav-label">Menu Utama</div>
        <a href="dashboard_kepesertaan.php" class="kp-link<?= $cls('dashboard') ?>"><i class="fas fa-home kp-ico"></i> Dashboard</a>

        <button class="kp-link<?= $grupBuAktif ? ' active' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#menuBu" aria-expanded="<?= $grupBuAktif ? 'true' : 'false' ?>" aria-controls="menuBu">
            <i class="fas fa-building kp-ico"></i> Data Badan Usaha <i class="fas fa-chevron-down kp-caret"></i>
        </button>
        <div class="collapse<?= $grupBuAktif ? ' show' : '' ?>" id="menuBu">
            <div class="kp-sub">
                <a href="master_badan_usaha.php" class="kp-link<?= $cls('master') ?>"><i class="fas fa-database kp-ico"></i> Data Perusahaan</a>
                <a href="rekap_pdtt.php" class="kp-link<?= $cls('rekon') ?>"><i class="fas fa-file-invoice-dollar kp-ico"></i> Form Rekonsiliasi (PDTT)</a>
            </div>
        </div>

        <div class="kp-nav-label mt-2">Lainnya</div>
        <a href="panduan.php" class="kp-link<?= $cls('panduan') ?>"><i class="fas fa-book kp-ico"></i> Dokumen / Panduan</a>
    </nav>
    <div class="kp-side-foot">SIMONEV BPJS &middot; Modul Kepesertaan</div>
</aside>
<div class="kp-overlay" id="kpOverlay"></div>

<!-- TOPBAR -->
<header class="kp-topbar">
    <button class="kp-toggle" id="kpToggle" type="button" aria-label="Tampilkan/sembunyikan menu" aria-controls="kpSidebar"><i class="fas fa-bars"></i></button>
    <div class="dropdown">
        <button class="kp-user" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="kp-user-meta"><strong><?= e($nama) ?></strong><span>Divisi <?= e($divisi) ?></span></span>
            <span class="kp-avatar"><?= e($inisial) ?></span>
            <i class="fas fa-chevron-down small text-muted"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end kp-menu mt-2">
            <li><a class="dropdown-item" href="<?= e(app_url('akun.php')) ?>"><i class="fas fa-key me-2 text-muted"></i> Ganti Password</a></li>
            <?php if (is_admin()): ?>
            <li><a class="dropdown-item" href="<?= e(app_url('pengguna.php')) ?>"><i class="fas fa-users-cog me-2 text-muted"></i> Kelola Pengguna</a></li>
            <li><a class="dropdown-item" href="<?= e(app_url('portal.php')) ?>"><i class="fas fa-th-large me-2 text-muted"></i> Portal Admin</a></li>
            <?php endif; ?>
            <li><hr class="dropdown-divider"></li>
            <li>
                <form method="post" action="<?= e(app_url('logout.php')) ?>"><?= csrf_field() ?>
                    <button class="dropdown-item text-danger fw-semibold"><i class="fas fa-sign-out-alt me-2"></i> Keluar</button>
                </form>
            </li>
        </ul>
    </div>
</header>

<main class="kp-main">
<div class="kp-content">
<?php
}

/** Judul halaman + breadcrumb + area tombol aksi. $aksi berisi HTML tombol (sudah aman). */
function kp_pagehead(string $judul, string $sub = '', array $crumb = [], string $aksi = ''): void {
    echo '<div class="kp-pagehead"><div>';
    echo '<div class="kp-crumb"><a href="dashboard_kepesertaan.php"><i class="fas fa-home"></i></a>';
    foreach ($crumb as $teks => $href) {
        echo '<span class="sep">/</span>';
        echo $href ? '<a href="' . e($href) . '">' . e($teks) . '</a>' : '<span>' . e($teks) . '</span>';
    }
    echo '</div><h1>' . e($judul) . '</h1>';
    if ($sub !== '') echo '<p>' . e($sub) . '</p>';
    echo '</div>';
    if ($aksi !== '') echo '<div class="kp-actions">' . $aksi . '</div>';
    echo '</div>';
}

function kp_foot(string $extraJs = ''): void { ?>
</div><!-- /.kp-content -->
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    var body = document.body, mobile = window.matchMedia('(max-width: 991.98px)');
    document.getElementById('kpToggle').addEventListener('click', function () {
        if (mobile.matches) { body.classList.toggle('kp-open'); }
        else {
            body.classList.toggle('kp-collapsed');
            try { localStorage.setItem('kpCollapsed', body.classList.contains('kp-collapsed') ? '1' : '0'); } catch (e) {}
        }
    });
    document.getElementById('kpOverlay').addEventListener('click', function () { body.classList.remove('kp-open'); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') body.classList.remove('kp-open'); });
    try { if (!mobile.matches && localStorage.getItem('kpCollapsed') === '1') body.classList.add('kp-collapsed'); } catch (e) {}
})();
</script>
<script>
// Template Excel dibuat langsung di browser (tidak bergantung pada file di server)
function kpMuatExcelJS(cb) {
    if (window.ExcelJS) return cb();
    var s = document.createElement('script');
    s.src = 'https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.3.0/exceljs.min.js';
    s.onload = cb;
    s.onerror = function () { alert('Gagal memuat pustaka Excel. Periksa koneksi internet lalu coba lagi.'); };
    document.head.appendChild(s);
}
function kpUnduhTemplate(jenis) {
    // Template berupa file .xlsx siap pakai di server (assets/template), bukan dibuat di browser,
    // supaya unduhan stabil dan tidak rusak oleh download manager / ekstensi browser.
    var nama = (jenis === 'bpjs') ? 'Template_Master_BPJS.xlsx' : 'Template_Data_BU.xlsx';
    var a = document.createElement('a');
    a.href = 'assets/template/' + nama;
    a.download = nama;
    document.body.appendChild(a); a.click(); a.remove();
}
</script>
<?= $extraJs ?>
</body>
</html>
<?php }
