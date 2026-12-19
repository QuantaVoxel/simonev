<?php
// Export checklist FKRTL: satu baris per rumah sakit, satu kolom per butir dokumen, catatan di kolom paling ujung.
require_once __DIR__ . '/config.php'; require_login_modul();
$pdo = db(); $kab = trim((string)($_GET['kab'] ?? '')); $tahun = tahun_aktif();
$items = $pdo->query('SELECT * FROM rk_fkrtl_item ORDER BY urut')->fetchAll();

// kolom butir: [Bagian+no urut] konteks › teks
$kolom = []; $stack = []; $seq = []; $bagLast = null;
foreach ($items as $it) {
    if ($it['bagian'] !== $bagLast) { $stack = []; $bagLast = $it['bagian']; }
    $lv = max(1, (int)$it['level']);
    if ($it['tipe'] === 'JUDUL') { $stack[$lv] = $it['teks']; foreach (array_keys($stack) as $k) if ($k > $lv) unset($stack[$k]); continue; }
    if ($it['tipe'] !== 'INPUT') continue;
    $ctx = ''; for ($k = $lv - 1; $k >= 1; $k--) if (isset($stack[$k])) { $ctx = mb_substr($stack[$k], 0, 50) . ' > '; break; }
    $seq[$it['bagian']] = ($seq[$it['bagian']] ?? 0) + 1;
    $kolom[] = ['id' => (int)$it['id'], 'bagian' => $it['bagian'], 'judul' => sprintf('%s%s', $ctx, mb_substr($it['teks'], 0, 100))];
}

$w = "WHERE jenis='FKRTL' AND tahun = :tahun" . ($kab !== '' ? ' AND kab_kota = :kab' : ''); $p = [':tahun' => $tahun] + ($kab !== '' ? [':kab' => $kab] : []);
$qf = $pdo->prepare("SELECT * FROM rk_faskes $w ORDER BY kab_kota, nama"); $qf->execute($p); $faskes = $qf->fetchAll();
$nil = []; foreach ($pdo->query('SELECT faskes_id,item_id,nilai FROM rk_fkrtl_nilai') as $r) $nil[$r['faskes_id']][$r['item_id']] = $r['nilai'];
$lay = []; foreach ($pdo->query('SELECT faskes_id,bagian FROM rk_fkrtl_layanan') as $r) $lay[$r['faskes_id']][$r['bagian']] = true;
$prof = []; try { foreach ($pdo->query('SELECT * FROM rk_fkrtl_profil') as $r) $prof[$r['faskes_id']] = $r; } catch (Throwable $ex) { }

if (!isset($fkrtlCsvOut) || !is_resource($fkrtlCsvOut)) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Checklist_FKRTL_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
} else {
    $out = $fkrtlCsvOut;
}
fwrite($out, "\xEF\xBB\xBF");   // BOM agar Excel membaca UTF-8
$head = ['NO', 'NAMA KAB/ KOTA', 'KODE FASKES', 'NAMA FASKES', 'ALAMAT', 'TIPE FASKES', 'LENGKAP', 'TIDAK LENGKAP', 'Pengiriman berkas', 'Jadwal rekredensialing', 'PIC',
         'Skor Kepatuhan', 'Tim', 'Layanan Tambahan', 'Jumlah Ada', 'Jumlah Tidak Ada', 'Belum Diisi'];
foreach ($kolom as $k) $head[] = $k['judul'];
$head[] = 'Catatan Hasil Rekredensialing';
fputcsv($out, $head, ';', '"', '');
$no = 0;
foreach ($faskes as $f) {
    $id = $f['id']; $ada = $tdk = $kos = 0; $cells = [];
    foreach ($kolom as $k) {
        $berlaku = $k['bagian'] === 'A' || isset($lay[$id][$k['bagian']]);
        $v = $nil[$id][$k['id']] ?? '';
        if ($v === 'ADA') $cells[] = 'Ada'; elseif ($v === 'TIDAK') $cells[] = 'Tidak Ada'; else $cells[] = $berlaku ? '' : '-';
        if ($berlaku) { if ($v === 'ADA') $ada++; elseif ($v === 'TIDAK') $tdk++; else $kos++; }
    }
    $layanan = implode(', ', array_map(fn($b) => FKRTL_BAGIAN[$b][0], array_filter(array_keys(FKRTL_BAGIAN), fn($b) => $b !== 'A' && isset($lay[$id][$b]))));
    $pr = $prof[$id] ?? [];
    $row = [++$no, $f['kab_kota'], $f['kode'], $f['nama'], $f['alamat'], $f['tipe'],
            $f['status_berkas'] === 'LENGKAP' ? 1 : '', $f['status_berkas'] === 'TIDAK LENGKAP' ? 1 : '', $f['pengiriman'], $f['jadwal'], $f['pic'],
            isset($pr['skor_kepatuhan']) ? str_replace('.', ',', rtrim(rtrim((string)$pr['skor_kepatuhan'], '0'), '.')) : '', $pr['tim_anggota'] ?? '', $layanan, $ada, $tdk, $kos];
    fputcsv($out, array_merge($row, $cells, [$f['catatan_rekred']]), ';', '"', '');
}
