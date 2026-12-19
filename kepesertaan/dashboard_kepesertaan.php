<?php
include "koneksi.php";
require_once __DIR__ . '/layout.php';

// --- Kueri untuk Kartu Statistik PDTT ---
// Dihitung per tahun: setiap pergantian tahun, jumlah BU dan akumulasi selisih dimulai dari awal lagi.
$tahun_pilih = kp_tahun_pilih();
$opsi_tahun = kp_daftar_tahun($koneksi);

$st_stat = mysqli_prepare($koneksi, "SELECT COUNT(DISTINCT nama_badan_usaha) AS total_bu, COALESCE(SUM(selisih_kurang_lebih), 0) AS total_selisih FROM rekap_pdtt_bu WHERE tahun = ?");
mysqli_stmt_bind_param($st_stat, 'i', $tahun_pilih); mysqli_stmt_execute($st_stat);
$data_stat = mysqli_fetch_assoc(mysqli_stmt_get_result($st_stat));
$total_bu = (int)($data_stat['total_bu'] ?? 0);
$total_selisih = (float)($data_stat['total_selisih'] ?? 0);

// Ringkasan semua tahun (untuk tabel perbandingan)
$per_tahun = [];
$rt = mysqli_query($koneksi, "SELECT tahun, COUNT(DISTINCT nama_badan_usaha) AS bu, SUM(selisih_kurang_lebih) AS selisih FROM rekap_pdtt_bu WHERE tahun > 0 GROUP BY tahun ORDER BY tahun DESC");
while ($rt && ($w = mysqli_fetch_assoc($rt))) $per_tahun[] = $w;

// Data identitas petugas (diatur admin di Kelola Pengguna)
$idPetugas = ''; $unitKerja = '';
try {
    $uid = (int)($_SESSION['user_id'] ?? 0);
    $st = mysqli_prepare($koneksi, 'SELECT id_petugas, unit_kerja FROM users WHERE id = ?');
    mysqli_stmt_bind_param($st, 'i', $uid); mysqli_stmt_execute($st);
    $rowU = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    $idPetugas = (string)($rowU['id_petugas'] ?? ''); $unitKerja = (string)($rowU['unit_kerja'] ?? '');
} catch (Throwable $ex) { /* kolom belum ada: tampil "Belum diisi" */ }
$belum = '<span class="text-muted fw-normal" style="text-transform:none">Belum diisi</span>';

kp_head('Dashboard Kepesertaan', 'dashboard');
kp_pagehead('Dashboard', 'Ringkasan rekonsiliasi PDTT Badan Usaha.', ['Dashboard' => '']);
?>

<form method="get" class="d-flex align-items-center gap-2 mb-3">
    <label for="tahunDash" class="fw-semibold small mb-0"><i class="fas fa-calendar-days me-1"></i> Tahun</label>
    <select name="tahun" id="tahunDash" class="form-select form-select-sm" style="width:auto;padding-right:2.4rem" onchange="this.form.submit()">
        <?php foreach ($opsi_tahun as $y): ?><option value="<?= $y; ?>"<?= $y === $tahun_pilih ? ' selected' : ''; ?>><?= $y; ?></option><?php endforeach; ?>
    </select>
</form>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="kp-card mb-0 h-100">
            <div class="kp-stat">
                <div class="kp-stat-ico green"><i class="fas fa-building"></i></div>
                <div>
                    <div class="kp-stat-label">Total Badan Usaha <span class="kp-pill green">REKON</span></div>
                    <div class="kp-stat-value"><?= $total_bu; ?> <small>Perusahaan</small></div>
                    <div class="kp-stat-note">Telah masuk ke Berita Acara (BAR) tahun <?= $tahun_pilih; ?>.</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="kp-card mb-0 h-100">
            <div class="kp-stat">
                <div class="kp-stat-ico blue"><i class="fas fa-file-invoice-dollar"></i></div>
                <div>
                    <div class="kp-stat-label">Akumulasi Selisih</div>
                    <div class="kp-stat-value">Rp <?= number_format(abs($total_selisih), 0, ',', '.'); ?></div>
                    <div class="kp-stat-note">Total koreksi tagihan BU tahun <?= $tahun_pilih; ?>.</div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (count($per_tahun) > 0): ?>
<div class="kp-card">
    <div class="kp-card-head"><h2><span class="kp-chip"><i class="fas fa-chart-column"></i></span> Ringkasan per Tahun</h2></div>
    <div class="kp-table-wrap" style="max-height:none">
        <table class="kp-table">
            <thead><tr><th>Tahun</th><th class="num">Badan Usaha</th><th class="num">Akumulasi Selisih</th></tr></thead>
            <tbody>
            <?php foreach ($per_tahun as $r): $sel = (float)$r['selisih']; ?>
                <tr<?= (int)$r['tahun'] === $tahun_pilih ? ' class="fw-bold"' : ''; ?>>
                    <td><a href="?tahun=<?= (int)$r['tahun']; ?>"><?= (int)$r['tahun']; ?></a></td>
                    <td class="num"><?= (int)$r['bu']; ?> Perusahaan</td>
                    <td class="num">Rp <?= number_format(abs($sel), 0, ',', '.'); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <a href="master_badan_usaha.php" class="kp-card kp-quick mb-0">
            <span class="kp-chip"><i class="fas fa-database"></i></span>
            <span><strong>Master Data Perusahaan</strong><span>Kelola data identitas badan usaha</span></span>
            <i class="fas fa-arrow-right kp-go"></i>
        </a>
    </div>
    <div class="col-md-6">
        <a href="rekap_pdtt.php" class="kp-card kp-quick mb-0">
            <span class="kp-chip"><i class="fas fa-file-invoice-dollar"></i></span>
            <span><strong>Form Rekonsiliasi (PDTT)</strong><span>Input, pencocokan NIK, dan rekap bulanan</span></span>
            <i class="fas fa-arrow-right kp-go"></i>
        </a>
    </div>
</div>

<div class="kp-card">
    <div class="kp-profile-banner"></div>
    <div class="kp-profile-ava"><i class="fas fa-user-tie"></i></div>
    <div class="kp-card-body pt-3">
        <h2 class="h6 fw-bold mb-3">Identitas Petugas Kepesertaan</h2>
        <dl class="kp-dl">
            <dt><i class="fas fa-user-tag"></i> ID Petugas / NIK</dt>
            <dd><?= is_admin() ? '-' : ($idPetugas !== '' ? e($idPetugas) : $belum); ?></dd>
            <dt><i class="fas fa-user"></i> Nama Lengkap</dt>
            <dd><?= e($_SESSION['nama_lengkap']); ?></dd>
            <dt><i class="fas fa-briefcase"></i> Divisi / Unit Kerja</dt>
            <dd><?= is_admin() ? 'Administrator (akses semua modul)' : ($unitKerja !== '' ? e($unitKerja) : $belum); ?></dd>
        </dl>
        <?php if (!is_admin()): ?><p class="kp-sub-text mt-3 mb-0"><i class="fas fa-circle-info me-1"></i> ID Petugas dan Unit Kerja diatur oleh admin. Hubungi admin bila ada yang perlu diperbarui.</p><?php endif; ?>
    </div>
</div>

<?php kp_foot();
