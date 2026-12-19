<?php
include "koneksi.php";
require_once __DIR__ . '/layout.php';

$link_dashboard = 'dashboard_kepesertaan.php';

// Kolom NIB & NPWP serta tabel Sub Unit dibuat otomatis bila belum ada
function pastikan_tabel_master_bu($koneksi) {
    try {
        $r = mysqli_query($koneksi, "SHOW COLUMNS FROM master_badan_usaha LIKE 'nib'");
        if (mysqli_num_rows($r) === 0) {
            mysqli_query($koneksi, "ALTER TABLE master_badan_usaha ADD COLUMN nib VARCHAR(20) NULL AFTER nama_badan_usaha, ADD COLUMN npwp VARCHAR(20) NULL AFTER nib");
        }
        mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS master_sub_unit (id_sub INT NOT NULL AUTO_INCREMENT PRIMARY KEY, id_bu INT NOT NULL, nama_sub_unit VARCHAR(150) NOT NULL, kabupaten_kota VARCHAR(100) NULL, alamat TEXT NULL, INDEX idx_sub_bu (id_bu)) ENGINE=InnoDB");
    } catch (Throwable $ex) { /* diabaikan: halaman tetap tampil */ }
}
pastikan_tabel_master_bu($koneksi);

// Inisialisasi variabel kosong untuk form
$id_bu = 0;
$nama_badan_usaha = "";
$nib = "";
$npwp = "";
$nama_pimpinan = "";
$no_hp = "";
$email = "";
$alamat = "";
$sub_rows = [];      // daftar sub unit: ['nama' =>, 'kab' =>, 'alamat' =>]
$error = "";
$mode = "Tambah";

// Jika halaman ini diakses melalui tombol Edit (membawa parameter id)
if (isset($_GET['edit'])) {
    $id_bu = intval($_GET['edit']);
    $query = mysqli_query($koneksi, "SELECT * FROM master_badan_usaha WHERE id_bu = $id_bu");
    if ($row = mysqli_fetch_assoc($query)) {
        $nama_badan_usaha = $row['nama_badan_usaha'];
        $nib = (string)($row['nib'] ?? '');
        $npwp = (string)($row['npwp'] ?? '');
        $nama_pimpinan = $row['nama_pimpinan'];
        $no_hp = $row['no_hp'];
        $email = $row['email'];
        $alamat = $row['alamat'];
        $mode = "Edit";
        $qs = mysqli_query($koneksi, "SELECT nama_sub_unit, kabupaten_kota, alamat FROM master_sub_unit WHERE id_bu = $id_bu ORDER BY id_sub ASC");
        while ($s = mysqli_fetch_assoc($qs)) {
            $sub_rows[] = ['nama' => $s['nama_sub_unit'], 'kab' => (string)$s['kabupaten_kota'], 'alamat' => (string)$s['alamat']];
        }
    }
}

// Proses Simpan Data
if (isset($_POST['simpan_bu'])) {
    $id_bu_post = intval($_POST['id_bu']);
    $id_bu = $id_bu_post;
    $mode = $id_bu_post > 0 ? "Edit" : "Tambah";

    $nama_badan_usaha = trim((string)$_POST['nama_badan_usaha']);
    $nama_pimpinan    = trim((string)$_POST['nama_pimpinan']);
    $no_hp            = trim((string)$_POST['no_hp']);
    $email            = trim((string)$_POST['email']);
    $alamat           = trim((string)$_POST['alamat']);
    $nib              = preg_replace('/\D+/', '', (string)($_POST['nib'] ?? ''));     // angka saja
    $npwp             = preg_replace('/\D+/', '', (string)($_POST['npwp'] ?? ''));

    // Sub unit: baris tanpa nama dibuang; kabupaten/kota atau alamat tanpa nama dianggap salah isi
    $sub_rows = [];
    $pn = (array)($_POST['sub_nama'] ?? []); $pk = (array)($_POST['sub_kab'] ?? []); $pa = (array)($_POST['sub_alamat'] ?? []);
    foreach ($pn as $i => $n) {
        $n = trim((string)$n); $k = trim((string)($pk[$i] ?? '')); $a = trim((string)($pa[$i] ?? ''));
        if ($n === '' && $k === '' && $a === '') continue;
        $sub_rows[] = ['nama' => $n, 'kab' => $k, 'alamat' => $a];
    }

    if ($nib !== '' && strlen($nib) !== 13) $error = 'NIB harus 13 digit angka (saat ini ' . strlen($nib) . ' digit).';
    elseif ($npwp !== '' && !in_array(strlen($npwp), [15, 16], true)) $error = 'NPWP harus 15 atau 16 digit angka (saat ini ' . strlen($npwp) . ' digit).';
    elseif (count($sub_rows) > 50) $error = 'Sub unit maksimal 50 baris.';
    else {
        foreach ($sub_rows as $i => $r) {
            if ($r['nama'] === '') { $error = 'Sub unit baris ' . ($i + 1) . ': nama perusahaan wajib diisi.'; break; }
            if (mb_strlen($r['nama']) > 150 || mb_strlen($r['kab']) > 100 || mb_strlen($r['alamat']) > 500) { $error = 'Sub unit baris ' . ($i + 1) . ': isian terlalu panjang.'; break; }
        }
    }

    if ($error === '') {
        $e_nama = mysqli_real_escape_string($koneksi, $nama_badan_usaha);
        $e_pimp = mysqli_real_escape_string($koneksi, $nama_pimpinan);
        $e_hp   = mysqli_real_escape_string($koneksi, $no_hp);
        $e_mail = mysqli_real_escape_string($koneksi, $email);
        $e_alam = mysqli_real_escape_string($koneksi, $alamat);
        $e_nib  = mysqli_real_escape_string($koneksi, $nib);
        $e_npwp = mysqli_real_escape_string($koneksi, $npwp);

        if ($id_bu_post > 0) {
            // Proses Update Data (Edit)
            $query = "UPDATE master_badan_usaha SET
                        nama_badan_usaha = '$e_nama',
                        nib = NULLIF('$e_nib', ''),
                        npwp = NULLIF('$e_npwp', ''),
                        nama_pimpinan = '$e_pimp',
                        no_hp = '$e_hp',
                        email = '$e_mail',
                        alamat = '$e_alam'
                      WHERE id_bu = $id_bu_post";
            $pesan = "diubah";
            mysqli_query($koneksi, $query);
            $id_simpan = $id_bu_post;
        } else {
            // Proses Insert Data (Tambah Baru)
            $query = "INSERT INTO master_badan_usaha (nama_badan_usaha, nib, npwp, nama_pimpinan, no_hp, email, alamat)
                      VALUES ('$e_nama', NULLIF('$e_nib', ''), NULLIF('$e_npwp', ''), '$e_pimp', '$e_hp', '$e_mail', '$e_alam')";
            $pesan = "ditambah";
            mysqli_query($koneksi, $query);
            $id_simpan = mysqli_insert_id($koneksi);
        }

        // Simpan ulang daftar sub unit milik perusahaan ini
        mysqli_query($koneksi, "DELETE FROM master_sub_unit WHERE id_bu = " . (int)$id_simpan);
        if ($sub_rows) {
            $ins = mysqli_prepare($koneksi, "INSERT INTO master_sub_unit (id_bu, nama_sub_unit, kabupaten_kota, alamat) VALUES (?, ?, NULLIF(?, ''), NULLIF(?, ''))");
            foreach ($sub_rows as $r) {
                mysqli_stmt_bind_param($ins, 'isss', $id_simpan, $r['nama'], $r['kab'], $r['alamat']);
                mysqli_stmt_execute($ins);
            }
        }
        header("Location: master_badan_usaha.php?pesan=$pesan");
        exit;
    }
}

// Daftar perusahaan terdaftar (untuk "Pilih sub unit"), tidak termasuk perusahaan yang sedang diedit
$daftar_pilihan = mysqli_query($koneksi, "SELECT id_bu, nama_badan_usaha, alamat FROM master_badan_usaha WHERE id_bu <> " . (int)$id_bu . " ORDER BY nama_badan_usaha ASC");
?>
<?php
kp_head($mode . ' Master Badan Usaha', 'master');
kp_pagehead(
    $mode . ' Master Data Perusahaan',
    'Lengkapi formulir identitas Badan Usaha di bawah ini dengan benar.',
    ['Data Badan Usaha' => '', 'Master Data' => 'master_badan_usaha.php', $mode => ''],
    '<a href="master_badan_usaha.php" class="btn btn-ghost"><i class="fas fa-arrow-left"></i> Kembali ke Daftar</a>'
);
?>

<div class="kp-card" style="max-width:1000px">
    <div class="kp-card-head">
        <h2><span class="kp-chip"><i class="fas <?= ($mode == 'Tambah') ? 'fa-plus' : 'fa-pen'; ?>"></i></span> Identitas Badan Usaha</h2>
        <small><span class="text-danger">*</span> wajib diisi</small>
    </div>
    <div class="kp-card-body">
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><i class="fas fa-circle-exclamation"></i><div><?= e($error); ?></div></div>
        <?php endif; ?>
        <form method="POST"><?= csrf_field() ?>
            <input type="hidden" name="id_bu" value="<?= (int)$id_bu; ?>">

            <div class="mb-4">
                <label class="form-label" for="nama_badan_usaha">Nama Badan Usaha / Perusahaan <span class="req">*</span></label>
                <input type="text" id="nama_badan_usaha" name="nama_badan_usaha" class="form-control form-control-lg fs-6" required placeholder="Cth: PT Makmur Jaya" value="<?= htmlspecialchars($nama_badan_usaha); ?>" autofocus>
            </div>

            <div class="mb-4">
                <label class="form-label" for="nama_pimpinan">Nama Pimpinan / Direktur <span class="req">*</span></label>
                <input type="text" id="nama_pimpinan" name="nama_pimpinan" class="form-control" required placeholder="Cth: H. Ahmad Budiman" value="<?= htmlspecialchars($nama_pimpinan); ?>">
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label" for="nib">NIB <span class="text-muted fw-normal">(Nomor Induk Berusaha)</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-id-card"></i></span>
                        <input type="text" id="nib" name="nib" class="form-control" inputmode="numeric" maxlength="20" placeholder="13 digit angka" value="<?= htmlspecialchars($nib); ?>" autocomplete="off">
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="npwp">NPWP</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-file-invoice"></i></span>
                        <input type="text" id="npwp" name="npwp" class="form-control" inputmode="numeric" maxlength="25" placeholder="15 atau 16 digit (titik dan strip boleh)" value="<?= htmlspecialchars($npwp); ?>" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label" for="no_hp">Nomor Handphone / Telepon <span class="req">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-phone-alt"></i></span>
                        <input type="text" id="no_hp" name="no_hp" class="form-control" required placeholder="0812xxxxxx" value="<?= htmlspecialchars($no_hp); ?>">
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="email">Alamat Email Perusahaan <span class="req">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                        <input type="email" id="email" name="email" class="form-control" required placeholder="hrd@perusahaan.com" value="<?= htmlspecialchars($email); ?>">
                    </div>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label" for="alamat">Alamat Lengkap Perusahaan <span class="req">*</span></label>
                <textarea id="alamat" name="alamat" class="form-control" rows="4" required placeholder="Tuliskan alamat lengkap beserta kode pos..."><?= htmlspecialchars($alamat); ?></textarea>
            </div>

            <!-- SUB UNIT -->
            <div class="mb-2">
                <label class="form-label" for="pilihSub">Pilih Sub Unit <span class="text-muted fw-normal">(opsional)</span></label>
                <div class="row g-2">
                    <div class="col-md-7">
                        <select id="pilihSub" class="form-select">
                            <option value="">-- Pilih dari perusahaan yang sudah terdaftar --</option>
                            <?php while ($pl = mysqli_fetch_assoc($daftar_pilihan)): ?>
                                <option value="<?= (int)$pl['id_bu']; ?>" data-nama="<?= e($pl['nama_badan_usaha']); ?>" data-alamat="<?= e($pl['alamat']); ?>"><?= e($pl['nama_badan_usaha']); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-5 d-flex gap-2">
                        <button type="button" class="btn btn-kp-outline" id="btnPilihSub"><i class="fas fa-check"></i> Pilih</button>
                        <button type="button" class="btn btn-kp-outline" id="btnBaruSub"><i class="fas fa-plus"></i> Tambah sub unit baru</button>
                    </div>
                </div>
                <div class="form-text">Sub unit = cabang atau unit usaha dari perusahaan ini. Kabupaten/kota diisi manual pada daftar di bawah.</div>
            </div>
            <div class="kp-table-wrap mb-4" style="max-height:none;border:1px solid var(--kp-border);border-radius:10px">
                <table class="kp-table" id="tabelSub">
                    <thead><tr><th class="idx">No</th><th style="min-width:230px">Nama Perusahaan</th><th style="min-width:170px">Kabupaten / Kota</th><th style="min-width:260px">Alamat</th><th class="ctr" style="width:60px">Aksi</th></tr></thead>
                    <tbody id="bodySub"></tbody>
                </table>
                <div id="kosongSub" class="kp-empty" style="padding:22px"><i class="fas fa-sitemap" style="font-size:22px"></i>Belum ada sub unit.</div>
            </div>

            <div class="kp-formfoot">
                <a href="master_badan_usaha.php" class="btn btn-ghost px-4">Batal</a>
                <button type="submit" name="simpan_bu" class="btn btn-kp px-4"><i class="fas fa-save"></i> Simpan Data Master</button>
            </div>
        </form>
    </div>
</div>

<?php
$awal_sub = json_encode($sub_rows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
kp_foot('<script>const AWAL_SUB = ' . $awal_sub . ';</script>' . <<<'JS'
<script>
(function () {
    var body = document.getElementById('bodySub');
    function nomori() {
        Array.prototype.forEach.call(body.rows, function (r, i) { r.cells[0].textContent = i + 1; });
        document.getElementById('kosongSub').style.display = body.rows.length ? 'none' : '';
    }
    function tambahBaris(nama, kab, alamat) {
        var tr = document.createElement('tr');
        tr.innerHTML = '<td class="idx"></td>' +
            '<td><input name="sub_nama[]" class="form-control form-control-sm" maxlength="150" placeholder="Nama sub unit / perusahaan"></td>' +
            '<td><input name="sub_kab[]" class="form-control form-control-sm" maxlength="100" placeholder="Kabupaten / Kota"></td>' +
            '<td><input name="sub_alamat[]" class="form-control form-control-sm" maxlength="500" placeholder="Alamat"></td>' +
            '<td class="ctr"><button type="button" class="btn btn-del btn-icon btn-sm" title="Hapus sub unit" aria-label="Hapus sub unit"><i class="fas fa-trash"></i></button></td>';
        var ins = tr.querySelectorAll('input');
        ins[0].value = nama || ''; ins[1].value = kab || ''; ins[2].value = alamat || '';
        tr.querySelector('button').addEventListener('click', function () { tr.remove(); nomori(); });
        body.appendChild(tr); nomori();
        return ins;
    }
    AWAL_SUB.forEach(function (r) { tambahBaris(r.nama, r.kab, r.alamat); });
    nomori();
    document.getElementById('btnBaruSub').addEventListener('click', function () { tambahBaris('', '', '')[0].focus(); });
    document.getElementById('btnPilihSub').addEventListener('click', function () {
        var sel = document.getElementById('pilihSub'), opt = sel.options[sel.selectedIndex];
        if (!sel.value) { sel.focus(); return; }
        var nama = opt.getAttribute('data-nama'), ada = false;
        Array.prototype.forEach.call(body.querySelectorAll('input[name="sub_nama[]"]'), function (i) { if (i.value.trim().toLowerCase() === nama.toLowerCase()) ada = true; });
        if (!ada) tambahBaris(nama, '', opt.getAttribute('data-alamat'))[1].focus();
        sel.value = '';
    });
})();
</script>
JS);
