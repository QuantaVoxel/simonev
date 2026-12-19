<?php
// Export CSV untuk seluruh jenis Faskes: FKTP, FKRTL, APOTEK, LAB, OPTIK, gabungan PENUNJANG, maupun paket ZIP SEMUA.
require_once __DIR__ . '/config.php';
require_login_modul();
require_once __DIR__ . '/penunjang_lib.php';

$pdo = db();
$kab = trim((string)($_GET['kab'] ?? ''));
$tahun = tahun_aktif();

function yanfaskes_write_fktp_csv(PDO $pdo, $out, string $jenis = 'FKTP', string $kab = '', ?int $tahun = null): void
{
    $items = $pdo->query('SELECT id,kolom_no,kelompok,header_asli FROM rk_item ORDER BY kolom_no')->fetchAll();
    $byCol = [];
    foreach ($items as $i) {
        $byCol[(int)$i['kolom_no']] = $i;
    }
    fwrite($out, "\xEF\xBB\xBF");   // BOM agar Excel membaca UTF-8
    $head = [];
    for ($n = 1; $n <= EXPORT_COLS; $n++) {
        $head[] = STATIC_HEADERS[$n] ?? ($byCol[$n]['header_asli'] ?? '');
    }
    fputcsv($out, $head, ';', '"', '');
    $vals = [];
    foreach ($pdo->query('SELECT faskes_id,item_id,nilai FROM rk_faskes_item') as $r) {
        $vals[$r['faskes_id']][$r['item_id']] = $r['nilai'];
    }
    $no = 0;
    $tahun = $tahun ?? tahun_aktif();
    $sql = 'SELECT * FROM rk_faskes WHERE jenis = :j AND tahun = :t' . ($kab !== '' ? ' AND kab_kota = :k' : '') . ' ORDER BY kab_kota, nama';
    $qf = $pdo->prepare($sql);
    $qf->execute([':j' => $jenis, ':t' => $tahun] + ($kab !== '' ? [':k' => $kab] : []));
    foreach ($qf as $f) {
        $row = array_fill(1, EXPORT_COLS, '');
        $row[1] = ++$no;
        $row[2] = $f['kab_kota'];
        $row[3] = $f['kode'];
        $row[4] = $f['nama'];
        $row[5] = $f['jumlah_peserta'];
        $row[6] = $f['alamat'];
        $row[7] = $f['kecamatan'];
        $row[8] = $f['kelurahan'];
        $row[9] = $f['tipe'];
        $row[10] = $f['status_berkas'] === 'LENGKAP' ? 1 : '';
        $row[11] = $f['status_berkas'] === 'TIDAK LENGKAP' ? 1 : '';
        $row[12] = $f['pengiriman'];
        $row[COL_JADWAL] = $f['jadwal'];
        $row[COL_PIC] = $f['pic'];
        $row[COL_CATATAN] = $f['catatan_rekred'];
        foreach ($byCol as $n => $it) {
            $v = $vals[$f['id']][$it['id']] ?? '';
            $row[$n] = $v === 'ADA' ? 'Ada' : ($v === 'TIDAK' ? 'Tidak Ada' : $v);
        }
        fputcsv($out, array_values($row), ';', '"', '');
    }
}

// Halaman UI Pusat Export (export.php?pilih=1)
if (isset($_GET['pilih'])) {
    foreach (PENUNJANG_JENIS as $pjSeed) {
        penunjang_ensure_seeded($pdo, $pjSeed);
    }
    $qk1 = $pdo->prepare("SELECT DISTINCT kab_kota FROM rk_faskes WHERE tahun = ? AND kab_kota IS NOT NULL AND kab_kota<>''"); $qk1->execute([$tahun]); $kabs1 = $qk1->fetchAll(PDO::FETCH_COLUMN);
    $qk2 = $pdo->prepare("SELECT DISTINCT kab_kota FROM rk_penunjang WHERE tahun = ? AND kab_kota<>''"); $qk2->execute([$tahun]); $kabs2 = $qk2->fetchAll(PDO::FETCH_COLUMN);
    $allKabs = array_values(array_unique(array_merge($kabs1, $kabs2)));
    sort($allKabs);

    $qcf = $pdo->prepare("SELECT COUNT(*) FROM rk_faskes WHERE jenis='FKTP' AND tahun=?"); $qcf->execute([$tahun]); $cntFktp = (int)$qcf->fetchColumn();
    $qcr = $pdo->prepare("SELECT COUNT(*) FROM rk_faskes WHERE jenis='FKRTL' AND tahun=?"); $qcr->execute([$tahun]); $cntFkrtl = (int)$qcr->fetchColumn();
    $cntPen = [];
    $qcp = $pdo->prepare("SELECT jenis, COUNT(*) AS jml FROM rk_penunjang WHERE tahun=? GROUP BY jenis"); $qcp->execute([$tahun]);
    foreach ($qcp as $pr) {
        $cntPen[$pr['jenis']] = (int)$pr['jml'];
    }
    $totPen = array_sum($cntPen);

    $judul = 'Pusat Export Data';
    require __DIR__ . '/header.php';
    ?>
    <div class="rk-pagehead">
        <div>
            <h5>Pusat Export Data Yanfaskes</h5>
            <div class="rk-sub">Unduh file CSV untuk seluruh jenis faskes (FKTP, FKRTL, Apotek, Lab, Optik) maupun paket ZIP gabungan.</div>
        </div>
        <form method="get" class="d-flex gap-2 align-items-center no-print">
            <input type="hidden" name="pilih" value="1">
            <select name="kab" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">Semua Kab/Kota</option>
                <?php foreach ($allKabs as $kb): ?>
                    <option value="<?= e($kb) ?>" <?= $kab === $kb ? 'selected' : '' ?>><?= e($kb) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="card p-3 mb-3 border-start border-4 border-primary">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h6 class="fw-bold mb-1">Paket Lengkap Semua Faskes (FKTP + FKRTL + Apotek + Lab + Optik)</h6>
                <div class="small text-muted">Mengunduh seluruh dataset dalam satu arsip ZIP (atau CSV gabungan jika ZipArchive tidak aktif).</div>
            </div>
            <div class="d-flex gap-2">
                <a href="export.php?jenis=PENUNJANG<?= $kab !== '' ? '&kab=' . urlencode($kab) : '' ?>" class="btn btn-sm btn-outline-primary">Export Gabungan Penunjang (.csv)</a>
                <a href="export.php?jenis=SEMUA<?= $kab !== '' ? '&kab=' . urlencode($kab) : '' ?>" class="btn btn-sm btn-primary">Download Semua (.zip)</a>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <?php
        $cards = [
            ['FKTP', 'Fasilitas Kesehatan Tingkat Pertama', $cntFktp, 'export.php?jenis=FKTP' . ($kab !== '' ? '&kab=' . urlencode($kab) : ''), 'primary'],
            ['FKRTL', 'Fasilitas Kesehatan Rujukan Tingkat Lanjutan', $cntFkrtl, 'export.php?jenis=FKRTL' . ($kab !== '' ? '&kab=' . urlencode($kab) : ''), 'info'],
            ['Apotek', 'Faskes Penunjang Apotek Mitra', $cntPen['APOTEK'] ?? 0, 'export.php?jenis=APOTEK' . ($kab !== '' ? '&kab=' . urlencode($kab) : ''), 'success'],
            ['Lab', 'Faskes Penunjang Laboratorium', $cntPen['LAB'] ?? 0, 'export.php?jenis=LAB' . ($kab !== '' ? '&kab=' . urlencode($kab) : ''), 'success'],
            ['Optik', 'Faskes Penunjang Optik', $cntPen['OPTIK'] ?? 0, 'export.php?jenis=OPTIK' . ($kab !== '' ? '&kab=' . urlencode($kab) : ''), 'success'],
            ['Penunjang (Gabungan)', 'Rekap Lengkap Apotek, Lab & Optik', $totPen, 'export.php?jenis=PENUNJANG' . ($kab !== '' ? '&kab=' . urlencode($kab) : ''), 'dark'],
        ];
        foreach ($cards as [$tJudul, $tSub, $tJml, $tHref, $tClr]): ?>
            <div class="col-md-4">
                <div class="card p-3 h-100 border-top border-3 border-<?= $tClr ?>">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <h6 class="fw-bold mb-0"><?= e($tJudul) ?></h6>
                            <div class="small text-muted"><?= e($tSub) ?></div>
                        </div>
                        <span class="badge text-bg-light border"><?= (int)$tJml ?> faskes</span>
                    </div>
                    <div class="mt-auto pt-2">
                        <a href="<?= e($tHref) ?>" class="btn btn-sm btn-outline-primary w-100">Unduh CSV <?= e($tJudul) ?></a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    require __DIR__ . '/footer.php';
    exit;
}

$reqJenis = strtoupper(trim((string)($_GET['jenis'] ?? '')));
if ($reqJenis === '') {
    $reqJenis = jenis_aktif();
}

if ($reqJenis === 'FKRTL') {
    require __DIR__ . '/export_fkrtl.php';
    exit;
}

if (in_array($reqJenis, PENUNJANG_JENIS, true)) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Rekredensialing_' . $reqJenis . '_export_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    penunjang_write_csv($pdo, $out, $reqJenis, $kab);
    fclose($out);
    exit;
}

if ($reqJenis === 'PENUNJANG') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Rekredensialing_Penunjang_Gabungan_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    penunjang_write_all_csv($pdo, $out, $kab);
    fclose($out);
    exit;
}

if ($reqJenis === 'SEMUA') {
    $buildStr = function (callable $writer): string {
        $mem = fopen('php://temp', 'w+');
        $writer($mem);
        rewind($mem);
        $data = stream_get_contents($mem);
        fclose($mem);
        return (string)$data;
    };

    if (class_exists('ZipArchive')) {
        $tmpZip = tempnam(sys_get_temp_dir(), 'rkzip_');
        $zip = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::OVERWRITE | ZipArchive::CREATE) === true) {
            $zip->addFromString('Rekredensialing_FKTP.csv', $buildStr(fn($s) => yanfaskes_write_fktp_csv($pdo, $s, 'FKTP', $kab)));
            $zip->addFromString('Checklist_FKRTL.csv', $buildStr(function ($s) use ($pdo, $kab) {
                $fkrtlCsvOut = $s;
                require __DIR__ . '/export_fkrtl.php';
            }));
            foreach (PENUNJANG_JENIS as $pj) {
                $zip->addFromString('Penunjang_' . $pj . '.csv', $buildStr(fn($s) => penunjang_write_csv($pdo, $s, $pj, $kab)));
            }
            $zip->addFromString('Penunjang_GABUNGAN.csv', $buildStr(fn($s) => penunjang_write_all_csv($pdo, $s, $kab)));
            $zip->close();

            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="Rekredensialing_Semua_Faskes_' . date('Ymd_His') . '.zip"');
            header('Content-Length: ' . filesize($tmpZip));
            readfile($tmpZip);
            @unlink($tmpZip);
            exit;
        }
        @unlink($tmpZip);
    }

    // Fallback bila ekstensi ZipArchive tidak tersedia: gabung ringkasan penunjang
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Rekredensialing_Penunjang_Semua_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    penunjang_write_all_csv($pdo, $out, $kab);
    fclose($out);
    exit;
}

// Default: Export FKTP
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="Rekredensialing_' . $reqJenis . '_export_' . date('Ymd_His') . '.csv"');
$out = fopen('php://output', 'w');
yanfaskes_write_fktp_csv($pdo, $out, $reqJenis, $kab);
fclose($out);
