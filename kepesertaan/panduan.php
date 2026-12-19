<?php
include "koneksi.php";
require_once __DIR__ . '/layout.php';

// Aturan hitung (sama dengan yang dipakai di Form Rekonsiliasi; diatur admin di menu Pengaturan)
require_once dirname(__DIR__) . '/inc/pengaturan.php';
$aturan = pengaturan_aturan_iuran();
$umk   = $aturan['umk'];
$maks  = $aturan['batas_atas'];
$tarif = str_replace('.', ',', (string)$aturan['tarif_persen']);

kp_head('Dokumen / Panduan', 'panduan');
kp_pagehead('Dokumen / Panduan', 'Cara memakai modul Kepesertaan: alur kerja, format file Excel, dan aturan perhitungan.', ['Dokumen / Panduan' => '']);
?>

<!-- Alur kerja -->
<div class="kp-card">
    <div class="kp-card-head"><h2><span class="kp-chip"><i class="fas fa-route"></i></span> Alur Kerja Rekonsiliasi PDTT</h2></div>
    <div class="kp-card-body pt-4">
        <div class="kp-steps">
            <div class="st"><strong>Isi Master Badan Usaha</strong><span>Pastikan perusahaan sudah terdaftar di menu Master Data Perusahaan.</span></div>
            <div class="st"><strong>Siapkan 2 file Excel</strong><span>File Master BPJS dan File Data Badan Usaha, sesuai format di bawah (ada template).</span></div>
            <div class="st"><strong>Unggah &amp; VLOOKUP</strong><span>Sistem mencocokkan NIK / Nomor Kartu, menghitung selisih, lalu menyimpan ke BAR (satu baris per bulan).</span></div>
            <div class="st"><strong>Periksa hasil</strong><span>Buka Detail Hasil VLOOKUP (Cocok &amp; Gagal), cek BAR, lalu Cetak ke Excel.</span></div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-4">
            <a href="master_badan_usaha.php" class="btn btn-kp-outline"><i class="fas fa-database"></i> Master Data Perusahaan</a>
            <a href="rekap_pdtt.php" class="btn btn-kp"><i class="fas fa-file-invoice-dollar"></i> Buka Form Rekonsiliasi</a>
        </div>
    </div>
</div>

<!-- Format file -->
<div class="row g-3">
    <div class="col-lg-6">
        <div class="kp-card h-100">
            <div class="kp-card-head">
                <h2><span class="kp-chip"><i class="fas fa-file-excel"></i></span> File 1: Master BPJS</h2>
                <a href="#" onclick="kpUnduhTemplate('bpjs'); return false;" class="btn btn-kp-outline btn-sm"><i class="fas fa-download"></i> Template</a>
            </div>
            <div class="kp-table-wrap" style="max-height:none">
                <table class="kp-table">
                    <thead><tr><th>Kolom</th><th>Wajib</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        <tr><td class="kp-name">NIK</td><td><span class="kp-badge ok">Ya*</span></td><td>Format teks, 16 digit. Kunci pencocokan.</td></tr>
                        <tr><td class="kp-name">Nomor Kartu</td><td><span class="kp-badge ok">Ya*</span></td><td>Dipakai bila NIK kosong / tidak cocok.</td></tr>
                        <tr><td class="kp-name">Nama</td><td><span class="kp-badge">Tidak</span></td><td>Hanya ditampilkan, tidak dipakai mencocokkan.</td></tr>
                        <tr><td class="kp-name">Bulan</td><td><span class="kp-badge ok">Ya</span></td><td>Nama bulan (Januari, Februari, ...). Satu baris = satu pekerja pada satu bulan; boleh banyak bulan.</td></tr>
                        <tr><td class="kp-name">Total Iuran</td><td><span class="kp-badge ok">Ya</span></td><td>Angka murni (tanpa &quot;Rp&quot;).</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="kp-card-body pt-2 kp-sub-text">* Salah satu dari NIK atau Nomor Kartu harus ada.</div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="kp-card h-100">
            <div class="kp-card-head">
                <h2><span class="kp-chip"><i class="fas fa-file-excel"></i></span> File 2: Data Badan Usaha</h2>
                <a href="#" onclick="kpUnduhTemplate('bu'); return false;" class="btn btn-kp-outline btn-sm"><i class="fas fa-download"></i> Template</a>
            </div>
            <div class="kp-table-wrap" style="max-height:none">
                <table class="kp-table">
                    <thead><tr><th>Kolom</th><th>Wajib</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        <tr><td class="kp-name">NIK / Nomor Kartu</td><td><span class="kp-badge ok">Ya*</span></td><td>Kunci pencocokan dengan File BPJS.</td></tr>
                        <tr><td class="kp-name">Nama</td><td><span class="kp-badge">Tidak</span></td><td>Nama pekerja, hanya ditampilkan, tidak dipakai mencocokkan.</td></tr>
                        <tr><td class="kp-name">Nama Badan Usaha</td><td><span class="kp-badge warn">Disarankan</span></td><td>Terbaca otomatis sebagai nama perusahaan di BAR.</td></tr>
                        <tr><td class="kp-name">Upah Sebenarnya<br>(Gapok + Tunj. Tetap)</td><td><span class="kp-badge ok">Ya</span></td><td>Satu kolom per bulan, disusun menyamping (Januari, Februari, dan seterusnya). Angka murni.</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="kp-card-body pt-2 kp-sub-text">Satu file = satu perusahaan. Tunjangan tidak tetap tidak dimasukkan. Sistem membaca semua bulan yang berisi data.</div>
        </div>
    </div>
</div>

<!-- Aturan hitung -->
<div class="kp-card mt-3">
    <div class="kp-card-head"><h2><span class="kp-chip"><i class="fas fa-calculator"></i></span> Aturan Perhitungan</h2></div>
    <div class="kp-card-body">
        <div class="kp-formula"><b>Upah dilaporkan</b> = Iuran tercatat (BPJS) &divide; <?= $tarif; ?>%</div>
        <div class="kp-formula"><b>Upah sebenarnya</b> = Gaji Pokok + Tunjangan Tetap, sudah digabung dalam satu kolom per bulan di Data Badan Usaha</div>
        <div class="kp-formula"><b>Upah validasi</b> = Upah sebenarnya, dibatasi minimal Rp <?= number_format($umk, 0, ',', '.'); ?> (UMK) dan maksimal Rp <?= number_format($maks, 0, ',', '.'); ?></div>
        <div class="kp-formula"><b>Iuran seharusnya</b> = Upah validasi &times; <?= $tarif; ?>%</div>
        <div class="kp-formula"><b>Selisih iuran</b> = Iuran seharusnya &minus; Iuran tercatat</div>
        <div class="kp-formula mb-0"><b>Koreksi Tagihan</b> (BAR) = Tagihan Iuran BU &minus; Iuran Dibayar BU. Hasil Rekonsiliasi mengikuti Data Badan Usaha.</div>
        <p class="kp-sub-text mt-3 mb-0">Kolom Catatan pada Detail Hasil VLOOKUP menandai pekerja yang upahnya dilaporkan tepat sebesar UMK dan pekerja yang upah dilaporkannya lebih rendah dari upah sebenarnya.</p>
    </div>
</div>

<!-- Data gagal & tips -->
<div class="row g-3">
    <div class="col-lg-6">
        <div class="kp-card h-100">
            <div class="kp-card-head"><h2><span class="kp-chip"><i class="fas fa-triangle-exclamation"></i></span> Jika Ada Data Gagal</h2></div>
            <div class="kp-card-body">
                <p>Data gagal adalah pekerja yang hanya ada di salah satu file pada bulan yang sama. Klik angka <strong>Gagal</strong>, atau tombol <strong>Detail</strong> pada bulan tertentu, untuk melihat daftarnya. Kolom <strong>Kepesertaan</strong> menunjukkan posisinya:</p>
                <table class="kp-table mb-3">
                    <thead><tr><th class="ctr">BPJS</th><th class="ctr">BU</th><th>Artinya</th></tr></thead>
                    <tbody>
                        <tr><td class="ctr"><span class="kp-badge bad">TIDAK ADA</span></td><td class="ctr"><span class="kp-badge ok">ADA</span></td><td>Perusahaan <strong>belum mendaftarkan</strong> pekerjanya di BPJS.</td></tr>
                        <tr><td class="ctr"><span class="kp-badge ok">ADA</span></td><td class="ctr"><span class="kp-badge bad">TIDAK ADA</span></td><td>Ada di BPJS tetapi tidak ada di data Badan Usaha. Penyebabnya belum pasti, <strong>perlu dikonfirmasi ke perusahaan</strong>.</td></tr>
                    </tbody>
                </table>
                <ul class="mb-0">
                    <li><strong>NIK tidak lengkap</strong> muncul di Keterangan bila NIK kurang atau lebih dari 16 digit. Periksa penulisannya.</li>
                    <li>Daftar dapat diunduh lewat <strong>Unduh Excel</strong> (sheet &quot;Gagal Dicocokkan&quot;).</li>
                </ul>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="kp-card h-100">
            <div class="kp-card-head"><h2><span class="kp-chip"><i class="fas fa-lightbulb"></i></span> Tips Agar Pencocokan Berhasil</h2></div>
            <div class="kp-card-body">
                <ul class="mb-0">
                    <li>Format kolom NIK dan Nomor Kartu sebagai <strong>Teks</strong> sebelum mengetik. Angka 16 digit yang tersimpan sebagai angka bisa berubah menjadi 7.37E+15.</li>
                    <li>Pencocokan memakai NIK atau Nomor Kartu, bukan nama, karena penulisan nama bisa berbeda.</li>
                    <li>Hanya sheet pertama yang dibaca. File BU memakai template: judul besar, nama bulan, dan judul kolom di baris 1-3, data mulai baris 5.</li>
                    <li>Sistem membaca <strong>semua bulan</strong> yang ada di kedua file sekaligus. Bulan yang hanya ada di salah satu file dilewati dan diberitahukan.</li>
                    <li>Satu VLOOKUP menyimpan satu baris BAR per bulan. Bila bulan itu sudah ada untuk perusahaan yang sama, barisnya <strong>diperbarui</strong>, bukan ditambah ganda.</li>
                    <li>Hapus baris yang salah dengan tombol tempat sampah di tabel BAR.</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php kp_foot();
