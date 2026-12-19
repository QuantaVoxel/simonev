<?php
$tab = ($_GET['tab'] ?? '') === 'penunjang' ? 'penunjang' : '';
$judul = $tab === 'penunjang' ? 'Rekap Faskes Penunjang' : 'Rekap';
require __DIR__ . '/header.php';
require_once __DIR__ . '/penunjang_lib.php';

$pdo = db();
$tahun = tahun_aktif();
foreach (PENUNJANG_JENIS as $pjSeed) {
    penunjang_ensure_seeded($pdo, $pjSeed);
}

// Helper data rekap penunjang (dipakai baik di tab Penunjang maupun ringkasan di Rekap FKTP/FKRTL)
function rekap_penunjang_stats(PDO $pdo, string $fJenis = '', ?int $tahun = null): array {
    $tahun = $tahun ?? tahun_aktif();
    $where = in_array($fJenis, PENUNJANG_JENIS, true) ? 'WHERE tahun = ? AND jenis = ?' : 'WHERE tahun = ?';
    $params = in_array($fJenis, PENUNJANG_JENIS, true) ? [$tahun, $fJenis] : [$tahun];
    $q = $pdo->prepare("SELECT * FROM rk_penunjang $where ORDER BY jenis, kab_kota, nama_faskes");
    $q->execute($params);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    $ids = array_column($rows, 'id');
    $nilaiMap = [];
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $nq = $pdo->prepare("SELECT penunjang_id, item_key, status, tanggal FROM rk_penunjang_nilai WHERE penunjang_id IN ($ph)");
        $nq->execute($ids);
        foreach ($nq->fetchAll(PDO::FETCH_ASSOC) as $nr) {
            $nilaiMap[(int)$nr['penunjang_id']][$nr['item_key']] = $nr;
        }
    }

    $tot = ['total' => 0, 'l' => 0, 't' => 0, 'b' => 0];
    $perJenis = [];
    foreach (PENUNJANG_JENIS as $j) {
        $perJenis[$j] = ['label' => penunjang_meta($j)['label'], 'total' => 0, 'l' => 0, 't' => 0, 'b' => 0];
    }
    $perKab = [];
    $klRing = array_fill_keys(array_keys(KL_STATUS), 0);
    $perKlJenis = [];
    foreach (PENUNJANG_JENIS as $j) {
        $perKlJenis[$j] = ['label' => penunjang_meta($j)['label'], 'total' => 0] + array_fill_keys(array_keys(KL_STATUS), 0);
    }
    $perKlKab = [];
    $kurang = [];
    foreach (PENUNJANG_JENIS as $j) {
        foreach (penunjang_meta($j)['items'] as $k => $it) {
            $kurang[$j . ':' . $k] = ['jenis' => penunjang_meta($j)['label'], 'nama' => $it['short'], 'n' => 0];
        }
    }

    foreach ($rows as $r) {
        $j = $r['jenis'];
        $pid = (int)$r['id'];
        $st = $r['berkas_status'];
        $tot['total']++;
        $perJenis[$j]['total']++;
        if ($st === 'LENGKAP') { $tot['l']++; $perJenis[$j]['l']++; }
        elseif ($st === 'TIDAK_LENGKAP') { $tot['t']++; $perJenis[$j]['t']++; }
        else { $tot['b']++; $perJenis[$j]['b']++; }

        $kb = trim((string)$r['kab_kota']);
        if ($kb === '') $kb = '(kosong)';
        if (!isset($perKab[$kb])) $perKab[$kb] = ['total' => 0, 'l' => 0, 't' => 0, 'b' => 0];
        $perKab[$kb]['total']++;
        if ($st === 'LENGKAP') $perKab[$kb]['l']++;
        elseif ($st === 'TIDAK_LENGKAP') $perKab[$kb]['t']++;
        else $perKab[$kb]['b']++;

        $nRow = $nilaiMap[$pid] ?? [];
        $kl = penunjang_kl_row($j, $nRow);
        $klSt = $kl['status'];
        $klRing[$klSt]++;
        $perKlJenis[$j]['total']++;
        $perKlJenis[$j][$klSt]++;
        if (!isset($perKlKab[$kb])) $perKlKab[$kb] = ['total' => 0] + array_fill_keys(array_keys(KL_STATUS), 0);
        $perKlKab[$kb]['total']++;
        $perKlKab[$kb][$klSt]++;

        foreach (penunjang_meta($j)['items'] as $k => $_) {
            $cell = $nRow[$k] ?? null;
            $isAda = $cell && ($cell['status'] === 'ADA' || !empty($cell['tanggal']));
            if (!$isAda) {
                $kurang[$j . ':' . $k]['n']++;
            }
        }
    }

    uasort($perKab, fn($a, $b) => $b['total'] <=> $a['total']);
    uasort($perKlKab, fn($a, $b) => $b['total'] <=> $a['total']);
    usort($kurang, fn($a, $b) => $b['n'] <=> $a['n']);
    $kurang = array_values(array_filter($kurang, fn($x) => $x['n'] > 0));

    return compact('tot', 'perJenis', 'perKab', 'klRing', 'perKlJenis', 'perKlKab', 'kurang');
}

if ($tab === 'penunjang'):
    $fJenis = strtoupper(trim((string)($_GET['pjenis'] ?? '')));
    if (!in_array($fJenis, PENUNJANG_JENIS, true)) $fJenis = '';
    $rp = rekap_penunjang_stats($pdo, $fJenis, $tahun);
    $tot = $rp['tot'];
    $pct = $tot['total'] ? round($tot['l'] / $tot['total'] * 100, 1) : 0;
    ?>
    <div class="rk-pagehead">
        <div>
            <h5>Rekap Faskes Penunjang<?= $fJenis !== '' ? ' &ndash; ' . e(penunjang_meta($fJenis)['label']) : '' ?></h5>
            <div class="rk-sub">Jumlah dan status kelengkapan berkas untuk Apotek, Laboratorium, dan Optik.</div>
        </div>
        <form method="get" class="d-flex flex-wrap gap-2 no-print">
            <input type="hidden" name="tab" value="penunjang">
            <select name="pjenis" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">Semua Jenis Penunjang</option>
                <?php foreach (PENUNJANG_JENIS as $optJ): ?>
                    <option value="<?= e($optJ) ?>" <?= $fJenis === $optJ ? 'selected' : '' ?>><?= e(penunjang_meta($optJ)['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <a href="export.php?jenis=<?= e($fJenis !== '' ? $fJenis : 'PENUNJANG') ?>" class="btn btn-sm btn-outline-primary">Export CSV</a>
            <a href="export.php?jenis=SEMUA" class="btn btn-sm btn-primary">Export Semua (.zip)</a>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">Cetak</button>
        </form>
    </div>

    <div class="row g-3 mb-3">
        <?php foreach ([['Total Faskes Penunjang', $tot['total'], 'primary'], ['Lengkap', $tot['l'], 'success'], ['Tidak Lengkap', $tot['t'], 'danger'], ['Belum Dicek', $tot['b'], 'secondary']] as [$l, $v, $c]): ?>
            <div class="col-6 col-md-3"><div class="card p-3 border-start border-4 border-<?= $c ?>"><div class="text-muted small"><?= $l ?></div><div class="fs-3"><?= $v ?></div></div></div>
        <?php endforeach; ?>
    </div>
    <p class="text-muted small">Persentase LENGKAP dari total: <b><?= $pct ?>%</b></p>

    <div class="card p-3 mb-3">
        <h6>Status Kelengkapan Data per Faskes Penunjang</h6>
        <div class="small text-muted mb-2">Dihitung per faskes berdasarkan pemenuhan butir Kelengkapan Berkas (Apotek 9 butir, Lab 6 butir, Optik 9 butir).</div>
        <div class="row g-3 mb-3">
            <?php foreach (KL_STATUS as $kode => $d): ?>
                <div class="col-6 col-md-3"><div class="card p-3 border-start border-4 border-<?= $d['warna'] ?>"><div class="small"><?= kl_badge(['status' => $kode]) ?></div><div class="fs-3"><?= (int)$rp['klRing'][$kode] ?></div></div></div>
            <?php endforeach; ?>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
                <thead class="table-light">
                    <tr><th>Kab/Kota</th><th class="text-center">Total</th><?php foreach (KL_STATUS as $d): ?><th class="text-center"><?= e($d['label']) ?></th><?php endforeach; ?></tr>
                </thead>
                <tbody>
                    <?php foreach ($rp['perKlKab'] as $g => $r): ?>
                        <tr><td><?= e($g) ?></td><td class="text-center"><?= $r['total'] ?></td><?php foreach (KL_STATUS as $kode => $d): ?><td class="text-center"><?= $r[$kode] ?: '-' ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6">
            <div class="card p-3 mb-3">
                <h6>Per Jenis Faskes Penunjang</h6>
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Jenis</th><th class="text-center">Total</th><th class="text-center">Lengkap</th><th class="text-center">Tidak Lengkap</th><th class="text-center">Belum Dicek</th></tr></thead>
                    <tbody>
                        <?php foreach ($rp['perJenis'] as $jKode => $rj): if ($fJenis !== '' && $fJenis !== $jKode) continue; ?>
                            <tr>
                                <td><a href="penunjang.php?jenis=<?= e($jKode) ?>" class="fw-semibold text-decoration-none"><?= e($rj['label']) ?></a></td>
                                <td class="text-center"><?= $rj['total'] ?></td>
                                <td class="text-center"><?= $rj['l'] ?></td>
                                <td class="text-center"><?= $rj['t'] ?></td>
                                <td class="text-center"><?= $rj['b'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card p-3 mb-3">
                <h6>Kab/Kota (Faskes Penunjang)</h6>
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Kab/Kota</th><th class="text-center">Total</th><th class="text-center">Lengkap</th><th class="text-center">Tidak Lengkap</th><th class="text-center">Belum Dicek</th></tr></thead>
                    <tbody>
                        <?php foreach ($rp['perKab'] as $g => $r): ?>
                            <tr><td><?= e($g) ?></td><td class="text-center"><?= $r['total'] ?></td><td class="text-center"><?= $r['l'] ?></td><td class="text-center"><?= $r['t'] ?></td><td class="text-center"><?= $r['b'] ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card p-3 mb-3">
                <h6>10 Butir Kelengkapan Dokumen yang Paling Sering Belum Lengkap</h6>
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Butir Dokumen</th><th>Jenis</th><th class="text-center">Belum Lengkap</th></tr></thead>
                    <tbody>
                        <?php foreach (array_slice($rp['kurang'], 0, 10) as $r): ?>
                            <tr><td><?= e($r['nama']) ?></td><td><?= e($r['jenis']) ?></td><td class="text-center"><?= $r['n'] ?></td></tr>
                        <?php endforeach; if (!$rp['kurang']): ?>
                            <tr><td colspan="3" class="text-muted">Seluruh dokumen telah lengkap.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
    require __DIR__ . '/footer.php';
    exit;
endif;

$jenis = jenis_aktif();
$st = $pdo->prepare("SELECT COUNT(*) total, SUM(status_berkas='LENGKAP') l, SUM(status_berkas='TIDAK LENGKAP') t, SUM(status_berkas='BELUM') b FROM rk_faskes WHERE jenis = :j AND tahun = :t"); $st->execute([':j' => $jenis, ':t' => $tahun]); $tot = $st->fetch();
$tot = array_map('intval', $tot); $pct = $tot['total'] ? round($tot['l'] / $tot['total'] * 100, 1) : 0;
function tabel(PDO $pdo, string $kol, string $judul, string $jenis, int $tahun): void {
    $s = $pdo->prepare("SELECT COALESCE($kol,'(kosong)') g, COUNT(*) total, SUM(status_berkas='LENGKAP') l, SUM(status_berkas='TIDAK LENGKAP') t, SUM(status_berkas='BELUM') b FROM rk_faskes WHERE jenis = :j AND tahun = :t GROUP BY g ORDER BY total DESC"); $s->execute([':j' => $jenis, ':t' => $tahun]); $rows = $s->fetchAll();
    echo '<div class="card p-3 mb-3"><h6>' . e($judul) . '</h6><table class="table table-sm table-bordered mb-0"><thead class="table-light"><tr><th>' . e($judul) . '</th><th class="text-center">Total</th><th class="text-center">Lengkap</th><th class="text-center">Tidak Lengkap</th><th class="text-center">Belum Dicek</th></tr></thead><tbody>';
    foreach ($rows as $r) echo '<tr><td>' . e($r['g']) . "</td><td class='text-center'>{$r['total']}</td><td class='text-center'>{$r['l']}</td><td class='text-center'>{$r['t']}</td><td class='text-center'>{$r['b']}</td></tr>";
    echo '</tbody></table></div>';
}
$st2 = $pdo->prepare("SELECT i.nama, i.kelompok, COUNT(*) n FROM rk_faskes_item fi JOIN rk_item i ON i.id=fi.item_id JOIN rk_faskes f ON f.id=fi.faskes_id WHERE fi.nilai='TIDAK' AND i.kelompok IN ('ALAT','OBAT','KOMITMEN') AND f.jenis = :j AND f.tahun = :t GROUP BY i.id ORDER BY n DESC LIMIT 10"); $st2->execute([':j' => $jenis, ':t' => $tahun]); $top = $st2->fetchAll();
?>
<div class="rk-pagehead">
    <div><h5>Rekap <?= e($jenis) ?></h5><div class="rk-sub">Jumlah dan status faskes per kelompok.</div></div>
    <div class="d-flex gap-2 no-print">
        <a href="export.php?jenis=<?= e($jenis) ?>" class="btn btn-sm btn-outline-primary">Export CSV <?= e($jenis) ?></a>
        <a href="export.php?jenis=SEMUA" class="btn btn-sm btn-primary">Export Semua (.zip)</a>
        <button class="btn btn-sm btn-outline-secondary" onclick="window.print()">Cetak</button>
    </div>
</div>
<div class="row g-3 mb-3">
<?php foreach ([['Total Faskes',$tot['total'],'primary'],['Lengkap',$tot['l'],'success'],['Tidak Lengkap',$tot['t'],'danger'],['Belum Dicek',$tot['b'],'secondary']] as [$l,$v,$c]): ?>
 <div class="col-6 col-md-3"><div class="card p-3 border-start border-4 border-<?= $c ?>"><div class="text-muted small"><?= $l ?></div><div class="fs-3"><?= $v ?></div></div></div><?php endforeach; ?></div>
<p class="text-muted small">Persentase LENGKAP dari total: <b><?= $pct ?>%</b></p>
<?php
// Status kelengkapan data per faskes (dihitung dari isi data masing-masing faskes)
$klMap = kl_hitung($pdo, $jenis, null, $tahun); $klRing = kl_ringkas($klMap);
$fk = $pdo->prepare("SELECT id, COALESCE(kab_kota,'(kosong)') g FROM rk_faskes WHERE jenis = :j AND tahun = :t"); $fk->execute([':j' => $jenis, ':t' => $tahun]);
$perKl = []; foreach ($fk as $r) { $g = $r['g']; $perKl[$g] = $perKl[$g] ?? ['total' => 0] + array_fill_keys(array_keys(KL_STATUS), 0); $perKl[$g]['total']++; $perKl[$g][$klMap[(int)$r['id']]['status']]++; }
uasort($perKl, fn($a, $b) => $b['total'] <=> $a['total']);
?>
<div class="card p-3 mb-3"><h6>Status Kelengkapan Data per Faskes</h6>
 <div class="small text-muted mb-2">Setiap <?= e($jenis) ?> dihitung sendiri: persyaratan wajib yang terpenuhi dibanding total persyaratan wajib faskes tersebut.</div>
 <div class="row g-3 mb-3"><?php foreach (KL_STATUS as $kode => $d): ?><div class="col-6 col-md-3"><div class="card p-3 border-start border-4 border-<?= $d['warna'] ?>"><div class="small"><?= kl_badge(['status' => $kode]) ?></div><div class="fs-3"><?= $klRing[$kode] ?></div></div></div><?php endforeach; ?></div>
 <table class="table table-sm table-bordered mb-0"><thead class="table-light"><tr><th>Kab/Kota</th><th class="text-center">Total</th><?php foreach (KL_STATUS as $d): ?><th class="text-center"><?= e($d['label']) ?></th><?php endforeach; ?></tr></thead><tbody>
 <?php foreach ($perKl as $g => $r): ?><tr><td><?= e($g) ?></td><td class="text-center"><?= $r['total'] ?></td><?php foreach (KL_STATUS as $kode => $d): ?><td class="text-center"><?= $r[$kode] ?: '-' ?></td><?php endforeach; ?></tr><?php endforeach; ?>
 </tbody></table></div>
<div class="row"><div class="col-lg-6"><?php tabel($pdo, 'tipe', 'Tipe Faskes', $jenis, $tahun); tabel($pdo, 'kab_kota', 'Kab/Kota', $jenis, $tahun); ?></div>
<div class="col-lg-6"><div class="card p-3 mb-3"><h6>10 butir alat/obat yang paling sering "Tidak Ada"</h6>
<table class="table table-sm table-bordered mb-0"><thead class="table-light"><tr><th>Butir</th><th>Kelompok</th><th class="text-center">Jumlah faskes</th></tr></thead><tbody>
<?php foreach ($top as $r): ?><tr><td><?= e(rk_bersihkan_label((string)$r['nama'])) ?></td><td><?= e(KELOMPOK_LABEL[$r['kelompok']]) ?></td><td class="text-center"><?= $r['n'] ?></td></tr><?php endforeach; if (!$top): ?><tr><td colspan="3" class="text-muted">Belum ada data.</td></tr><?php endif; ?></tbody></table></div></div></div>

<?php
$rpSum = rekap_penunjang_stats($pdo, '', $tahun);
?>
<div class="card p-3 mb-4">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <div>
   <h6 class="mb-0 fw-bold">Rekap Faskes Penunjang (Apotek, Lab, Optik)</h6>
   <div class="small text-muted">Total keseluruhan: <b><?= (int)$rpSum['tot']['total'] ?></b> faskes (Lengkap: <b><?= (int)$rpSum['tot']['l'] ?></b>, Tidak Lengkap: <b><?= (int)$rpSum['tot']['t'] ?></b>, Belum Dicek: <b><?= (int)$rpSum['tot']['b'] ?></b>)</div>
  </div>
  <div class="d-flex gap-2 no-print">
   <a href="export.php?jenis=PENUNJANG" class="btn btn-sm btn-outline-primary">Export CSV Penunjang</a>
   <a href="rekap.php?tab=penunjang" class="btn btn-sm btn-primary">Lihat Rekap Penunjang Lengkap &rarr;</a>
  </div>
 </div>
 <div class="table-responsive">
  <table class="table table-sm table-bordered mb-0">
   <thead class="table-light">
    <tr><th>Jenis Faskes Penunjang</th><th class="text-center">Total</th><th class="text-center">Lengkap</th><th class="text-center">Tidak Lengkap</th><th class="text-center">Belum Dicek</th><th class="text-center no-print">Export</th></tr>
   </thead>
   <tbody>
    <?php foreach ($rpSum['perJenis'] as $jKode => $rj): ?>
     <tr>
      <td><a href="penunjang.php?jenis=<?= e($jKode) ?>" class="fw-semibold text-decoration-none"><?= e($rj['label']) ?></a></td>
      <td class="text-center"><?= $rj['total'] ?></td>
      <td class="text-center"><?= $rj['l'] ?></td>
      <td class="text-center"><?= $rj['t'] ?></td>
      <td class="text-center"><?= $rj['b'] ?></td>
      <td class="text-center no-print"><a href="export.php?jenis=<?= e($jKode) ?>" class="btn btn-sm btn-outline-secondary py-0 px-2">CSV</a></td>
     </tr>
    <?php endforeach; ?>
   </tbody>
  </table>
 </div>
</div>
<?php require __DIR__ . '/footer.php';
