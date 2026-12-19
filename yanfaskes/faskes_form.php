<?php
// Tambah faskes baru atau ubah identitas faskes (FKTP maupun FKRTL).
require_once __DIR__ . '/config.php'; require_login_modul();
$pdo = db(); $id = (int)($_GET['id'] ?? 0); $f = null; $pr = null;
if ($id) {
    $s = $pdo->prepare('SELECT * FROM rk_faskes WHERE id=?'); $s->execute([$id]); $f = $s->fetch();
    if (!$f) { http_response_code(404); exit('Faskes tidak ditemukan.'); }
    $jenis = in_array($f['jenis'] ?? '', JENIS_FASKES, true) ? $f['jenis'] : 'FKTP'; $_SESSION['rk_jenis'] = $jenis;
    $tahun = (int)($f['tahun'] ?? tahun_aktif()); $_SESSION['rk_tahun'] = $tahun;
} else { $jenis = jenis_aktif(); $tahun = tahun_aktif(); }
if ($jenis === 'FKRTL') { try { $s = $pdo->prepare('SELECT * FROM rk_fkrtl_profil WHERE faskes_id=?'); $s->execute([$id]); $pr = $s->fetch() ?: null; } catch (Throwable $ex) { $pr = null; } }

$err = ''; $in = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $c = fn($k, $m) => ($v = trim(mb_substr((string)($_POST[$k] ?? ''), 0, $m))) === '' ? null : $v;
    $in = ['kode' => $c('kode', 20), 'nama' => $c('nama', 150), 'kab_kota' => $c('kab_kota', 60), 'kecamatan' => $c('kecamatan', 60), 'kelurahan' => $c('kelurahan', 60),
           'alamat' => $c('alamat', 255), 'tipe' => $c('tipe', 40), 'pengiriman' => $c('pengiriman', 60), 'jadwal' => $c('jadwal', 60), 'pic' => $c('pic', 100),
           'catatan_rekred' => $c('catatan_rekred', 2000),
           'status_berkas' => in_array($_POST['status_berkas'] ?? '', ['LENGKAP', 'TIDAK LENGKAP', 'BELUM'], true) ? $_POST['status_berkas'] : 'BELUM'];
    $pes = preg_replace('/\D/', '', (string)($_POST['jumlah_peserta'] ?? '')); $in['jumlah_peserta'] = $pes === '' ? null : (int)$pes;
    $skor = str_replace(',', '.', trim((string)($_POST['skor_kepatuhan'] ?? '')));
    $prof = ['skor' => ($skor !== '' && is_numeric($skor) && $skor >= 0 && $skor <= 100) ? round((float)$skor, 1) : null,
             'ketua' => $c('tim_ketua', 60), 'telp' => $c('tim_telp', 30), 'anggota' => $c('tim_anggota', 200)];
    if ($in['kode'] === null || $in['nama'] === null) $err = 'Kode dan nama faskes wajib diisi.';
    elseif ($skor !== '' && $prof['skor'] === null) $err = 'Skor kepatuhan harus angka 0 sampai 100.';
    else {
        $u = $pdo->prepare('SELECT id FROM rk_faskes WHERE kode=? AND tahun=? AND id<>?'); $u->execute([$in['kode'], $tahun, $id]);
        if ($u->fetch()) $err = 'Kode ' . $in['kode'] . ' sudah dipakai faskes lain.';
    }
    if ($err === '') {
        $pdo->beginTransaction();
        $kol = ['kode', 'nama', 'kab_kota', 'kecamatan', 'kelurahan', 'alamat', 'tipe', 'jumlah_peserta', 'status_berkas', 'pengiriman', 'jadwal', 'pic', 'catatan_rekred'];
        $val = array_map(fn($k) => $in[$k], $kol);
        if ($id) { $pdo->prepare('UPDATE rk_faskes SET ' . implode('=?, ', $kol) . '=? WHERE id=?')->execute([...$val, $id]); }
        else { $pdo->prepare('INSERT INTO rk_faskes (' . implode(',', $kol) . ',jenis,tahun) VALUES (' . implode(',', array_fill(0, count($kol) + 2, '?')) . ')')->execute([...$val, $jenis, $tahun]); $id = (int)$pdo->lastInsertId(); }
        if ($jenis === 'FKRTL') {
            try {
                $pdo->prepare('INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tim_ketua,tim_telp,tim_anggota) VALUES (?,?,?,?,?)
                               ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota)')
                    ->execute([$id, $prof['skor'], $prof['ketua'], $prof['telp'], $prof['anggota']]);
            } catch (Throwable $ex) { $pdo->rollBack(); $err = 'Tabel rk_fkrtl_profil belum ada. Import data_fkrtl_2026.sql terlebih dahulu.'; }
        }
        if ($err === '') { $pdo->commit(); header('Location: ' . ($jenis === 'FKRTL' ? 'checklist.php?id=' : 'detail.php?id=') . $id . '&ok=1'); exit; }
    }
    $f = array_merge($f ?: [], $in); $pr = ['skor_kepatuhan' => $_POST['skor_kepatuhan'] ?? '', 'tim_ketua' => $prof['ketua'], 'tim_telp' => $prof['telp'], 'tim_anggota' => $prof['anggota']];
}

$ops = fn($kol) => $pdo->prepare("SELECT DISTINCT $kol FROM rk_faskes WHERE jenis=? AND tahun=? AND $kol IS NOT NULL ORDER BY 1");
$q = $ops('kab_kota'); $q->execute([$jenis, $tahun]); $kabs = $q->fetchAll(PDO::FETCH_COLUMN);
$q = $ops('tipe'); $q->execute([$jenis, $tahun]); $tipes = $q->fetchAll(PDO::FETCH_COLUMN);
$v = fn($k) => e($f[$k] ?? '');
$judul = $id ? 'Ubah Identitas ' . $jenis : 'Tambah ' . $jenis; require __DIR__ . '/header.php';
?>
<div class="card p-3 mb-4"><h5><?= e($judul) ?></h5>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>
<form method="post"><?= csrf_field() ?><div class="row g-3">
 <div class="col-md-3"><label class="form-label">Kode Faskes *</label><input name="kode" maxlength="20" required class="form-control" value="<?= $v('kode') ?>"></div>
 <div class="col-md-9"><label class="form-label">Nama Faskes *</label><input name="nama" maxlength="150" required class="form-control" value="<?= $v('nama') ?>"></div>
 <div class="col-md-4"><label class="form-label">Kab/Kota</label><input name="kab_kota" maxlength="60" list="dl-kab" class="form-control" value="<?= $v('kab_kota') ?>">
  <datalist id="dl-kab"><?php foreach ($kabs as $x): ?><option value="<?= e($x) ?>"><?php endforeach; ?></datalist></div>
 <div class="col-md-4"><label class="form-label">Kecamatan</label><input name="kecamatan" maxlength="60" class="form-control" value="<?= $v('kecamatan') ?>"></div>
 <div class="col-md-4"><label class="form-label">Kelurahan</label><input name="kelurahan" maxlength="60" class="form-control" value="<?= $v('kelurahan') ?>"></div>
 <div class="col-md-8"><label class="form-label">Alamat</label><input name="alamat" maxlength="255" class="form-control" value="<?= $v('alamat') ?>"></div>
 <div class="col-md-4"><label class="form-label">Tipe Faskes</label><input name="tipe" maxlength="40" list="dl-tipe" class="form-control" value="<?= $v('tipe') ?>">
  <datalist id="dl-tipe"><?php foreach ($tipes as $x): ?><option value="<?= e($x) ?>"><?php endforeach; ?></datalist></div>
 <div class="col-md-3"><label class="form-label">Jumlah Peserta</label><input name="jumlah_peserta" inputmode="numeric" class="form-control" value="<?= $v('jumlah_peserta') ?>"></div>
 <div class="col-md-3"><label class="form-label">Status Berkas</label><select name="status_berkas" class="form-select">
  <?php foreach (['BELUM' => 'Belum dicek', 'LENGKAP' => 'Lengkap', 'TIDAK LENGKAP' => 'Tidak lengkap'] as $k => $lb): ?><option value="<?= $k ?>" <?= ($f['status_berkas'] ?? 'BELUM') === $k ? 'selected' : '' ?>><?= $lb ?></option><?php endforeach; ?></select></div>
 <div class="col-md-3"><label class="form-label">Pengiriman Berkas</label><input name="pengiriman" maxlength="60" class="form-control" value="<?= $v('pengiriman') ?>" placeholder="mis. Sudah Mengirim"></div>
 <div class="col-md-3"><label class="form-label">Jadwal</label><input name="jadwal" maxlength="60" class="form-control" value="<?= $v('jadwal') ?>" placeholder="mis. 26/10/2026 09.00 sd selesai"></div>
 <div class="col-md-6"><label class="form-label">PIC</label><input name="pic" maxlength="100" class="form-control" value="<?= $v('pic') ?>"></div>
 <?php if ($jenis === 'FKRTL'): ?>
 <div class="col-md-3"><label class="form-label">Skor Kepatuhan (0-100)</label><input name="skor_kepatuhan" inputmode="decimal" class="form-control" value="<?= e($pr['skor_kepatuhan'] ?? '') ?>"></div>
 <div class="col-md-3"><label class="form-label">Ketua Tim</label><input name="tim_ketua" maxlength="60" class="form-control" value="<?= e($pr['tim_ketua'] ?? '') ?>"></div>
 <div class="col-md-4"><label class="form-label">Telepon Tim</label><input name="tim_telp" maxlength="30" class="form-control" value="<?= e($pr['tim_telp'] ?? '') ?>"></div>
 <div class="col-md-8"><label class="form-label">Anggota Tim</label><input name="tim_anggota" maxlength="200" class="form-control" value="<?= e($pr['tim_anggota'] ?? '') ?>" placeholder="pisahkan dengan koma"></div>
 <?php endif; ?>
 <div class="col-12"><label class="form-label">Catatan Hasil Rekredensialing</label><textarea name="catatan_rekred" rows="4" maxlength="2000" class="form-control"><?= $v('catatan_rekred') ?></textarea></div>
</div>
<div class="d-flex gap-2 mt-3"><button class="btn btn-primary">Simpan</button>
 <a class="btn btn-outline-secondary" href="<?= $id ? ($jenis === 'FKRTL' ? 'checklist.php?id=' : 'detail.php?id=') . $id : 'index.php?jenis=' . e($jenis) ?>">Batal</a></div></form></div>
<?php require __DIR__ . '/footer.php';
