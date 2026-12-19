<?php

declare(strict_types=1);

/**
 * View: Dokumen & Panduan PDTT (GET /kepesertaan/panduan).
 * Variabel dari PanduanController: $umk, $batasAtas, $tarifPersen.
 */

$umk = (int) ($umk ?? 4148179);
$batasAtas = (int) ($batasAtas ?? 12000000);
$tarifPersen = (string) ($tarifPersen ?? '5');

$pageActions = '<a href="' . $e($url('/kepesertaan')) . '" class="smv-btn smv-btn-outline">'
    . '<i class="fa-solid fa-arrow-left" aria-hidden="true"></i>'
    . '<span>Kembali ke Dashboard</span>'
    . '</a>';

$steps = [
    [
        'no' => '1',
        'title' => 'Isi Master Badan Usaha',
        'desc' => 'Pastikan perusahaan sudah terdaftar di menu Master Data Perusahaan.',
    ],
    [
        'no' => '2',
        'title' => 'Siapkan 2 File Excel',
        'desc' => 'Siapkan File Master BPJS dan File Data Badan Usaha sesuai format template resmi.',
    ],
    [
        'no' => '3',
        'title' => 'Unggah & VLOOKUP',
        'desc' => 'Sistem mencocokkan NIK / Nomor Kartu, menghitung selisih, lalu menyimpan BAR per bulan.',
    ],
    [
        'no' => '4',
        'title' => 'Periksa Hasil & Cetak',
        'desc' => 'Tinjau Detail Hasil VLOOKUP (Cocok & Gagal), cek BAR, lalu unduh Excel BAR.',
    ],
];
?>

<div class="smv-card mb-4">
    <div class="smv-card-head">
        <h2>
            <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-route"></i></span>
            <span>Alur Kerja Rekonsiliasi PDTT</span>
        </h2>
    </div>
    <div class="smv-card-body">
        <div class="row g-3">
            <?php foreach ($steps as $step): ?>
                <div class="col-md-6 col-xl-3">
                    <div class="border rounded-3 p-3 h-100 bg-light">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="smv-badge smv-badge-success">Langkah <?= $e($step['no']) ?></span>
                        </div>
                        <h3 class="h6 fw-bold mb-1"><?= $e($step['title']) ?></h3>
                        <p class="small text-muted mb-0"><?= $e($step['desc']) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-4">
            <a href="<?= $e($url('/kepesertaan/badan-usaha')) ?>" class="smv-btn smv-btn-outline">
                <i class="fa-solid fa-database" aria-hidden="true"></i>
                <span>Master Data Perusahaan</span>
            </a>
            <a href="<?= $e($url('/kepesertaan/rekonsiliasi')) ?>" class="smv-btn smv-btn-primary">
                <i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>
                <span>Buka Form Rekonsiliasi</span>
            </a>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="smv-card h-100">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-file-excel"></i></span>
                    <span>File 1: Master BPJS</span>
                </h2>
                <a href="<?= $e($url('/kepesertaan/panduan/template/bpjs')) ?>" class="smv-btn smv-btn-outline smv-btn-sm">
                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                    <span>Unduh Template</span>
                </a>
            </div>
            <div class="smv-table-wrap">
                <table class="smv-table">
                    <thead>
                        <tr>
                            <th>Kolom</th>
                            <th>Wajib</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="fw-semibold">NIK</td>
                            <td><span class="smv-badge smv-badge-success">Ya*</span></td>
                            <td>Format teks, 16 digit. Kunci pencocokan utama.</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Nomor Kartu</td>
                            <td><span class="smv-badge smv-badge-success">Ya*</span></td>
                            <td>Dipakai bila NIK kosong atau tidak cocok.</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Nama</td>
                            <td><span class="smv-badge smv-badge-neutral">Tidak</span></td>
                            <td>Hanya ditampilkan, tidak dipakai mencocokkan.</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Bulan</td>
                            <td><span class="smv-badge smv-badge-success">Ya</span></td>
                            <td>Nama bulan (Januari, Februari, dst.). Satu baris = satu pekerja pada satu bulan.</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Total Iuran</td>
                            <td><span class="smv-badge smv-badge-success">Ya</span></td>
                            <td>Angka murni tanpa awalan &ldquo;Rp&rdquo;.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="smv-card-body pt-2">
                <p class="small text-muted mb-0">* Salah satu dari NIK atau Nomor Kartu wajib diisi.</p>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="smv-card h-100">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-file-excel"></i></span>
                    <span>File 2: Data Badan Usaha</span>
                </h2>
                <a href="<?= $e($url('/kepesertaan/panduan/template/bu')) ?>" class="smv-btn smv-btn-outline smv-btn-sm">
                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                    <span>Unduh Template</span>
                </a>
            </div>
            <div class="smv-table-wrap">
                <table class="smv-table">
                    <thead>
                        <tr>
                            <th>Kolom</th>
                            <th>Wajib</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="fw-semibold">NIK / Nomor Kartu</td>
                            <td><span class="smv-badge smv-badge-success">Ya*</span></td>
                            <td>Kunci pencocokan dengan File Master BPJS.</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Nama</td>
                            <td><span class="smv-badge smv-badge-neutral">Tidak</span></td>
                            <td>Nama pekerja, hanya ditampilkan, tidak dipakai mencocokkan.</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Nama Badan Usaha</td>
                            <td><span class="smv-badge smv-badge-warning">Disarankan</span></td>
                            <td>Terbaca otomatis sebagai nama perusahaan di BAR.</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Upah Sebenarnya<br><span class="small fw-normal text-muted">(Gapok + Tunj. Tetap)</span></td>
                            <td><span class="smv-badge smv-badge-success">Ya</span></td>
                            <td>Satu kolom per bulan, disusun menyamping (Januari, Februari, dst.). Angka murni.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="smv-card-body pt-2">
                <p class="small text-muted mb-0">
                    Satu file untuk satu perusahaan. Tunjangan tidak tetap tidak dimasukkan. Sistem membaca semua bulan yang berisi data.
                </p>
            </div>
        </div>
    </div>
</div>

<div class="smv-card mb-4">
    <div class="smv-card-head">
        <h2>
            <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-calculator"></i></span>
            <span>Aturan Perhitungan Iuran &amp; Rekonsiliasi</span>
        </h2>
        <span class="smv-badge smv-badge-info">Mengikuti Pengaturan Aktif</span>
    </div>
    <div class="smv-card-body">
        <div class="vstack gap-2">
            <div class="p-2 px-3 rounded border bg-light">
                <strong>Upah dilaporkan</strong> = Iuran tercatat (BPJS) &divide; <span class="smv-num"><?= $e($tarifPersen) ?>%</span>
            </div>
            <div class="p-2 px-3 rounded border bg-light">
                <strong>Upah sebenarnya</strong> = Gaji Pokok + Tunjangan Tetap, digabung dalam satu kolom per bulan di Data Badan Usaha
            </div>
            <div class="p-2 px-3 rounded border bg-light">
                <strong>Upah validasi</strong> = Upah sebenarnya, dibatasi minimal
                <span class="smv-num fw-semibold">Rp <?= $e(number_format($umk, 0, ',', '.')) ?></span> (UMK)
                dan maksimal <span class="smv-num fw-semibold">Rp <?= $e(number_format($batasAtas, 0, ',', '.')) ?></span>
            </div>
            <div class="p-2 px-3 rounded border bg-light">
                <strong>Iuran seharusnya</strong> = Upah validasi &times; <span class="smv-num"><?= $e($tarifPersen) ?>%</span>
            </div>
            <div class="p-2 px-3 rounded border bg-light">
                <strong>Selisih iuran</strong> = Iuran seharusnya &minus; Iuran tercatat
            </div>
            <div class="p-2 px-3 rounded border bg-light">
                <strong>Koreksi Tagihan (BAR)</strong> = Tagihan Iuran BU &minus; Iuran Dibayar BU. Hasil Rekonsiliasi mengikuti Data Badan Usaha.
            </div>
        </div>
        <p class="small text-muted mt-3 mb-0">
            Nilai UMK, batas atas upah, dan tarif iuran di atas otomatis mengikuti konfigurasi terbaru pada menu Pengaturan Admin.
        </p>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="smv-card h-100">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i></span>
                    <span>Jika Ada Data Gagal</span>
                </h2>
            </div>
            <div class="smv-card-body">
                <p class="small">
                    Data gagal adalah pekerja yang hanya ditemukan di salah satu file pada bulan yang sama.
                    Klik angka <strong>Gagal</strong> atau tombol <strong>Detail</strong> pada bulan tertentu untuk melihat daftarnya:
                </p>
                <div class="smv-table-wrap mb-3">
                    <table class="smv-table">
                        <thead>
                            <tr>
                                <th class="text-center">BPJS</th>
                                <th class="text-center">BU</th>
                                <th>Artinya</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="text-center"><span class="smv-badge smv-badge-danger">TIDAK ADA</span></td>
                                <td class="text-center"><span class="smv-badge smv-badge-success">ADA</span></td>
                                <td>Perusahaan <strong>belum mendaftarkan</strong> pekerjanya di BPJS.</td>
                            </tr>
                            <tr>
                                <td class="text-center"><span class="smv-badge smv-badge-success">ADA</span></td>
                                <td class="text-center"><span class="smv-badge smv-badge-danger">TIDAK ADA</span></td>
                                <td>Ada di BPJS tetapi tidak ada di data Badan Usaha. <strong>Perlu dikonfirmasi ke perusahaan.</strong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <ul class="small mb-0 ps-3">
                    <li><strong>NIK tidak lengkap</strong> muncul di Keterangan bila NIK kurang atau lebih dari 16 digit.</li>
                    <li>Daftar dapat diunduh lewat tombol <strong>Unduh Excel</strong> (sheet &ldquo;Gagal Dicocokkan&rdquo;).</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="smv-card h-100">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-lightbulb"></i></span>
                    <span>Tips Format NIK &amp; Pencocokan Berhasil</span>
                </h2>
            </div>
            <div class="smv-card-body">
                <ul class="small mb-0 ps-3 vstack gap-2">
                    <li>Format kolom NIK dan Nomor Kartu sebagai <strong>Teks</strong> sebelum mengetik. Angka 16 digit yang tersimpan sebagai angka bisa berubah menjadi notasi ilmiah (mis. <code>7.37E+15</code>).</li>
                    <li>Pencocokan memakai NIK atau Nomor Kartu, bukan nama, karena penulisan nama dapat berbeda.</li>
                    <li>Hanya sheet pertama yang dibaca. File BU memakai template: judul besar, nama bulan, dan judul kolom di baris 1&ndash;3, data mulai baris 5.</li>
                    <li>Sistem membaca <strong>semua bulan</strong> yang ada di kedua file sekaligus. Bulan yang hanya ada di salah satu file dilewati dan diberitahukan.</li>
                    <li>Satu VLOOKUP menyimpan satu baris BAR per bulan. Bila bulan tersebut sudah ada untuk perusahaan yang sama, barisnya <strong>diperbarui</strong>, bukan ditambah ganda.</li>
                    <li>Hapus baris yang keliru melalui tombol hapus pada tabel BAR.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
