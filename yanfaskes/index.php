<?php
require_once __DIR__ . '/config.php';
require_login_modul();
require_once __DIR__ . '/berkas_lib.php';
$pdo = db();
$jenis = jenis_aktif();   // FKTP atau FKRTL
$tahun = tahun_aktif();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'salin_tahun') {
    csrf_check();
    $jenisPost = strtoupper((string)($_POST['jenis'] ?? ''));
    if (in_array($jenisPost, JENIS_FASKES, true)) {
        $jenis = $jenisPost;
        $_SESSION['rk_jenis'] = $jenis;
    }
    $sumberTahun = (int)($_POST['sumber_tahun'] ?? 0);
    if ($sumberTahun < 2020 || $sumberTahun > 2100 || $sumberTahun === $tahun) {
        $_SESSION['flash_err'] = 'Tahun sumber tidak valid.';
    } else {
        $qSrc = $pdo->prepare('SELECT kode, nama, kab_kota, kecamatan, kelurahan, alamat, tipe, jumlah_peserta, pic FROM rk_faskes WHERE jenis = ? AND tahun = ?');
        $qSrc->execute([$jenis, $sumberTahun]);
        $srcRows = $qSrc->fetchAll();
        if (!$srcRows) {
            $_SESSION['flash_err'] = 'Tidak ada data ' . $jenis . ' pada tahun ' . $sumberTahun . '.';
        } else {
            $ins = $pdo->prepare("INSERT IGNORE INTO rk_faskes (kode, nama, kab_kota, kecamatan, kelurahan, alamat, tipe, jumlah_peserta, status_berkas, pic, jenis, tahun) VALUES (?,?,?,?,?,?,?,?,'BELUM',?,?,?)");
            $copied = 0;
            $pdo->beginTransaction();
            try {
                foreach ($srcRows as $sr) {
                    $ins->execute([$sr['kode'], $sr['nama'], $sr['kab_kota'], $sr['kecamatan'], $sr['kelurahan'], $sr['alamat'], $sr['tipe'], $sr['jumlah_peserta'], $sr['pic'], $jenis, $tahun]);
                    $copied += $ins->rowCount();
                }
                $pdo->commit();
                $_SESSION['flash_ok'] = $copied . ' data master ' . $jenis . ' berhasil disalin dari tahun ' . $sumberTahun . ' ke tahun ' . $tahun . '.';
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $_SESSION['flash_err'] = 'Gagal menyalin data faskes.';
            }
        }
    }
    $qs = $_GET;
    $qs['jenis'] = $jenis;
    $qs['tahun'] = $tahun;
    header('Location: index.php?' . http_build_query($qs));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus_faskes') {
    csrf_check();
    $jenisPost = strtoupper((string)($_POST['jenis'] ?? ''));
    if (in_array($jenisPost, JENIS_FASKES, true)) {
        $jenis = $jenisPost;
        $_SESSION['rk_jenis'] = $jenis;
    }
    $hapusId = (int)($_POST['faskes_id'] ?? 0);
    $st = $pdo->prepare('SELECT id, nama FROM rk_faskes WHERE id = ? AND jenis = ? AND tahun = ?');
    $st->execute([$hapusId, $jenis, $tahun]);
    $target = $st->fetch();
    if ($target) {
        try {
            $fq = $pdo->prepare('SELECT nama_file FROM rk_berkas WHERE faskes_id = ?');
            $fq->execute([$hapusId]);
            foreach ($fq->fetchAll(PDO::FETCH_COLUMN) as $fn) {
                $path = RK_BERKAS_DIR . '/' . basename((string)$fn);
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        } catch (Throwable $ex) { /* abaikan jika tabel rk_berkas belum ada */ }
        try {
            $pdo->prepare('DELETE FROM rk_fkrtl_profil WHERE faskes_id = ?')->execute([$hapusId]);
        } catch (Throwable $ex) { /* abaikan jika tabel rk_fkrtl_profil belum ada */ }
        $pdo->prepare('DELETE FROM rk_faskes WHERE id = ? AND jenis = ? AND tahun = ?')->execute([$hapusId, $jenis, $tahun]);
        $_SESSION['flash_ok'] = 'Data ' . $jenis . ' "' . $target['nama'] . '" berhasil dihapus.';
    } else {
        $_SESSION['flash_err'] = 'Data ' . $jenis . ' tidak ditemukan.';
    }
    $qs = $_GET;
    $qs['jenis'] = $jenis;
    header('Location: index.php?' . http_build_query($qs));
    exit;
}

$flashOk = $_SESSION['flash_ok'] ?? null;
$flashErr = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash_ok'], $_SESSION['flash_err']);

$judul = 'Daftar Faskes'; require __DIR__ . '/header.php';
rk_clean_item_prefixes($pdo);
$q = trim($_GET['q'] ?? ''); $kab = $_GET['kab'] ?? ''; $tipe = $_GET['tipe'] ?? ''; $st = $_GET['status'] ?? ''; $klf = $_GET['kl'] ?? ''; if (!isset(KL_STATUS[$klf])) $klf = '';
$page = max(1, (int)($_GET['page'] ?? 1)); $per = 25;
$w = ['f.jenis = :jenis', 'f.tahun = :tahun']; $p = [':jenis' => $jenis, ':tahun' => $tahun];
if ($q !== '')    { $w[] = '(f.nama LIKE :q1 OR f.kode LIKE :q2)'; $p[':q1'] = $p[':q2'] = "%$q%"; }
if ($kab !== '')  { $w[] = 'f.kab_kota = :kab';  $p[':kab'] = $kab; }
if ($tipe !== '') { $w[] = 'f.tipe = :tipe';     $p[':tipe'] = $tipe; }
if ($st !== '')   { $w[] = 'f.status_berkas = :st'; $p[':st'] = $st; }
$sqlw = $w ? 'WHERE ' . implode(' AND ', $w) : '';
if ($klf !== '') {   // filter status kelengkapan (dihitung per faskes dari isi datanya)
    $s0 = $pdo->prepare("SELECT f.id FROM rk_faskes f $sqlw"); $s0->execute($p);
    $idsOk = array_keys(array_filter(kl_hitung($pdo, $jenis, $s0->fetchAll(PDO::FETCH_COLUMN), $tahun), fn($k) => $k['status'] === $klf));
    $w[] = $idsOk ? 'f.id IN (' . implode(',', $idsOk) . ')' : '0=1'; $sqlw = 'WHERE ' . implode(' AND ', $w);
}
$c = $pdo->prepare("SELECT COUNT(*) FROM rk_faskes f $sqlw"); $c->execute($p); $total = (int)$c->fetchColumn();
$pages = max(1, (int)ceil($total / $per)); $page = min($page, $pages); $off = ($page - 1) * $per;

if ($jenis === 'FKRTL') {
    $s = $pdo->prepare("SELECT f.* FROM rk_faskes f $sqlw ORDER BY f.kab_kota, f.nama LIMIT $per OFFSET $off");
    $s->execute($p); $rows = $s->fetchAll();
} else {
    $s = $pdo->prepare("SELECT f.*, (SELECT COUNT(*) FROM rk_faskes_item fi JOIN rk_item i ON i.id=fi.item_id
        WHERE fi.faskes_id=f.id AND fi.nilai='TIDAK' AND i.kelompok IN ('ALAT','OBAT','KOMITMEN')) AS kurang
        FROM rk_faskes f $sqlw ORDER BY f.kab_kota, f.nama LIMIT $per OFFSET $off");
    $s->execute($p); $rows = $s->fetchAll();
}

$kl = kl_hitung($pdo, $jenis, array_column($rows, 'id'), $tahun);
$qk = $pdo->prepare('SELECT DISTINCT kab_kota FROM rk_faskes WHERE jenis = :j AND tahun = :t AND kab_kota IS NOT NULL ORDER BY 1'); $qk->execute([':j' => $jenis, ':t' => $tahun]);
$kabs = $qk->fetchAll(PDO::FETCH_COLUMN);
$qt = $pdo->prepare('SELECT DISTINCT tipe FROM rk_faskes WHERE jenis = :j AND tahun = :t AND tipe IS NOT NULL ORDER BY 1'); $qt->execute([':j' => $jenis, ':t' => $tahun]);
$tipes = $qt->fetchAll(PDO::FETCH_COLUMN);
$opt = fn($list, $sel) => implode('', array_map(fn($x) => '<option' . ($x === $sel ? ' selected' : '') . '>' . e($x) . '</option>', $list));

// Data tambahan khusus tampilan Checklist FKRTL di Daftar FKRTL
$totBagian = []; $skor = []; $ada = []; $tdk = []; $lay = []; $topFkrtl = [];
if ($jenis === 'FKRTL') {
    $totBagian = $pdo->query("SELECT bagian, COUNT(*) n FROM rk_fkrtl_item WHERE tipe='INPUT' GROUP BY bagian")->fetchAll(PDO::FETCH_KEY_PAIR);
    $rowIds = array_map('intval', array_column($rows, 'id'));
    if ($rowIds) {
        $inSql = implode(',', $rowIds);
        try {
            foreach ($pdo->query("SELECT faskes_id, skor_kepatuhan FROM rk_fkrtl_profil WHERE faskes_id IN ($inSql)") as $r) {
                $skor[(int)$r['faskes_id']] = $r['skor_kepatuhan'];
            }
        } catch (Throwable $ex) { }
        foreach ($pdo->query("SELECT n.faskes_id, i.bagian, SUM(n.nilai='ADA') a, SUM(n.nilai='TIDAK') t
                              FROM rk_fkrtl_nilai n JOIN rk_fkrtl_item i ON i.id=n.item_id
                              WHERE n.faskes_id IN ($inSql) GROUP BY n.faskes_id, i.bagian") as $r) {
            $ada[(int)$r['faskes_id']][$r['bagian']] = (int)$r['a'];
            $tdk[(int)$r['faskes_id']][$r['bagian']] = (int)$r['t'];
        }
        foreach ($pdo->query("SELECT faskes_id, bagian FROM rk_fkrtl_layanan WHERE faskes_id IN ($inSql)") as $r) {
            $lay[(int)$r['faskes_id']][$r['bagian']] = true;
        }
    }
    $sTop = $pdo->prepare("SELECT i.bagian, i.nomor, i.teks, COUNT(*) n
                           FROM rk_fkrtl_nilai n JOIN rk_fkrtl_item i ON i.id=n.item_id JOIN rk_faskes f ON f.id=n.faskes_id
                           $sqlw AND n.nilai='TIDAK' GROUP BY i.id ORDER BY n DESC, i.urut LIMIT 10");
    $sTop->execute($p);
    $topFkrtl = $sTop->fetchAll();
}
?>
<div class="rk-pagehead">
    <div>
        <h5><?= $jenis === 'FKRTL' ? 'Daftar FKRTL &amp; Checklist Dokumen' . ($kab !== '' ? ' &ndash; ' . e($kab) : '') : 'Daftar FKTP' ?> <span class="badge text-bg-light border fw-semibold"><?= (int)$tahun ?></span></h5>
        <div class="rk-sub"><?= $jenis === 'FKRTL' ? 'Kelengkapan dokumen persyaratan tiap rumah sakit (Bagian A s.d. E), status berkas, dan tindak lanjut.' : 'Cari faskes, lihat status kelengkapan datanya, lalu buka untuk memeriksa atau mengubah isiannya.' ?></div>
    </div>
    <?php if ($jenis === 'FKRTL'): ?>
    <div class="d-flex gap-2 no-print">
        <a class="btn btn-sm btn-primary" href="export_fkrtl.php<?= $kab !== '' ? '?kab=' . urlencode($kab) : '' ?>">Unduh CSV</a>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">Cetak</button>
    </div>
    <?php endif; ?>
</div>

<?php if ($flashOk): ?><div class="alert alert-success py-2 no-print"><?= e($flashOk) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-danger py-2 no-print"><?= e($flashErr) ?></div><?php endif; ?>

<form class="card rk-filter p-3 mb-3 no-print"><div class="row g-2">
 <div class="col-md-2"><input name="q" value="<?= e($q) ?>" class="form-control" placeholder="Cari nama / kode faskes"></div>
 <div class="col-md-2"><select name="kab" class="form-select"><option value="">Semua Kab/Kota</option><?= $opt($kabs, $kab) ?></select></div>
 <div class="col-md-2"><select name="tipe" class="form-select"><option value="">Semua Tipe</option><?= $opt($tipes, $tipe) ?></select></div>
 <div class="col-md-2"><select name="kl" class="form-select"><option value="">Semua Kelengkapan</option>
   <?php foreach (KL_STATUS as $k => $d): ?><option value="<?= $k ?>" <?= $klf === $k ? 'selected' : '' ?>><?= e($d['label']) ?></option><?php endforeach; ?></select></div>
 <div class="col-md-2"><select name="status" class="form-select"><option value="">Semua Status Berkas</option>
   <?php foreach (['LENGKAP','TIDAK LENGKAP','BELUM'] as $x): ?><option value="<?= $x ?>" <?= $st === $x ? 'selected' : '' ?>><?= $x === 'BELUM' ? 'BELUM DICEK' : $x ?></option><?php endforeach; ?></select></div>
 <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill">Cari</button><a class="btn btn-outline-secondary" href="?jenis=<?= e($jenis) ?>">Reset</a></div></div></form>

<?php if ($jenis === 'FKRTL'): ?>
 <?php if (!$totBagian): ?><div class="alert alert-warning">Butir checklist belum ada. Jalankan <code>migrasi_fkrtl_checklist.sql</code> di phpMyAdmin terlebih dahulu.</div><?php endif; ?>
 <div class="card p-3 mb-3">
  <div class="d-flex justify-content-between align-items-center mb-2">
   <p class="text-muted small mb-0"><?= $total ?> FKRTL ditemukan</p>
   <div class="d-flex gap-2 no-print"><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#mdlSalinTahun">Salin dari Tahun Lain</button><a class="btn btn-sm btn-primary" href="faskes_form.php?jenis=FKRTL">+ Tambah FKRTL</a></div>
  </div>
  <div class="table-responsive">
   <table class="table table-sm table-bordered table-hover align-middle mb-0">
    <thead class="table-light">
     <tr>
      <th rowspan="2">Rumah Sakit</th>
      <th rowspan="2">Kab/Kota</th>
      <th rowspan="2" class="text-center">Skor</th>
      <th rowspan="2">Berkas</th>
      <th rowspan="2">Kelengkapan Data</th>
      <?php foreach (FKRTL_BAGIAN as $b => [$pendek]): ?><th class="text-center"><?= e($b) ?>. <?= e($pendek) ?></th><?php endforeach; ?>
      <th rowspan="2" class="text-center">Tidak Ada</th>
      <th rowspan="2" class="no-print"></th>
     </tr>
     <tr class="small text-muted">
      <?php foreach (FKRTL_BAGIAN as $b => $_): ?><th class="text-center fw-normal">ada / <?= (int)($totBagian[$b] ?? 0) ?></th><?php endforeach; ?>
     </tr>
    </thead>
    <tbody>
     <?php foreach ($rows as $r): $id = (int)$r['id']; $semuaTdk = 0; ?>
      <tr>
       <td style="min-width:190px">
        <div class="fw-semibold"><?= e($r['nama']) ?></div>
        <div class="small text-muted"><?= e($r['kode']) ?><?= $r['tipe'] ? ' &middot; ' . e($r['tipe']) : '' ?></div>
       </td>
       <td class="text-nowrap"><?= e($r['kab_kota']) ?></td>
       <td class="text-center"><?= isset($skor[$id]) && $skor[$id] !== null ? e(rtrim(rtrim(number_format((float)$skor[$id], 1, ',', ''), '0'), ',')) : '-' ?></td>
       <td class="small">
        <?= badge_status($r['status_berkas']) ?>
        <?php if (!empty($r['pengiriman'])): ?><div class="text-muted mt-1"><?= e($r['pengiriman']) ?></div><?php endif; ?>
       </td>
       <td><?= kl_cell($kl[$id] ?? kl_status(0, 0, 0)) ?></td>
       <?php foreach (FKRTL_BAGIAN as $b => $_):
           $on = $b === 'A' || isset($lay[$id][$b]);
           $a = $ada[$id][$b] ?? 0;
           $t = $tdk[$id][$b] ?? 0;
           if ($on) $semuaTdk += $t;
           $tot = (int)($totBagian[$b] ?? 0);
       ?>
        <td class="text-center">
         <?php if (!$on): ?>
          <span class="text-muted">&ndash;</span>
         <?php else: ?>
          <span class="<?= $tot && $a === $tot ? 'text-success fw-bold' : '' ?>"><?= $a ?></span><?= $t ? ' <span class="text-danger small">(' . $t . ' tidak)</span>' : '' ?>
         <?php endif; ?>
        </td>
       <?php endforeach; ?>
       <td class="text-center"><?= $semuaTdk ?: '-' ?></td>
       <td class="no-print text-nowrap">
        <button type="button" class="btn btn-sm btn-primary btn-rk-edit" data-id="<?= $id ?>" data-nama="<?= e($r['nama']) ?>" data-jenis="FKRTL" data-bs-toggle="modal" data-bs-target="#mdlChecklist">Edit</button>
        <a class="btn btn-sm btn-outline-success" href="checklist.php?id=<?= $id ?>">Buka</a>
        <button type="button" class="btn btn-sm btn-outline-danger btn-rk-hapus" data-id="<?= $id ?>" data-nama="<?= e($r['nama']) ?>" data-jenis="FKRTL">Hapus</button>
       </td>
      </tr>
     <?php endforeach; if (!$rows): ?>
      <tr><td colspan="12" class="rk-kosong">Belum ada data FKRTL atau tidak sesuai filter.</td></tr>
     <?php endif; ?>
    </tbody>
   </table>
  </div>
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
   <div class="small text-muted">Tanda &ndash; = layanan tambahan tidak diselenggarakan RS tersebut (tidak dihitung). Angka hijau = semua butir bagian itu sudah &quot;Ada&quot;.</div>
   <nav class="no-print"><ul class="pagination pagination-sm mb-0">
   <?php for ($i = max(1, $page - 3); $i <= min($pages, $page + 3); $i++): ?>
    <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(array_merge($_GET, ['page' => $i]))) ?>"><?= $i ?></a></li>
   <?php endfor; ?></ul></nav>
  </div>
 </div>

 <div class="card p-3 mb-4">
  <h6>10 butir yang paling sering &quot;Tidak Ada&quot;</h6>
  <table class="table table-sm table-bordered mb-0">
   <thead class="table-light"><tr><th>Bagian</th><th>Butir</th><th class="text-center">Jumlah RS</th></tr></thead>
   <tbody>
    <?php foreach ($topFkrtl as $r): ?>
     <tr><td><?= e($r['bagian']) ?></td><td><?= e(trim($r['nomor'] . ' ' . rk_bersihkan_label((string)$r['teks']))) ?></td><td class="text-center"><?= (int)$r['n'] ?></td></tr>
    <?php endforeach; if (!$topFkrtl): ?>
     <tr><td colspan="3" class="text-muted">Belum ada butir yang ditandai &quot;Tidak Ada&quot;.</td></tr>
    <?php endif; ?>
   </tbody>
  </table>
 </div>
<?php else: ?>
<div class="card p-3"><div class="d-flex justify-content-between align-items-center mb-2"><p class="text-muted small mb-0"><?= $total ?> <?= e($jenis) ?> ditemukan</p>
 <div class="d-flex gap-2 no-print"><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#mdlSalinTahun">Salin dari Tahun Lain</button><a class="btn btn-sm btn-primary" href="faskes_form.php?jenis=<?= e($jenis) ?>">+ Tambah <?= e($jenis) ?></a></div></div>
<div class="table-responsive"><table class="table table-sm table-hover align-middle">
<thead class="table-light"><tr><th>Faskes</th><th>Kab/Kota</th><th>Tipe</th><th>Status Berkas</th><th>Kelengkapan Data</th><th class="text-center">Alat/Obat Tidak Ada</th><th>PIC</th><th class="rk-opsi">Catatan</th><th class="no-print"></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
 <td style="min-width:180px"><div class="fw-semibold"><?= e($r['nama']) ?></div><div class="small text-muted"><?= e($r['kode']) ?></div></td><td class="text-nowrap"><?= e($r['kab_kota']) ?></td><td class="small"><?= e($r['tipe']) ?></td>
 <td><?= badge_status($r['status_berkas']) ?></td><td><?= kl_cell($kl[(int)$r['id']] ?? kl_status(0, 0, 0)) ?></td><td class="text-center"><?= (int)$r['kurang'] ?: '-' ?></td><td><?= e($r['pic']) ?></td>
 <td class="small rk-trunc rk-opsi" title="<?= e($r['catatan_rekred'] ?? '') ?>"><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', (string)($r['catatan_rekred'] ?? '')), 0, 80, '…')) ?></td>
 <td class="no-print text-nowrap">
  <button type="button" class="btn btn-sm btn-primary btn-rk-edit" data-id="<?= (int)$r['id'] ?>" data-nama="<?= e($r['nama']) ?>" data-jenis="<?= e($jenis) ?>" data-bs-toggle="modal" data-bs-target="#mdlChecklist">Edit</button>
  <a class="btn btn-sm btn-outline-secondary" href="detail.php?id=<?= (int)$r['id'] ?>">Detail</a>
  <button type="button" class="btn btn-sm btn-outline-danger btn-rk-hapus" data-id="<?= (int)$r['id'] ?>" data-nama="<?= e($r['nama']) ?>" data-jenis="<?= e($jenis) ?>">Hapus</button></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="9" class="rk-kosong">Belum ada data. Gunakan menu Import.</td></tr><?php endif; ?>
</tbody></table></div>
<nav class="no-print"><ul class="pagination pagination-sm mb-0">
<?php for ($i = max(1, $page - 3); $i <= min($pages, $page + 3); $i++): ?>
 <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query(array_merge($_GET, ['page' => $i]))) ?>"><?= $i ?></a></li>
<?php endfor; ?></ul></nav></div>
<?php endif; ?>


<div class="modal fade" id="mdlSalinTahun" tabindex="-1" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered">
  <form method="post" action="?<?= e(http_build_query(array_merge($_GET, ['jenis' => $jenis, 'tahun' => $tahun]))) ?>" class="modal-content">
   <?= csrf_field() ?>
   <input type="hidden" name="aksi" value="salin_tahun">
   <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
   <div class="modal-header"><h5 class="modal-title">Salin Daftar <?= e($jenis) ?> ke Tahun <?= (int)$tahun ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
   <div class="modal-body">
    <p class="small text-muted">Menyalin identitas faskes (kode, nama, kab/kota, alamat, tipe, PIC) dari tahun sebelumnya ke tahun <strong><?= (int)$tahun ?></strong> dengan status awal <strong>BELUM DICEK</strong>. Faskes yang kodenya sudah ada di tahun <?= (int)$tahun ?> tidak akan ditimpa.</p>
    <label class="form-label" for="selSumberTahun">Pilih Tahun Sumber</label>
    <select id="selSumberTahun" name="sumber_tahun" class="form-select" required>
     <?php foreach (rk_daftar_tahun($pdo) as $thOpt): if ((int)$thOpt === $tahun) continue; ?>
      <option value="<?= (int)$thOpt ?>" <?= (int)$thOpt === ($tahun - 1) ? 'selected' : '' ?>><?= (int)$thOpt ?></option>
     <?php endforeach; ?>
    </select>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary">Salin Data</button></div>
  </form>
 </div>
</div>

<form method="post" id="frmHapusFaskes" action="?<?= e(http_build_query(array_merge($_GET, ['jenis' => $jenis]))) ?>" class="d-none">
 <?= csrf_field() ?>
 <input type="hidden" name="aksi" value="hapus_faskes">
 <input type="hidden" name="jenis" id="hapusFaskesJenis" value="<?= e($jenis) ?>">
 <input type="hidden" name="faskes_id" id="hapusFaskesId" value="">
</form>

<div class="modal fade" id="mdlChecklist" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl"><div class="modal-content">
 <div class="modal-header"><h5 class="modal-title">Edit Faskes</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
 <div class="modal-body p-0"><iframe title="Edit faskes" src="about:blank" style="width:100%;height:78vh;border:0"></iframe></div></div></div></div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const m = document.getElementById('mdlChecklist'), fr = m.querySelector('iframe'), tt = m.querySelector('.modal-title');
  document.querySelectorAll('.btn-rk-edit').forEach(b => b.addEventListener('click', () => { tt.textContent = b.dataset.nama; fr.src = (b.dataset.jenis === 'FKRTL' ? 'checklist.php' : 'detail.php') + '?id=' + b.dataset.id + '&embed=1'; }));
  m.addEventListener('hidden.bs.modal', () => { fr.src = 'about:blank'; });
  window.addEventListener('message', ev => { if (ev.origin === location.origin && (ev.data === 'rk-close' || ev.data === 'rk-saved')) bootstrap.Modal.getInstance(m).hide(); if (ev.data === 'rk-saved') setTimeout(() => location.reload(), 250); });

  const frmHapus = document.getElementById('frmHapusFaskes');
  const inpHapusId = document.getElementById('hapusFaskesId');
  const inpHapusJenis = document.getElementById('hapusFaskesJenis');
  document.querySelectorAll('.btn-rk-hapus').forEach(b => b.addEventListener('click', () => {
    const nama = b.dataset.nama || 'faskes ini';
    const jns = b.dataset.jenis || 'Faskes';
    if (!confirm('Hapus data ' + jns + ' "' + nama + '" beserta seluruh isian dan berkas lampirannya?')) return;
    inpHapusId.value = b.dataset.id;
    inpHapusJenis.value = jns;
    frmHapus.submit();
  }));
});
</script>
<?php require __DIR__ . '/footer.php';
