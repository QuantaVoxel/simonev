<?php

declare(strict_types=1);

use App\Models\RekapPdtt;

/**
 * View: Form Rekonsiliasi PDTT & Berita Acara Rekonsiliasi (GET /kepesertaan/rekonsiliasi).
 * Variabel dari RekapPdttController:
 * $tahunPilih, $opsiTahun, $kelompok, $totals, $aturan, $barDetail.
 */

$tahunPilih = (int) ($tahunPilih ?? date('Y'));
$opsiTahun = is_array($opsiTahun ?? null) ? $opsiTahun : [$tahunPilih];
$kelompok = is_array($kelompok ?? null) ? $kelompok : [];
$totals = is_array($totals ?? null) ? $totals : [
    'tag_bpjs' => '0.00',
    'dib_bpjs' => '0.00',
    'tag_bu' => '0.00',
    'dib_bu' => '0.00',
    'tag_rek' => '0.00',
    'koreksi' => '0.00',
    'selisih' => '0.00',
];
$aturan = is_array($aturan ?? null) ? $aturan : [
    'umk' => 4148179,
    'batasAtas' => 12000000,
    'tarif' => 0.05,
    'tarifPersen' => 5.0,
];
$barDetail = is_array($barDetail ?? null) ? $barDetail : [
    'tahun' => $tahunPilih,
    'nama' => [],
    'bulan' => [],
];

$tarifPersenLabel = str_replace('.', ',', rtrim(rtrim(number_format((float) ($aturan['tarifPersen'] ?? 5), 2, '.', ''), '0'), '.'));
if ($tarifPersenLabel === '') {
    $tarifPersenLabel = '5';
}

$pdttConfig = [
    'aturan' => $aturan,
    'tarifPersenLabel' => $tarifPersenLabel,
    'barDetail' => $barDetail,
    'baseUrl' => $url('/kepesertaan/rekonsiliasi'),
    'csrf' => $csrfToken(),
    'tahunPilih' => $tahunPilih,
];
?>

<div id="pdttRoot">
    <script type="application/json" id="pdttConfigJson"><?= $js($pdttConfig) ?></script>

    <!-- Parameter Aktif dari Pengaturan Admin -->
    <div class="smv-alert smv-alert-info mb-4" role="region" aria-label="Parameter perhitungan aktif">
        <div class="smv-alert-body">
            <i class="fa-solid fa-sliders mt-1" aria-hidden="true"></i>
            <div>
                <strong>Aturan Perhitungan Aktif (Pengaturan Admin):</strong>
                UMK <span class="smv-num fw-semibold">Rp <?= $e(number_format((int) ($aturan['umk'] ?? 4148179), 0, ',', '.')) ?></span>
                &middot; Batas Atas Upah <span class="smv-num fw-semibold">Rp <?= $e(number_format((int) ($aturan['batasAtas'] ?? 12000000), 0, ',', '.')) ?></span>
                &middot; Tarif Iuran <span class="smv-num fw-semibold"><?= $e($tarifPersenLabel) ?>%</span>
            </div>
        </div>
    </div>

    <!-- 1. Area Pencocokan NIK Massal (VLOOKUP) -->
    <div class="smv-card mb-4">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-rotate"></i></span>
                <span>Proses Pencocokan NIK Massal (VLOOKUP)</span>
            </h2>
            <span class="smv-badge smv-badge-info">Offline SheetJS</span>
        </div>
        <div class="smv-card-body">
            <p class="small text-muted mb-3">
                Unggah dua file Excel. Sistem membaca seluruh bulan yang beririsan, mencocokkan NIK lalu Nomor Kartu,
                menerapkan batas UMK &amp; Batas Atas, lalu menyimpan satu baris BAR per bulan secara otomatis.
            </p>

            <div class="row g-3 align-items-stretch">
                <div class="col-lg-5">
                    <div class="smv-dropzone is-pdtt" id="dropBpjs">
                        <div>
                            <div class="fw-bold mb-1">
                                <i class="fa-solid fa-file-excel text-success me-1" aria-hidden="true"></i>
                                1. File Master BPJS
                            </div>
                            <p class="small text-muted mb-2">
                                Kolom wajib: NIK / Nomor Kartu, Bulan, Total Iuran &middot;
                                <a href="<?= $e($url('/kepesertaan/panduan/template/bpjs')) ?>">Unduh template</a>
                            </p>
                        </div>
                        <div>
                            <label for="fileBpjs" class="visually-hidden">Pilih File Master BPJS (.xlsx atau .xls)</label>
                            <input
                                type="file"
                                id="fileBpjs"
                                class="form-control form-control-sm"
                                accept=".xlsx,.xls"
                            >
                            <div id="chipBpjs" class="mt-2 d-none"></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="smv-dropzone is-pdtt" id="dropBu">
                        <div>
                            <div class="fw-bold mb-1">
                                <i class="fa-solid fa-file-excel text-success me-1" aria-hidden="true"></i>
                                2. File Data Badan Usaha
                            </div>
                            <p class="small text-muted mb-2">
                                Kolom: NIK / Nomor Kartu, Nama Badan Usaha, Upah Sebenarnya per bulan (atau format lama Gapok + Tunj. Tetap) &middot;
                                <a href="<?= $e($url('/kepesertaan/panduan/template/bu')) ?>">Unduh template</a>
                            </p>
                        </div>
                        <div>
                            <label for="fileBu" class="visually-hidden">Pilih File Data Badan Usaha (.xlsx atau .xls)</label>
                            <input
                                type="file"
                                id="fileBu"
                                class="form-control form-control-sm"
                                accept=".xlsx,.xls"
                            >
                            <div id="chipBu" class="mt-2 d-none"></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-2 d-flex flex-column justify-content-end gap-2">
                    <div>
                        <label for="tahunProses" class="smv-label">Tahun Data</label>
                        <select id="tahunProses" class="form-select form-select-sm">
                            <?php foreach ($opsiTahun as $tahunOpt): ?>
                                <?php $y = (int) $tahunOpt; ?>
                                <option value="<?= $y ?>"<?= $y === $tahunPilih ? ' selected' : '' ?>><?= $y ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button id="btnProses" type="button" class="smv-btn smv-btn-primary w-100 justify-content-center py-2">
                        <i class="fa-solid fa-play" aria-hidden="true"></i>
                        <span>VLOOKUP</span>
                    </button>
                </div>
            </div>

            <div id="areaHasil" class="smv-pdtt-result-bar d-none">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="smv-badge smv-badge-success smv-pill-btn smv-num" id="txtBerhasil" title="Lihat daftar pekerja cocok">
                        0 Cocok
                    </button>
                    <button type="button" class="smv-badge smv-badge-danger smv-pill-btn smv-num" id="txtGagal" title="Lihat daftar pekerja gagal dicocokkan">
                        0 Gagal
                    </button>
                    <span class="small text-muted">Klik angka Cocok / Gagal, atau tombol Detail per bulan, untuk melihat rincian pekerja.</span>
                </div>
                <button type="button" id="btnUnduhDetail" class="smv-btn smv-btn-outline smv-btn-sm">
                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                    <span>Unduh Detail Orang per Orang</span>
                </button>
            </div>

            <div id="vlookupNotice" class="smv-alert smv-alert-warning mt-3 mb-0 d-none" role="status" aria-live="polite">
                <div class="smv-alert-body">
                    <i class="fa-solid fa-triangle-exclamation mt-1" aria-hidden="true"></i>
                    <div id="vlookupNoticeText" class="small"></div>
                </div>
                <button type="button" class="smv-alert-close" id="btnCloseNotice" aria-label="Tutup pemberitahuan">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- 2. Panel Detail Hasil VLOOKUP -->
    <div class="smv-card mb-4" id="detail">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-clipboard-list"></i></span>
                <span>Detail Hasil VLOOKUP (Daftar Pekerja)</span>
            </h2>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" id="btnUnduhDetailTop" class="smv-btn smv-btn-outline smv-btn-sm">
                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                    <span>Unduh Excel</span>
                </button>
                <button type="button" id="btnBersihkanHasil" class="smv-btn smv-btn-ghost smv-btn-sm">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    <span>Bersihkan</span>
                </button>
            </div>
        </div>

        <div class="smv-card-body pb-2">
            <div id="infoDetail" class="small text-muted">
                Belum ada hasil VLOOKUP pada sesi ini. Unggah dua file Excel di atas untuk memulai.
            </div>
        </div>

        <!-- Ringkasan per bulan -->
        <div class="smv-table-wrap">
            <table class="smv-table">
                <thead>
                    <tr>
                        <th class="smv-col-num">No</th>
                        <th>Bulan</th>
                        <th class="text-end">Cocok</th>
                        <th class="text-end">Gagal</th>
                        <th class="text-end">Iuran Tercatat</th>
                        <th class="text-center" style="width: 120px;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="tbBulan">
                    <tr>
                        <td colspan="6">
                            <div class="smv-empty py-4">
                                <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                <p class="mb-0">Belum ada hasil VLOOKUP.</p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="smv-card-body pb-3" id="daftarPekerja">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <strong>Daftar Pekerja:</strong>
                <span class="smv-badge smv-badge-info" id="labelBulan">Semua bulan</span>
                <button type="button" class="smv-btn smv-btn-ghost smv-btn-sm d-none" id="btnSemuaBulan">
                    <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                    <span>Tampilkan semua bulan</span>
                </button>
            </div>

            <div class="smv-tabs" role="tablist" aria-label="Kategori hasil pencocokan pekerja">
                <button
                    type="button"
                    id="tabCocok"
                    class="smv-tab is-active"
                    role="tab"
                    aria-selected="true"
                    aria-controls="wrapCocok"
                >
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <span>Cocok</span>
                    <span class="smv-badge smv-badge-success smv-num" id="nCocok">0</span>
                </button>
                <button
                    type="button"
                    id="tabGagal"
                    class="smv-tab is-danger"
                    role="tab"
                    aria-selected="false"
                    aria-controls="wrapGagal"
                >
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <span>Gagal</span>
                    <span class="smv-badge smv-badge-danger smv-num" id="nGagal">0</span>
                </button>
            </div>
        </div>

        <div class="smv-table-wrap smv-table-scroll-panel" id="wrapCocok" role="tabpanel" aria-labelledby="tabCocok">
            <table class="smv-table">
                <thead>
                    <tr>
                        <th class="smv-col-num">No</th>
                        <th>Bulan</th>
                        <th>NIK / No. Kartu</th>
                        <th>Nama</th>
                        <th class="text-end">
                            Upah Dilaporkan<br>
                            <span class="fw-normal text-muted">(Iuran &divide; <?= $e($tarifPersenLabel) ?>%)</span>
                        </th>
                        <th class="text-end">
                            Upah Sebenarnya<br>
                            <span class="fw-normal text-muted">(Gapok + Tunj. Tetap)</span>
                        </th>
                        <th class="text-end">
                            Upah Validasi<br>
                            <span class="fw-normal text-muted">(UMK / Maks)</span>
                        </th>
                        <th class="text-end">Selisih Upah</th>
                        <th class="text-end">Iuran Tercatat</th>
                        <th class="text-end">Iuran Seharusnya</th>
                        <th class="text-end">Selisih Iuran</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody id="tbCocok">
                    <tr>
                        <td colspan="12">
                            <div class="smv-empty py-4">
                                <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                <p class="mb-0">Belum ada data yang cocok.</p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="smv-table-wrap smv-table-scroll-panel d-none" id="wrapGagal" role="tabpanel" aria-labelledby="tabGagal">
            <table class="smv-table smv-table-rekap">
                <thead>
                    <tr>
                        <th rowspan="2" class="smv-col-num align-middle">No</th>
                        <th rowspan="2" class="align-middle">Bulan</th>
                        <th rowspan="2" class="align-middle">NIK</th>
                        <th rowspan="2" class="align-middle">Nomor Kartu</th>
                        <th rowspan="2" class="align-middle">Nama</th>
                        <th colspan="2" class="text-center smv-th-group">Kepesertaan</th>
                        <th rowspan="2" class="align-middle">Keterangan</th>
                        <th rowspan="2" class="text-end align-middle">Iuran Tercatat</th>
                        <th rowspan="2" class="text-end align-middle">Upah BU</th>
                    </tr>
                    <tr class="smv-th-sub">
                        <th class="text-center">BPJS</th>
                        <th class="text-center">BU</th>
                    </tr>
                </thead>
                <tbody id="tbGagal">
                    <tr>
                        <td colspan="10">
                            <div class="smv-empty py-4">
                                <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                <p class="mb-0">Belum ada hasil VLOOKUP.</p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Form POST tersembunyi untuk simpan ringkasan VLOOKUP multi-bulan ke BAR -->
    <form id="form-banyak" method="post" action="<?= $e($url('/kepesertaan/rekonsiliasi')) ?>" class="d-none">
        <?= $csrfField() ?>
        <input type="hidden" name="nama_bu_banyak" id="bNama" value="">
        <input type="hidden" name="tahun_banyak" id="bTahun" value="">
        <input type="hidden" name="data_bulan" id="bData" value="">
    </form>

    <!-- Form POST tersembunyi (_method=DELETE) untuk hapus 1 baris bulan BAR -->
    <form id="formHapusBar" method="post" action="" class="d-none">
        <?= $csrfField() ?>
        <input type="hidden" name="_method" value="DELETE">
        <input type="hidden" name="tahun" value="<?= $tahunPilih ?>">
    </form>

    <!-- 3. Tabel Berita Acara Rekonsiliasi (BAR) -->
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-table"></i></span>
                <span>Berita Acara Rekonsiliasi (BAR)</span>
                <span class="smv-badge smv-badge-success smv-num"><?= count($kelompok) ?> Perusahaan</span>
            </h2>
            <form method="get" action="<?= $e($url('/kepesertaan/rekonsiliasi')) ?>" class="d-flex align-items-center gap-2 m-0">
                <label for="tahunFilter" class="smv-label mb-0">Tahun</label>
                <select name="tahun" id="tahunFilter" class="form-select form-select-sm w-auto" data-smv-autosubmit="1">
                    <?php foreach ($opsiTahun as $tahunOpt): ?>
                        <?php $y = (int) $tahunOpt; ?>
                        <option value="<?= $y ?>"<?= $y === $tahunPilih ? ' selected' : '' ?>><?= $y ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript>
                    <button type="submit" class="smv-btn smv-btn-outline smv-btn-sm">Terapkan</button>
                </noscript>
            </form>
        </div>

        <div class="smv-table-wrap">
            <table class="smv-table smv-table-rekap">
                <thead>
                    <tr>
                        <th rowspan="2" class="smv-col-num align-middle">No</th>
                        <th rowspan="2" class="align-middle" style="min-width: 210px;">Badan Usaha</th>
                        <th colspan="3" class="text-center smv-th-group">Data BPJS</th>
                        <th colspan="3" class="text-center smv-th-group">Data BU</th>
                        <th colspan="4" class="text-center smv-th-group smv-th-total-col">Hasil Rekon</th>
                        <th rowspan="2" class="text-center align-middle" style="width: 150px;">Aksi</th>
                    </tr>
                    <tr class="smv-th-sub">
                        <th class="text-center">Jml Pkj</th>
                        <th class="text-end">Tagihan</th>
                        <th class="text-end">Dibayar</th>
                        <th class="text-center">Jml Pkj</th>
                        <th class="text-end">Tagihan</th>
                        <th class="text-end">Dibayar</th>
                        <th class="text-center">Jml Pkj</th>
                        <th class="text-end">Tagihan</th>
                        <th class="text-end">Koreksi</th>
                        <th class="text-end">Lebih/Kurang</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($kelompok === []): ?>
                        <tr>
                            <td colspan="13">
                                <div class="smv-empty py-4">
                                    <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                    <p class="fw-semibold mb-1">Belum ada data rekonsiliasi untuk tahun <?= $tahunPilih ?>.</p>
                                    <p class="small mb-0">Unggah File Master BPJS dan File Data Badan Usaha di atas lalu jalankan VLOOKUP.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $no = 1; ?>
                        <?php foreach ($kelompok as $kunci => $g): ?>
                            <tr>
                                <td class="smv-col-num"><?= $no++ ?></td>
                                <td class="fw-semibold text-dark text-nowrap"><?= $e((string) $g['nama']) ?></td>
                                <td class="text-center text-muted smv-vsep">-</td>
                                <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $g['tag_bpjs'])) ?></td>
                                <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $g['dib_bpjs'])) ?></td>
                                <td class="text-center text-muted smv-vsep">-</td>
                                <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $g['tag_bu'])) ?></td>
                                <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $g['dib_bu'])) ?></td>
                                <td class="text-center text-muted smv-vsep">-</td>
                                <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $g['tag_rek'])) ?></td>
                                <td class="text-end smv-num smv-delta is-info text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $g['koreksi'])) ?></td>
                                <td class="text-end smv-num smv-delta <?= !empty($g['selisih_negative']) ? 'is-neg' : 'is-pos' ?> text-nowrap">
                                    <?= $e(RekapPdtt::formatRupiah((string) $g['selisih'])) ?>
                                </td>
                                <td class="text-center text-nowrap">
                                    <button
                                        type="button"
                                        class="smv-btn smv-btn-outline smv-btn-sm btn-lihat-bulan"
                                        data-key="<?= $e((string) $kunci) ?>"
                                        title="Lihat rincian per bulan"
                                    >
                                        <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                                        <span>Lihat Bulan</span>
                                        <span class="smv-badge smv-badge-success smv-num"><?= (int) $g['n'] ?></span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if ($kelompok !== []): ?>
                    <tfoot>
                        <tr>
                            <td colspan="2" class="text-center">JUMLAH</td>
                            <td class="text-center">-</td>
                            <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $totals['tag_bpjs'])) ?></td>
                            <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $totals['dib_bpjs'])) ?></td>
                            <td class="text-center">-</td>
                            <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $totals['tag_bu'])) ?></td>
                            <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $totals['dib_bu'])) ?></td>
                            <td class="text-center">-</td>
                            <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $totals['tag_rek'])) ?></td>
                            <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $totals['koreksi'])) ?></td>
                            <td class="text-end smv-num text-nowrap"><?= $e(RekapPdtt::formatRupiah((string) $totals['selisih'])) ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<!-- Modal Rincian per Bulan (Jan–Des) -->
<div class="modal fade" id="modalBulanBar" tabindex="-1" aria-labelledby="judulBulanBar" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5 fw-bold" id="judulBulanBar">Rincian Bulan BAR</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-0">
                <div class="smv-table-wrap">
                    <table class="smv-table">
                        <thead>
                            <tr>
                                <th>Bulan</th>
                                <th class="text-center">Jml Pkj</th>
                                <th class="text-end">Tagihan BPJS</th>
                                <th class="text-end">Dibayar BPJS</th>
                                <th class="text-end">Tagihan BU</th>
                                <th class="text-end">Dibayar BU</th>
                                <th class="text-end">Tagihan Rekon</th>
                                <th class="text-end">Koreksi</th>
                                <th class="text-end">Lebih/Kurang</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="isiBulanBar"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="smv-btn smv-btn-ghost" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
