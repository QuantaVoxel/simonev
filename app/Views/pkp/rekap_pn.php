<?php

declare(strict_types=1);

/**
 * View: Rekap Alihsegmen PPU PN (/pkp/rekap-pn).
 * Variabel dari PkpController: $periodeTahun, $periodeBulan, $availableYears, $bulanList.
 */

$tahun = (int) ($periodeTahun ?? date('Y'));
$bulan = (int) ($periodeBulan ?? date('n'));
$bulanNama = (string) ($bulanList[$bulan] ?? 'Januari');

$rekapPnConfig = [
    'apiBase' => $url('/pkp/api'),
    'periode' => [
        'tahun' => $tahun,
        'bulan' => $bulan,
    ],
    'bulanList' => $bulanList ?? [],
];
?>

<div id="pkpRekapPnApp">
    <script type="application/json" id="pkpRekapPnConfig"><?= $js($rekapPnConfig) ?></script>

    <!-- Banner & Pemilih Periode Nyata (Bulan & Tahun) -->
    <section class="smv-hero-banner mb-4" aria-labelledby="rekapPnTitle">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div>
                <span class="smv-hero-pill">
                    <i class="fa-solid fa-file-invoice" aria-hidden="true"></i>
                    <span>Sheet Monitoring PPU PN</span>
                </span>
                <h2 id="rekapPnTitle">Rekap Alihsegmen PPU PN <?= $e((string) $tahun) ?></h2>
                <p>PENGIRIMAN WA ALIHSEGMEN PPU PN &amp; AKUMULASI PENERIMAAN IURAN CABANG</p>
            </div>

            <div class="smv-period-box no-print" role="group" aria-label="Filter periode Rekap PPU PN">
                <div>
                    <label for="rekapPnBulan" class="smv-period-label">Bulan</label>
                    <select id="rekapPnBulan" class="form-select form-select-sm fw-bold">
                        <?php foreach (($bulanList ?? []) as $num => $nama): ?>
                            <option value="<?= $e((string) $num) ?>" <?= ((int) $num === $bulan) ? 'selected' : '' ?>>
                                <?= $e((string) $nama) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="rekapPnTahun" class="smv-period-label">Tahun</label>
                    <select id="rekapPnTahun" class="form-select form-select-sm fw-bold smv-num">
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
    <div class="smv-alert smv-alert-info flex-wrap align-items-center" role="region" aria-label="Petunjuk pengisian Rekap PPU PN">
        <div class="smv-alert-body">
            <i class="fa-solid fa-circle-info mt-1" aria-hidden="true"></i>
            <div>
                <strong>Info PPU PN:</strong> Ketik langsung angka pada kolom Penerimaan s/d Bulan Lalu, Data Peserta, M1–M5,
                dan Penerimaan Bulan Ini. Total, Sisa Data Peserta, dan Akumulasi Total dihitung otomatis per periode.
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 no-print">
            <span id="rekapPnSaveStatus" class="smv-save-status" aria-live="polite">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <span>Siap diisi</span>
            </span>
            <button type="button" id="btnResetRekapPn" class="smv-btn smv-btn-danger-soft smv-btn-sm">
                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                <span>Reset Isian PN</span>
            </button>
        </div>
    </div>

    <!-- Banner Error Inline (bebas alert()) -->
    <div id="rekapPnInlineError" class="smv-alert smv-alert-danger d-none" role="alert">
        <div class="smv-alert-body">
            <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
            <span id="rekapPnInlineErrorText">Terjadi kesalahan saat menyimpan data.</span>
        </div>
        <button type="button" id="btnCloseRekapPnError" class="smv-alert-close" aria-label="Tutup pesan error">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <!-- Tabel Monitoring PPU PN -->
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
                <span>Rekapitulasi PPU PN — <span id="rekapPnPeriodBadge" class="smv-num"><?= $e($bulanNama . ' ' . $tahun) ?></span></span>
            </h2>
            <span id="rekapPnMetaStatus" class="small text-muted smv-num" aria-live="polite">Memuat data periode...</span>
        </div>

        <div class="smv-table-wrap">
            <table class="smv-table smv-table-rekap smv-num">
                <thead>
                    <tr>
                        <th scope="col" rowspan="2" class="smv-col-num text-center">No</th>
                        <th scope="col" rowspan="2">Nama Telekolekting</th>
                        <th scope="col" rowspan="2" class="text-end">Penerimaan s/d Bulan Lalu</th>
                        <th scope="col" rowspan="2" class="text-center">Data Peserta</th>
                        <th scope="colgroup" colspan="6" id="thPnHeader" class="text-center smv-th-group">
                            PENGIRIMAN WA ALIHSEGMEN PPU PN (BULAN <?= $e(mb_strtoupper($bulanNama, 'UTF-8') . ' ' . $tahun) ?>)
                        </th>
                        <th scope="col" rowspan="2" class="text-center">Sisa Data Peserta</th>
                        <th scope="col" rowspan="2" class="text-end">Penerimaan Bulan Ini</th>
                        <th scope="col" rowspan="2" class="text-end">Penerimaan Akumulasi Total</th>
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
                <tbody id="rekapPnBody">
                    <tr>
                        <td colspan="13" class="text-center py-4 text-muted">Memuat data Rekap PPU PN...</td>
                    </tr>
                </tbody>
                <tfoot id="rekapPnFoot"></tfoot>
            </table>
        </div>
    </div>
</div>
