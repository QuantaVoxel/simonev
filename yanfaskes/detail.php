<?php
// Detail / edit faskes FKTP. Semua butir berupa pilihan (dropdown), seperti Checklist FKRTL.
// FKRTL dialihkan ke checklist.php. Mode ?embed=1 dipakai untuk jendela popup di Daftar Faskes.
require_once __DIR__ . '/config.php'; require_login_modul();
require_once __DIR__ . '/berkas_lib.php';
$pdo = db(); rk_clean_item_prefixes($pdo); $id = (int)($_GET['id'] ?? 0); $embed = isset($_GET['embed']);
$f = $pdo->prepare('SELECT * FROM rk_faskes WHERE id=?'); $f->execute([$id]); $f = $f->fetch();
if (!$f) { http_response_code(404); exit('Faskes tidak ditemukan.'); }
$_SESSION['rk_jenis'] = in_array($f['jenis'] ?? '', JENIS_FASKES, true) ? $f['jenis'] : 'FKTP';   // menu ikut jenis faskes yang dibuka
if (($f['jenis'] ?? '') === 'FKRTL') { header('Location: checklist.php?id=' . $id . ($embed ? '&embed=1' : '')); exit; }

// Jenis isian tiap butir:
//  'ada'   = Ada / Tidak Ada (kelompok Peralatan, Obat, Komitmen)
//  'pilih' = Ada (1) / Tidak Ada (0) / Lainnya, untuk butir dokumen; "Lainnya" menampung tanggal atau keterangan
//  'teks'  = angka/tanggal/keterangan bebas, untuk butir yang memang bukan pilihan (Tim, Jumlah ..., Tanggal ..., Masa berlaku ..., Jadwal ...)
function tipe_item(array $it): string {
    if (in_array($it['kelompok'], KELOMPOK_ADA, true)) return 'ada';
    if (in_array($it['kelompok'], ['DOKUMEN', 'USG'], true)
        && !preg_match('/^(tim|layanan tambahan|belum diisi)\b|^jumlah|tanggal|masa berlaku|jadwal/iu', trim((string)$it['nama']))) return 'pilih';
    return 'teks';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $status = in_array($_POST['status_berkas'] ?? '', ['LENGKAP','TIDAK LENGKAP','BELUM'], true) ? $_POST['status_berkas'] : 'BELUM';
    $pes = preg_replace('/\D/', '', $_POST['jumlah_peserta'] ?? ''); $pes = $pes === '' ? null : (int)$pes;
    $c = fn($k, $m) => ($v = trim(mb_substr($_POST[$k] ?? '', 0, $m))) === '' ? null : $v;
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE rk_faskes SET status_berkas=?, pengiriman=?, jadwal=?, pic=?, jumlah_peserta=?, alamat=?, catatan_rekred=? WHERE id=?')
        ->execute([$status, $c('pengiriman', 60), $c('jadwal', 60), $c('pic', 100), $pes, $c('alamat', 255), $c('catatan_rekred', 2000), $id]);
    $valid = []; foreach ($pdo->query('SELECT id,kelompok FROM rk_item') as $r) $valid[(int)$r['id']] = $r['kelompok'];
    $del = $pdo->prepare('DELETE FROM rk_faskes_item WHERE faskes_id=? AND item_id=?');
    $ups = $pdo->prepare('INSERT INTO rk_faskes_item (faskes_id,item_id,nilai) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)');
    foreach (($_POST['item'] ?? []) as $iid => $val) {
        $iid = (int)$iid; if (!isset($valid[$iid])) continue;
        $val = trim(mb_substr((string)$val, 0, 255));
        if ($val === '__lain') $val = trim(mb_substr((string)($_POST['item_lain'][$iid] ?? ''), 0, 255));   // pilihan "Lainnya": ambil keterangan
        if (in_array($valid[$iid], KELOMPOK_ADA, true) && !in_array($val, ['ADA','TIDAK'], true)) $val = '';
        if ($val === '') $del->execute([$id, $iid]); else $ups->execute([$id, $iid, $val]);
    }
    $pdo->commit();
    header('Location: detail.php?id=' . $id . '&ok=1' . ($embed ? '&embed=1' : '')); exit;
}
$items = $pdo->prepare('SELECT i.id,i.kelompok,i.nama,fi.nilai FROM rk_item i LEFT JOIN rk_faskes_item fi ON fi.item_id=i.id AND fi.faskes_id=? ORDER BY i.kolom_no');
$items->execute([$id]); $grp = [];
foreach ($items as $it) $grp[$it['kelompok']][] = $it;
$berkasMap = rk_berkas_list($pdo, $id, 'FKTP');
$tutup = $embed ? "parent.postMessage('rk-close', location.origin)" : "location.href='index.php?jenis=" . e($f['jenis'] ?? 'FKTP') . "'";
if ($embed) {
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Detail Faskes</title>'
       . '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">'
       . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
       . '<link href="tema.css?v=' . (int)@filemtime(__DIR__ . '/tema.css') . '" rel="stylesheet">'
       . '<style>body{background:#fff}</style></head><body class="p-3">';
} else { $judul = 'Detail Faskes'; require __DIR__ . '/header.php'; }
?>
<style>
 .cl-sel.ok{border-color:#008b45;background-color:#e6f6ee;color:#006934;font-weight:600}.cl-sel.no{border-color:#c62f3b;background-color:#fdecee;color:#a1202b;font-weight:600}
 .rk-bar{position:sticky;bottom:0;background:rgba(255,255,255,.95);backdrop-filter:blur(8px);border-top:1px solid #e0e8e6;padding:.75rem 0;margin-top:1rem;z-index:10}
</style>
<?php if (isset($_GET['ok'])): ?><div class="alert alert-success py-2 no-print">Perubahan tersimpan.</div><?php if ($embed): ?><script>parent.postMessage('rk-saved', location.origin)</script><?php endif; endif; ?>
<form method="post"><?= csrf_field() ?>
<?= kl_card(kl_hitung($pdo, 'FKTP', [$id])[$id] ?? kl_status(0, 0, 0)) ?>
<div class="card p-3 mb-3"><div class="d-flex justify-content-between"><div>
 <h5 class="mb-0"><?= e($f['nama']) ?></h5><div class="text-muted small"><?= e(implode(' · ', array_filter([$f['kode'], $f['tipe'], implode(', ', array_filter([$f['kecamatan'], $f['kab_kota']]))]))) ?></div></div>
 <div><span class="badge text-bg-primary me-1"><?= e($f['jenis'] ?? 'FKTP') ?></span><?= badge_status($f['status_berkas']) ?>
 <?php if (!$embed): ?><a class="btn btn-sm btn-outline-secondary ms-2 no-print" href="faskes_form.php?id=<?= (int)$f['id'] ?>">Ubah Identitas</a><?php endif; ?></div></div><hr>
<div class="row g-3">
 <div class="col-md-3"><label class="form-label">Status Berkas</label><select name="status_berkas" class="form-select">
  <?php foreach (['BELUM'=>'BELUM DICEK','LENGKAP'=>'LENGKAP','TIDAK LENGKAP'=>'TIDAK LENGKAP'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['status_berkas'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
 <div class="col-md-3"><label class="form-label">Pengiriman Berkas</label><input name="pengiriman" class="form-control" value="<?= e($f['pengiriman']) ?>" placeholder="mis. Sudah Mengirim"></div>
 <div class="col-md-3"><label class="form-label">Jadwal Rekredensialing</label><input name="jadwal" class="form-control" value="<?= e($f['jadwal']) ?>"></div>
 <div class="col-md-3"><label class="form-label">PIC</label><input name="pic" class="form-control" value="<?= e($f['pic']) ?>"></div>
 <div class="col-md-3"><label class="form-label">Jumlah Peserta</label><input name="jumlah_peserta" class="form-control" value="<?= e($f['jumlah_peserta']) ?>"></div>
 <div class="col-md-9"><label class="form-label">Alamat</label><input name="alamat" class="form-control" value="<?= e($f['alamat']) ?>"></div>
 <div class="col-12"><label class="form-label">Catatan Hasil Rekredensialing</label><textarea name="catatan_rekred" rows="4" maxlength="2000" class="form-control" placeholder="1. ...&#10;2. ..."><?= e($f['catatan_rekred'] ?? '') ?></textarea></div>
</div></div>
<div class="accordion mb-3" id="acc">
<?php $n = 0; foreach (KELOMPOK_LABEL as $k => $label): if (empty($grp[$k])) continue; $n++; ?>
 <div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button <?= $n > 1 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#g<?= $k ?>"><?= e($label) ?> (<?= count($grp[$k]) ?> butir)</button></h2>
 <div id="g<?= $k ?>" class="accordion-collapse collapse <?= $n === 1 ? 'show' : '' ?>"><div class="accordion-body"><div class="row g-3">
 <?php foreach ($grp[$k] as $it): $tp = tipe_item($it); $nv = trim((string)$it['nilai']); $lv = strtolower($nv); ?>
  <div class="col-md-4 d-flex flex-column justify-content-between"><label class="small text-muted mb-1"><?= e(rk_bersihkan_label((string)$it['nama'])) ?></label>
  <?php if ($tp === 'ada'): ?>
   <select name="item[<?= (int)$it['id'] ?>]" class="form-select cl-sel"><option value="">-</option>
    <option value="ADA" <?= $nv === 'ADA' ? 'selected' : '' ?>>Ada</option><option value="TIDAK" <?= $nv === 'TIDAK' ? 'selected' : '' ?>>Tidak Ada</option></select>
  <?php elseif ($tp === 'pilih'):
      $sel = $nv === '' ? '' : (in_array($lv, ['1', 'ada', 'a'], true) ? '1' : (in_array($lv, ['0', 'tidak ada', 'tidak'], true) ? '0' : '__lain')); ?>
   <select name="item[<?= (int)$it['id'] ?>]" class="form-select cl-sel cl-pil"><option value="">-</option>
    <option value="1" <?= $sel === '1' ? 'selected' : '' ?>>Ada</option><option value="0" <?= $sel === '0' ? 'selected' : '' ?>>Tidak Ada</option>
    <option value="__lain" <?= $sel === '__lain' ? 'selected' : '' ?>>Lainnya (tanggal / keterangan)</option></select>
   <input name="item_lain[<?= (int)$it['id'] ?>]" maxlength="255" class="form-control mt-1 cl-lain <?= $sel === '__lain' ? '' : 'd-none' ?>" value="<?= $sel === '__lain' ? e($nv) : '' ?>" placeholder="tanggal / keterangan">
  <?php else: ?>
   <input name="item[<?= (int)$it['id'] ?>]" maxlength="255" class="form-control" value="<?= e($nv) ?>" placeholder="angka / tanggal / keterangan">
  <?php endif; ?>
  <?php if ($k === 'DOKUMEN'): ?><div class="no-print"><?= rk_berkas_render_box((int)$it['id'], $berkasMap[(int)$it['id']] ?? []) ?></div><?php endif; ?>
  </div>
 <?php endforeach; ?></div></div></div></div>
<?php endforeach; ?></div>
<div class="rk-bar d-flex justify-content-end gap-2 no-print">
 <button type="button" class="btn btn-outline-secondary" onclick="<?= $tutup ?>"><?= $embed ? 'Batal' : 'Kembali' ?></button>
 <button class="btn btn-primary">Simpan</button></div></form>
<script>
document.querySelectorAll('.cl-sel').forEach(s => {
  const lain = s.classList.contains('cl-pil') ? s.parentElement.querySelector('.cl-lain') : null;
  const f = () => {
    s.classList.toggle('ok', s.value === 'ADA' || s.value === '1');
    s.classList.toggle('no', s.value === 'TIDAK' || s.value === '0');
    if (lain) { lain.classList.toggle('d-none', s.value !== '__lain'); if (s.value === '__lain') lain.focus(); }
  };
  f(); s.addEventListener('change', f);
});
</script>
<?= rk_berkas_script($id, 'FKTP') ?>
<?php if ($embed): ?><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>
<?php else: require __DIR__ . '/footer.php'; endif;
