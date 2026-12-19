<?php
include "koneksi.php";
require_once __DIR__ . '/layout.php';


$link_dashboard = 'dashboard_kepesertaan.php';

// Aturan hitung iuran diatur admin di menu Pengaturan (portal admin), bukan di kode ini.
require_once dirname(__DIR__) . '/inc/pengaturan.php';
$aturan_iuran = pengaturan_aturan_iuran();
$batas_bawah_umk = $aturan_iuran['umk'];
$batas_atas_maks = $aturan_iuran['batas_atas'];
$persen_iuran = $aturan_iuran['tarif'];   // pecahan, mis. 5% = 0.05

// Aturan batas upah (UMK / maksimum) pada Tagihan BU: dipakai oleh input manual dan simpan banyak bulan
function terapkan_batas_upah(float $tagihan, int $jml): float {
    global $batas_bawah_umk, $batas_atas_maks, $persen_iuran;
    if ($tagihan > 0 && $jml > 0) {
        $estimasi_upah_pekerja = ($tagihan / $jml) / $persen_iuran;
        if ($estimasi_upah_pekerja < $batas_bawah_umk) return ($batas_bawah_umk * $persen_iuran) * $jml;
        elseif ($estimasi_upah_pekerja > $batas_atas_maks) return ($batas_atas_maks * $persen_iuran) * $jml;
    }
    return $tagihan;
}

// Simpan hasil VLOOKUP banyak bulan sekaligus: satu baris BAR per bulan (bulan yang sudah ada untuk perusahaan itu diperbarui)
if (isset($_POST['simpan_pdtt_banyak'])) {
    $bulan_sah = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $nama_bu = trim((string)($_POST['nama_bu_banyak'] ?? ''));
    $data_bulan = json_decode((string)($_POST['data_bulan'] ?? ''), true);
    $tahun_simpan = (int)($_POST['tahun_banyak'] ?? 0);
    $n_baru = 0; $n_ubah = 0; $hasil_pesan = 'banyak';
    if ($tahun_simpan < 2000 || $tahun_simpan > 2100 || $nama_bu === '' || mb_strlen($nama_bu) > 150 || !is_array($data_bulan) || count($data_bulan) < 1 || count($data_bulan) > 12) {
        $hasil_pesan = 'gagal';
    } else {
        try {
            $cek = mysqli_prepare($koneksi, 'SELECT id_rekap FROM rekap_pdtt_bu WHERE nama_badan_usaha = ? AND bulan = ? AND tahun = ? ORDER BY id_rekap LIMIT 1');
            $ins = mysqli_prepare($koneksi, 'INSERT INTO rekap_pdtt_bu (nama_badan_usaha, bulan, tahun, jml_pekerja_bpjs, tagihan_iuran_bpjs, iuran_dibayar_bpjs, jml_pekerja_bu, tagihan_iuran_bu, iuran_dibayar_bu, jml_pekerja_rekonsiliasi, tagihan_iuran_rekonsiliasi, koreksi_tagihan, selisih_kurang_lebih) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $upd = mysqli_prepare($koneksi, 'UPDATE rekap_pdtt_bu SET jml_pekerja_bpjs=?, tagihan_iuran_bpjs=?, iuran_dibayar_bpjs=?, jml_pekerja_bu=?, tagihan_iuran_bu=?, iuran_dibayar_bu=?, jml_pekerja_rekonsiliasi=?, tagihan_iuran_rekonsiliasi=?, koreksi_tagihan=?, selisih_kurang_lebih=?, waktu_simpan=CURRENT_TIMESTAMP WHERE id_rekap=?');
            foreach ($data_bulan as $b) {
                $bln = (string)($b['bulan'] ?? '');
                if (!in_array($bln, $bulan_sah, true)) continue;
                $jml = max(0, (int)($b['jml'] ?? 0));
                $tag_bpjs = max(0.0, (float)($b['tag_bpjs'] ?? 0)); $dib_bpjs = max(0.0, (float)($b['dib_bpjs'] ?? 0));
                $tag_bu = terapkan_batas_upah(max(0.0, (float)($b['tag_bu'] ?? 0)), $jml); $dib_bu = max(0.0, (float)($b['dib_bu'] ?? 0));
                $kor = $tag_bu - $dib_bu;
                mysqli_stmt_bind_param($cek, 'ssi', $nama_bu, $bln, $tahun_simpan); mysqli_stmt_execute($cek); mysqli_stmt_store_result($cek);
                mysqli_stmt_bind_result($cek, $id_ada);
                if (mysqli_stmt_fetch($cek)) {
                    mysqli_stmt_bind_param($upd, 'iddiddidddi', $jml, $tag_bpjs, $dib_bpjs, $jml, $tag_bu, $dib_bu, $jml, $tag_bu, $kor, $kor, $id_ada);
                    mysqli_stmt_execute($upd); $n_ubah++;
                } else {
                    mysqli_stmt_bind_param($ins, 'ssiiddiddiddd', $nama_bu, $bln, $tahun_simpan, $jml, $tag_bpjs, $dib_bpjs, $jml, $tag_bu, $dib_bu, $jml, $tag_bu, $kor, $kor);
                    mysqli_stmt_execute($ins); $n_baru++;
                }
                mysqli_stmt_free_result($cek);
            }
        } catch (Throwable $ex) { $hasil_pesan = 'gagal'; }
    }
    header("Location: rekap_pdtt.php?pesan=$hasil_pesan&baru=$n_baru&ubah=$n_ubah&tahun=" . ($tahun_simpan ?: date('Y')));
    exit;
}

// Hapus satu baris BAR (salah input / data uji)
if (isset($_POST['hapus_rekap'])) {
    $id_rekap = intval($_POST['hapus_rekap']);
    mysqli_query($koneksi, "DELETE FROM rekap_pdtt_bu WHERE id_rekap = $id_rekap");
    header("Location: rekap_pdtt.php?pesan=dihapus");
    exit;
}

$tahun_pilih = kp_tahun_pilih();
$data_pdtt = mysqli_query($koneksi, "SELECT * FROM rekap_pdtt_bu WHERE tahun = $tahun_pilih ORDER BY FIELD(bulan, 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember')");
?>
<?php
$opsi_tahun = '';
foreach (kp_daftar_tahun($koneksi) as $y) $opsi_tahun .= '<option value="' . $y . '"' . ($y === $tahun_pilih ? ' selected' : '') . '>' . $y . '</option>';
kp_head('Rekonsiliasi PDTT Badan Usaha', 'rekon', <<<'HEAD'
    <!-- Library untuk VLOOKUP Excel Massal -->
    <script src="https://cdn.sheetjs.com/xlsx-0.20.0/package/dist/xlsx.full.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.3.0/exceljs.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/FileSaver.js/2.0.5/FileSaver.min.js"></script>
HEAD);
kp_pagehead(
    'Rekonsiliasi PDTT Badan Usaha',
    'Cocokkan data NIK secara massal, hitung selisih iuran, dan simpan ke Berita Acara Rekonsiliasi.',
    ['Data Badan Usaha' => '', 'Form Rekonsiliasi (PDTT)' => ''],
    '<a href="panduan.php" class="btn btn-ghost"><i class="fas fa-circle-question"></i> Panduan</a>'
  . '<form action="cetak_excel_pdtt.php" method="get" target="_blank" class="d-flex gap-2 align-items-center m-0"><label class="visually-hidden" for="tahunCetak">Tahun BAR</label><select name="tahun" id="tahunCetak" class="form-select" style="width:auto;padding-right:2.4rem" title="Tahun yang dicantumkan di BAR">' . $opsi_tahun . '</select><button class="btn btn-kp"><i class="fas fa-file-excel"></i> Cetak ke Excel</button></form>'
);
$pesan_ok = ['dihapus' => 'dihapus dari Berita Acara Rekonsiliasi'];
?>
<?php if (($_GET['pesan'] ?? '') === 'banyak'): $nb = (int)($_GET['baru'] ?? 0); $nu = (int)($_GET['ubah'] ?? 0); ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fas fa-check-circle"></i>
        <div><strong>Berhasil!</strong> Hasil VLOOKUP disimpan ke Berita Acara Rekonsiliasi: <?= $nb; ?> bulan ditambahkan<?= $nu > 0 ? ', ' . $nu . ' bulan diperbarui (sudah ada sebelumnya)' : ''; ?>.</div>
        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
<?php elseif (($_GET['pesan'] ?? '') === 'gagal'): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fas fa-circle-exclamation"></i>
        <div><strong>Data tidak tersimpan.</strong> Nama Badan Usaha atau data bulan tidak valid. Ulangi VLOOKUP.</div>
        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
<?php elseif (isset($_GET['pesan'], $pesan_ok[$_GET['pesan']])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fas fa-check-circle"></i>
        <div><strong>Berhasil!</strong> Data rekonsiliasi telah <?= e($pesan_ok[$_GET['pesan']]); ?>.</div>
        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
<?php endif; ?>

<!-- 1. AREA PENCARIAN MASSAL (VLOOKUP) -->
<div class="kp-card">
    <div class="kp-card-head">
        <h2><span class="kp-chip"><i class="fas fa-sync-alt"></i></span> Proses Pencocokan NIK Massal</h2>
        <small>Unggah dua file Excel. Sistem membaca semua bulan yang ada, mencocokkan NIK, lalu menyimpan satu baris BAR per bulan.</small>
    </div>
    <div class="kp-card-body">
        <div class="row g-3 align-items-stretch">
            <div class="col-lg-5">
                <div class="kp-drop">
                    <div class="kp-drop-title"><i class="fas fa-file-excel"></i> 1. File Master BPJS</div>
                    <small>Kolom: NIK / Nomor Kartu, Nama, Bulan, Total Iuran &middot; <a href="#" onclick="kpUnduhTemplate('bpjs'); return false;">Unduh template</a></small>
                    <input type="file" id="fileBpjs" class="form-control form-control-sm" accept=".xlsx, .xls" aria-label="File Master BPJS">
                </div>
            </div>
            <div class="col-lg-5">
                <div class="kp-drop">
                    <div class="kp-drop-title"><i class="fas fa-file-excel"></i> 2. File Data Badan Usaha</div>
                    <small>Kolom: NIK / Nomor Kartu, Nama, Nama Badan Usaha, Upah Sebenarnya (Gapok + Tunj. Tetap) per bulan &middot; <a href="#" onclick="kpUnduhTemplate('bu'); return false;">Unduh template</a></small>
                    <input type="file" id="fileBu" class="form-control form-control-sm" accept=".xlsx, .xls" aria-label="File Data BU">
                </div>
            </div>
            <div class="col-lg-2 d-flex flex-column justify-content-end gap-2">
                <div>
                    <label for="tahunProses" class="form-label small fw-semibold mb-1">Tahun data</label>
                    <select id="tahunProses" class="form-select form-select-sm"><?= $opsi_tahun; ?></select>
                </div>
                <button id="btnProses" type="button" class="btn btn-accent w-100 py-2" onclick="prosesVlookup()">
                    <i class="fas fa-play"></i> VLOOKUP
                </button>
            </div>
        </div>

        <div id="areaHasil" class="d-none kp-result">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" class="kp-pill green kp-pill-btn" id="txtBerhasil" onclick="tampilDetail('cocok')" title="Lihat daftar yang cocok">0 Cocok</button>
                <button type="button" class="kp-pill red kp-pill-btn" id="txtGagal" onclick="tampilDetail('gagal')" title="Lihat daftar yang gagal">0 Gagal</button>
                <span class="text-muted ms-1" style="font-size:12.5px;">Klik angka Cocok / Gagal, atau tombol Detail per bulan, untuk melihat daftar pekerjanya.</span>
            </div>
            <button type="button" class="btn btn-kp-outline btn-sm" onclick="downloadHasilExcel()">
                <i class="fas fa-download"></i> Unduh Detail Orang per Orang
            </button>
        </div>
    </div>
</div>

<!-- DETAIL HASIL VLOOKUP (Daftar Pekerja: cocok & gagal) -->
<div class="kp-card" id="detail">
    <div class="kp-card-head">
        <h2><span class="kp-chip"><i class="fas fa-clipboard-list"></i></span> Detail Hasil VLOOKUP (Daftar Pekerja)</h2>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-kp-outline btn-sm" onclick="downloadHasilExcel()"><i class="fas fa-download"></i> Unduh Excel</button>
            <button type="button" class="btn btn-ghost btn-sm" onclick="bersihkanHasil()"><i class="fas fa-xmark"></i> Bersihkan</button>
        </div>
    </div>
    <div class="px-4 pt-3 pb-2"><div id="infoDetail" class="kp-sub-text">Belum ada hasil VLOOKUP pada sesi ini. Unggah dua file Excel di atas untuk memulai.</div></div>
    <!-- Ringkasan per bulan: tombol Detail menampilkan pekerja bulan tersebut -->
    <div class="kp-table-wrap" style="max-height:none">
        <table class="kp-table">
            <thead><tr>
                <th class="idx">No</th><th>Bulan</th><th class="num">Cocok</th><th class="num">Gagal</th>
                <th class="num">Iuran Tercatat</th><th class="ctr aksi" style="width:120px">Aksi</th>
            </tr></thead>
            <tbody id="tbBulan"></tbody>
        </table>
    </div>
    <div class="px-4 pt-4" id="daftarPekerja">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <strong>Daftar pekerja:</strong> <span class="kp-badge ok" id="labelBulan">Semua bulan</span>
            <button type="button" class="btn btn-ghost btn-sm d-none" id="btnSemuaBulan" onclick="pilihBulan('')"><i class="fas fa-layer-group"></i> Tampilkan semua bulan</button>
        </div>
        <div class="kp-tabs">
            <button type="button" id="tabCocok" class="active" onclick="tampilDetail('cocok')"><i class="fas fa-check-circle"></i> Cocok <span class="n" id="nCocok">0</span></button>
            <button type="button" id="tabGagal" class="gagal" onclick="tampilDetail('gagal')"><i class="fas fa-triangle-exclamation"></i> Gagal <span class="n" id="nGagal">0</span></button>
        </div>
    </div>
    <div class="kp-table-wrap" id="wrapCocok" style="max-height:55vh">
        <table class="kp-table">
            <thead><tr>
                <th class="idx">No</th><th>Bulan</th><th>NIK</th><th>Nama</th>
                <th class="num">Upah Dilaporkan<br><span class="fw-normal text-muted">(Iuran &divide; 5%)</span></th>
                <th class="num">Upah Sebenarnya<br><span class="fw-normal text-muted">(Gapok + Tunj. Tetap)</span></th>
                <th class="num">Upah Validasi<br><span class="fw-normal text-muted">(UMK / Maks)</span></th>
                <th class="num">Selisih Upah</th><th class="num">Iuran Tercatat</th><th class="num">Iuran Seharusnya</th><th class="num">Selisih Iuran</th><th>Catatan</th>
            </tr></thead>
            <tbody id="tbCocok"></tbody>
        </table>
    </div>
    <div class="kp-table-wrap d-none" id="wrapGagal" style="max-height:55vh">
        <table class="kp-table">
            <thead>
                <tr class="grp"><th rowspan="2" class="idx">No</th><th rowspan="2">Bulan</th><th rowspan="2">NIK</th><th rowspan="2">Nomor Kartu</th><th rowspan="2">Nama</th><th colspan="2" class="vsep">Kepesertaan</th><th rowspan="2" class="vsep">Keterangan</th><th rowspan="2" class="num">Iuran Tercatat</th><th rowspan="2" class="num">Upah BU</th></tr>
                <tr class="sub"><th class="vsep ctr">BPJS</th><th class="ctr">BU</th></tr>
            </thead>
            <tbody id="tbGagal"></tbody>
        </table>
    </div>
</div>

<!-- Penyimpanan hasil VLOOKUP banyak bulan (dikirim otomatis oleh JavaScript) -->
<form id="form-banyak" method="POST" class="d-none"><?= csrf_field() ?>
    <input type="hidden" name="simpan_pdtt_banyak" value="1">
    <input type="hidden" name="nama_bu_banyak" id="bNama" value="">
    <input type="hidden" name="tahun_banyak" id="bTahun" value="">
    <input type="hidden" name="data_bulan" id="bData" value="">
</form>

<!-- 2. TABEL HASIL (DATABASE) -->
<div class="kp-card">
    <div class="kp-card-head">
        <h2><span class="kp-chip"><i class="fas fa-table"></i></span> Berita Acara Rekonsiliasi (BAR)</h2>
        <form method="get" class="d-flex align-items-center gap-2 m-0">
            <label for="tahunFilter" class="small text-muted mb-0">Tahun</label>
            <select name="tahun" id="tahunFilter" class="form-select form-select-sm" style="width:auto;padding-right:2.4rem" onchange="this.form.submit()"><?= $opsi_tahun; ?></select>
        </form>
    </div>
    <div class="kp-table-wrap">
        <table class="kp-table">
            <thead>
                <tr class="grp">
                    <th rowspan="2" class="idx align-middle">No</th>
                    <th rowspan="2" class="align-middle">Badan Usaha</th>
                    <th colspan="3" class="g-bpjs vsep">Data BPJS</th>
                    <th colspan="3" class="g-bu vsep">Data BU</th>
                    <th colspan="4" class="g-rekon vsep">Hasil Rekon</th>
                    <th rowspan="2" class="ctr align-middle aksi">Aksi</th>
                </tr>
                <tr class="sub">
                    <th class="g-bpjs vsep ctr">Jml Pkj</th><th class="g-bpjs num">Tagihan</th><th class="g-bpjs num">Dibayar</th>
                    <th class="g-bu vsep ctr">Jml Pkj</th><th class="g-bu num">Tagihan</th><th class="g-bu num">Dibayar</th>
                    <th class="g-rekon vsep ctr">Jml Pkj</th><th class="g-rekon num">Tagihan</th><th class="g-rekon num">Koreksi</th><th class="g-rekon num">Lebih/Kurang</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Satukan baris per badan usaha (semua bulan dalam tahun terpilih); bulan dilihat lewat tombol aksi
                $kelompok = []; $detail_bulan = [];
                while ($row = mysqli_fetch_assoc($data_pdtt)) {
                    $kunci = mb_strtolower(trim($row['nama_badan_usaha']));
                    if (!isset($kelompok[$kunci])) {
                        $kelompok[$kunci] = ['nama' => trim($row['nama_badan_usaha']), 'n' => 0, 'tag_bpjs' => 0, 'dib_bpjs' => 0, 'tag_bu' => 0, 'dib_bu' => 0, 'tag_rek' => 0, 'koreksi' => 0, 'selisih' => 0];
                        $detail_bulan[$kunci] = [];
                    }
                    $g =& $kelompok[$kunci];
                    $g['n']++;
                    $g['tag_bpjs'] += $row['tagihan_iuran_bpjs'];  $g['dib_bpjs'] += $row['iuran_dibayar_bpjs'];
                    $g['tag_bu']   += $row['tagihan_iuran_bu'];    $g['dib_bu']   += $row['iuran_dibayar_bu'];
                    $g['tag_rek']  += $row['tagihan_iuran_rekonsiliasi'];
                    $g['koreksi']  += $row['koreksi_tagihan'];     $g['selisih']  += $row['selisih_kurang_lebih'];
                    unset($g);
                    $detail_bulan[$kunci][] = [
                        'id' => (int)$row['id_rekap'], 'bulan' => $row['bulan'], 'jml' => (int)$row['jml_pekerja_rekonsiliasi'],
                        'tag_bpjs' => (float)$row['tagihan_iuran_bpjs'], 'dib_bpjs' => (float)$row['iuran_dibayar_bpjs'],
                        'tag_bu' => (float)$row['tagihan_iuran_bu'], 'dib_bu' => (float)$row['iuran_dibayar_bu'],
                        'tag_rek' => (float)$row['tagihan_iuran_rekonsiliasi'], 'koreksi' => (float)$row['koreksi_tagihan'], 'selisih' => (float)$row['selisih_kurang_lebih'],
                    ];
                }
                $no = 1;
                $jml = ['tag_bpjs'=>0,'dib_bpjs'=>0,'tag_bu'=>0,'dib_bu'=>0,'tag_rek'=>0,'koreksi'=>0,'selisih'=>0];
                if (count($kelompok) === 0) {
                    echo "<tr><td colspan='13'><div class='kp-empty'><i class='fas fa-folder-open'></i>Belum ada data rekonsiliasi untuk tahun " . $tahun_pilih . ".<br>Isi formulir di atas atau jalankan VLOOKUP massal.</div></td></tr>";
                }
                foreach ($kelompok as $kunci => $g):
                    foreach (['tag_bpjs','dib_bpjs','tag_bu','dib_bu','tag_rek','koreksi','selisih'] as $k) $jml[$k] += $g[$k];
                ?>
                <tr>
                    <td class="idx"><?= $no++; ?></td>
                    <td class="kp-name nowrap"><?= e($g['nama']); ?></td>
                    <td class="ctr vsep">-</td>
                    <td class="num">Rp <?= number_format($g['tag_bpjs'], 0, ',', '.'); ?></td>
                    <td class="num">Rp <?= number_format($g['dib_bpjs'], 0, ',', '.'); ?></td>
                    <td class="ctr vsep">-</td>
                    <td class="num">Rp <?= number_format($g['tag_bu'], 0, ',', '.'); ?></td>
                    <td class="num">Rp <?= number_format($g['dib_bu'], 0, ',', '.'); ?></td>
                    <td class="ctr vsep">-</td>
                    <td class="num">Rp <?= number_format($g['tag_rek'], 0, ',', '.'); ?></td>
                    <td class="num kp-delta info">Rp <?= number_format($g['koreksi'], 0, ',', '.'); ?></td>
                    <td class="num kp-delta <?= ($g['selisih'] < 0) ? 'neg' : 'pos'; ?>">Rp <?= number_format($g['selisih'], 0, ',', '.'); ?></td>
                    <td class="ctr aksi">
                        <button type="button" class="btn btn-kp-outline btn-sm btn-lihat-bulan" data-key="<?= e($kunci); ?>" title="Lihat rincian per bulan">
                            <i class="fas fa-calendar-days"></i> Lihat Bulan <span class="kp-badge ok"><?= (int)$g['n']; ?></span>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if ($no > 1): ?>
            <tfoot>
                <tr>
                    <td colspan="2" class="ctr">JUMLAH</td>
                    <td class="ctr vsep">-</td>
                    <td class="num">Rp <?= number_format($jml['tag_bpjs'], 0, ',', '.'); ?></td>
                    <td class="num">Rp <?= number_format($jml['dib_bpjs'], 0, ',', '.'); ?></td>
                    <td class="ctr vsep">-</td>
                    <td class="num">Rp <?= number_format($jml['tag_bu'], 0, ',', '.'); ?></td>
                    <td class="num">Rp <?= number_format($jml['dib_bu'], 0, ',', '.'); ?></td>
                    <td class="ctr vsep">-</td>
                    <td class="num">Rp <?= number_format($jml['tag_rek'], 0, ',', '.'); ?></td>
                    <td class="num">Rp <?= number_format($jml['koreksi'], 0, ',', '.'); ?></td>
                    <td class="num">Rp <?= number_format($jml['selisih'], 0, ',', '.'); ?></td>
                    <td></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<!-- Rincian per bulan untuk satu badan usaha -->
<script>
window.KP_ATURAN = { umk: <?= (int)$batas_bawah_umk ?>, batasAtas: <?= (int)$batas_atas_maks ?>, tarif: <?= pengaturan_tarif_js() ?> };   // dari menu Pengaturan (portal admin)
window.BAR_DETAIL = <?= json_encode(['tahun' => $tahun_pilih, 'nama' => array_map(function ($g) { return $g['nama']; }, $kelompok), 'bulan' => $detail_bulan], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
</script>
<div class="modal fade" id="modalBulanBar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><span id="judulBulanBar"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-0">
                <div class="kp-table-wrap" style="max-height:none">
                    <table class="kp-table">
                        <thead>
                            <tr>
                                <th>Bulan</th><th class="ctr">Jml Pkj</th>
                                <th class="num">Tagihan BPJS</th><th class="num">Dibayar BPJS</th>
                                <th class="num">Tagihan BU</th><th class="num">Dibayar BU</th>
                                <th class="num">Tagihan Rekon</th><th class="num">Koreksi</th><th class="num">Lebih/Kurang</th>
                                <th class="ctr aksi">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="isiBulanBar"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Konfirmasi hapus baris BAR -->
<div class="modal fade" id="modalHapusRekap" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
        <form method="post" class="modal-content"><?= csrf_field() ?>
            <div class="modal-body text-center p-4">
                <div class="kp-modal-ico"><i class="fas fa-trash"></i></div>
                <h5 class="fw-bold mb-2">Hapus baris rekonsiliasi?</h5>
                <p class="text-muted mb-0">Anda akan menghapus data <strong id="namaHapusRekap"></strong> bulan <strong id="bulanHapusRekap"></strong> dari BAR. Tindakan ini tidak dapat dibatalkan.</p>
                <input type="hidden" name="hapus_rekap" id="idHapusRekap" value="">
            </div>
            <div class="modal-footer border-0 justify-content-center pt-0 pb-4 gap-2">
                <button type="button" class="btn btn-ghost px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger px-4"><i class="fas fa-trash"></i> Ya, Hapus</button>
            </div>
        </form>
    </div>
</div>

<?php
kp_foot(<<<'JS'
<script>
        // Aturan hitung dibaca dari window.KP_ATURAN (diisi PHP dari menu Pengaturan di portal admin)
        const BATAS_UMK = window.KP_ATURAN.umk;
        const BATAS_ATAS = window.KP_ATURAN.batasAtas;
        const TARIF_IURAN = window.KP_ATURAN.tarif;
        const KUNCI_STATE = 'kpVlookupTerakhir';
        const MAKS_BARIS_TAMPIL = 500;
        const NAMA_BULAN = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        let hasilRekon = []; let dataGagal = []; let ringkasan = []; let infoProses = null; let bulanAktif = '';

        const rp = n => 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
        const esc = v => String(v === undefined || v === null ? '' : v).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const teks = v => (v === undefined || v === null) ? '' : String(v).trim().toLowerCase();
        // NIK / nomor kartu: buang spasi dan tanda petik agar cocok antar file
        const bersihkanKunci = v => (v === undefined || v === null) ? '' : String(v).replace(/[\s']/g, '');
        const nikLengkap = n => /^\d{16}$/.test(n || '');
        // Angka: terima 1500000, "1.500.000", "Rp 1.500.000", "1.500.000,50"
        function angka(v) {
            if (typeof v === 'number') return v;
            if (v === undefined || v === null || v === '') return 0;
            let t = String(v).replace(/[^0-9,.\-]/g, '');
            if (t.includes('.') && t.includes(',')) t = t.replace(/\./g, '').replace(',', '.');
            else if (/^-?\d{1,3}(\.\d{3})+$/.test(t)) t = t.replace(/\./g, '');
            else t = t.replace(',', '.');
            return parseFloat(t) || 0;
        }

        // Mengubah isi sel "Bulan" (nama, singkatan, angka 1-12, atau tanggal Excel) menjadi nama bulan
        function normalisasiBulan(nilai) {
            if (nilai === undefined || nilai === null || nilai === '') return '';
            if (nilai instanceof Date) return NAMA_BULAN[nilai.getMonth()];
            if (typeof nilai === 'number') {
                if (nilai >= 1 && nilai <= 12) return NAMA_BULAN[Math.floor(nilai) - 1];
                if (nilai < 20000) return '';
                const d = XLSX.SSF.parse_date_code(nilai);
                return (d && d.m >= 1 && d.m <= 12) ? NAMA_BULAN[d.m - 1] : '';
            }
            const s = String(nilai).trim().toLowerCase();
            if (/^\d{1,2}$/.test(s)) { const n = parseInt(s, 10); return (n >= 1 && n <= 12) ? NAMA_BULAN[n - 1] : ''; }
            const penuh = ['januari','februari','maret','april','mei','juni','juli','agustus','september','oktober','november','desember'];
            const inggris = ['january','february','march','april','may','june','july','august','september','october','november','december'];
            for (let i = 0; i < 12; i++) if (s.includes(penuh[i]) || s.includes(inggris[i])) return NAMA_BULAN[i];
            const singkat = [['jan'],['feb','peb'],['mar'],['apr'],['mei','may'],['jun'],['jul'],['agu','agt','aug'],['sep'],['okt','oct'],['nov','nop'],['des','dec']];
            for (let i = 0; i < 12; i++) if (singkat[i].some(k => new RegExp('(^|[^a-z])' + k).test(s))) return NAMA_BULAN[i];
            return '';
        }

        // ---------- Membaca file ----------
        // Baris judul dicari otomatis (boleh ada judul besar / nama bulan di atasnya); baris nomor kolom (1, 2, 3 ...) dilewati
        function cariBarisHeader(data) {
            for (let i = 0; i < Math.min(data.length, 15); i++) {
                const r = (data[i] || []).map(teks);
                if (r.filter(x => x !== '').length >= 2 && r.some(x => x.includes('nik') || x.includes('kartu'))) return i;
            }
            return -1;
        }
        function awalData(data, hr) {
            let mulai = hr + 1;
            const nomor = (data[mulai] || []).filter(x => x !== undefined && x !== null && String(x).trim() !== '');
            if (nomor.length > 0 && nomor.every(x => /^\d{1,3}$/.test(String(x).trim()))) mulai++;
            return mulai;
        }

        // File BPJS: satu baris per pekerja per bulan (kolom Bulan wajib ada)
        function bacaBpjs(data) {
            const hr = cariBarisHeader(data);
            if (hr < 0) throw new Error('KP:Baris judul kolom tidak ditemukan di File BPJS.\nPastikan ada kolom NIK atau Nomor Kartu.');
            const h = (data[hr] || []).map(teks);
            const iNik = h.findIndex(x => x.includes('nik')), iKartu = h.findIndex(x => x.includes('kartu'));
            const iNama = h.findIndex(x => x.includes('nama')), iIuran = h.findIndex(x => x.includes('iuran'));
            const iBulan = h.findIndex(x => x.includes('bulan') || x.includes('periode'));
            if (iIuran < 0) throw new Error('KP:Kolom "Total Iuran" tidak ditemukan di File BPJS.');
            if (iBulan < 0) throw new Error('KP:Kolom "Bulan" tidak ditemukan di File BPJS.\nGunakan template File BPJS terbaru (tombol Unduh template): tiap baris pekerja memuat bulannya.');
            const rekap = {}; let tanpaBulan = 0;
            for (let i = awalData(data, hr); i < data.length; i++) {
                const row = data[i] || [];
                const nik = iNik >= 0 ? bersihkanKunci(row[iNik]) : '', kartu = iKartu >= 0 ? bersihkanKunci(row[iKartu]) : '';
                if (!nik && !kartu) continue;
                const bulan = normalisasiBulan(row[iBulan]);
                if (!bulan) { tanpaBulan++; continue; }
                (rekap[bulan] = rekap[bulan] || []).push({ nik: nik, kartu: kartu, nama: (iNama >= 0 && row[iNama]) ? String(row[iNama]).trim() : '', iuran: angka(row[iIuran]) });
            }
            return { rekap: rekap, tanpaBulan: tanpaBulan };
        }

        // File BU: bulan menyamping, tiap bulan satu kolom "Upah Sebenarnya (Gapok + Tunj. Tetap)"; hanya bulan yang berisi data yang dibaca
        function bacaBu(data) {
            const hr = cariBarisHeader(data);
            if (hr < 0) throw new Error('KP:Baris judul kolom tidak ditemukan di File BU.\nPastikan ada kolom NIK atau Nomor Kartu.');
            const h = (data[hr] || []).map(teks);
            const iNik = h.findIndex(x => x.includes('nik')), iKartu = h.findIndex(x => x.includes('kartu'));
            const iPerusahaan = h.findIndex(x => x.includes('perusahaan') || x.includes('badan usaha'));
            const iNama = h.findIndex(x => x.includes('nama') && !x.includes('badan usaha') && !x.includes('perusahaan'));
            const iGaji = h.findIndex(x => x.includes('gaji'));
            const modeLama = iGaji >= 0;   // format lama: Gaji Pokok + Tunjangan Tetap terpisah
            let iTunj = -1, iBulanLama = -1; const kolom = [];
            if (modeLama) {
                iTunj = h.findIndex(x => x.includes('tunjangan') && x.includes('tetap') && !x.includes('tidak') && !x.includes('non'));
                if (iTunj < 0) iTunj = h.findIndex(x => x.includes('tunjangan') && !x.includes('tidak') && !x.includes('non'));
                iBulanLama = h.findIndex(x => x.includes('bulan') || x.includes('periode'));
                if (iBulanLama < 0) throw new Error('KP:Kolom "Bulan" tidak ditemukan di File BU (format lama).\nGunakan template File BU terbaru (tombol Unduh template): bulan disusun menyamping.');
            } else {
                const barisBulan = hr > 0 ? (data[hr - 1] || []) : [];
                let terakhir = ''; const sudah = new Set();
                for (let j = 0; j < h.length; j++) {
                    const sel = barisBulan[j];
                    if (typeof sel === 'string' && sel.trim() !== '') terakhir = sel;   // sel bulan yang digabung hanya terisi di kolom pertama
                    else if (typeof sel === 'number' && sel >= 20000) terakhir = sel;   // Excel kadang mengubah "JANUARI 2027" menjadi sel tanggal
                    if (!h[j].includes('upah')) continue;
                    const hj = data[hr][j];
                    const b = normalisasiBulan(terakhir) || (typeof hj === 'string' ? normalisasiBulan(hj) : '');
                    if (b && !sudah.has(b)) { sudah.add(b); kolom.push({ col: j, bulan: b }); }
                }
                if (kolom.length === 0) throw new Error('KP:Kolom "Upah Sebenarnya" per bulan tidak ditemukan di File BU.\nGunakan template File BU (tombol Unduh template): nama bulan di baris atas, kolom Upah Sebenarnya di bawahnya.');
            }
            if (iNik < 0 && iKartu < 0) throw new Error('KP:Kolom NIK atau Nomor Kartu tidak ditemukan di File BU.');
            const rekap = {}; const namaBU = [];
            for (let i = awalData(data, hr); i < data.length; i++) {
                const row = data[i] || [];
                const nik = iNik >= 0 ? bersihkanKunci(row[iNik]) : '', kartu = iKartu >= 0 ? bersihkanKunci(row[iKartu]) : '';
                if (!nik && !kartu) continue;
                if (iPerusahaan >= 0 && row[iPerusahaan]) { const n = String(row[iPerusahaan]).trim(); if (n && !namaBU.includes(n)) namaBU.push(n); }
                const nama = (iNama >= 0 && row[iNama]) ? String(row[iNama]).trim() : '';
                if (modeLama) {
                    const bulan = normalisasiBulan(row[iBulanLama]);
                    if (!bulan) continue;
                    (rekap[bulan] = rekap[bulan] || []).push({ nik: nik, kartu: kartu, nama: nama, upah: angka(row[iGaji]) + (iTunj >= 0 ? angka(row[iTunj]) : 0) });
                } else {
                    kolom.forEach(k => {
                        const sel = row[k.col];
                        if (sel === undefined || sel === null || String(sel).trim() === '') return;   // kosong = tidak bekerja / tidak dilaporkan bulan itu
                        (rekap[k.bulan] = rekap[k.bulan] || []).push({ nik: nik, kartu: kartu, nama: nama, upah: angka(sel) });
                    });
                }
            }
            return { rekap: rekap, namaBU: namaBU };
        }

        // Pencocokan satu bulan: NIK dulu, bila tidak cocok dicoba Nomor Kartu. Nama TIDAK dipakai untuk mencocokkan.
        function cocokkan(listBpjs, listBu) {
            const idxNik = new Map(), idxKartu = new Map();
            listBu.forEach((r, i) => { if (r.nik && !idxNik.has(r.nik)) idxNik.set(r.nik, i); if (r.kartu && !idxKartu.has(r.kartu)) idxKartu.set(r.kartu, i); });
            const dipakai = new Set(); const pasangan = []; const bpjsSisa = [];
            listBpjs.forEach(b => {
                let i;
                if (b.nik && idxNik.has(b.nik) && !dipakai.has(idxNik.get(b.nik))) i = idxNik.get(b.nik);
                else if (b.kartu && idxKartu.has(b.kartu) && !dipakai.has(idxKartu.get(b.kartu))) i = idxKartu.get(b.kartu);
                if (i !== undefined) { dipakai.add(i); pasangan.push([b, listBu[i]]); } else bpjsSisa.push(b);
            });
            return { pasangan: pasangan, bpjsSisa: bpjsSisa, buSisa: listBu.filter((_, i) => !dipakai.has(i)) };
        }
        // Keterangan data gagal
        function ketGagal(nik, sisi) {
            if (!nikLengkap(nik)) return 'NIK tidak lengkap';
            return sisi === 'bpjs' ? '' : 'Belum didaftarkan di BPJS';   // ada di BPJS tetapi tidak di BU: penyebab belum pasti, tidak diberi keterangan
        }

        async function prosesVlookup() {
            const fileBpjs = document.getElementById('fileBpjs').files[0];
            const fileBu = document.getElementById('fileBu').files[0];
            if (!fileBpjs || !fileBu) { alert("Harap pilih File BPJS dan File BU terlebih dahulu."); return; }

            try {
                const dataBpjs = await bacaExcel(fileBpjs);
                const dataBu = await bacaExcel(fileBu);
                const bpjs = bacaBpjs(dataBpjs);
                const bu = bacaBu(dataBu);

                const bulanBpjs = NAMA_BULAN.filter(b => bpjs.rekap[b]);
                const bulanBu = NAMA_BULAN.filter(b => bu.rekap[b]);
                const bulanProses = NAMA_BULAN.filter(b => bpjs.rekap[b] && bu.rekap[b]);
                if (bulanProses.length === 0) throw new Error('KP:Tidak ada bulan yang sama di kedua file.\nBulan di File BPJS: ' + (bulanBpjs.join(', ') || '-') + '\nBulan di File BU: ' + (bulanBu.join(', ') || '-') + '\nPastikan kolom Bulan di File BPJS dan nama bulan di File BU sesuai.');
                const dilewati = bulanBpjs.filter(b => !bu.rekap[b]).map(b => b + ' (hanya ada di File BPJS)').concat(bulanBu.filter(b => !bpjs.rekap[b]).map(b => b + ' (hanya ada di File BU)'));

                hasilRekon = []; dataGagal = []; ringkasan = []; bulanAktif = '';
                bulanProses.forEach(bln => {
                    const m = cocokkan(bpjs.rekap[bln], bu.rekap[bln]);
                    let tercatat = 0, seharusnya = 0;
                    m.pasangan.forEach(p => {
                        const b = p[0], u = p[1];
                        const upahDilaporkan = b.iuran / TARIF_IURAN;
                        let upahValid = u.upah;
                        if (upahValid < BATAS_UMK) upahValid = BATAS_UMK; else if (upahValid > BATAS_ATAS) upahValid = BATAS_ATAS;
                        const iuranSeharusnya = upahValid * TARIF_IURAN;
                        const selisihUpah = upahValid - upahDilaporkan;
                        const nikTampil = [b.nik, u.nik].find(nikLengkap) || b.nik || u.nik;
                        tercatat += b.iuran; seharusnya += iuranSeharusnya;
                        const catatan = [];
                        if (Math.abs(upahDilaporkan - BATAS_UMK) <= 20) catatan.push('Dilaporkan sebesar UMK');
                        if (selisihUpah > 1) catatan.push('Upah dilaporkan lebih rendah'); else if (selisihUpah < -1) catatan.push('Upah dilaporkan lebih tinggi'); else catatan.push('Sesuai');
                        if (!nikLengkap(nikTampil)) catatan.push('NIK tidak lengkap');
                        hasilRekon.push({
                            bulan: bln, nik: nikTampil, kartu: b.kartu || u.kartu, nama: b.nama || u.nama || '-',
                            upah_bpjs: upahDilaporkan, upah_riil: u.upah, upah_validasi: upahValid, selisih_upah: selisihUpah,
                            iuran_tercatat: b.iuran, iuran_seharusnya: iuranSeharusnya, koreksi: iuranSeharusnya - b.iuran, catatan: catatan
                        });
                    });
                    // BPJS ada, BU tidak ada: pekerja sudah resign tetapi belum dilaporkan
                    m.bpjsSisa.forEach(b => dataGagal.push({ bulan: bln, nik: b.nik, kartu: b.kartu, nama: b.nama || '-', iuran: b.iuran, upah: null, bpjs: 'ADA', bu: 'TIDAK ADA', ket: ketGagal(b.nik, 'bpjs') }));
                    // BU ada, BPJS tidak ada: perusahaan belum mendaftarkan pekerjanya
                    m.buSisa.forEach(u => dataGagal.push({ bulan: bln, nik: u.nik, kartu: u.kartu, nama: u.nama || '-', iuran: null, upah: u.upah, bpjs: 'TIDAK ADA', bu: 'ADA', ket: ketGagal(u.nik, 'bu') }));
                    ringkasan.push({ bulan: bln, cocok: m.pasangan.length, gagal: m.bpjsSisa.length + m.buSisa.length, tercatat: tercatat, seharusnya: seharusnya, selisih: seharusnya - tercatat });
                });

                const namaFile = bu.namaBU.length ? bu.namaBU[0] : '';
                const namaPakai = namaFile;
                infoProses = { waktu: new Date().toLocaleString('id-ID'), nama: namaPakai, bulan: bulanProses.join(', ') };
                simpanState();
                renderHasil();

                const baris = ringkasan.map(r => "- " + r.bulan + ": " + r.cocok + " cocok, " + r.gagal + " gagal").join("\n");
                let tambahan = "";
                if (dilewati.length) tambahan += "\n\nBulan dilewati (tidak ada di kedua file):\n- " + dilewati.join("\n- ");
                if (bpjs.tanpaBulan > 0) tambahan += "\n\n" + bpjs.tanpaBulan + " baris File BPJS dilewati karena kolom Bulan kosong atau tidak terbaca.";
                if (bu.namaBU.length > 1) tambahan += "\n\nPERHATIAN: File BU berisi lebih dari satu nama perusahaan. Yang dipakai: " + namaFile + ". Gunakan satu file untuk satu perusahaan.";

                if (!namaPakai) {
                    alert("VLOOKUP Selesai, tetapi Nama Badan Usaha tidak ditemukan di File BU.\n\nBulan dibaca:\n" + baris + tambahan + "\n\nIsi nama perusahaan pada kolom Nama Badan Usaha di File BU, lalu ulangi.");
                    return;
                }
                const simpan = ringkasan.filter(r => r.cocok > 0).map(r => ({ bulan: r.bulan, jml: r.cocok, tag_bpjs: r.tercatat, dib_bpjs: r.tercatat, tag_bu: r.seharusnya, dib_bu: r.tercatat }));
                if (simpan.length === 0) {
                    alert("VLOOKUP Selesai, tetapi tidak ada pekerja yang cocok di bulan mana pun.\n\nData TIDAK disimpan ke BAR. Periksa NIK / Nomor Kartu di kedua file.\n\nBulan dibaca:\n" + baris + tambahan);
                    return;
                }
                alert("VLOOKUP Selesai!\n\nBadan Usaha: " + namaPakai + "\nBulan dibaca (" + bulanProses.length + "):\n" + baris + tambahan +
                      "\n\nSistem akan menyimpan " + simpan.length + " baris BAR untuk tahun " + document.getElementById('tahunProses').value + " (satu per bulan). Bulan yang sudah ada untuk perusahaan dan tahun ini akan diperbarui.");

                document.getElementById('bNama').value = namaPakai;
                document.getElementById('bTahun').value = document.getElementById('tahunProses').value;
                document.getElementById('bData').value = JSON.stringify(simpan);
                document.getElementById('form-banyak').submit();

            } catch(e) {
                console.error(e);
                alert(e && e.message && e.message.indexOf('KP:') === 0 ? e.message.slice(3)
                    : "Gagal membaca Excel. Pastikan header tersedia:\n- File BPJS: NIK (atau Nomor Kartu), Bulan, dan Total Iuran\n- File BU: NIK (atau Nomor Kartu) dan kolom Upah Sebenarnya per bulan");
            }
        }

        function bacaExcel(file) {
            return new Promise((resolve) => {
                let reader = new FileReader();
                reader.onload = function(e) {
                    let workbook = XLSX.read(new Uint8Array(e.target.result), {type: 'array'});
                    resolve(XLSX.utils.sheet_to_json(workbook.Sheets[workbook.SheetNames[0]], {header: 1}));
                };
                reader.readAsArrayBuffer(file);
            });
        }

        // ---------- Panel detail: ringkasan per bulan, lalu daftar pekerja cocok & gagal ----------
        function simpanState() {
            try { sessionStorage.setItem(KUNCI_STATE, JSON.stringify({ infoProses: infoProses, hasilRekon: hasilRekon, dataGagal: dataGagal, ringkasan: ringkasan })); } catch (e) {}
        }
        function pulihkanState() {
            try {
                const t = sessionStorage.getItem(KUNCI_STATE);
                if (!t) return;
                const d = JSON.parse(t);
                if (!d.ringkasan) return;
                hasilRekon = d.hasilRekon || []; dataGagal = d.dataGagal || []; ringkasan = d.ringkasan || []; infoProses = d.infoProses || null;
                renderHasil();
            } catch (e) {}
        }
        function bersihkanHasil() {
            hasilRekon = []; dataGagal = []; ringkasan = []; infoProses = null; bulanAktif = '';
            try { sessionStorage.removeItem(KUNCI_STATE); } catch (e) {}
            document.getElementById('areaHasil').classList.add('d-none');
            renderHasil();
        }
        function renderHasil() {
            const ada = ringkasan.length > 0;
            document.getElementById('txtBerhasil').innerText = hasilRekon.length + " Cocok";
            document.getElementById('txtGagal').innerText = dataGagal.length + " Gagal";
            if (ada) document.getElementById('areaHasil').classList.remove('d-none');
            document.getElementById('infoDetail').innerHTML = (ada && infoProses)
                ? 'Hasil VLOOKUP terakhir &middot; <strong>' + esc(infoProses.nama || '-') + '</strong> &middot; bulan dibaca: ' + esc(infoProses.bulan) + ' &middot; diproses ' + esc(infoProses.waktu) + ' <span class="text-muted">(disimpan di browser ini selama sesi)</span>'
                : 'Belum ada hasil VLOOKUP pada sesi ini. Unggah dua file Excel di atas untuk memulai.';

            let h = '';
            ringkasan.forEach((r, i) => {
                const sel = bulanAktif === r.bulan ? ' style="background:#e7f5ee"' : '';
                h += '<tr><td class="idx"' + sel + '>' + (i + 1) + '</td><td class="kp-name"' + sel + '>' + esc(r.bulan) + '</td><td class="num"' + sel + '>' + r.cocok + '</td><td class="num"' + sel + '>' + r.gagal + '</td>' +
                     '<td class="num"' + sel + '>' + rp(r.tercatat) + '</td>' +
                     '<td class="ctr"' + sel + '><button type="button" class="btn btn-kp-outline btn-sm" data-bulan="' + esc(r.bulan) + '"><i class="fas fa-list"></i> Detail</button></td></tr>';
            });
            document.getElementById('tbBulan').innerHTML = h || '<tr><td colspan="6"><div class="kp-empty"><i class="fas fa-folder-open"></i>Belum ada hasil VLOOKUP.</div></td></tr>';
            renderDaftar();
        }
        function renderDaftar() {
            const cocok = hasilRekon.filter(r => !bulanAktif || r.bulan === bulanAktif);
            const gagal = dataGagal.filter(r => !bulanAktif || r.bulan === bulanAktif);
            document.getElementById('nCocok').innerText = cocok.length;
            document.getElementById('nGagal').innerText = gagal.length;
            document.getElementById('labelBulan').textContent = bulanAktif ? 'Bulan ' + bulanAktif : 'Semua bulan';
            document.getElementById('btnSemuaBulan').classList.toggle('d-none', !bulanAktif);

            const kosong = (kolom, teksPesan) => '<tr><td colspan="' + kolom + '"><div class="kp-empty"><i class="fas fa-folder-open"></i>' + teksPesan + '</div></td></tr>';
            let h = '';
            cocok.slice(0, MAKS_BARIS_TAMPIL).forEach((r, i) => {
                const badge = r.catatan.map(c => (c.includes('rendah') ? '<span class="kp-badge bad">' + esc(c) + '</span>' : '<span style="display:inline-block;margin:1px 8px 1px 0;font-size:11px;font-weight:600;white-space:nowrap">' + esc(c) + '</span>')).join('');
                const warnaSel = r.koreksi > 0.5 ? 'pos' : (r.koreksi < -0.5 ? 'neg' : '');
                h += '<tr><td class="idx">' + (i + 1) + '</td><td class="nowrap">' + esc(r.bulan) + '</td><td class="nowrap">' + esc(r.nik || r.kartu) + '</td><td class="kp-name nowrap">' + esc(r.nama) + '</td>' +
                     '<td class="num">' + rp(r.upah_bpjs) + '</td><td class="num">' + rp(r.upah_riil) + '</td><td class="num">' + rp(r.upah_validasi) + '</td>' +
                     '<td class="num">' + rp(r.selisih_upah) + '</td><td class="num">' + rp(r.iuran_tercatat) + '</td><td class="num">' + rp(r.iuran_seharusnya) + '</td>' +
                     '<td class="num kp-delta ' + warnaSel + '">' + rp(r.koreksi) + '</td><td>' + badge + '</td></tr>';
            });
            if (cocok.length > MAKS_BARIS_TAMPIL) h += '<tr><td colspan="12" class="text-center text-muted py-3">Menampilkan ' + MAKS_BARIS_TAMPIL + ' dari ' + cocok.length + ' pekerja. Unduh Excel untuk daftar lengkap.</td></tr>';
            document.getElementById('tbCocok').innerHTML = h || kosong(12, 'Belum ada data yang cocok.');

            let g = '';
            const lencana = (v) => '<span class="kp-badge ' + (v === 'ADA' ? 'ok' : 'bad') + '">' + esc(v) + '</span>';
            gagal.slice(0, MAKS_BARIS_TAMPIL).forEach((r, i) => {
                const ket = r.ket === 'Sudah resign, belum dilaporkan' ? '' : (r.ket || '');   // hasil lama di sesi browser ikut dibersihkan
                const kelas = ket === 'Belum didaftarkan di BPJS' ? 'bad' : 'warn';
                g += '<tr><td class="idx">' + (i + 1) + '</td><td class="nowrap">' + esc(r.bulan) + '</td><td class="nowrap">' + esc(r.nik || '-') + '</td><td class="nowrap">' + esc(r.kartu || '-') + '</td>' +
                     '<td class="kp-name nowrap">' + esc(r.nama) + '</td><td class="ctr">' + lencana(r.bpjs) + '</td><td class="ctr">' + lencana(r.bu) + '</td>' +
                     '<td>' + (ket ? '<span class="kp-badge ' + kelas + '">' + esc(ket) + '</span>' : '<span class="text-muted">-</span>') + '</td>' +
                     '<td class="num">' + (r.iuran === null || r.iuran === undefined ? '-' : rp(r.iuran)) + '</td><td class="num">' + (r.upah === null || r.upah === undefined ? '-' : rp(r.upah)) + '</td></tr>';
            });
            if (gagal.length > MAKS_BARIS_TAMPIL) g += '<tr><td colspan="10" class="text-center text-muted py-3">Menampilkan ' + MAKS_BARIS_TAMPIL + ' dari ' + gagal.length + ' pekerja. Unduh Excel untuk daftar lengkap.</td></tr>';
            document.getElementById('tbGagal').innerHTML = g || kosong(10, ringkasan.length ? 'Tidak ada data gagal. Semua pekerja terdaftar di BPJS dan di Badan Usaha.' : 'Belum ada hasil VLOOKUP.');
        }
        function pilihBulan(b) {
            bulanAktif = b || '';
            renderHasil();
            document.getElementById('daftarPekerja').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        function tampilDetail(tab) {
            const cocok = tab !== 'gagal';
            document.getElementById('wrapCocok').classList.toggle('d-none', !cocok);
            document.getElementById('wrapGagal').classList.toggle('d-none', cocok);
            document.getElementById('tabCocok').classList.toggle('active', cocok);
            document.getElementById('tabGagal').classList.toggle('active', !cocok);
            document.getElementById('daftarPekerja').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        document.getElementById('tbBulan').addEventListener('click', function (e) {
            const b = e.target.closest('[data-bulan]');
            if (b) pilihBulan(b.getAttribute('data-bulan'));
        });

        async function downloadHasilExcel() {
            if (ringkasan.length === 0) { alert("Belum ada hasil VLOOKUP untuk diunduh."); return; }
            const workbook = new ExcelJS.Workbook();
            const s0 = workbook.addWorksheet('Ringkasan Bulan');
            s0.getRow(1).values = ['Bulan', 'Cocok', 'Gagal', 'Iuran Tercatat', 'Iuran Seharusnya', 'Selisih Iuran'];
            s0.getRow(1).font = { bold: true };
            ringkasan.forEach(r => s0.addRow([r.bulan, r.cocok, r.gagal, r.tercatat, r.seharusnya, r.selisih]));
            [4,5,6].forEach(c => { s0.getColumn(c).numFmt = '#,##0'; });
            [1,2,3,4,5,6].forEach(c => { s0.getColumn(c).width = 20; });

            const sheet1 = workbook.addWorksheet('Hasil Rekonsiliasi');
            sheet1.getRow(1).values = ['Bulan', 'NIK', 'Nomor Kartu', 'Nama', 'Upah Dilaporkan (Iuran/5%)', 'Upah Sebenarnya (Gapok + Tunj. Tetap)', 'Upah Validasi (UMK/Maks)', 'Selisih Upah', 'Iuran Tercatat', 'Iuran Seharusnya', 'Selisih Iuran', 'Catatan'];
            sheet1.getRow(1).font = { bold: true };
            hasilRekon.forEach(r => sheet1.addRow([r.bulan, r.nik, r.kartu, r.nama, r.upah_bpjs, r.upah_riil, r.upah_validasi, r.selisih_upah, r.iuran_tercatat, r.iuran_seharusnya, r.koreksi, r.catatan.join('; ')]));
            [5,6,7,8,9,10,11].forEach(c => { sheet1.getColumn(c).numFmt = '#,##0'; });
            [1,2,3,4,5,6,7,8,9,10,11,12].forEach(c => { sheet1.getColumn(c).width = c === 4 || c === 12 ? 32 : 20; });

            if (dataGagal.length > 0) {
                const sheet2 = workbook.addWorksheet('Gagal Dicocokkan');
                sheet2.getRow(1).values = ['Bulan', 'NIK', 'Nomor Kartu', 'Nama', 'Kepesertaan BPJS', 'Kepesertaan BU', 'Iuran Tercatat', 'Upah BU', 'Keterangan'];
                sheet2.getRow(1).font = { bold: true };
                dataGagal.forEach(e => sheet2.addRow([e.bulan, e.nik, e.kartu, e.nama, e.bpjs, e.bu, e.iuran, e.upah, (e.ket && e.ket !== 'Sudah resign, belum dilaporkan') ? e.ket : '-']));
                [7,8].forEach(c => { sheet2.getColumn(c).numFmt = '#,##0'; });
                [1,2,3,4,5,6,7,8,9].forEach(c => { sheet2.getColumn(c).width = c === 4 || c === 9 ? 36 : 20; });
            }
            saveAs(new Blob([await workbook.xlsx.writeBuffer()]), 'Laporan_Detail_Pekerja.xlsx');
        }

        // Tampilkan hasil VLOOKUP terakhir (bila ada) setelah halaman dimuat
        pulihkanState();

        // Modal hapus baris BAR
        const URUT_BULAN = Object.fromEntries(NAMA_BULAN.map((b, i) => [b, i]));
        let kunciBulanAktif = '';
        function isiModalBulan(kunci) {
            const d = window.BAR_DETAIL || { nama: {}, bulan: {}, tahun: '' };
            const daftar = (d.bulan[kunci] || []).slice().sort((a, b) => (URUT_BULAN[a.bulan] - URUT_BULAN[b.bulan]) || (a.id - b.id));
            document.getElementById('judulBulanBar').textContent = (d.nama[kunci] || '') + ' \u2013 Tahun ' + d.tahun;
            document.getElementById('isiBulanBar').innerHTML = daftar.map(r =>
                '<tr><td class="kp-name nowrap">' + esc(r.bulan) + '</td><td class="ctr">' + r.jml + '</td>' +
                '<td class="num">' + rp(r.tag_bpjs) + '</td><td class="num">' + rp(r.dib_bpjs) + '</td>' +
                '<td class="num">' + rp(r.tag_bu) + '</td><td class="num">' + rp(r.dib_bu) + '</td>' +
                '<td class="num">' + rp(r.tag_rek) + '</td><td class="num kp-delta info">' + rp(r.koreksi) + '</td>' +
                '<td class="num kp-delta ' + (r.selisih < 0 ? 'neg' : 'pos') + '">' + rp(r.selisih) + '</td>' +
                '<td class="ctr aksi"><button type="button" class="btn btn-del btn-icon btn-sm btn-hapus-bulan" title="Hapus bulan ini" aria-label="Hapus ' + esc(r.bulan) + '" data-id="' + r.id + '" data-nama="' + esc(d.nama[kunci]) + '" data-bulan="' + esc(r.bulan) + '"><i class="fas fa-trash"></i></button></td></tr>'
            ).join('');
        }
        document.addEventListener('click', function (e) {
            const lihat = e.target.closest('.btn-lihat-bulan');
            if (lihat) {
                kunciBulanAktif = lihat.getAttribute('data-key');
                isiModalBulan(kunciBulanAktif);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalBulanBar')).show();
                return;
            }
            const hapus = e.target.closest('.btn-hapus-bulan');
            if (hapus) {
                const mb = document.getElementById('modalBulanBar'), mh = document.getElementById('modalHapusRekap');
                document.getElementById('idHapusRekap').value = hapus.getAttribute('data-id');
                document.getElementById('namaHapusRekap').textContent = hapus.getAttribute('data-nama');
                document.getElementById('bulanHapusRekap').textContent = hapus.getAttribute('data-bulan');
                mb.addEventListener('hidden.bs.modal', function () { bootstrap.Modal.getOrCreateInstance(mh).show(); }, { once: true });
                bootstrap.Modal.getOrCreateInstance(mb).hide();
            }
        });
        document.getElementById('modalHapusRekap').addEventListener('show.bs.modal', function (e) {
            if (!e.relatedTarget) return;
            const b = e.relatedTarget;
            document.getElementById('idHapusRekap').value = b.getAttribute('data-id');
            document.getElementById('namaHapusRekap').textContent = b.getAttribute('data-nama');
            document.getElementById('bulanHapusRekap').textContent = b.getAttribute('data-bulan');
        });
    </script>
JS);
