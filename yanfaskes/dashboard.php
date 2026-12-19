<?php
$tab = ($_GET['tab'] ?? '') === 'penunjang' ? 'penunjang' : '';
$judul = $tab === 'penunjang' ? 'Dashboard Faskes Penunjang' : 'Dashboard';
require __DIR__ . '/header.php';
require_once __DIR__ . '/penunjang_lib.php';
$pdo = db();
$tahun = tahun_aktif();
foreach (PENUNJANG_JENIS as $pjSeed) {
    penunjang_ensure_seeded($pdo, $pjSeed);
}
$kab = $_GET['kab'] ?? '';
$js = fn($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

// Fungsi ringkasan cepat Faskes Penunjang (dipakai baik di tab Penunjang maupun ringkasan di Dashboard FKTP/FKRTL)
function penunjang_ringkasan_data(PDO $pdo, string $filterJenis = '', string $filterKab = '', ?int $tahun = null): array {
    $tahun = $tahun ?? tahun_aktif();
    $where = ['tahun = ?'];
    $params = [$tahun];
    if (in_array($filterJenis, PENUNJANG_JENIS, true)) {
        $where[] = 'jenis = ?';
        $params[] = $filterJenis;
    }
    if ($filterKab !== '') {
        $where[] = 'kab_kota = ?';
        $params[] = $filterKab;
    }
    $wSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $q = $pdo->prepare("SELECT * FROM rk_penunjang $wSql ORDER BY jenis, kab_kota, nama_faskes");
    $q->execute($params);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    $ids = array_column($rows, 'id');
    $nilaiByPid = [];
    $berkasTotal = 0;
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $nq = $pdo->prepare("SELECT penunjang_id, item_key, status, tanggal FROM rk_penunjang_nilai WHERE penunjang_id IN ($ph)");
        $nq->execute($ids);
        foreach ($nq->fetchAll(PDO::FETCH_ASSOC) as $nr) {
            $nilaiByPid[(int)$nr['penunjang_id']][$nr['item_key']] = $nr;
        }
        $bq = $pdo->prepare("SELECT COUNT(*) FROM rk_penunjang_berkas WHERE penunjang_id IN ($ph)");
        $bq->execute($ids);
        $berkasTotal = (int)$bq->fetchColumn();
    }

    $perJenis = [];
    foreach (PENUNJANG_JENIS as $j) {
        $m = penunjang_meta($j);
        $perJenis[$j] = [
            'label' => $m['label'],
            'item_count' => count($m['items']),
            'total' => 0, 'lengkap' => 0, 'tidak_lengkap' => 0, 'belum' => 0,
            'item_ada' => 0, 'item_slot' => 0,
        ];
    }

    $perKab = [];
    $kurangItem = [];
    foreach (PENUNJANG_JENIS as $j) {
        $m = penunjang_meta($j);
        foreach ($m['items'] as $k => $it) {
            $kurangItem[$j . ':' . $k] = ['jenis' => $m['label'], 'label' => $it['short'], 'n' => 0];
        }
    }

    $total = 0; $lengkap = 0; $tidakLengkap = 0; $belum = 0;
    $butuhTindak = [];
    foreach ($rows as $r) {
        $j = $r['jenis'];
        $pid = (int)$r['id'];
        $st = $r['berkas_status'] !== '' ? $r['berkas_status'] : 'BELUM';
        $total++;
        $perJenis[$j]['total']++;
        if ($st === 'LENGKAP') { $lengkap++; $perJenis[$j]['lengkap']++; }
        elseif ($st === 'TIDAK_LENGKAP') { $tidakLengkap++; $perJenis[$j]['tidak_lengkap']++; }
        else { $belum++; $perJenis[$j]['belum']++; }

        $kb = trim((string)$r['kab_kota']);
        if ($kb === '') $kb = '(kosong)';
        if (!isset($perKab[$kb])) $perKab[$kb] = ['LENGKAP' => 0, 'TIDAK_LENGKAP' => 0, 'BELUM' => 0];
        $perKab[$kb][$st]++;

        $itemsDef = penunjang_meta($j)['items'];
        $nMap = $nilaiByPid[$pid] ?? [];
        $ada = 0;
        $totIt = count($itemsDef);
        foreach ($itemsDef as $k => $_) {
            $isAda = isset($nMap[$k]) && ($nMap[$k]['status'] === 'ADA' || !empty($nMap[$k]['tanggal']));
            if ($isAda) {
                $ada++;
            } else {
                $kurangItem[$j . ':' . $k]['n']++;
            }
        }
        $perJenis[$j]['item_ada'] += $ada;
        $perJenis[$j]['item_slot'] += $totIt;
        $pctItem = $totIt ? round($ada / $totIt * 100, 1) : 0;

        if ($st !== 'LENGKAP' || $ada < $totIt) {
            $butuhTindak[] = [
                'id' => $pid,
                'jenis' => $j,
                'jenis_label' => $perJenis[$j]['label'],
                'kode' => $r['kode_faskes'],
                'nama' => $r['nama_faskes'],
                'kab_kota' => $r['kab_kota'],
                'berkas_status' => $st,
                'ada' => $ada,
                'tot_item' => $totIt,
                'pct_item' => $pctItem,
            ];
        }
    }

    uasort($perKab, fn($a, $b) => array_sum($b) <=> array_sum($a));
    usort($kurangItem, fn($a, $b) => $b['n'] <=> $a['n']);
    $kurangItem = array_values(array_filter($kurangItem, fn($x) => $x['n'] > 0));
    usort($butuhTindak, function ($a, $b) {
        $pa = $a['berkas_status'] === 'TIDAK_LENGKAP' ? 0 : ($a['berkas_status'] === 'BELUM' ? 1 : 2);
        $pb = $b['berkas_status'] === 'TIDAK_LENGKAP' ? 0 : ($b['berkas_status'] === 'BELUM' ? 1 : 2);
        return [$pa, $a['pct_item']] <=> [$pb, $b['pct_item']];
    });

    return [
        'total' => $total,
        'lengkap' => $lengkap,
        'tidak_lengkap' => $tidakLengkap,
        'belum' => $belum,
        'berkas_total' => $berkasTotal,
        'per_jenis' => $perJenis,
        'per_kab' => $perKab,
        'kurang_item' => array_slice($kurangItem, 0, 8),
        'butuh_tindak' => array_slice($butuhTindak, 0, 12),
    ];
}

if ($tab === 'penunjang'):
    $fJenis = strtoupper(trim((string)($_GET['pjenis'] ?? '')));
    if (!in_array($fJenis, PENUNJANG_JENIS, true)) $fJenis = '';
    $qkp = $pdo->prepare("SELECT DISTINCT kab_kota FROM rk_penunjang WHERE tahun = ? AND kab_kota <> '' ORDER BY 1"); $qkp->execute([$tahun]); $kabListPen = $qkp->fetchAll(PDO::FETCH_COLUMN);
    $pj = penunjang_ringkasan_data($pdo, $fJenis, $kab);
    $pjTotal = $pj['total'];
    $pctPjLkp = $pjTotal ? round($pj['lengkap'] / $pjTotal * 100, 1) : 0;
    $pctPjCek = $pjTotal ? round(($pj['lengkap'] + $pj['tidak_lengkap']) / $pjTotal * 100, 1) : 0;
    $pjStatusDef = [
        ['k' => 'LENGKAP',       'label' => 'Lengkap',          'hex' => '#059669'],
        ['k' => 'TIDAK_LENGKAP', 'label' => 'Tidak Lengkap',    'hex' => '#dc2626'],
        ['k' => 'BELUM',         'label' => 'Belum Verifikasi', 'hex' => '#94a3b8'],
    ];
    $pjJenisLabels = array_values(array_map(fn($x) => $x['label'], $pj['per_jenis']));
    $pjJenisStack = [
        'labels' => $pjJenisLabels,
        'LENGKAP' => array_values(array_map(fn($x) => (int)$x['lengkap'], $pj['per_jenis'])),
        'TIDAK_LENGKAP' => array_values(array_map(fn($x) => (int)$x['tidak_lengkap'], $pj['per_jenis'])),
        'BELUM' => array_values(array_map(fn($x) => (int)$x['belum'], $pj['per_jenis'])),
    ];
    $pjKabStack = [
        'labels' => array_keys($pj['per_kab']),
        'LENGKAP' => array_map('intval', array_column($pj['per_kab'], 'LENGKAP')),
        'TIDAK_LENGKAP' => array_map('intval', array_column($pj['per_kab'], 'TIDAK_LENGKAP')),
        'BELUM' => array_map('intval', array_column($pj['per_kab'], 'BELUM')),
    ];
?>
<div class="rk-pagehead">
 <div>
  <h5>Dashboard Faskes Penunjang<?= $fJenis !== '' ? ' &ndash; ' . e(penunjang_meta($fJenis)['label']) : '' ?><?= $kab !== '' ? ' &ndash; ' . e($kab) : '' ?></h5>
  <div class="rk-sub">Ringkasan kelengkapan berkas &amp; progres dokumen untuk Apotek, Laboratorium, dan Optik.</div>
 </div>
 <form class="d-flex flex-wrap gap-2 no-print" method="get">
  <input type="hidden" name="tab" value="penunjang">
  <select name="pjenis" class="form-select form-select-sm" onchange="this.form.submit()">
   <option value="">Semua Jenis (Apotek, Lab, Optik)</option>
   <?php foreach (PENUNJANG_JENIS as $optJ): ?>
    <option value="<?= e($optJ) ?>" <?= $fJenis === $optJ ? 'selected' : '' ?>><?= e(penunjang_meta($optJ)['label']) ?></option>
   <?php endforeach; ?>
  </select>
  <select name="kab" class="form-select form-select-sm" onchange="this.form.submit()">
   <option value="">Semua Kab/Kota</option>
   <?php foreach ($kabListPen as $k): ?><option value="<?= e($k) ?>" <?= $k === $kab ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?>
  </select>
  <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">Cetak</button>
 </form>
</div>

<div class="row g-3 mb-3">
<?php foreach ([
    ['Total Faskes Penunjang', $pjTotal, 'primary', 'Apotek, Lab & Optik terdata'],
    ['Berkas Lengkap', $pj['lengkap'], 'success', $pctPjLkp . '% dari total penunjang'],
    ['Tidak Lengkap', $pj['tidak_lengkap'], 'danger', 'perlu tindak lanjut berkas'],
    ['Belum Verifikasi', $pj['belum'], 'secondary', 'progres cek: ' . $pctPjCek . '%'],
    ['Lampiran File', $pj['berkas_total'], 'info', 'total dokumen terunggah'],
] as [$l, $v, $c, $s]): ?>
 <div class="col-6 col-lg"><div class="card p-3 border-start border-4 border-<?= $c ?> h-100"><div class="text-muted small"><?= $l ?></div><div class="fs-3 lh-1 my-1 fw-bold"><?= $v ?></div><div class="text-muted small"><?= $s ?></div></div></div>
<?php endforeach; ?>
</div>

<div class="card p-3 mb-3">
 <div class="d-flex justify-content-between small mb-1">
  <span>Progres verifikasi berkas Faskes Penunjang</span>
  <span><b><?= $pctPjCek ?>%</b> sudah diverifikasi (Lengkap + Tidak Lengkap)</span>
 </div>
 <div class="progress" style="height:16px">
  <?php
  $segVals = ['LENGKAP' => $pj['lengkap'], 'TIDAK_LENGKAP' => $pj['tidak_lengkap'], 'BELUM' => $pj['belum']];
  foreach ($pjStatusDef as $sd):
      $w = $pjTotal ? ($segVals[$sd['k']] / $pjTotal * 100) : 0;
  ?>
   <div class="progress-bar" style="width:<?= $w ?>%;background:<?= $sd['hex'] ?>" title="<?= e($sd['label']) ?>: <?= $segVals[$sd['k']] ?>"></div>
  <?php endforeach; ?>
 </div>
 <div class="d-flex flex-wrap gap-3 mt-2 small">
  <?php foreach ($pjStatusDef as $sd): ?>
   <span><span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:<?= $sd['hex'] ?>"></span><?= e($sd['label']) ?>: <b><?= $segVals[$sd['k']] ?></b> (<?= $pjTotal ? round($segVals[$sd['k']] / $pjTotal * 100) : 0 ?>%)</span>
  <?php endforeach; ?>
 </div>
</div>

<div class="row g-3 mb-3">
 <?php foreach ($pj['per_jenis'] as $jKode => $jData):
     $pctItemJ = $jData['item_slot'] ? round($jData['item_ada'] / $jData['item_slot'] * 100, 1) : 0;
 ?>
  <div class="col-md-4">
   <div class="card p-3 h-100">
    <div class="d-flex justify-content-between align-items-center mb-2">
     <h6 class="mb-0 fw-bold"><?= e($jData['label']) ?></h6>
     <a href="penunjang.php?jenis=<?= e($jKode) ?>" class="btn btn-sm btn-outline-primary no-print">Buka Tabel</a>
    </div>
    <div class="d-flex gap-3 mb-2">
     <div><div class="text-muted small">Total</div><div class="fs-4 fw-bold"><?= $jData['total'] ?></div></div>
     <div><div class="text-muted small">Lengkap</div><div class="fs-4 fw-bold text-success"><?= $jData['lengkap'] ?></div></div>
     <div><div class="text-muted small">Tidak Lengkap</div><div class="fs-4 fw-bold text-danger"><?= $jData['tidak_lengkap'] ?></div></div>
     <div><div class="text-muted small">Belum</div><div class="fs-4 fw-bold text-secondary"><?= $jData['belum'] ?></div></div>
    </div>
    <div class="small text-muted d-flex justify-content-between mb-1">
     <span>Kelengkapan butir dokumen (<?= $jData['item_count'] ?> item/faskes)</span>
     <b><?= $pctItemJ ?>%</b>
    </div>
    <div class="progress" style="height:8px">
     <div class="progress-bar bg-success" style="width:<?= $pctItemJ ?>%"></div>
    </div>
   </div>
  </div>
 <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
 <div class="col-lg-4"><div class="card p-3 h-100"><h6>Komposisi Status Berkas</h6><div style="height:250px"><canvas id="cPjStatus"></canvas></div></div></div>
 <div class="col-lg-4"><div class="card p-3 h-100"><h6>Status per Jenis Penunjang</h6><div style="height:250px"><canvas id="cPjJenis"></canvas></div></div></div>
 <div class="col-lg-4"><div class="card p-3 h-100"><h6>Sebaran per Kab/Kota</h6><div style="height:250px"><canvas id="cPjKab"></canvas></div></div></div>
</div>

<div class="row g-3 mb-4">
 <div class="col-lg-7">
  <div class="card p-3 h-100">
   <h6 class="mb-2">Faskes Penunjang yang Perlu Dilengkapi <small class="text-muted fw-normal">(maks. 12 prioritas teratas)</small></h6>
   <div class="table-responsive">
    <table class="table table-sm table-hover align-middle mb-0">
     <thead class="table-light"><tr><th>Jenis</th><th>Faskes</th><th>Kab/Kota</th><th>Kelengkapan Butir</th><th class="no-print"></th></tr></thead>
     <tbody>
      <?php foreach ($pj['butuh_tindak'] as $bt): ?>
       <tr>
        <td><span class="badge text-bg-light border"><?= e($bt['jenis_label']) ?></span></td>
        <td><div class="fw-semibold"><?= e($bt['nama']) ?></div><div class="small text-muted"><?= e($bt['kode']) ?></div></td>
        <td class="small"><?= e($bt['kab_kota']) ?></td>
        <td style="min-width:150px">
         <div class="d-flex justify-content-between small"><span><?= $bt['ada'] ?> / <?= $bt['tot_item'] ?> Ada</span><b><?= $bt['pct_item'] ?>%</b></div>
         <div class="progress" style="height:6px"><div class="progress-bar <?= $bt['berkas_status'] === 'TIDAK_LENGKAP' ? 'bg-danger' : 'bg-primary' ?>" style="width:<?= $bt['pct_item'] ?>%"></div></div>
        </td>
        <td class="no-print"><a href="penunjang.php?jenis=<?= e($bt['jenis']) ?>&detail=<?= (int)$bt['id'] ?>" class="btn btn-sm btn-outline-primary">Kelola</a></td>
       </tr>
      <?php endforeach; if (!$pj['butuh_tindak']): ?>
       <tr><td colspan="5" class="text-muted">Seluruh faskes penunjang sudah lengkap berkasnya.</td></tr>
      <?php endif; ?>
     </tbody>
    </table>
   </div>
  </div>
 </div>
 <div class="col-lg-5">
  <div class="card p-3 h-100">
   <h6 class="mb-2">Item Dokumen yang Paling Banyak Belum Lengkap</h6>
   <table class="table table-sm mb-0">
    <tbody>
     <?php foreach ($pj['kurang_item'] as $ki): ?>
      <tr>
       <td><span class="badge text-bg-light border me-1"><?= e($ki['jenis']) ?></span><span class="small"><?= e($ki['label']) ?></span></td>
       <td class="text-end text-nowrap"><b><?= (int)$ki['n'] ?></b> faskes</td>
      </tr>
     <?php endforeach; if (!$pj['kurang_item']): ?>
      <tr><td class="text-muted">Semua item dokumen sudah terisi.</td></tr>
     <?php endif; ?>
    </tbody>
   </table>
  </div>
 </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
if (window.Chart) {
  const PJST = <?= $js($pjStatusDef) ?>;
  new Chart(document.getElementById('cPjStatus'), {
    type: 'doughnut',
    data: {
      labels: PJST.map(s => s.label),
      datasets: [{ data: <?= $js([$pj['lengkap'], $pj['tidak_lengkap'], $pj['belum']]) ?>, backgroundColor: PJST.map(s => s.hex) }]
    },
    options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
  });
  const pjBar = (id, d) => new Chart(document.getElementById(id), {
    type: 'bar',
    data: {
      labels: d.labels,
      datasets: PJST.map(s => ({ label: s.label, data: d[s.k], backgroundColor: s.hex }))
    },
    options: { maintainAspectRatio: false, scales: { x: { stacked: true, ticks: { precision: 0 } }, y: { stacked: true, ticks: { precision: 0 } } }, plugins: { legend: { position: 'bottom' } } }
  });
  pjBar('cPjJenis', <?= $js($pjJenisStack) ?>);
  pjBar('cPjKab', <?= $js($pjKabStack) ?>);
}
</script>
<?php
    require __DIR__ . '/footer.php';
    exit;
endif;

$jenis = jenis_aktif();
$wf = 'WHERE f.jenis = :jenis AND f.tahun = :tahun' . ($kab !== '' ? ' AND f.kab_kota = :kab' : '');   // untuk query dari rk_faskes f
$wa = 'AND f.jenis = :jenis AND f.tahun = :tahun' . ($kab !== '' ? ' AND f.kab_kota = :kab' : '');     // tambahan untuk query yang sudah punya WHERE
$p  = [':jenis' => $jenis, ':tahun' => $tahun] + ($kab !== '' ? [':kab' => $kab] : []);
function q(PDO $pdo, string $sql, array $p): array { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); }

$t = q($pdo, "SELECT COUNT(*) total, COALESCE(SUM(status_berkas='LENGKAP'),0) l, COALESCE(SUM(status_berkas='TIDAK LENGKAP'),0) t,
              COALESCE(SUM(status_berkas='BELUM'),0) b, COALESCE(SUM(jumlah_peserta),0) peserta FROM rk_faskes f $wf", $p)[0];
$t = array_map('intval', $t);
$pctCek = $t['total'] ? round(($t['l'] + $t['t']) / $t['total'] * 100, 1) : 0;
$pctLkp = $t['total'] ? round($t['l'] / $t['total'] * 100, 1) : 0;

$topItem = q($pdo, "SELECT i.nama, COUNT(*) n FROM rk_faskes_item fi JOIN rk_item i ON i.id=fi.item_id JOIN rk_faskes f ON f.id=fi.faskes_id
                    WHERE fi.nilai='TIDAK' AND i.kelompok IN ('ALAT','OBAT','KOMITMEN') $wa GROUP BY i.id ORDER BY n DESC LIMIT 8", $p);
$perPic = q($pdo, "SELECT pic, COUNT(*) total, SUM(status_berkas='LENGKAP') l, SUM(status_berkas<>'LENGKAP') sisa FROM rk_faskes f
                   WHERE pic IS NOT NULL AND pic<>'' $wa GROUP BY pic ORDER BY sisa DESC, total DESC LIMIT 8", $p);
$qk = $pdo->prepare('SELECT DISTINCT kab_kota FROM rk_faskes WHERE jenis = :j AND tahun = :t AND kab_kota IS NOT NULL ORDER BY 1'); $qk->execute([':j' => $jenis, ':t' => $tahun]);
$kabs = $qk->fetchAll(PDO::FETCH_COLUMN);

// Status kelengkapan tiap faskes (dihitung dari isi datanya) -> dipakai kartu, progres, dan semua grafik status
$fas = q($pdo, "SELECT f.id,f.kode,f.nama,f.kab_kota,f.tipe FROM rk_faskes f $wf", $p);
$klMap = kl_hitung($pdo, $jenis, array_column($fas, 'id'), $tahun); $klRing = kl_ringkas($klMap); $klTot = count($fas);
$pctSelesai = $klTot ? round(($klRing['LENGKAP'] + $klRing['BELUM_LENGKAP']) / $klTot * 100, 1) : 0;   // sudah selesai diperiksa semua butirnya
$grup = function (string $kol) use ($fas, $klMap): array {
    $o = [];
    foreach ($fas as $f) { $g = trim((string)($f[$kol] ?? '')); if ($g === '') $g = '(kosong)';
        $o[$g] = $o[$g] ?? array_fill_keys(array_keys(KL_STATUS), 0); $o[$g][$klMap[(int)$f['id']]['status']]++; }
    uasort($o, fn($x, $y) => array_sum($y) <=> array_sum($x)); return $o;
};
$perKab = $grup('kab_kota'); $perTipe = $grup('tipe');
$stack = function (array $rows): array { $o = ['labels' => array_keys($rows)]; foreach (KL_STATUS as $k => $d) $o[$k] = array_map('intval', array_column($rows, $k)); return $o; };
$KLJS = array_map(fn($k, $d) => ['k' => $k, 'label' => $d['label'], 'hex' => $d['hex']], array_keys(KL_STATUS), KL_STATUS);
$pjRingkas = penunjang_ringkasan_data($pdo, '', $kab, $tahun);
?>
<div class="rk-pagehead">
 <div><h5>Dashboard <?= e($jenis) ?><?= $kab !== '' ? ' &ndash; ' . e($kab) : '' ?></h5><div class="rk-sub">Ringkasan status kelengkapan data faskes rekredensialing.</div></div>
 <form class="d-flex gap-2 no-print"><select name="kab" class="form-select form-select-sm" onchange="this.form.submit()">
  <option value="">Semua Kab/Kota</option><?php foreach ($kabs as $k): ?><option <?= $k === $kab ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select>
  <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">Cetak</button></form></div>

<?php if (!$t['total']): ?><div class="alert alert-info"><?= $jenis === 'FKRTL' ? 'Belum ada data FKRTL.' : 'Belum ada data. Gunakan menu <a href="import.php">Import</a> terlebih dahulu.' ?></div><?php else: ?>
<div class="row g-3 mb-3">
<?php foreach ([['Total Faskes',$t['total'],'primary',''],['Lengkap',$t['l'],'success',$pctLkp.'% dari total'],['Tidak Lengkap',$t['t'],'danger','perlu tindak lanjut'],
                ['Belum Dicek',$t['b'],'secondary','progres cek: '.$pctCek.'%'],['Total Peserta Terdata',number_format($t['peserta'],0,',','.'),'info','jumlah peserta faskes']] as [$l,$v,$c,$s]): ?>
 <div class="col-6 col-lg"><div class="card p-3 border-start border-4 border-<?= $c ?> h-100"><div class="text-muted small"><?= $l ?></div><div class="fs-3 lh-1 my-1"><?= $v ?></div><div class="text-muted small"><?= $s ?></div></div></div>
<?php endforeach; ?></div>

<div class="card p-3 mb-3"><div class="d-flex justify-content-between small mb-1"><span>Progres pengecekan berkas</span><span><?= $pctSelesai ?>% faskes sudah selesai diperiksa</span></div>
 <div class="progress" style="height:16px">
 <?php foreach (KL_STATUS as $k => $d): $w = $klTot ? $klRing[$k] / $klTot * 100 : 0; ?><div class="progress-bar" style="width:<?= $w ?>%;background:<?= $d['hex'] ?>" title="<?= e($d['label']) ?>: <?= $klRing[$k] ?> faskes"></div><?php endforeach; ?></div>
 <div class="d-flex flex-wrap gap-3 mt-2 small">
 <?php foreach (KL_STATUS as $k => $d): ?><span><?= kl_badge(['status' => $k]) ?> <b><?= $klRing[$k] ?></b> <span class="text-muted">(<?= $klTot ? round($klRing[$k] / $klTot * 100) : 0 ?>%)</span></span><?php endforeach; ?></div>
 <div class="small text-muted mt-1">Selesai diperiksa = Lengkap + Belum Lengkap. Sedang dalam Proses = sebagian butir sudah diperiksa.</div></div>

<?php
// Status kelengkapan data: dihitung terpisah untuk setiap faskes dari isi datanya (bukan persentase global)
$perhatian = array_filter($fas, fn($f) => in_array($klMap[(int)$f['id']]['status'], ['BELUM_LENGKAP', 'PROSES'], true));
usort($perhatian, fn($a, $b) => [$klMap[(int)$a['id']]['status'] === 'PROSES', $klMap[(int)$a['id']]['persen']] <=> [$klMap[(int)$b['id']]['status'] === 'PROSES', $klMap[(int)$b['id']]['persen']]);
$perhatian = array_slice($perhatian, 0, 10);
?>
<div class="card p-3 mb-3"><h6 class="mb-1">Status Kelengkapan Data per Faskes</h6>
 <div class="small text-muted mb-3">Dihitung terpisah untuk tiap <?= e($jenis) ?> dari isi datanya: persyaratan wajib yang terpenuhi dibanding total persyaratan wajib faskes itu. Berbeda dengan &quot;Status Berkas&quot; di atas yang diisi manual.</div>
 <div class="row g-3 mb-3">
 <?php foreach (KL_STATUS as $kode => $d): ?>
  <div class="col-6 col-lg-3"><a class="text-decoration-none text-dark" href="index.php?jenis=<?= e($jenis) ?>&kl=<?= $kode ?><?= $kab !== '' ? '&kab=' . urlencode($kab) : '' ?>">
   <div class="card p-3 border-start border-4 border-<?= $d['warna'] ?> h-100"><div class="small"><?= kl_badge(['status' => $kode]) ?></div><div class="fs-3 lh-1 my-1"><?= $klRing[$kode] ?></div><div class="text-muted small">faskes</div></div></a></div>
 <?php endforeach; ?></div>
 <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0"><thead class="table-light"><tr><th>Faskes yang perlu ditindaklanjuti <small class="text-muted fw-normal">(10 teratas, persentase terendah lebih dulu)</small></th><th>Kab/Kota</th><th style="min-width:200px">Kelengkapan</th><th class="no-print"></th></tr></thead><tbody>
 <?php foreach ($perhatian as $f): $k = $klMap[(int)$f['id']]; ?>
  <tr><td><?= e($f['nama']) ?><div class="small text-muted"><?= e($f['kode']) ?></div></td><td><?= e($f['kab_kota']) ?></td><td><?= kl_cell($k) ?></td>
   <td class="no-print"><a class="btn btn-sm btn-outline-primary" href="<?= $jenis === 'FKRTL' ? 'checklist.php' : 'detail.php' ?>?id=<?= (int)$f['id'] ?>">Buka</a></td></tr>
 <?php endforeach; if (!$perhatian): ?><tr><td colspan="4" class="text-muted">Tidak ada faskes yang sedang diproses atau belum lengkap.</td></tr><?php endif; ?></tbody></table></div></div>

<div class="row g-3 mb-3">
 <div class="col-lg-4"><div class="card p-3 h-100"><h6>Komposisi Status Kelengkapan</h6><div style="height:260px"><canvas id="cStatus"></canvas></div></div></div>
 <div class="col-lg-8"><div class="card p-3 h-100"><h6>Status Kelengkapan per Kab/Kota</h6><div style="height:260px"><canvas id="cKab"></canvas></div></div></div>
 <div class="col-lg-6"><div class="card p-3 h-100"><h6>Status Kelengkapan per Tipe Faskes</h6><div style="height:260px"><canvas id="cTipe"></canvas></div></div></div>
 <div class="col-lg-6"><div class="card p-3 h-100"><h6>Alat/Obat yang Paling Sering "Tidak Ada"</h6>
  <table class="table table-sm mb-0"><tbody><?php foreach ($topItem as $r): ?><tr><td><?= e(rk_bersihkan_label((string)$r['nama'])) ?></td><td class="text-end"><b><?= $r['n'] ?></b> faskes</td></tr><?php endforeach;
  if (!$topItem): ?><tr><td class="text-muted">Belum ada data alat/obat.</td></tr><?php endif; ?></tbody></table></div></div>
</div>

<div class="row g-3 mb-4">
 <div class="col-lg-6"><div class="card p-3 h-100"><h6>Beban per PIC <small class="text-muted">(sisa = belum lengkap)</small></h6>
  <table class="table table-sm mb-0"><thead class="table-light"><tr><th>PIC</th><th class="text-center">Faskes</th><th class="text-center">Lengkap</th><th class="text-center">Sisa</th></tr></thead><tbody>
  <?php foreach ($perPic as $r): ?><tr><td><?= e($r['pic']) ?></td><td class="text-center"><?= $r['total'] ?></td><td class="text-center"><?= $r['l'] ?></td><td class="text-center"><b><?= $r['sisa'] ?></b></td></tr>
  <?php endforeach; if (!$perPic): ?><tr><td colspan="4" class="text-muted">Kolom PIC belum terisi.</td></tr><?php endif; ?></tbody></table>
  <div class="small text-muted mt-2">PIC dihitung per isi kolom apa adanya (mis. pasangan petugas), bukan per orang.</div></div></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
if (window.Chart) {
const KL = <?= $js($KLJS) ?>;
 const stackChart = (id, d, horizontal) => new Chart(document.getElementById(id), {type:'bar',
   data:{labels:d.labels, datasets:KL.map(s => ({label:s.label, data:d[s.k], backgroundColor:s.hex}))},
   options:{indexAxis:horizontal?'y':'x',maintainAspectRatio:false,scales:{x:{stacked:true,ticks:{precision:0}},y:{stacked:true,ticks:{precision:0}}},plugins:{legend:{position:'bottom'}}}});
 new Chart(document.getElementById('cStatus'), {type:'doughnut',
   data:{labels:KL.map(s => s.label),datasets:[{data:<?= $js(array_values($klRing)) ?>,backgroundColor:KL.map(s => s.hex)}]},
   options:{maintainAspectRatio:false,plugins:{legend:{position:'bottom'}}}});
 stackChart('cKab', <?= $js($stack($perKab)) ?>, false);
 stackChart('cTipe', <?= $js($stack($perTipe)) ?>, true);
} else { document.querySelectorAll('canvas').forEach(c => c.parentNode.innerHTML = '<div class="text-muted small">Grafik tidak dapat dimuat (butuh internet untuk Chart.js). Angka tetap tersedia di menu Rekap.</div>'); }
</script>
<?php endif; ?>

<div class="card p-3 mb-4">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
   <h6 class="mb-0 fw-bold">Ringkasan Faskes Penunjang (Apotek, Lab, Optik)<?= $kab !== '' ? ' &ndash; ' . e($kab) : '' ?></h6>
   <div class="small text-muted">Total terdata: <b><?= (int)$pjRingkas['total'] ?></b> faskes &middot; Lengkap: <b class="text-success"><?= (int)$pjRingkas['lengkap'] ?></b> &middot; Tidak Lengkap: <b class="text-danger"><?= (int)$pjRingkas['tidak_lengkap'] ?></b> &middot; Lampiran: <b><?= (int)$pjRingkas['berkas_total'] ?></b> file</div>
  </div>
  <a href="dashboard.php?tab=penunjang<?= $kab !== '' ? '&kab=' . urlencode($kab) : '' ?>" class="btn btn-sm btn-primary no-print">Lihat Dashboard Penunjang &rarr;</a>
 </div>
 <div class="row g-3">
  <?php foreach ($pjRingkas['per_jenis'] as $jKode => $jData):
      $pctItemJ = $jData['item_slot'] ? round($jData['item_ada'] / $jData['item_slot'] * 100, 1) : 0;
  ?>
   <div class="col-md-4">
    <div class="border rounded-3 p-3 h-100 bg-light-subtle">
     <div class="d-flex justify-content-between align-items-center mb-2">
      <span class="fw-bold"><?= e($jData['label']) ?></span>
      <a href="penunjang.php?jenis=<?= e($jKode) ?>" class="small text-decoration-none fw-semibold no-print">Buka Daftar &rarr;</a>
     </div>
     <div class="d-flex gap-3 small mb-2">
      <span>Total: <b><?= $jData['total'] ?></b></span>
      <span class="text-success">Lengkap: <b><?= $jData['lengkap'] ?></b></span>
      <span class="text-danger">Tdk Lengkap: <b><?= $jData['tidak_lengkap'] ?></b></span>
     </div>
     <div class="d-flex justify-content-between small text-muted mb-1">
      <span>Kelengkapan butir dokumen</span><b><?= $pctItemJ ?>%</b>
     </div>
     <div class="progress" style="height:6px"><div class="progress-bar bg-success" style="width:<?= $pctItemJ ?>%"></div></div>
    </div>
   </div>
  <?php endforeach; ?>
 </div>
</div>

<?php require __DIR__ . '/footer.php';
