<?php

declare(strict_types=1);

use App\Models\RekapPdttBu;

/**
 * View: Dashboard Kepesertaan (GET /kepesertaan).
 * Variabel dari DashboardController:
 * $tahunPilih, $opsiTahun, $totalBu, $totalSelisih, $perTahun, $petugas.
 */

$tahunPilih = (int) ($tahunPilih ?? date('Y'));
$opsiTahun = is_array($opsiTahun ?? null) ? $opsiTahun : [$tahunPilih];
$totalBu = (int) ($totalBu ?? 0);
$totalSelisih = (string) ($totalSelisih ?? '0.00');
$perTahun = is_array($perTahun ?? null) ? $perTahun : [];
$petugas = is_array($petugas ?? null) ? $petugas : [
    'is_admin' => false,
    'nama' => (string) ($_SESSION['nama'] ?? 'Petugas'),
    'id_petugas' => '',
    'unit_kerja' => '',
];

$pageActions = '<a href="' . $e($url('/kepesertaan/panduan')) . '" class="smv-btn smv-btn-outline">'
    . '<i class="fa-solid fa-book-open" aria-hidden="true"></i>'
    . '<span>Dokumen &amp; Panduan</span>'
    . '</a>';

$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    var selectTahun = document.getElementById('tahunDash');
    if (selectTahun && selectTahun.form) {
        selectTahun.addEventListener('change', function () {
            selectTahun.form.submit();
        });
    }
});
</script>
HTML;
?>

<form method="get" action="<?= $e($url('/kepesertaan')) ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <label for="tahunDash" class="smv-label mb-0 d-flex align-items-center gap-1">
        <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
        <span>Tahun</span>
    </label>
    <select name="tahun" id="tahunDash" class="form-select form-select-sm w-auto">
        <?php foreach ($opsiTahun as $tahunOpt): ?>
            <?php $y = (int) $tahunOpt; ?>
            <option value="<?= $y ?>"<?= $y === $tahunPilih ? ' selected' : '' ?>><?= $y ?></option>
        <?php endforeach; ?>
    </select>
    <noscript>
        <button type="submit" class="smv-btn smv-btn-outline smv-btn-sm">Terapkan</button>
    </noscript>
</form>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="smv-stat-card h-100">
            <div class="smv-stat-icon is-green" aria-hidden="true">
                <i class="fa-solid fa-building"></i>
            </div>
            <div>
                <div class="smv-stat-label d-flex align-items-center gap-2 flex-wrap">
                    <span>Total Badan Usaha</span>
                    <span class="smv-badge smv-badge-success">REKON</span>
                </div>
                <div class="smv-stat-value smv-num">
                    <?= $totalBu ?> <span class="fs-6 fw-semibold text-muted">Perusahaan</span>
                </div>
                <div class="smv-stat-sub">
                    Telah masuk ke Berita Acara (BAR) tahun <?= $tahunPilih ?>.
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="smv-stat-card h-100">
            <div class="smv-stat-icon is-blue" aria-hidden="true">
                <i class="fa-solid fa-file-invoice-dollar"></i>
            </div>
            <div>
                <div class="smv-stat-label">Akumulasi Selisih</div>
                <div class="smv-stat-value smv-num">
                    <?= $e(RekapPdttBu::formatRupiahAbs($totalSelisih)) ?>
                </div>
                <div class="smv-stat-sub">
                    Total koreksi tagihan BU tahun <?= $tahunPilih ?>.
                </div>
            </div>
        </div>
    </div>
</div>

<div class="smv-card mb-4">
    <div class="smv-card-head">
        <h2>
            <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-chart-column"></i></span>
            <span>Ringkasan per Tahun</span>
        </h2>
        <span class="smv-badge smv-badge-neutral"><?= count($perTahun) ?> tahun tercatat</span>
    </div>
    <?php if (count($perTahun) > 0): ?>
        <div class="smv-table-wrap">
            <table class="smv-table">
                <thead>
                    <tr>
                        <th>Tahun</th>
                        <th class="text-end">Badan Usaha</th>
                        <th class="text-end">Akumulasi Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($perTahun as $row): ?>
                        <?php
                        $rowTahun = (int) ($row['tahun'] ?? 0);
                        $rowBu = (int) ($row['total_bu'] ?? 0);
                        $rowSelisih = (string) ($row['total_selisih'] ?? '0.00');
                        $isCurrent = $rowTahun === $tahunPilih;
                        ?>
                        <tr class="<?= $isCurrent ? 'fw-bold' : '' ?>">
                            <td>
                                <a href="<?= $e($url('/kepesertaan?tahun=' . $rowTahun)) ?>" class="text-decoration-none">
                                    <?= $rowTahun ?>
                                    <?php if ($isCurrent): ?>
                                        <span class="smv-badge smv-badge-info ms-2">Dipilih</span>
                                    <?php endif; ?>
                                </a>
                            </td>
                            <td class="text-end smv-num"><?= $rowBu ?> Perusahaan</td>
                            <td class="text-end smv-num"><?= $e(RekapPdttBu::formatRupiahAbs($rowSelisih)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="smv-card-body">
            <div class="smv-empty py-4">
                <i class="fa-solid fa-chart-column" aria-hidden="true"></i>
                <p class="mb-0">Belum ada data rekonsiliasi PDTT yang tersimpan di Berita Acara (BAR).</p>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <a href="<?= $e($url('/kepesertaan/badan-usaha')) ?>" class="smv-mod-card is-kepesertaan">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-database"></i></span>
                <span class="smv-badge smv-badge-info">Master Data</span>
            </div>
            <h3>Master Data Perusahaan</h3>
            <p class="mb-2">Kelola data identitas badan usaha dan sub unit perusahaan.</p>
            <div class="smv-mod-foot">
                <span>Buka Master BU</span>
                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </div>
        </a>
    </div>
    <div class="col-md-6">
        <a href="<?= $e($url('/kepesertaan/rekonsiliasi')) ?>" class="smv-mod-card is-kepesertaan">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-scale-balanced"></i></span>
                <span class="smv-badge smv-badge-success">PDTT</span>
            </div>
            <h3>Form Rekonsiliasi (PDTT)</h3>
            <p class="mb-2">Unggah Excel, pencocokan NIK/No. Kartu (VLOOKUP), dan rekap bulanan BAR.</p>
            <div class="smv-mod-foot">
                <span>Buka Form Rekonsiliasi</span>
                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </div>
        </a>
    </div>
</div>

<div class="smv-card">
    <div class="smv-card-head">
        <h2>
            <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-user-tie"></i></span>
            <span>Identitas Petugas Kepesertaan</span>
        </h2>
    </div>
    <div class="smv-card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="small text-muted mb-1">
                    <i class="fa-solid fa-id-badge me-1" aria-hidden="true"></i> ID Petugas / NIK
                </div>
                <div class="fw-semibold smv-mono">
                    <?php if (!empty($petugas['is_admin'])): ?>
                        -
                    <?php elseif (trim((string) ($petugas['id_petugas'] ?? '')) !== ''): ?>
                        <?= $e((string) $petugas['id_petugas']) ?>
                    <?php else: ?>
                        <span class="text-muted fw-normal">Belum diisi</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-4">
                <div class="small text-muted mb-1">
                    <i class="fa-solid fa-user me-1" aria-hidden="true"></i> Nama Lengkap
                </div>
                <div class="fw-semibold"><?= $e((string) ($petugas['nama'] ?? '')) ?></div>
            </div>
            <div class="col-md-4">
                <div class="small text-muted mb-1">
                    <i class="fa-solid fa-briefcase me-1" aria-hidden="true"></i> Divisi / Unit Kerja
                </div>
                <div class="fw-semibold">
                    <?php if (!empty($petugas['is_admin'])): ?>
                        Administrator (akses semua modul)
                    <?php elseif (trim((string) ($petugas['unit_kerja'] ?? '')) !== ''): ?>
                        <?= $e((string) $petugas['unit_kerja']) ?>
                    <?php else: ?>
                        <span class="text-muted fw-normal">Belum diisi</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php if (empty($petugas['is_admin'])): ?>
            <p class="small text-muted mt-3 mb-0">
                <i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i>
                ID Petugas dan Unit Kerja diatur oleh admin. Hubungi admin bila ada data yang perlu diperbarui.
            </p>
        <?php endif; ?>
    </div>
</div>
