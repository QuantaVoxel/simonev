<?php

declare(strict_types=1);

/**
 * View: Rekap Alihsegmen PPU BU (/pkp/rekap-bu).
 * Variabel dari PkpController: $periodeTahun, $periodeBulan, $availableYears, $bulanList.
 */

$tahun = (int) ($periodeTahun ?? date('Y'));
$bulan = (int) ($periodeBulan ?? date('n'));
$bulanNama = (string) ($bulanList[$bulan] ?? 'Januari');

$rekapBuConfig = [
    'apiBase' => $url('/pkp/api'),
    'periode' => [
        'tahun' => $tahun,
        'bulan' => $bulan,
    ],
    'bulanList' => $bulanList ?? [],
];
?>

<div id="pkpRekapBuApp">
    <script type="application/json" id="pkpRekapBuConfig"><?= $js($rekapBuConfig) ?></script>

    <!-- Banner & Pemilih Periode Nyata (Bulan & Tahun) -->
    <section class="smv-hero-banner mb-4" aria-labelledby="rekapBuTitle">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div>
                <span class="smv-hero-pill">
                    <i class="fa-solid fa-table-list" aria-hidden="true"></i>
                    <span>Sheet Monitoring PPU BU</span>
                </span>
                <h2 id="rekapBuTitle">Rekap Alihsegmen PPU BU <?= $e((string) $tahun) ?></h2>
                <p>PENGIRIMAN WA BLAST EDUKASI PBPU MENUNGGAK ALIH SEGMEN PPU BU</p>
            </div>

            <div class="smv-period-box no-print" role="group" aria-label="Filter periode Rekap PPU BU">
                <div>
                    <label for="rekapBuBulan" class="smv-period-label">Bulan</label>
                    <select id="rekapBuBulan" class="form-select form-select-sm fw-bold">
                        <?php foreach (($bulanList ?? []) as $num => $nama): ?>
                            <option value="<?= $e((string) $num) ?>" <?= ((int) $num === $bulan) ? 'selected' : '' ?>>
                                <?= $e((string) $nama) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="rekapBuTahun" class="smv-period-label">Tahun</label>
                    <select id="rekapBuTahun" class="form-select form-select-sm fw-bold smv-num">
                        <?php foreach (($availableYears ?? [$tahun]) as $yr): ?>
                            <option value="<?= $e((string) $yr) ?>" <?= ((int) $yr === $tahun) ? 'selected' : '' ?>>
                                <?= $e((string) $yr) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </section>

    <!-- Info Pengisian, Status Simpan Inline & Tombol Reset -->
    <div class="smv-alert smv-alert-info flex-wrap align-items-center" role="region" aria-label="Petunjuk pengisian Rekap PPU BU">
        <div class="smv-alert-body">
            <i class="fa-solid fa-circle-info mt-1" aria-hidden="true"></i>
            <div>
                <strong>Info Pengisian:</strong> Ketik langsung angka pada kolom Target, M1–M5, dan Iuran Terkumpul.
                Perubahan otomatis tersimpan ke basis data sesuai periode <strong>Bulan &amp; Tahun</strong> yang dipilih.
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 no-print">
            <span id="rekapBuSaveStatus" class="smv-save-status" aria-live="polite">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <span>Siap diisi</span>
            </span>
            <button type="button" id="btnResetRekapBu" class="smv-btn smv-btn-danger-soft smv-btn-sm">
                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                <span>Reset M1–M5</span>
            </button>
        </div>
    </div>

    <!-- Banner Error Inline (bebas alert()) -->
    <div id="rekapBuInlineError" class="smv-alert smv-alert-danger d-none" role="alert">
        <div class="smv-alert-body">
            <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
            <span id="rekapBuInlineErrorText">Terjadi kesalahan saat menyimpan data.</span>
        </div>
        <button type="button" id="btnCloseRekapBuError" class="smv-alert-close" aria-label="Tutup pesan error">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <!-- Tabel Monitoring Per Petugas -->
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-users-rectangle" aria-hidden="true"></i></span>
                <span>Capaian Telekolekting — <span id="rekapBuPeriodBadge" class="smv-num"><?= $e($bulanNama . ' ' . $tahun) ?></span></span>
            </h2>
            <span id="rekapBuOfficerCount" class="small text-muted smv-num" aria-live="polite">Memuat data petugas...</span>
        </div>

        <div class="smv-table-wrap">
            <table class="smv-table smv-table-rekap smv-num">
                <thead>
                    <tr>
                        <th scope="col" rowspan="2" class="smv-col-num text-center">No</th>
                        <th scope="col" rowspan="2">Nama Telekolekting &amp; Jabatan</th>
                        <th scope="col" rowspan="2" class="text-center">Target WA / Hari</th>
                        <th scope="colgroup" colspan="6" id="thBuHeader" class="text-center smv-th-group">
                            PENGIRIMAN WA BLAST EDUKASI PBPU MENUNGGAK ALIH SEGMEN PPU BU (<?= $e(mb_strtoupper($bulanNama, 'UTF-8') . ' ' . $tahun) ?>)
                        </th>
                        <th scope="col" rowspan="2" class="text-center">Persentase Capaian</th>
                        <th scope="col" rowspan="2" class="text-center">Keterangan</th>
                        <th scope="col" rowspan="2" class="text-end">Iuran Terkumpul s/d Bulan Ini</th>
                    </tr>
                    <tr class="smv-th-sub text-center">
                        <th scope="col">M1</th>
                        <th scope="col">M2</th>
                        <th scope="col">M3</th>
                        <th scope="col">M4</th>
                        <th scope="col">M5</th>
                        <th scope="col" class="smv-th-total-col">Total</th>
                    </tr>
                </thead>
                <tbody id="rekapBuBody">
                    <tr>
                        <td colspan="12" class="text-center py-4 text-muted">Memuat data Rekap PPU BU...</td>
                    </tr>
                </tbody>
                <tfoot id="rekapBuFoot"></tfoot>
            </table>
        </div>
    </div>
</div>
