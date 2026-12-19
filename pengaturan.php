<?php
// Pengaturan (khusus admin): aturan hitung iuran dan isi judul Excel Berita Acara Rekonsiliasi.
require_once __DIR__ . '/inc/ui.php';
require_once __DIR__ . '/inc/pengaturan.php';
require_admin();

$err = '';
$ok = (string)($_GET['ok'] ?? '');
$msgOk = ['simpan' => 'Pengaturan disimpan. Berlaku untuk VLOOKUP dan Cetak ke Excel berikutnya.',
          'bawaan' => 'Pengaturan dikembalikan ke nilai bawaan.'][$ok] ?? '';

// Angka rupiah dari isian bertitik ("4.148.179") menjadi bilangan bulat.
function pg_rupiah($s): int { $d = preg_replace('/\D/', '', (string)$s); return ($d === '' || strlen($d) > 12) ? -1 : (int)$d; }
// Teks satu baris: buang karakter kontrol, rapikan spasi.
function pg_teks($s): string { $t = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$s) ?? ''; return trim(preg_replace('/\s+/u', ' ', $t) ?? ''); }
function pg_rp(int $n): string { return 'Rp ' . number_format($n, 0, ',', '.'); }

$nilai = pengaturan_semua();   // nilai yang ditampilkan di formulir
$nilai['tarif_persen'] = str_replace('.', ',', $nilai['tarif_persen']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = (string)($_POST['aksi'] ?? '');
    try {
        if ($aksi === 'bawaan') {
            pengaturan_kembalikan_bawaan();
            redirect('pengaturan.php?ok=bawaan');
        } elseif ($aksi === 'simpan') {
            // Tampilkan kembali isian apa adanya bila ada yang salah
            $nilai = ['umk' => (string)($_POST['umk'] ?? ''), 'batas_atas' => (string)($_POST['batas_atas'] ?? ''), 'tarif_persen' => (string)($_POST['tarif'] ?? ''),
                      'judul_1' => (string)($_POST['judul_1'] ?? ''), 'judul_2' => (string)($_POST['judul_2'] ?? ''), 'judul_3' => (string)($_POST['judul_3'] ?? ''),
                      'kota_ttd' => (string)($_POST['kota_ttd'] ?? ''), 'pejabat_bpjs' => (string)($_POST['pejabat_bpjs'] ?? ''),
                      'jabatan_1' => (string)($_POST['jabatan_1'] ?? ''), 'jabatan_2' => (string)($_POST['jabatan_2'] ?? '')];
            $umk = pg_rupiah($nilai['umk']); $maks = pg_rupiah($nilai['batas_atas']);
            $tarifTeks = str_replace(',', '.', trim($nilai['tarif_persen']));
            $j1 = pg_teks($nilai['judul_1']); $j2 = pg_teks($nilai['judul_2']); $j3 = pg_teks($nilai['judul_3']);
            $kota = pg_teks($nilai['kota_ttd']); $pejabat = pg_teks($nilai['pejabat_bpjs']);
            $jab1 = pg_teks($nilai['jabatan_1']); $jab2 = pg_teks($nilai['jabatan_2']);

            if ($umk < 100000 || $umk > 100000000) $err = 'Batas bawah upah (UMK) harus antara Rp 100.000 dan Rp 100.000.000.';
            elseif ($maks < $umk) $err = 'Batas atas upah tidak boleh lebih kecil dari batas bawah (UMK).';
            elseif ($maks > 1000000000) $err = 'Batas atas upah terlalu besar (maksimal Rp 1.000.000.000).';
            elseif (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $tarifTeks) || (float)$tarifTeks <= 0 || (float)$tarifTeks > 100) $err = 'Tarif iuran harus lebih dari 0 dan paling besar 100 (persen), maksimal 2 angka desimal. Contoh: 5 atau 5,5.';
            elseif ($j1 === '' || mb_strlen($j1) > 200) $err = 'Judul baris 1 wajib diisi (maksimal 200 karakter).';
            elseif ($j2 === '' || mb_strlen($j2) > 200) $err = 'Judul baris 2 wajib diisi (maksimal 200 karakter).';
            elseif ($j3 === '' || mb_strlen($j3) > 100) $err = 'Judul baris 3 wajib diisi (maksimal 100 karakter).';
            elseif ($kota === '' || mb_strlen($kota) > 60) $err = 'Kota tanda tangan wajib diisi (maksimal 60 karakter).';
            elseif ($pejabat === '' || mb_strlen($pejabat) > 100) $err = 'Nama penandatangan wajib diisi (maksimal 100 karakter).';
            elseif ($jab1 === '' || mb_strlen($jab1) > 100) $err = 'Jabatan penandatangan baris 1 wajib diisi (maksimal 100 karakter).';
            elseif ($jab2 === '' || mb_strlen($jab2) > 100) $err = 'Jabatan penandatangan baris 2 wajib diisi (maksimal 100 karakter).';
            else {
                $persen = rtrim(rtrim(number_format((float)$tarifTeks, 2, '.', ''), '0'), '.');
                pengaturan_simpan(['umk' => (string)$umk, 'batas_atas' => (string)$maks, 'tarif_persen' => $persen,
                    'judul_1' => $j1, 'judul_2' => $j2, 'judul_3' => $j3, 'kota_ttd' => $kota, 'pejabat_bpjs' => $pejabat,
                    'jabatan_1' => $jab1, 'jabatan_2' => $jab2], (string)($_SESSION['nama'] ?? ''));
                redirect('pengaturan.php?ok=simpan');
            }
        }
    } catch (Throwable $ex) {
        error_log('Pengaturan: ' . $ex->getMessage());
        $err = 'Pengaturan belum bisa disimpan. Periksa koneksi database dan hak akses pengguna database (perlu izin CREATE dan INSERT).';
    }
}

$riwayat = pengaturan_riwayat_terakhir();
$bawaan = PENGATURAN_BAWAAN;
$tampilRp = fn($k) => ctype_digit((string)$nilai[$k]) ? number_format((int)$nilai[$k], 0, ',', '.') : (string)$nilai[$k];

ui_head('Pengaturan', 'pengaturan');
ui_pagehead('Pengaturan', 'Atur angka perhitungan iuran dan judul Berita Acara Rekonsiliasi tanpa membuka file kode.', ['Administrasi' => '', 'Pengaturan' => '']);
?>
<style>
.pg-tbl{width:100%;border-collapse:collapse;font-size:13px}
.pg-tbl th{background:#f4f8f6;color:#2c4a3d;font-weight:600;font-size:11.5px;text-transform:uppercase;letter-spacing:.4px;padding:10px 14px}
.pg-tbl td{padding:12px 14px;border-bottom:1px solid #eef2f0;vertical-align:middle}
.pg-tbl .r{text-align:right;font-weight:600}.pg-tbl th.r{text-align:right}
.pg-tbl .ket{font-size:12px;color:var(--mu)}
.pg-judul{text-align:center;font-weight:700;font-size:11.5px;line-height:1.6;padding:6px 8px;word-break:break-word}
.pg-help{font-size:12.5px;color:var(--mu);margin-top:6px}
.pg-ttd{border-top:1px dashed var(--bd);padding-top:12px;font-size:12px;line-height:1.5;text-align:center}
@media (min-width:992px){.pg-sticky{position:sticky;top:84px}}
</style>

<?php if ($msgOk): ?><div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle"></i><div><?= e($msgOk) ?></div><button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Tutup"></button></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-circle-exclamation"></i><div><?= e($err) ?></div><button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Tutup"></button></div><?php endif; ?>

<form method="post" id="formPengaturan" autocomplete="off"><?= csrf_field() ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="ad-card">
      <div class="ad-ch"><h2><span class="ad-chip"><i class="fas fa-calculator"></i></span> Aturan Perhitungan Iuran</h2><span class="ad-b on">Berlaku untuk semua perusahaan</span></div>
      <div class="ad-cb">
        <div class="mb-3">
          <label class="form-label" for="fUmk">Batas bawah upah (UMK)</label>
          <div class="input-group"><span class="input-group-text">Rp</span><input id="fUmk" name="umk" class="form-control" inputmode="numeric" maxlength="15" required value="<?= e($tampilRp('umk')) ?>"></div>
          <div class="pg-help">Upah di bawah angka ini dihitung sebagai angka ini.</div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="fMaks">Batas atas upah</label>
          <div class="input-group"><span class="input-group-text">Rp</span><input id="fMaks" name="batas_atas" class="form-control" inputmode="numeric" maxlength="15" required value="<?= e($tampilRp('batas_atas')) ?>"></div>
          <div class="pg-help">Upah di atas angka ini dipotong menjadi angka ini.</div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="fTarif">Tarif iuran</label>
          <div class="input-group" style="max-width:190px"><input id="fTarif" name="tarif" class="form-control" inputmode="decimal" maxlength="6" required value="<?= e($nilai['tarif_persen']) ?>"><span class="input-group-text">%</span></div>
        </div>
        <div class="ad-hint"><i class="fas fa-circle-info mt-1"></i><span>Perubahan hanya berlaku untuk VLOOKUP dan penyimpanan <b>berikutnya</b>. Baris BAR yang sudah tersimpan tidak berubah. Untuk memperbaruinya, jalankan VLOOKUP lagi.</span></div>
      </div>
    </div>

    <div class="ad-card">
      <div class="ad-ch"><h2><span class="ad-chip"><i class="fas fa-file-excel"></i></span> Isi Berita Acara Rekonsiliasi (Excel)</h2></div>
      <div class="ad-cb">
        <div class="mb-3"><label class="form-label" for="fJ1">Judul baris 1</label><input id="fJ1" name="judul_1" class="form-control" maxlength="200" required value="<?= e($nilai['judul_1']) ?>"></div>
        <div class="mb-3"><label class="form-label" for="fJ2">Judul baris 2</label><input id="fJ2" name="judul_2" class="form-control" maxlength="200" required value="<?= e($nilai['judul_2']) ?>"></div>
        <div class="mb-3"><label class="form-label" for="fJ3">Judul baris 3</label><input id="fJ3" name="judul_3" class="form-control" maxlength="100" required value="<?= e($nilai['judul_3']) ?>">
          <div class="pg-help">Nama perusahaan otomatis ditambahkan di belakang baris ini, misalnya "DENGAN BADAN USAHA : PT Mitra Sejahtera Makassar".</div></div>
        <div class="row g-3">
          <div class="col-md-5"><label class="form-label" for="fKota">Kota tanda tangan</label><input id="fKota" name="kota_ttd" class="form-control" maxlength="60" required value="<?= e($nilai['kota_ttd']) ?>"></div>
          <div class="col-md-7"><label class="form-label" for="fPejabat">Nama penandatangan (Pihak Pertama)</label><input id="fPejabat" name="pejabat_bpjs" class="form-control" maxlength="100" required value="<?= e($nilai['pejabat_bpjs']) ?>"></div>
          <div class="col-md-6"><label class="form-label" for="fJab1">Jabatan penandatangan, baris 1</label><input id="fJab1" name="jabatan_1" class="form-control" maxlength="100" required value="<?= e($nilai['jabatan_1']) ?>"></div>
          <div class="col-md-6"><label class="form-label" for="fJab2">Jabatan penandatangan, baris 2</label><input id="fJab2" name="jabatan_2" class="form-control" maxlength="100" required value="<?= e($nilai['jabatan_2']) ?>"></div>
        </div>
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3">
      <button type="submit" name="aksi" value="simpan" class="btn btn-kp"><i class="fas fa-floppy-disk"></i> Simpan Pengaturan</button>
      <button type="submit" name="aksi" value="bawaan" class="btn btn-gh" formnovalidate onclick="return confirm('Kembalikan semua pengaturan ke nilai bawaan? Isian yang sudah disimpan akan diganti.');"><i class="fas fa-rotate-left"></i> Kembalikan ke bawaan</button>
    </div>
    <div class="pg-help mb-4"><?php if ($riwayat): ?>Terakhir diubah oleh <b><?= e($riwayat['diubah_oleh'] ?: '-') ?></b> pada <?= e(date('d/m/Y H:i', strtotime($riwayat['diubah_pada']))) ?>.<?php else: ?>Belum pernah diubah: aplikasi memakai nilai bawaan.<?php endif; ?></div>
  </div>

  <div class="col-lg-5"><div class="pg-sticky">
    <div class="ad-card">
      <div class="ad-ch"><h2><span class="ad-chip"><i class="fas fa-eye"></i></span> Pratinjau Dampak</h2><small class="text-muted">berubah saat angka diubah</small></div>
      <div class="ad-cb">
        <p class="text-muted mb-2">Iuran per pekerja dengan angka di samping:</p>
        <table class="pg-tbl"><thead><tr><th>Upah sebenarnya</th><th>Upah dipakai</th><th class="r">Iuran</th></tr></thead><tbody id="pvBody"></tbody></table>
        <div class="ad-hint mt-3"><i class="fas fa-lightbulb mt-1"></i><span id="pvRingkas"></span></div>
      </div>
    </div>
    <div class="ad-card">
      <div class="ad-ch"><h2><span class="ad-chip"><i class="fas fa-file-excel"></i></span> Pratinjau Judul di Excel</h2></div>
      <div class="ad-cb">
        <div class="pg-judul"><div id="pv1"></div><div id="pv2"></div><div id="pv3"></div></div>
        <div class="pg-ttd mt-3"><div class="pg-help mb-1"><span id="pvKota"></span>,</div><div class="pg-help mb-1">PIHAK PERTAMA</div><div id="pvJab1"></div><div id="pvJab2"></div><div class="mt-3" id="pvPejabat"></div></div>
      </div>
    </div>
  </div></div>
</div>
</form>

<?php
$js = <<<'JS'
<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    var rp = function (n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); };
    var angka = function (el) { return parseInt((el.value || '').replace(/\D/g, ''), 10) || 0; };
    var persen = function () { var v = parseFloat($('fTarif').value.replace(',', '.')); return isNaN(v) ? 0 : v; };
    var CONTOH = [3500000, 7000000, 15000000];

    // Isian rupiah: titik ribuan otomatis, posisi kursor dijaga
    function titik(el) {
        var sebelum = el.value.slice(0, el.selectionStart || 0).replace(/\D/g, '').length;
        var d = el.value.replace(/\D/g, '');
        el.value = d ? Number(d).toLocaleString('id-ID') : '';
        if (document.activeElement === el) {
            var n = 0, i = 0;
            while (i < el.value.length && n < sebelum) { if (/\d/.test(el.value.charAt(i))) n++; i++; }
            el.setSelectionRange(i, i);
        }
    }

    function render() {
        var u = angka($('fUmk')), m = angka($('fMaks')), t = persen() / 100, h = '';
        CONTOH.forEach(function (w) {
            var pakai = w, ket = '';
            if (u > 0 && w < u) { pakai = u; ket = 'dinaikkan'; } else if (m > 0 && w > m) { pakai = m; ket = 'dipotong'; }
            h += '<tr><td>' + rp(w) + '</td><td>' + rp(pakai) + (ket ? '<div class="ket">(' + ket + ')</div>' : '') + '</td><td class="r">' + rp(pakai * t) + '</td></tr>';
        });
        $('pvBody').innerHTML = h;
        $('pvRingkas').innerHTML = (m >= u && u > 0)
            ? 'Iuran paling kecil <b>' + rp(u * t) + '</b> dan paling besar <b>' + rp(m * t) + '</b> per pekerja.'
            : '<b>Batas atas harus sama dengan atau lebih besar dari batas bawah.</b>';
        $('pv1').textContent = $('fJ1').value;
        $('pv2').textContent = $('fJ2').value;
        $('pv3').textContent = ($('fJ3').value.trim() + ' PT Mitra Sejahtera Makassar').trim();
        $('pvPejabat').textContent = $('fPejabat').value;
        $('pvKota').textContent = $('fKota').value;
        $('pvJab1').textContent = $('fJab1').value;
        $('pvJab2').textContent = $('fJab2').value;
    }

    ['fUmk', 'fMaks'].forEach(function (id) { $(id).addEventListener('input', function () { titik(this); render(); }); });
    ['fTarif', 'fJ1', 'fJ2', 'fJ3', 'fKota', 'fPejabat', 'fJab1', 'fJab2'].forEach(function (id) { $(id).addEventListener('input', render); });
    render();
})();
</script>
JS;
ui_foot($js);