<?php
require_once __DIR__ . '/config.php'; require_login_modul();

// Excel asli bisa punya kolom tambahan (mis. "Nilai Rekredensialing", "Nama Input Rekredensialing", "komitmen perpanjangan")
// atau letak Jadwal/PIC/Catatan yang berbeda. Kolom dibaca berdasarkan JUDULNYA lalu disusun ke tata letak baku aplikasi (105 kolom).
function peta_kolom_fktp(array $header): ?array {
    $norm = fn($s) => strtolower(trim(preg_replace('/\s+/', ' ', (string)$s)));
    $abaikan = ['nilai rekredensialing', 'nama input rekredensialing', 'komitmen perpanjangan'];
    $iJad = $iPic = $iCat = null; $S = [];
    foreach ($header as $i => $h) {
        $n = $norm($h);
        if ($n === '') continue;
        if (str_starts_with($n, 'jadwal rekredensial')) { $iJad = $i; continue; }
        if ($n === 'pic') { $iPic = $i; continue; }
        if (str_starts_with($n, 'catatan')) { $iCat = $i; continue; }
        foreach ($abaikan as $a) if (str_starts_with($n, $a)) continue 2;
        $S[] = $i;
    }
    if (count($S) !== TOTAL_COLS - 2) return null;      // 102 kolom isi (identitas + butir) di luar Jadwal, PIC, dan Catatan
    $peta = array_fill(0, COL_CATATAN, null);
    foreach ($S as $j => $si) { $pos = $j + 1 <= 27 ? $j + 1 : $j + 3; $peta[$pos - 1] = $si; }
    $peta[COL_JADWAL - 1] = $iJad; $peta[COL_PIC - 1] = $iPic; $peta[COL_CATATAN - 1] = $iCat;
    return $peta;
}
function susun_baris(array $r, array $peta): array { $o = []; foreach ($peta as $k => $si) $o[$k] = $si === null ? '' : ($r[$si] ?? ''); return $o; }

// Impor sheet FKRTL (daftar rumah sakit): Kode FKRTL, Nama Faskes, Kab/Kota, Berkas (pengiriman), Tanggal + Waktu (jadwal).
// Rumah sakit yang sudah ada dengan nama sama (mis. dari daftar Book2 berkode sementara FKRTL-xxx) dipertahankan: hanya kodenya yang diperbarui.
function do_import_fkrtl($fh, string $delim, array $header, int $tahun): array {
    $pdo = db(); $norm = fn($s) => strtolower(trim(preg_replace('/\s+/', ' ', (string)$s)));
    $hn = array_map($norm, $header);
    $ix = function (array $names, bool $prefix = true) use ($hn) { foreach ($hn as $i => $h) foreach ($names as $n) if ($prefix ? str_starts_with($h, $n) : $h === $n) return $i; return null; };
    $iKode = $ix(['kode fkrtl', 'kode faskes']); $iNama = $ix(['nama faskes']); $iKab = $ix(['nama kab']);
    $iBerkas = $ix(['berkas'], false); $iTgl = $ix(['tanggal'], false); $iWkt = $ix(['waktu'], false);
    if ($iKode === null || $iNama === null) throw new RuntimeException('Kolom "Kode FKRTL" dan "Nama Faskes" tidak ditemukan pada baris judul.');
    $rep = ['mode' => 'FKRTL', 'baru' => 0, 'update' => 0, 'dilewati' => 0, 'dikoreksi' => 0, 'beda_jenis' => 0, 'kode_diganti' => 0, 'invalid' => []];
    $g = fn($r, $i, $max = 255) => $i === null ? '' : mb_substr(trim((string)($r[$i] ?? '')), 0, $max);
    $nn = fn($s) => $s === '' ? null : $s;
    $selK = $pdo->prepare('SELECT id,jenis FROM rk_faskes WHERE kode=? AND tahun=?');
    $selN = $pdo->prepare("SELECT id FROM rk_faskes WHERE jenis='FKRTL' AND tahun=? AND UPPER(TRIM(nama))=UPPER(?) ORDER BY (kode LIKE 'FKRTL-%') DESC, id LIMIT 1");
    $updK = $pdo->prepare('UPDATE rk_faskes SET kab_kota=COALESCE(?,kab_kota), pengiriman=COALESCE(?,pengiriman), jadwal=COALESCE(?,jadwal) WHERE id=?');
    $updN = $pdo->prepare('UPDATE rk_faskes SET kode=?, kab_kota=COALESCE(?,kab_kota), pengiriman=COALESCE(?,pengiriman), jadwal=COALESCE(?,jadwal) WHERE id=?');
    $insF = $pdo->prepare("INSERT INTO rk_faskes (kode,nama,kab_kota,pengiriman,jadwal,jenis,tahun) VALUES (?,?,?,?,?,'FKRTL',?)");
    $pdo->beginTransaction();
    try {
        while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            $kode = $g($r, $iKode, 20); $nama = $g($r, $iNama, 150);
            if ($kode === '' || $nama === '') { if (array_filter($r, fn($x) => trim((string)$x) !== '')) $rep['dilewati']++; continue; }
            $tgl = $g($r, $iTgl, 30); if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $tgl, $m)) $tgl = "$m[3]/$m[2]/$m[1]";
            $jadwal = $nn(mb_substr(trim($tgl . ' ' . $g($r, $iWkt, 30)), 0, 60)); $kab = $nn($g($r, $iKab, 60)); $brk = $nn($g($r, $iBerkas, 60));
            $selK->execute([$kode, $tahun]); $ada = $selK->fetch();
            if ($ada) {
                if ($ada['jenis'] !== 'FKRTL') { $rep['beda_jenis']++; continue; }
                $updK->execute([$kab, $brk, $jadwal, $ada['id']]); $rep['update']++; continue;
            }
            $selN->execute([$tahun, $nama]); $mirip = $selN->fetch();
            if ($mirip) { $updN->execute([$kode, $kab, $brk, $jadwal, $mirip['id']]); $rep['update']++; $rep['kode_diganti']++; continue; }
            $insF->execute([$kode, $nama, $kab, $brk, $jadwal, $tahun]); $rep['baru']++;
        }
        $pdo->commit();
    } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
    fclose($fh);
    return $rep;
}

function do_import(string $path, string $jenis, ?int $tahun = null): array {
    $pdo = db();
    $tahun = $tahun ?? tahun_aktif();
    $fh = fopen($path, 'r');
    $first = (string)fgets($fh);
    $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    rewind($fh);
    $header = fgetcsv($fh, 0, $delim, '"', '');
    if (!$header) throw new RuntimeException('File kosong.');
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
    // Sheet FKRTL (daftar rumah sakit) dikenali dari kolom "Kode FKRTL"
    foreach ($header as $h) if (strtolower(trim((string)$h)) === 'kode fkrtl') return do_import_fkrtl($fh, $delim, $header, $tahun);
    // Sheet FKTP: kolom dibaca berdasarkan judul agar kolom tambahan di Excel tidak menggeser data
    $peta = peta_kolom_fktp($header);
    if ($peta) $header = susun_baris($header, $peta);
    elseif (count($header) < TOTAL_COLS) throw new RuntimeException('Kolom kurang: ditemukan ' . count($header) . ', seharusnya minimal ' . TOTAL_COLS . '. Pastikan file diekspor dari sheet FKTP apa adanya.');

    // Catatan hanya menimpa isian di aplikasi bila CSV memang punya kolom "Catatan" (kolom 105).
    $adaCatatan = count($header) >= COL_CATATAN && stripos((string)$header[COL_CATATAN - 1], 'catatan') !== false;
    $rep = ['baru'=>0,'update'=>0,'dilewati'=>0,'dikoreksi'=>0,'beda_jenis'=>0,'invalid'=>[]];
    $pdo->beginTransaction();
    try {
        // 1) master butir dari baris judul
        $up = $pdo->prepare('INSERT INTO rk_item (kolom_no,kelompok,nama,header_asli) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE kelompok=VALUES(kelompok), nama=VALUES(nama), header_asli=VALUES(header_asli)');
        for ($n = 1; $n <= TOTAL_COLS; $n++) {
            $k = kelompok_for_col($n); if (!$k) continue;
            $h = rk_bersihkan_label((string)$header[$n - 1]);
            $up->execute([$n, $k, trim(preg_replace('/\s+/', ' ', $h)), $h]);
        }
        $items = [];
        foreach ($pdo->query('SELECT id,kolom_no,kelompok,nama FROM rk_item') as $r) $items[(int)$r['kolom_no']] = $r;

        // 2) baris faskes
        $selF = $pdo->prepare('SELECT id, jenis FROM rk_faskes WHERE kode=? AND tahun=?');
        $insF = $pdo->prepare('INSERT INTO rk_faskes (kode,nama,kab_kota,kecamatan,kelurahan,alamat,tipe,jumlah_peserta,status_berkas,pengiriman,jadwal,pic,catatan_rekred,jenis,tahun)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $updF = $pdo->prepare('UPDATE rk_faskes SET nama=?,kab_kota=?,kecamatan=?,kelurahan=?,alamat=?,tipe=?,jumlah_peserta=?,status_berkas=?,pengiriman=?,jadwal=?,pic=?,catatan_rekred=IF(?,?,catatan_rekred) WHERE id=?');
        $delI = $pdo->prepare('DELETE FROM rk_faskes_item WHERE faskes_id=?');
        $insI = $pdo->prepare('INSERT INTO rk_faskes_item (faskes_id,item_id,nilai) VALUES (?,?,?)');
        $t = fn($r, $n, $max = 255) => mb_substr(trim((string)($r[$n - 1] ?? '')), 0, $max);
        $nn = fn($s) => $s === '' ? null : $s;

        while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if ($peta) $r = susun_baris($r, $peta);
            $kode = $t($r, 3); $nama = $t($r, 4, 150);
            if ($kode === '' || $nama === '') { if (array_filter($r, fn($x) => trim((string)$x) !== '')) $rep['dilewati']++; continue; }
            $peserta = preg_replace('/\D/', '', $t($r, 5)); $peserta = $peserta === '' ? null : (int)$peserta;
            $status = $t($r, 10) === '1' ? 'LENGKAP' : ($t($r, 11) === '1' ? 'TIDAK LENGKAP' : 'BELUM');
            $v = [$nama, $nn($t($r,2,60)), $nn($t($r,7,60)), $nn($t($r,8,60)), $nn($t($r,6)), $nn($t($r,9,40)), $peserta,
                  $status, $nn($t($r,12,60)), $nn($t($r,COL_JADWAL,60)), $nn($t($r,COL_PIC,100))];
            $selF->execute([$kode, $tahun]); $ada = $selF->fetch(); $id = $ada['id'] ?? null;
            if ($ada && $ada['jenis'] !== $jenis) { $rep['beda_jenis']++; continue; }   // kode sama tetapi jenis lain: dilewati
            $cat = $nn($t($r, COL_CATATAN, 2000));
            if ($id) { $updF->execute([...$v, $adaCatatan ? 1 : 0, $cat, $id]); $rep['update']++; }
            else { $insF->execute([$kode, ...$v, $cat, $jenis, $tahun]); $id = (int)$pdo->lastInsertId(); $rep['baru']++; }

            $delI->execute([$id]);
            foreach ($items as $n => $it) {
                $raw = (string)($r[$n - 1] ?? '');
                if (in_array($it['kelompok'], KELOMPOK_ADA, true)) {
                    [$val, $valid, $fixed] = norm_ada($raw);
                    if ($fixed) $rep['dikoreksi']++;
                    if (!$valid && count($rep['invalid']) < 50) $rep['invalid'][] = [$kode, $it['nama'], trim($raw)];
                } else {
                    $val = trim($raw); $val = $val === '' ? null : mb_substr($val, 0, 255);
                }
                if ($val !== null) $insI->execute([$id, $it['id'], $val]);
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
    fclose($fh);
    return $rep;
}

$rep = null; $err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) $err = 'Pilih file CSV terlebih dahulu.';
    else { try { $rep = do_import($_FILES['csv']['tmp_name'], jenis_aktif()); } catch (Throwable $ex) { $err = $ex->getMessage(); } }
}
$judul = 'Import'; require __DIR__ . '/header.php';
?>
<div class="card p-4 mb-3"><h5>Import data dari Excel (CSV)</h5>
<p class="small">Jenis aktif: <b><?= e(jenis_aktif()) ?></b> &middot; Tahun: <b><?= (int)tahun_aktif() ?></b>. Data masuk ke jenis dan tahun ini.</p>
<ol class="small text-muted">
 <li>Buka sheet <b>FKTP</b> (atau sheet <b>FKRTL</b>) di Excel &rarr; File &rarr; Save As &rarr; <b>CSV UTF-8 (Comma delimited)</b>. Satu sheet = satu file CSV. Sheet FKRTL dikenali otomatis dari kolom <i>Kode FKRTL</i>.</li>
 <li>Upload di sini. Faskes dikenali dari <b>Kode Faskes</b>: kode baru ditambahkan, kode yang sudah ada diperbarui.</li>
 <li>Nilai "Ada" ditulis &quot;A&quot;, &quot;Ad&quot;, &quot;da&quot; dan sejenisnya dirapikan otomatis. Isian yang tidak dikenali dikosongkan dan dilaporkan.</li>
 <li>Kolom <i>Jumlah Peserta</i> di file asli berisi rumus ke file lain; export dulu dengan nilai (bukan rumus) agar angkanya ikut.</li>
</ol>
<?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="d-flex gap-2"><?= csrf_field() ?>
 <input type="file" name="csv" accept=".csv" class="form-control" style="max-width:420px" required>
 <button class="btn btn-primary">Import</button></form></div>
<?php if ($rep): ?>
<div class="card p-4"><h6>Hasil import</h6>
<?php if (($rep['mode'] ?? '') === 'FKRTL'): ?><p class="mb-1 text-success">Terbaca sebagai sheet <b>FKRTL</b> (daftar rumah sakit).</p><?php endif; ?>
<p class="mb-1">Faskes baru: <b><?= $rep['baru'] ?></b> &middot; diperbarui: <b><?= $rep['update'] ?></b> &middot; baris dilewati (kode/nama kosong): <b><?= $rep['dilewati'] ?></b></p>
<?php if ($rep['beda_jenis']): ?><p class="text-danger mb-1">Dilewati karena kode sudah dipakai jenis lain: <b><?= $rep['beda_jenis'] ?></b></p><?php endif; ?>
<?php if (!empty($rep['kode_diganti'])): ?><p class="mb-1">Rumah sakit lama (nama sama) yang kodenya diganti dengan kode asli: <b><?= (int)$rep['kode_diganti'] ?></b></p><?php endif; ?>
<p class="mb-2">Isian dirapikan otomatis (mis. &quot;A&quot; &rarr; ADA): <b><?= $rep['dikoreksi'] ?></b></p>
<?php if ($rep['invalid']): ?>
<div class="alert alert-warning mb-0"><b>Isian tidak dikenali (dikosongkan, cek manual)</b> &mdash; maksimal 50 ditampilkan:
<table class="table table-sm table-bordered bg-white mt-2 mb-0"><tr><th>Kode</th><th>Butir</th><th>Isi asli</th></tr>
<?php foreach ($rep['invalid'] as $x): ?><tr><td><?= e($x[0]) ?></td><td><?= e($x[1]) ?></td><td><?= e($x[2]) ?></td></tr><?php endforeach; ?></table></div>
<?php else: ?><div class="alert alert-success mb-0">Tidak ada isian yang gagal dikenali.</div><?php endif; ?></div>
<?php endif; require __DIR__ . '/footer.php';
