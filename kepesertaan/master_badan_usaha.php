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

// NPWP 15 digit ditampilkan 99.999.999.9-999.999; 16 digit apa adanya
function format_npwp(string $d): string {
    if (strlen($d) === 15) return substr($d,0,2).'.'.substr($d,2,3).'.'.substr($d,5,3).'.'.substr($d,8,1).'-'.substr($d,9,3).'.'.substr($d,12,3);
    return $d;
}

// Proses Hapus Data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus'])) {
    $id_bu = intval($_POST['hapus']);
    mysqli_query($koneksi, "DELETE FROM master_sub_unit WHERE id_bu = $id_bu");
    mysqli_query($koneksi, "DELETE FROM master_badan_usaha WHERE id_bu = $id_bu");
    header("Location: master_badan_usaha.php?pesan=dihapus");
    exit;
}

// Mengambil seluruh data
$data_bu = mysqli_query($koneksi, "SELECT * FROM master_badan_usaha ORDER BY nama_badan_usaha ASC");
$jumlah = mysqli_num_rows($data_bu);
$sub_per_bu = [];
$qs = mysqli_query($koneksi, "SELECT * FROM master_sub_unit ORDER BY nama_sub_unit ASC");
while ($sb = mysqli_fetch_assoc($qs)) $sub_per_bu[(int)$sb['id_bu']][] = $sb;

kp_head('Master Data Badan Usaha', 'master');
kp_pagehead(
    'Master Data Badan Usaha',
    'Daftar perusahaan yang menjadi peserta dan objek rekonsiliasi.',
    ['Data Badan Usaha' => '', 'Master Data' => ''],
    '<a href="rekap_pdtt.php" class="btn btn-kp-outline"><i class="fas fa-file-invoice-dollar"></i> Buka Form Rekonsiliasi</a>'
  . '<a href="tambah_badan_usaha.php" class="btn btn-kp"><i class="fas fa-plus"></i> Tambah Perusahaan</a>'
);
?>

<?php if (isset($_GET['pesan'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fas fa-check-circle"></i>
        <div><strong>Berhasil!</strong> Data perusahaan telah berhasil <?= e($_GET['pesan']); ?>.</div>
        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
<?php endif; ?>

<div class="kp-card">
    <div class="kp-card-head">
        <h2><span class="kp-chip"><i class="fas fa-database"></i></span> Master Database Badan Usaha
            <span class="kp-pill green"><?= (int)$jumlah; ?> data</span></h2>
        <div class="kp-search">
            <i class="fas fa-search"></i>
            <input type="search" id="cariBu" class="form-control form-control-sm" placeholder="Cari nama, NIB, NPWP, sub unit..." aria-label="Cari perusahaan">
        </div>
    </div>
    <div class="kp-table-wrap">
        <table class="kp-table" id="tabelBu">
            <thead>
                <tr>
                    <th class="idx">No</th>
                    <th style="min-width:200px">Nama Perusahaan</th>
                    <th style="min-width:160px">Nama Pimpinan</th>
                    <th style="min-width:200px">Kontak</th>
                    <th style="min-width:260px">Alamat Perusahaan</th>
                    <th class="ctr" style="min-width:120px">Sub Unit</th>
                    <th class="ctr" style="width:130px">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $no = 1;
                if ($jumlah > 0) {
                    while ($row = mysqli_fetch_assoc($data_bu)):
                ?>
                <?php
                    $idb = (int)$row['id_bu']; $subs = $sub_per_bu[$idb] ?? [];
                    $nib_t = (string)($row['nib'] ?? ''); $npwp_t = (string)($row['npwp'] ?? '');
                    $cari = $row['nama_badan_usaha'] . ' ' . $row['nama_pimpinan'] . ' ' . $row['no_hp'] . ' ' . $row['email'] . ' ' . $row['alamat'] . ' ' . $nib_t . ' ' . $npwp_t . ' ' . format_npwp($npwp_t);
                    foreach ($subs as $sb) $cari .= ' ' . $sb['nama_sub_unit'] . ' ' . $sb['kabupaten_kota'] . ' ' . $sb['alamat'];
                ?>
                <tr data-cari="<?= e(mb_strtolower($cari)); ?>" data-buka="0">
                    <td class="idx"><?= $no++; ?></td>
                    <td>
                        <div class="kp-name"><?= e($row['nama_badan_usaha']); ?></div>
                        <?php if ($nib_t !== ''): ?><div class="kp-sub-text">NIB: <?= e($nib_t); ?></div><?php endif; ?>
                        <?php if ($npwp_t !== ''): ?><div class="kp-sub-text">NPWP: <?= e(format_npwp($npwp_t)); ?></div><?php endif; ?>
                    </td>
                    <td><?= e($row['nama_pimpinan']); ?></td>
                    <td>
                        <div><i class="fas fa-phone-alt text-muted me-2" style="font-size:11px;"></i><?= e($row['no_hp']); ?></div>
                        <div class="kp-sub-text"><i class="fas fa-envelope me-2" style="font-size:11px;"></i><?= e($row['email']); ?></div>
                    </td>
                    <td class="text-muted"><?= e($row['alamat']); ?></td>
                    <td class="ctr">
                        <?php if ($subs): ?>
                            <button type="button" class="btn btn-ghost btn-sm" style="white-space:nowrap" data-toggle-sub aria-expanded="false"><i class="fas fa-sitemap"></i> <?= count($subs); ?> sub unit <i class="fas fa-chevron-down" style="font-size:10px"></i></button>
                        <?php else: ?><span class="text-muted opacity-50">-</span><?php endif; ?>
                    </td>
                    <td class="ctr nowrap">
                        <a href="tambah_badan_usaha.php?edit=<?= (int)$row['id_bu']; ?>" class="btn btn-edit btn-icon btn-sm" title="Edit" aria-label="Edit <?= e($row['nama_badan_usaha']); ?>">
                            <i class="fas fa-pen"></i>
                        </a>
                        <button type="button" class="btn btn-del btn-icon btn-sm" title="Hapus" aria-label="Hapus <?= e($row['nama_badan_usaha']); ?>"
                                data-bs-toggle="modal" data-bs-target="#modalHapus"
                                data-id="<?= (int)$row['id_bu']; ?>" data-nama="<?= e($row['nama_badan_usaha']); ?>">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php if ($subs): ?>
                <tr class="sub-row" style="display:none">
                    <td></td>
                    <td colspan="6" style="background:#f6faf8">
                        <div class="fw-semibold mb-2" style="font-size:12.5px"><i class="fas fa-sitemap me-2 text-muted"></i>Sub unit dari <?= e($row['nama_badan_usaha']); ?></div>
                        <table class="kp-table" style="background:#fff;border:1px solid var(--kp-border)">
                            <thead><tr><th class="idx">No</th><th>Nama Perusahaan</th><th>Kabupaten / Kota</th><th>Alamat</th></tr></thead>
                            <tbody>
                            <?php foreach ($subs as $i => $sb): ?>
                                <tr><td class="idx"><?= $i + 1; ?></td><td class="kp-name"><?= e($sb['nama_sub_unit']); ?></td><td><?= e($sb['kabupaten_kota'] ?? '-'); ?></td><td class="text-muted"><?= e($sb['alamat'] ?? '-'); ?></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </td>
                </tr>
                <?php endif; ?>
                <?php
                    endwhile;
                } else {
                    echo "<tr><td colspan='7'><div class='kp-empty'><i class='fas fa-folder-open'></i>Belum ada data Master Perusahaan.<br>Silakan tambahkan perusahaan pertama.</div></td></tr>";
                }
                ?>
                <tr id="barisKosong" style="display:none"><td colspan="7"><div class="kp-empty"><i class="fas fa-search"></i>Tidak ada data yang cocok dengan pencarian.</div></td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Konfirmasi hapus -->
<div class="modal fade" id="modalHapus" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
        <form method="post" class="modal-content"><?= csrf_field() ?>
            <div class="modal-body text-center p-4">
                <div class="kp-modal-ico"><i class="fas fa-trash"></i></div>
                <h5 class="fw-bold mb-2">Hapus data perusahaan?</h5>
                <p class="text-muted mb-0">Anda akan menghapus <strong id="namaHapus"></strong> dari Master. Tindakan ini tidak dapat dibatalkan.</p>
                <input type="hidden" name="hapus" id="idHapus" value="">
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
document.getElementById('modalHapus').addEventListener('show.bs.modal', function (ev) {
    var b = ev.relatedTarget;
    document.getElementById('idHapus').value = b.getAttribute('data-id');
    document.getElementById('namaHapus').textContent = b.getAttribute('data-nama');
});
document.getElementById('cariBu').addEventListener('input', function () {
    var q = this.value.toLowerCase().trim(), ada = false;
    document.querySelectorAll('#tabelBu tbody tr[data-cari]').forEach(function (tr) {
        var cocok = tr.getAttribute('data-cari').indexOf(q) !== -1;
        tr.style.display = cocok ? '' : 'none';
        var sub = tr.nextElementSibling;
        if (sub && sub.classList.contains('sub-row')) sub.style.display = (cocok && tr.getAttribute('data-buka') === '1') ? '' : 'none';
        if (cocok) ada = true;
    });
    var k = document.getElementById('barisKosong');
    if (k) k.style.display = (!ada && q !== '' && document.querySelectorAll('#tabelBu tbody tr[data-cari]').length) ? '' : 'none';
});
document.querySelectorAll('[data-toggle-sub]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var tr = btn.closest('tr'), sub = tr.nextElementSibling, buka = tr.getAttribute('data-buka') !== '1';
        tr.setAttribute('data-buka', buka ? '1' : '0'); btn.setAttribute('aria-expanded', buka ? 'true' : 'false');
        btn.querySelector('.fa-chevron-down, .fa-chevron-up').className = 'fas ' + (buka ? 'fa-chevron-up' : 'fa-chevron-down');
        if (sub && sub.classList.contains('sub-row')) sub.style.display = buka ? '' : 'none';
    });
});
</script>
JS);
