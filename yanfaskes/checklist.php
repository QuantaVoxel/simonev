<?php
// Checklist dokumen persyaratan FKRTL per rumah sakit (sumber: Excel "Dokumen Persyaratan Kredensialing-Rekredensialing RS 2026").
require_once __DIR__ . '/config.php'; require_login_modul();
require_once __DIR__ . '/berkas_lib.php';
$pdo = db(); $id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM rk_faskes WHERE id=?'); $st->execute([$id]); $f = $st->fetch();
if (!$f) { http_response_code(404); exit('Faskes tidak ditemukan.'); }
if (($f['jenis'] ?? 'FKTP') !== 'FKRTL') { header('Location: detail.php?id=' . $id); exit; }   // checklist ini hanya untuk FKRTL
$_SESSION['rk_jenis'] = 'FKRTL';
$embed = isset($_GET['embed']);   // tampil tanpa navbar, untuk jendela popup di Daftar FKRTL

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pdo->beginTransaction();
    // layanan tambahan yang diselenggarakan (B..E)
    $aktif = array_values(array_intersect(array_diff(array_keys(FKRTL_BAGIAN), ['A']), (array)($_POST['layanan'] ?? [])));
    $pdo->prepare('DELETE FROM rk_fkrtl_layanan WHERE faskes_id=?')->execute([$id]);
    $insL = $pdo->prepare('INSERT INTO rk_fkrtl_layanan (faskes_id,bagian) VALUES (?,?)');
    foreach ($aktif as $b) $insL->execute([$id, $b]);
    // nilai tiap butir (hanya butir bertipe INPUT yang diterima)
    $valid = array_flip($pdo->query("SELECT id FROM rk_fkrtl_item WHERE tipe='INPUT'")->fetchAll(PDO::FETCH_COLUMN));
    $del = $pdo->prepare('DELETE FROM rk_fkrtl_nilai WHERE faskes_id=? AND item_id=?');
    $ups = $pdo->prepare('INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)');
    foreach ((array)($_POST['item'] ?? []) as $iid => $val) {
        $iid = (int)$iid; if (!isset($valid[$iid])) continue;
        if (in_array($val, ['ADA', 'TIDAK'], true)) $ups->execute([$id, $iid, $val]); else $del->execute([$id, $iid]);
    }
    $cat = trim(mb_substr((string)($_POST['catatan_rekred'] ?? ''), 0, 2000));
    $pdo->prepare('UPDATE rk_faskes SET catatan_rekred=? WHERE id=?')->execute([$cat === '' ? null : $cat, $id]);
    $pdo->commit();
    header('Location: checklist.php?id=' . $id . '&ok=1' . ($embed ? '&embed=1' : '')); exit;
}

$q = $pdo->prepare('SELECT i.*, n.nilai FROM rk_fkrtl_item i LEFT JOIN rk_fkrtl_nilai n ON n.item_id=i.id AND n.faskes_id=? ORDER BY i.urut');
$q->execute([$id]); $per = [];
foreach ($q as $it) $per[$it['bagian']][] = $it;
$ql = $pdo->prepare('SELECT bagian FROM rk_fkrtl_layanan WHERE faskes_id=?'); $ql->execute([$id]);
$aktif = array_flip($ql->fetchAll(PDO::FETCH_COLUMN)); $aktif['A'] = 0;   // A selalu berlaku

// hitung ringkasan per bagian
$sum = [];
foreach (FKRTL_BAGIAN as $b => $_) {
    $s = ['ada' => 0, 'tidak' => 0, 'kosong' => 0];
    foreach ($per[$b] ?? [] as $it) if ($it['tipe'] === 'INPUT') { if ($it['nilai'] === 'ADA') $s['ada']++; elseif ($it['nilai'] === 'TIDAK') $s['tidak']++; else $s['kosong']++; }
    $s['total'] = $s['ada'] + $s['tidak'] + $s['kosong']; $sum[$b] = $s;
}
$tot = ['ada' => 0, 'tidak' => 0, 'kosong' => 0, 'total' => 0];
foreach ($sum as $b => $s) if (isset($aktif[$b])) foreach ($tot as $k => $_) $tot[$k] += $s[$k];

try { $pp = $pdo->prepare('SELECT * FROM rk_fkrtl_profil WHERE faskes_id=?'); $pp->execute([$id]); $pr = $pp->fetch() ?: null; } catch (Throwable $ex) { $pr = null; }
$berkasMap = rk_berkas_list($pdo, $id, 'FKRTL');
$tutup = $embed ? "parent.postMessage('rk-close', location.origin)" : "location.href='index.php?jenis=FKRTL'";
if ($embed) {
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Checklist FKRTL</title>'
       . '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">'
       . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
       . '<link href="tema.css?v=' . (int)@filemtime(__DIR__ . '/tema.css') . '" rel="stylesheet">'
       . '<style>body{background:#fff}</style></head><body class="p-3">';
} else { $judul = 'Checklist FKRTL'; require __DIR__ . '/header.php'; }
?>
<?php if (isset($_GET['ok'])): ?><div class="alert alert-success py-2 no-print">Perubahan tersimpan.</div><?php if ($embed): ?><script>parent.postMessage('rk-saved', location.origin)</script><?php endif; endif; ?>
<?php if (!$per): ?><div class="alert alert-warning">Butir checklist belum ada. Jalankan <code>migrasi_fkrtl_checklist.sql</code> di phpMyAdmin terlebih dahulu.</div>
<?php if ($embed) echo '</body></html>'; else require __DIR__ . '/footer.php'; exit; endif; ?>
<style>
 .rk-lbl{font-size:12.5px;color:#334740;margin-bottom:.25rem}
 .rk-tbl{font-size:13.5px}.rk-band th{background:#eaf3fb!important;color:#0b4b83!important;border-color:#cfe0ef!important;text-transform:none!important;font-size:13px!important;letter-spacing:0!important}
 .rk-head th{background:#f2f7f6!important;font-size:12px!important}.rk-sub td{background:#f6faf9;font-weight:700;color:#11233b}.rk-grup td{font-weight:700;color:#11233b}.rk-no{min-width:2.4rem;flex:none}
 .cl-sel.ok{border-color:#008b45;background-color:#e6f6ee;color:#006934;font-weight:600}.cl-sel.no{border-color:#c62f3b;background-color:#fdecee;color:#a1202b;font-weight:600}
 .rk-bar{position:sticky;bottom:0;background:rgba(255,255,255,.95);backdrop-filter:blur(8px);border-top:1px solid #e0e8e6;padding:.75rem 0;margin-top:1rem;z-index:10}
</style>
<form method="post"><?= csrf_field() ?>
<div class="mb-3"><div class="d-flex justify-content-between flex-wrap gap-2"><div>
 <h5 class="mb-0"><?= e($f['nama']) ?></h5>
 <div class="text-muted small"><?= e(implode(' · ', array_filter([$f['kode'], $f['tipe'], $f['kab_kota']]))) ?></div>
 <div class="small mt-1"><?= e(implode(' · ', array_filter([
   $pr && $pr['skor_kepatuhan'] !== null ? 'Skor kepatuhan ' . rtrim(rtrim(number_format((float)$pr['skor_kepatuhan'], 1, ',', ''), '0'), ',') : '',
   $f['jadwal'] ? 'Jadwal ' . $f['jadwal'] : '',
   $f['pengiriman'] ? 'Berkas: ' . $f['pengiriman'] : '',
   $f['pic'] ? 'PIC ' . $f['pic'] : '',
   $pr && $pr['tim_anggota'] ? 'Tim ' . $pr['tim_anggota'] : '']))) ?></div></div>
 <div class="text-end"><span class="badge text-bg-success">Ada <?= $tot['ada'] ?></span>
  <span class="badge text-bg-danger">Tidak Ada <?= $tot['tidak'] ?></span>
  <span class="badge text-bg-secondary">Belum diisi <?= $tot['kosong'] ?></span>
  <div class="small text-muted mt-1">dari <?= $tot['total'] ?> butir yang berlaku</div></div></div></div>

<?php
// Judul bagian dan format nomor mengikuti daftar dokumen persyaratan (Book1).
$JUDUL = ['A' => 'DOKUMEN PERSYARATAN UTAMA',
    'B' => 'DOKUMEN PERSYARATAN TAMBAHAN BAGI RUMAH SAKIT YANG MENYELENGGARAKAN PELAYANAN HEMODIALISA',
    'C' => 'DOKUMEN PERSYARATAN TAMBAHAN UNTUK RUMAH SAKIT YANG MENYELENGGARAKAN PELAYANAN LABORATORIUM KATETERISASI / CATHLAB',
    'D' => 'DOKUMEN PERSYARATAN TAMBAHAN UNTUK RUMAH SAKIT YANG MENYELENGGARAKAN PELAYANAN KEMOTERAPI',
    'E' => 'DOKUMEN PERSYARATAN TAMBAHAN UNTUK RUMAH SAKIT YANG MENYELENGGARAKAN PELAYANAN RADIOTERAPI'];
$nomorBook1 = function (array $it): string {
    $n = (string)$it['nomor']; if ($n === '') return '';
    $lv = (int)$it['level'];
    if ($lv === 2) return $n . ').';                       // a).
    if ($lv >= 3) return $n . '.';                         // 1.
    $polos = $it['bagian'] === 'E' || ($it['sub'] === 'II' && ($it['bagian'] !== 'A' || stripos((string)$it['grup'], 'Prosedur') !== false));
    return $polos ? $n : $n . ').';                        // 1). untuk persyaratan administrasi, 1 untuk prosedur
};
?>
<?= kl_card(kl_status((int)$tot['total'], (int)$tot['ada'] + (int)$tot['tidak'], (int)$tot['ada'])) ?>
<div class="text-center fw-bold mb-3">DOKUMEN PERSYARATAN KREDENSIALING-REKREDENSIALING RUMAH SAKIT</div>
<?php foreach (FKRTL_BAGIAN as $b => [$pendek, $panjang]): if (empty($per[$b])) continue; $on = isset($aktif[$b]); $s = $sum[$b]; ?>
<div class="table-responsive mb-4"><table class="table table-bordered rk-tbl mb-0">
 <colgroup><col><col style="width:155px"><col class="no-print" style="width:230px"></colgroup>
 <thead>
  <tr class="rk-band"><th colspan="3"><span class="me-1"><?= e($b) ?>.</span><?= e($JUDUL[$b] ?? strtoupper($panjang)) ?>
   <span class="float-end text-nowrap ms-2">
   <?php if ($on): ?><span class="badge text-bg-success"><?= $s['ada'] ?></span> <span class="badge text-bg-danger"><?= $s['tidak'] ?></span> <span class="badge text-bg-secondary"><?= $s['kosong'] ?></span>
   <?php else: ?><span class="badge text-bg-light text-muted border">tidak diselenggarakan</span><?php endif; ?></span>
   <?php if ($b !== 'A'): ?><div class="form-check fw-normal mt-1 no-print"><input class="form-check-input" type="checkbox" name="layanan[]" value="<?= e($b) ?>" id="l<?= e($b) ?>" <?= $on ? 'checked' : '' ?>>
    <label class="form-check-label" for="l<?= e($b) ?>">Rumah sakit ini menyelenggarakan layanan <?= e(strtolower($pendek)) ?> (butir ikut dihitung)</label></div><?php endif; ?></th></tr>
  <tr class="rk-head"><th>Dokumen persyaratan</th><th class="text-center">Ada / Tidak Ada</th><th class="text-center no-print">Berkas Lampiran</th></tr></thead>
 <tbody>
 <?php $subLast = $grupLast = null;
 foreach ($per[$b] as $it):
   if ($it['sub'] !== '' && $it['sub'] !== $subLast): $subLast = $it['sub']; $grupLast = null; ?>
   <tr class="rk-sub"><td colspan="3"><?= $it['sub'] === 'I' ? 'I. PERSYARATAN ADMINISTRASI' . ($b === 'A' ? '' : ' MUTLAK') : 'II. PERSYARATAN TEKNIS' ?></td></tr>
   <?php endif;
   if ($it['grup'] !== '' && $it['grup'] !== $grupLast): $grupLast = $it['grup']; ?>
   <tr class="rk-grup"><td colspan="3"><?= e($it['grup']) ?></td></tr>
   <?php endif;
   $pad = 'padding-left:' . ((max(1, (int)$it['level']) - 1) * 1.75) . 'rem'; $no = $nomorBook1($it); ?>
   <?php if ($it['tipe'] === 'INPUT'): ?>
   <tr><td><div class="d-flex" style="<?= $pad ?>"><span class="rk-no"><?= e($no) ?></span><span><?= e(rk_bersihkan_label((string)$it['teks'])) ?></span></div></td>
    <td><select name="item[<?= (int)$it['id'] ?>]" class="form-select form-select-sm cl-sel"><option value="">-</option>
     <option value="ADA" <?= $it['nilai'] === 'ADA' ? 'selected' : '' ?>>Ada</option><option value="TIDAK" <?= $it['nilai'] === 'TIDAK' ? 'selected' : '' ?>>Tidak Ada</option></select></td>
    <td class="no-print"><?= str_replace('class="rk-files"', 'class="rk-files rk-files-inline"', rk_berkas_render_box((int)$it['id'], $berkasMap[(int)$it['id']] ?? [])) ?></td></tr>
   <?php elseif ($it['tipe'] === 'JUDUL'): ?>
   <tr><td colspan="3"><div class="d-flex fw-semibold" style="<?= $pad ?>"><span class="rk-no"><?= e($no) ?></span><span><?= e(rk_bersihkan_label((string)$it['teks'])) ?></span></div></td></tr>
   <?php else: ?>
   <tr><td colspan="3"><div class="small fst-italic text-muted" style="<?= $pad ?>"><?= e($it['teks']) ?></div></td></tr>
   <?php endif; ?>
 <?php endforeach; ?>
 </tbody></table></div>
<?php endforeach; ?>
<div class="small mb-3"><b>Note:</b> Semua berkas pendukung disiapkan dalam bentuk soft copy (PDF) dengan ketentuan sebagai berikut:
 <ol class="mb-0"><li>Setiap file diberi nama secara berurutan sesuai daftar di atas (dipisahkan per folder, misal FOLDER Persyaratan Mutlak; FOLDER Persyaratan Teknis, dan seterusnya).</li>
 <li>Untuk mempermudah penelusuran, lampiran SIP dokter dan SIK tenaga kesehatan diurutkan sesuai list yang sudah dibuat oleh RS.</li>
 <li>Untuk foto (jpeg/jpg) dan video, pastikan sudah diberi nama agar mudah disesuaikan dengan berkas pendukung, dan dapat dikirimkan dengan flashdisk.</li></ol></div>
<div class="mt-3"><label class="rk-lbl fw-semibold">Catatan Hasil Rekredensialing</label>
 <textarea name="catatan_rekred" rows="4" maxlength="2000" class="form-control" placeholder="1. ...&#10;2. ..."><?= e($f['catatan_rekred'] ?? '') ?></textarea></div>
<div class="rk-bar d-flex justify-content-end gap-2 no-print">
 <?php if (!$embed): ?><a class="btn btn-outline-secondary me-auto" href="faskes_form.php?id=<?= (int)$f['id'] ?>">Ubah Identitas</a>
 <button type="button" class="btn btn-outline-secondary" onclick="window.print()">Cetak</button><?php endif; ?>
 <button type="button" class="btn btn-primary" onclick="<?= e($tutup) ?>">Batal</button>
 <button class="btn btn-primary">Simpan Perubahan</button></div></form>
<script>document.querySelectorAll('.cl-sel').forEach(s=>{const f=()=>{s.classList.toggle('ok',s.value==='ADA');s.classList.toggle('no',s.value==='TIDAK')};f();s.addEventListener('change',f)});</script>
<?= rk_berkas_script($id, 'FKRTL') ?>
<?php if ($embed): ?><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>
<?php else: require __DIR__ . '/footer.php'; endif;
