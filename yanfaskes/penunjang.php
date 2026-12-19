<?php
require_once __DIR__ . '/config.php';
require_login_modul();
require_once __DIR__ . '/penunjang_lib.php';

$pdo = db();
$jenis = penunjang_jenis();
$tahun = tahun_aktif();
$meta = penunjang_meta($jenis);
penunjang_ensure_seeded($pdo, $jenis);

$itemsMeta = $meta['items'];
$detailId = isset($_GET['detail']) ? (int) $_GET['detail'] : 0;
$embed = isset($_GET['embed']) || isset($_POST['embed']);

// ---------------------------------------------------------------------------
// Export CSV (sesuai kolom masing-masing menu)
// ---------------------------------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Rekredensialing_' . $jenis . '_export_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    penunjang_write_csv($pdo, $out, $jenis);
    fclose($out);
    exit;
}

// ---------------------------------------------------------------------------
// POST Handlers: Tambah / Simpan Identitas / Simpan Checklist / Hapus
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'salin_tahun') {
        $sumberTahun = (int) ($_POST['sumber_tahun'] ?? 0);
        if ($sumberTahun < 2020 || $sumberTahun > 2100 || $sumberTahun === $tahun) {
            $_SESSION['flash_err'] = 'Tahun sumber tidak valid.';
            penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis) . '&tahun=' . $tahun);
        }
        $qSrc = $pdo->prepare('SELECT kode_faskes, nama_faskes, kab_kota, alamat, kecamatan, kelurahan FROM rk_penunjang WHERE jenis = ? AND tahun = ?');
        $qSrc->execute([$jenis, $sumberTahun]);
        $srcRows = $qSrc->fetchAll(PDO::FETCH_ASSOC);
        if (!$srcRows) {
            $_SESSION['flash_err'] = 'Tidak ada data ' . $meta['label'] . ' pada tahun ' . $sumberTahun . '.';
            penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis) . '&tahun=' . $tahun);
        }
        $ins = $pdo->prepare('INSERT IGNORE INTO rk_penunjang (jenis, tahun, kode_faskes, nama_faskes, kab_kota, alamat, kecamatan, kelurahan) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $copied = 0;
        $pdo->beginTransaction();
        try {
            foreach ($srcRows as $sr) {
                $ins->execute([$jenis, $tahun, $sr['kode_faskes'], $sr['nama_faskes'], $sr['kab_kota'], $sr['alamat'], $sr['kecamatan'], $sr['kelurahan']]);
                $copied += $ins->rowCount();
            }
            $pdo->commit();
            $_SESSION['flash_ok'] = $copied . ' data master ' . $meta['label'] . ' berhasil disalin dari tahun ' . $sumberTahun . ' ke tahun ' . $tahun . '.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash_err'] = 'Gagal menyalin data ' . $meta['label'] . '.';
        }
        penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis) . '&tahun=' . $tahun);
    }

    if ($aksi === 'tambah_faskes') {
        $kode = trim((string) ($_POST['kode_faskes'] ?? ''));
        $nama = trim((string) ($_POST['nama_faskes'] ?? ''));
        $kab = trim((string) ($_POST['kab_kota'] ?? ''));
        $alamat = trim((string) ($_POST['alamat'] ?? ''));
        $kec = trim((string) ($_POST['kecamatan'] ?? ''));
        $kel = trim((string) ($_POST['kelurahan'] ?? ''));
        $berkas = in_array($_POST['berkas_status'] ?? '', ['', 'LENGKAP', 'TIDAK_LENGKAP'], true) ? ($_POST['berkas_status'] ?? '') : '';
        $self = trim((string) ($_POST['self_assessment'] ?? ''));
        $tglRek = trim((string) ($_POST['tgl_rekredensialing'] ?? ''));
        $tglRekDb = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglRek) ? $tglRek : null;
        $rekBerkas = in_array($_POST['rekred_berkas_status'] ?? '', ['', 'LENGKAP', 'TIDAK_LENGKAP'], true) ? ($_POST['rekred_berkas_status'] ?? '') : '';

        if ($kode === '' || $nama === '') {
            $_SESSION['flash_err'] = 'Kode Faskes dan Nama Faskes wajib diisi.';
            penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis));
        }

        $cekDup = $pdo->prepare('SELECT id FROM rk_penunjang WHERE jenis = ? AND tahun = ? AND kode_faskes = ?');
        $cekDup->execute([$jenis, $tahun, $kode]);
        if ($cekDup->fetchColumn()) {
            $_SESSION['flash_err'] = 'Kode Faskes "' . $kode . '" sudah terdaftar di ' . $meta['label'] . '.';
            penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis));
        }

        try {
            $ins = $pdo->prepare('
                INSERT INTO rk_penunjang
                (jenis, tahun, kode_faskes, nama_faskes, kab_kota, alamat, kecamatan, kelurahan,
                 berkas_status, self_assessment, tgl_rekredensialing, rekred_berkas_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $ins->execute([
                $jenis, $tahun, $kode, $nama, $kab,
                $meta['has_alamat'] ? $alamat : null,
                $meta['has_alamat'] ? $kec : null,
                $meta['has_alamat'] ? $kel : null,
                $berkas,
                $meta['has_rekred'] ? $self : '',
                $meta['has_rekred'] ? $tglRekDb : null,
                $meta['has_rekred'] ? $rekBerkas : '',
            ]);
            $newId = (int) $pdo->lastInsertId();
            $_SESSION['flash_ok'] = $meta['label'] . ' "' . $nama . '" (' . $kode . ') berhasil ditambahkan.';
            $after = $_POST['after'] ?? 'popup';
            $qExtra = ($after === 'list') ? '' : ('&open=' . $newId);
            penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis) . $qExtra);
        } catch (PDOException $e) {
            $_SESSION['flash_err'] = 'Gagal menambahkan data: Kode Faskes "' . $kode . '" mungkin sudah terdaftar.';
            penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis));
        }
    }

    if ($aksi === 'simpan_detail') {
        $pid = (int) ($_POST['penunjang_id'] ?? 0);
        $cek = $pdo->prepare('SELECT * FROM rk_penunjang WHERE id = ? AND jenis = ?');
        $cek->execute([$pid, $jenis]);
        $cur = $cek->fetch(PDO::FETCH_ASSOC);
        if (!$cur) {
            $_SESSION['flash_err'] = 'Data faskes tidak ditemukan.';
            penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis));
        }

        $kode = trim((string) ($_POST['kode_faskes'] ?? ''));
        $nama = trim((string) ($_POST['nama_faskes'] ?? ''));
        $kab = trim((string) ($_POST['kab_kota'] ?? ''));
        $alamat = trim((string) ($_POST['alamat'] ?? ''));
        $kec = trim((string) ($_POST['kecamatan'] ?? ''));
        $kel = trim((string) ($_POST['kelurahan'] ?? ''));
        $berkas = in_array($_POST['berkas_status'] ?? '', ['', 'LENGKAP', 'TIDAK_LENGKAP'], true) ? ($_POST['berkas_status'] ?? '') : '';
        $self = trim((string) ($_POST['self_assessment'] ?? ''));
        $tglRek = trim((string) ($_POST['tgl_rekredensialing'] ?? ''));
        $tglRekDb = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglRek) ? $tglRek : null;
        $rekBerkas = in_array($_POST['rekred_berkas_status'] ?? '', ['', 'LENGKAP', 'TIDAK_LENGKAP'], true) ? ($_POST['rekred_berkas_status'] ?? '') : '';

        if ($kode === '' || $nama === '') {
            $_SESSION['flash_err'] = 'Kode Faskes dan Nama Faskes tidak boleh kosong.';
            penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis) . '&detail=' . $pid . ($embed ? '&embed=1' : ''));
        }

        $upd = $pdo->prepare('
            UPDATE rk_penunjang SET
                kode_faskes = ?, nama_faskes = ?, kab_kota = ?,
                alamat = ?, kecamatan = ?, kelurahan = ?,
                berkas_status = ?, self_assessment = ?, tgl_rekredensialing = ?, rekred_berkas_status = ?
            WHERE id = ? AND jenis = ?
        ');
        $upd->execute([
            $kode, $nama, $kab,
            $meta['has_alamat'] ? $alamat : null,
            $meta['has_alamat'] ? $kec : null,
            $meta['has_alamat'] ? $kel : null,
            $berkas,
            $meta['has_rekred'] ? $self : '',
            $meta['has_rekred'] ? $tglRekDb : null,
            $meta['has_rekred'] ? $rekBerkas : '',
            $pid, $jenis,
        ]);

        // Simpan checklist kelengkapan berkas
        $upNilai = $pdo->prepare('
            INSERT INTO rk_penunjang_nilai (penunjang_id, item_key, status, tanggal, catatan)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE status = VALUES(status), tanggal = VALUES(tanggal), catatan = VALUES(catatan)
        ');
        $stPost = $_POST['item_status'] ?? [];
        $tgPost = $_POST['item_tanggal'] ?? [];
        $ctPost = $_POST['item_catatan'] ?? [];
        foreach (array_keys($itemsMeta) as $k) {
            $st = in_array($stPost[$k] ?? '', ['', 'ADA', 'TIDAK_ADA'], true) ? ($stPost[$k] ?? '') : '';
            $tg = trim((string) ($tgPost[$k] ?? ''));
            $tgDb = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tg) ? $tg : null;
            if ($tgDb !== null && $st === '') {
                $st = 'ADA';
            }
            $ct = trim((string) ($ctPost[$k] ?? ''));
            $upNilai->execute([$pid, $k, $st, $tgDb, $ct !== '' ? $ct : null]);
        }

        $_SESSION['flash_ok'] = 'Perubahan data dan kelengkapan berkas berhasil disimpan.';
        penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis) . '&detail=' . $pid . '&ok=1' . ($embed ? '&embed=1' : ''));
    }

    if ($aksi === 'hapus_faskes') {
        $pid = (int) ($_POST['penunjang_id'] ?? 0);
        // Hapus file lampiran fisik terlebih dahulu
        $fq = $pdo->prepare('SELECT nama_simpan FROM rk_penunjang_berkas WHERE penunjang_id = ?');
        $fq->execute([$pid]);
        foreach ($fq->fetchAll(PDO::FETCH_COLUMN) as $fn) {
            $path = penunjang_berkas_dir() . '/' . basename($fn);
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $pdo->prepare('DELETE FROM rk_penunjang WHERE id = ? AND jenis = ? AND tahun = ?')->execute([$pid, $jenis, $tahun]);
        $_SESSION['flash_ok'] = 'Data ' . $meta['label'] . ' telah dihapus.';
        penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis) . '&tahun=' . $tahun);
    }
}

$flashOk = $_SESSION['flash_ok'] ?? null;
$flashErr = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash_ok'], $_SESSION['flash_err']);

// ---------------------------------------------------------------------------
// MODE DETAIL & KELENGKAPAN BERKAS (halaman penuh atau ?embed=1 di popup modal)
// ---------------------------------------------------------------------------
if ($detailId > 0) {
    $q = $pdo->prepare('SELECT * FROM rk_penunjang WHERE id = ? AND jenis = ?');
    $q->execute([$detailId, $jenis]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        if ($embed) {
            http_response_code(404);
            exit('Faskes tidak ditemukan.');
        }
        penunjang_redirect('penunjang.php?jenis=' . urlencode($jenis));
    }
    $nq = $pdo->prepare('SELECT * FROM rk_penunjang_nilai WHERE penunjang_id = ?');
    $nq->execute([$detailId]);
    $nilai = [];
    foreach ($nq->fetchAll(PDO::FETCH_ASSOC) as $nr) {
        $nilai[$nr['item_key']] = $nr;
    }
    $berkasMap = penunjang_fetch_berkas_map($pdo, [$detailId])[$detailId] ?? [];
    $klRow = penunjang_kl_row($jenis, $nilai);
    $tutup = $embed ? "parent.postMessage('rk-close', location.origin)" : "location.href='penunjang.php?jenis=" . e($jenis) . "'";
    $selfBack = 'penunjang.php?jenis=' . urlencode($jenis) . '&detail=' . (int) $row['id'] . ($embed ? '&embed=1' : '');

    if ($embed) {
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Detail ' . e($meta['label']) . '</title>'
           . '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">'
           . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
           . '<link href="tema.css?v=' . (int)@filemtime(__DIR__ . '/tema.css') . '" rel="stylesheet">'
           . '<style>body{background:#fff}</style></head><body class="p-3">';
    } else {
        $judul = $meta['label'] . ' - ' . $row['nama_faskes'];
        $parentJudul = 'Data ' . $meta['label'];
        require __DIR__ . '/header.php';
    }
    ?>
    <style>
    .btn-xs { padding: 2px 7px; font-size: 11px; line-height: 1.35; border-radius: 5px; }
    .rk-file-chip {
        padding: 4px 8px;
        background: #f8fafc;
        border: 1px solid #dbe5f0;
        border-radius: 8px;
    }
    .cl-sel.ok { border-color:#008b45; background-color:#e6f6ee; color:#006934; font-weight:600; }
    .cl-sel.no { border-color:#c62f3b; background-color:#fdecee; color:#a1202b; font-weight:600; }
    .rk-bar { position:sticky; bottom:0; background:rgba(255,255,255,.95); backdrop-filter:blur(8px); border-top:1px solid #e0e8e6; padding:.75rem 0; margin-top:1rem; z-index:10; }
    </style>

    <?php if (!$embed): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <a href="penunjang.php?jenis=<?= e($jenis) ?>" class="btn btn-sm btn-outline-secondary mb-2">&larr; Kembali ke Tabel <?= e($meta['label']) ?></a>
            <h1 class="h4 mb-0 fw-bold"><?= e($row['nama_faskes']) ?></h1>
            <div class="text-muted small">
                Kode: <span class="rk-mono fw-semibold"><?= e($row['kode_faskes']) ?></span>
                <?php if ($row['kab_kota'] !== ''): ?> &middot; <?= e($row['kab_kota']) ?><?php endif; ?>
            </div>
        </div>
        <form method="post" onsubmit="return confirm('Hapus data <?= e($meta['label']) ?> ini beserta semua lampirannya?')">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="hapus_faskes">
            <input type="hidden" name="penunjang_id" value="<?= (int) $row['id'] ?>">
            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus Data</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($flashOk || isset($_GET['ok'])): ?>
        <div class="alert alert-success py-2 no-print"><?= e($flashOk ?: 'Perubahan tersimpan.') ?></div>
        <?php if ($embed && isset($_GET['ok'])): ?><script>parent.postMessage('rk-saved', location.origin)</script><?php endif; ?>
    <?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger py-2"><?= e($flashErr) ?></div><?php endif; ?>

    <form method="post" id="formDetailPenunjang">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan_detail">
        <input type="hidden" name="penunjang_id" value="<?= (int) $row['id'] ?>">
        <?php if ($embed): ?><input type="hidden" name="embed" value="1"><?php endif; ?>

        <?= kl_card($klRow) ?>

        <div class="card p-3 mb-3">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <h5 class="mb-0 fw-bold"><?= e($row['nama_faskes']) ?></h5>
                    <div class="text-muted small"><?= e(implode(' · ', array_filter([$row['kode_faskes'], $meta['label'], $row['kab_kota']]))) ?></div>
                </div>
                <div class="text-nowrap">
                    <span class="badge text-bg-primary me-1"><?= e($meta['label']) ?></span>
                    <?= penunjang_badge_status($row['berkas_status']) ?>
                </div>
            </div>
            <hr>
            <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Status Berkas</label>
                        <select name="berkas_status" class="form-select form-select-sm">
                            <option value="">-- Belum Dicek --</option>
                            <option value="LENGKAP" <?= $row['berkas_status'] === 'LENGKAP' ? 'selected' : '' ?>>LENGKAP</option>
                            <option value="TIDAK_LENGKAP" <?= $row['berkas_status'] === 'TIDAK_LENGKAP' ? 'selected' : '' ?>>TIDAK LENGKAP</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Kode Faskes</label>
                        <input type="text" name="kode_faskes" class="form-control form-control-sm rk-mono" required value="<?= e($row['kode_faskes']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Nama Faskes</label>
                        <input type="text" name="nama_faskes" class="form-control form-control-sm" required value="<?= e($row['nama_faskes']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Nama Kab / Kota</label>
                        <input type="text" name="kab_kota" class="form-control form-control-sm" value="<?= e($row['kab_kota']) ?>">
                    </div>

                    <?php if ($meta['has_alamat']): ?>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Alamat</label>
                            <input type="text" name="alamat" class="form-control form-control-sm" value="<?= e((string) $row['alamat']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Kecamatan</label>
                            <input type="text" name="kecamatan" class="form-control form-control-sm" value="<?= e((string) $row['kecamatan']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Kelurahan</label>
                            <input type="text" name="kelurahan" class="form-control form-control-sm" value="<?= e((string) $row['kelurahan']) ?>">
                        </div>
                    <?php endif; ?>

                    <?php if ($meta['has_rekred']): ?>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Self Assessment</label>
                            <input type="text" name="self_assessment" class="form-control form-control-sm" placeholder="Contoh: Ada / Nilai" value="<?= e($row['self_assessment']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Tgl Pelaksanaan Rekredensialing</label>
                            <input type="date" name="tgl_rekredensialing" class="form-control form-control-sm" value="<?= e((string) $row['tgl_rekredensialing']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Berkas Rekredensialing</label>
                            <select name="rekred_berkas_status" class="form-select form-select-sm">
                                <option value="">-- Belum Diisi --</option>
                                <option value="LENGKAP" <?= $row['rekred_berkas_status'] === 'LENGKAP' ? 'selected' : '' ?>>LENGKAP</option>
                                <option value="TIDAK_LENGKAP" <?= $row['rekred_berkas_status'] === 'TIDAK_LENGKAP' ? 'selected' : '' ?>>TIDAK LENGKAP</option>
                            </select>
                        </div>
                    <?php endif; ?>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Kelengkapan Berkas (<?= count($itemsMeta) ?> Item Dokumen)</span>
                <span class="small text-muted">Pilih status Ada / Tidak Ada dan unggah file lampiran bila diperlukan</span>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:44px" class="text-center">No</th>
                            <th>Uraian Kelengkapan Berkas</th>
                            <th style="width:155px">Status</th>
                            <th style="width:155px">Tanggal Dokumen</th>
                            <th style="width:170px">Catatan</th>
                            <th style="width:260px">Lampiran File</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; foreach ($itemsMeta as $k => $it):
                            $cur = $nilai[$k] ?? ['status' => '', 'tanggal' => null, 'catatan' => ''];
                            $files = $berkasMap[$k] ?? [];
                            $selCls = $cur['status'] === 'ADA' ? 'ok' : ($cur['status'] === 'TIDAK_ADA' ? 'no' : '');
                            ?>
                            <tr>
                                <td class="text-center text-muted small"><?= $no++ ?></td>
                                <td class="small fw-medium"><?= e($it['label']) ?></td>
                                <td>
                                    <select name="item_status[<?= e($k) ?>]" class="form-select form-select-sm cl-sel <?= $selCls ?>">
                                        <option value="">-</option>
                                        <option value="ADA" <?= $cur['status'] === 'ADA' ? 'selected' : '' ?>>Ada</option>
                                        <option value="TIDAK_ADA" <?= $cur['status'] === 'TIDAK_ADA' ? 'selected' : '' ?>>Tidak Ada</option>
                                    </select>
                                </td>
                                <td>
                                    <input type="date" name="item_tanggal[<?= e($k) ?>]" class="form-control form-control-sm" value="<?= e((string) ($cur['tanggal'] ?? '')) ?>">
                                </td>
                                <td>
                                    <input type="text" name="item_catatan[<?= e($k) ?>]" class="form-control form-control-sm" placeholder="Opsional" value="<?= e((string) ($cur['catatan'] ?? '')) ?>">
                                </td>
                                <td>
                                    <div class="rk-files" data-item="<?= e($k) ?>">
                                        <?php if ($files): ?>
                                            <div class="d-flex flex-column gap-1 mb-2">
                                                <?php foreach ($files as $bf): ?>
                                                    <div class="rk-file-chip d-flex align-items-center justify-content-between gap-2">
                                                        <div class="text-truncate small">
                                                            <a href="penunjang_berkas.php?id=<?= (int) $bf['id'] ?>&view=1" target="_blank" class="text-decoration-none fw-medium" title="<?= e($bf['nama_asli']) ?>">
                                                                <?= e($bf['nama_asli']) ?>
                                                            </a>
                                                            <span class="text-muted">(<?= e(penunjang_fmt_bytes((int) $bf['ukuran'])) ?>)</span>
                                                        </div>
                                                        <div class="d-flex gap-1 flex-shrink-0">
                                                            <a href="penunjang_berkas.php?id=<?= (int) $bf['id'] ?>" class="btn btn-outline-secondary btn-xs" title="Unduh">&darr;</a>
                                                            <button type="button" class="btn btn-outline-danger btn-xs" onclick="hapusLampiran(<?= (int) $bf['id'] ?>)" title="Hapus">&times;</button>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-muted small mb-1">Belum ada file</div>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary w-100" onclick="bukaUploadModal('<?= e($k) ?>', <?= htmlspecialchars(json_encode($it['short']), ENT_QUOTES, 'UTF-8') ?>)">
                                            + Upload Berkas
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rk-bar d-flex justify-content-end gap-2 no-print">
            <button type="button" class="btn btn-outline-secondary" onclick="<?= $tutup ?>">Batal</button>
            <button type="submit" class="btn btn-primary px-4">Simpan</button>
        </div>
    </form>

    <!-- Form tersembunyi untuk hapus lampiran -->
    <form method="post" action="penunjang_berkas.php" id="formHapusLampiran">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="hapus">
        <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
        <input type="hidden" name="penunjang_id" value="<?= (int) $row['id'] ?>">
        <input type="hidden" name="back" value="<?= e($selfBack) ?>">
        <input type="hidden" name="berkas_id" id="hapusBerkasId" value="">
    </form>

    <!-- Modal upload file per item -->
    <div class="modal fade" id="modalUploadBerkas" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="post" action="penunjang_berkas.php" enctype="multipart/form-data" class="modal-content">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="upload">
                <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
                <input type="hidden" name="penunjang_id" value="<?= (int) $row['id'] ?>">
                <input type="hidden" name="back" value="<?= e($selfBack) ?>">
                <input type="hidden" name="item_key" id="uploadItemKey" value="">
                <div class="modal-header">
                    <h5 class="modal-title fs-6 fw-bold">Upload Lampiran: <span id="uploadItemLabel"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label small fw-semibold">Pilih File (PDF, JPG, PNG, DOC/X, XLS/X &middot; Maks 10 MB)</label>
                    <input type="file" name="berkas" class="form-control" required accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary">Unggah Berkas</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function bukaUploadModal(key, label) {
        document.getElementById('uploadItemKey').value = key;
        document.getElementById('uploadItemLabel').textContent = label;
        new bootstrap.Modal(document.getElementById('modalUploadBerkas')).show();
    }
    function hapusLampiran(id) {
        if (!confirm('Hapus lampiran file ini?')) return;
        document.getElementById('hapusBerkasId').value = id;
        document.getElementById('formHapusLampiran').submit();
    }
    document.querySelectorAll('.cl-sel').forEach(s => {
        const warna = () => {
            s.classList.remove('ok', 'no');
            if (s.value === 'ADA') s.classList.add('ok');
            else if (s.value === 'TIDAK_ADA') s.classList.add('no');
        };
        s.addEventListener('change', warna);
    });
    </script>

    <?php
    if ($embed) {
        echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>';
    } else {
        require __DIR__ . '/footer.php';
    }
    exit;
}

// ---------------------------------------------------------------------------
// MODE DAFTAR TABEL RAPI SEPERTI FKTP/FKRTL (detail kolom lengkap ada di popup Edit / Detail)
// ---------------------------------------------------------------------------
$fKab = trim((string) ($_GET['kab'] ?? ''));
$fStatus = trim((string) ($_GET['status'] ?? ''));
$fKl = trim((string) ($_GET['kl'] ?? ''));
if (!isset(KL_STATUS[$fKl])) $fKl = '';
$fCari = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$per = 25;

$kabListStmt = $pdo->prepare('SELECT DISTINCT kab_kota FROM rk_penunjang WHERE jenis = ? AND tahun = ? AND kab_kota <> "" ORDER BY kab_kota');
$kabListStmt->execute([$jenis, $tahun]);
$kabList = $kabListStmt->fetchAll(PDO::FETCH_COLUMN);

$where = ['jenis = ?', 'tahun = ?'];
$params = [$jenis, $tahun];
if ($fKab !== '') {
    $where[] = 'kab_kota = ?';
    $params[] = $fKab;
}
if ($fStatus === 'LENGKAP') {
    $where[] = 'berkas_status = "LENGKAP"';
} elseif ($fStatus === 'TIDAK_LENGKAP') {
    $where[] = 'berkas_status = "TIDAK_LENGKAP"';
} elseif ($fStatus === 'BELUM') {
    $where[] = 'berkas_status = ""';
}
if ($fCari !== '') {
    $where[] = '(kode_faskes LIKE ? OR nama_faskes LIKE ? OR kab_kota LIKE ?)';
    $lk = '%' . $fCari . '%';
    array_push($params, $lk, $lk, $lk);
}

$sql = 'SELECT * FROM rk_penunjang WHERE ' . implode(' AND ', $where) . ' ORDER BY kab_kota, nama_faskes';
$q = $pdo->prepare($sql);
$q->execute($params);
$allRows = $q->fetchAll(PDO::FETCH_ASSOC);

$allIds = array_column($allRows, 'id');
$nilaiMapAll = [];
$berkasCountAll = [];
if ($allIds) {
    $ph = implode(',', array_fill(0, count($allIds), '?'));
    $nq = $pdo->prepare("SELECT * FROM rk_penunjang_nilai WHERE penunjang_id IN ($ph)");
    $nq->execute($allIds);
    foreach ($nq->fetchAll(PDO::FETCH_ASSOC) as $nr) {
        $nilaiMapAll[(int) $nr['penunjang_id']][$nr['item_key']] = $nr;
    }
    $bq = $pdo->prepare("SELECT penunjang_id, COUNT(*) AS jml FROM rk_penunjang_berkas WHERE penunjang_id IN ($ph) GROUP BY penunjang_id");
    $bq->execute($allIds);
    foreach ($bq->fetchAll(PDO::FETCH_ASSOC) as $br) {
        $berkasCountAll[(int) $br['penunjang_id']] = (int) $br['jml'];
    }
}

$klMapAll = [];
$filteredRows = [];
foreach ($allRows as $r) {
    $pid = (int) $r['id'];
    $klRow = penunjang_kl_row($jenis, $nilaiMapAll[$pid] ?? []);
    $klMapAll[$pid] = $klRow;
    if ($fKl !== '' && $klRow['status'] !== $fKl) {
        continue;
    }
    $filteredRows[] = $r;
}

$totalFiltered = count($filteredRows);
$pages = max(1, (int) ceil($totalFiltered / $per));
$page = min($page, $pages);
$off = ($page - 1) * $per;
$rows = array_slice($filteredRows, $off, $per);

$judul = 'Daftar ' . $meta['label'];
$parentJudul = 'Faskes Penunjang';
require __DIR__ . '/header.php';
?>

<div class="rk-pagehead">
    <div>
        <h5>Daftar <?= e($meta['label']) ?> <span class="badge text-bg-light border fw-semibold"><?= (int)$tahun ?></span></h5>
        <div class="rk-sub">Cari faskes, lihat status kelengkapan datanya, lalu buka popup Edit untuk memeriksa atau mengubah seluruh kolom tabel <?= e($meta['label']) ?>.</div>
    </div>
</div>

<?php if ($flashOk): ?><div class="alert alert-success py-2"><?= e($flashOk) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-danger py-2"><?= e($flashErr) ?></div><?php endif; ?>

<form method="get" class="card rk-filter p-3 mb-3 no-print">
    <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
    <div class="row g-2">
        <div class="col-md-3">
            <input type="text" name="q" value="<?= e($fCari) ?>" class="form-control" placeholder="Cari nama / kode faskes">
        </div>
        <div class="col-md-2">
            <select name="kab" class="form-select">
                <option value="">Semua Kab/Kota</option>
                <?php foreach ($kabList as $kb): ?>
                    <option value="<?= e($kb) ?>" <?= $fKab === $kb ? 'selected' : '' ?>><?= e($kb) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <select name="kl" class="form-select">
                <option value="">Semua Kelengkapan</option>
                <?php foreach (KL_STATUS as $klKode => $klDef): ?>
                    <option value="<?= e($klKode) ?>" <?= $fKl === $klKode ? 'selected' : '' ?>><?= e($klDef['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <select name="status" class="form-select">
                <option value="">Semua Status Berkas</option>
                <option value="LENGKAP" <?= $fStatus === 'LENGKAP' ? 'selected' : '' ?>>LENGKAP</option>
                <option value="TIDAK_LENGKAP" <?= $fStatus === 'TIDAK_LENGKAP' ? 'selected' : '' ?>>TIDAK LENGKAP</option>
                <option value="BELUM" <?= $fStatus === 'BELUM' ? 'selected' : '' ?>>BELUM DICEK</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-fill">Cari</button>
            <a class="btn btn-outline-secondary" href="penunjang.php?jenis=<?= e($jenis) ?>">Reset</a>
        </div>
    </div>
</form>

<div class="card p-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <p class="text-muted small mb-0"><?= $totalFiltered ?> <?= e($meta['label']) ?> ditemukan</p>
        <div class="d-flex gap-2 no-print">
            <a href="penunjang.php?jenis=<?= e($jenis) ?>&export=csv" class="btn btn-sm btn-outline-secondary">Export CSV</a>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalSalinPenunjang">Salin dari Tahun Lain</button>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahPenunjang">
                + Tambah <?= e($meta['label']) ?>
            </button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th>FASKES</th>
                    <th>KAB/KOTA</th>
                    <?php if ($meta['has_alamat']): ?>
                        <th>LOKASI</th>
                    <?php elseif ($meta['has_rekred']): ?>
                        <th>REKREDENSIALING</th>
                    <?php endif; ?>
                    <th>STATUS BERKAS</th>
                    <th>KELENGKAPAN DATA</th>
                    <th class="text-center">LAMPIRAN</th>
                    <th class="no-print"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="<?= 6 + ($meta['has_alamat'] || $meta['has_rekred'] ? 1 : 0) ?>" class="rk-kosong">
                            Tidak ada data <?= e($meta['label']) ?> yang sesuai filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r):
                        $pid = (int) $r['id'];
                        $klRow = $klMapAll[$pid] ?? kl_status(count($itemsMeta), 0, 0);
                        $fileCnt = $berkasCountAll[$pid] ?? 0;
                        ?>
                        <tr>
                            <td style="min-width:210px">
                                <div class="fw-semibold"><?= e($r['nama_faskes']) ?></div>
                                <div class="small text-muted"><?= e($r['kode_faskes']) ?></div>
                            </td>
                            <td class="text-nowrap"><?= e($r['kab_kota']) ?></td>
                            <?php if ($meta['has_alamat']): ?>
                                <td style="min-width:200px">
                                    <div class="small"><?= e((string) $r['alamat'] ?: '-') ?></div>
                                    <?php if ($r['kecamatan'] || $r['kelurahan']): ?>
                                        <div class="small text-muted"><?= e(implode(' · ', array_filter([$r['kecamatan'], $r['kelurahan']]))) ?></div>
                                    <?php endif; ?>
                                </td>
                            <?php elseif ($meta['has_rekred']): ?>
                                <td class="text-nowrap">
                                    <div class="small"><?= $r['tgl_rekredensialing'] ? e(penunjang_fmt_tgl($r['tgl_rekredensialing'])) : '<span class="text-muted">-</span>' ?></div>
                                    <?php if ($r['rekred_berkas_status'] !== ''): ?>
                                        <div class="small"><?= penunjang_badge_status($r['rekred_berkas_status']) ?></div>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td><?= penunjang_badge_status($r['berkas_status']) ?></td>
                            <td><?= kl_cell($klRow) ?></td>
                            <td class="text-center small text-nowrap">
                                <?= $fileCnt > 0 ? '<span class="badge text-bg-light border">' . $fileCnt . ' file</span>' : '-' ?>
                            </td>
                            <td class="no-print text-nowrap text-end">
                                <button type="button" class="btn btn-sm btn-primary btn-pj-edit"
                                        data-id="<?= $pid ?>" data-nama="<?= e($r['nama_faskes']) ?>" data-jenis="<?= e($jenis) ?>"
                                        data-bs-toggle="modal" data-bs-target="#mdlChecklist">Edit</button>
                                <a href="penunjang.php?jenis=<?= e($jenis) ?>&detail=<?= $pid ?>" class="btn btn-sm btn-outline-secondary">Detail</a>
                                <button type="button" class="btn btn-sm btn-outline-danger btn-pj-hapus"
                                        data-id="<?= $pid ?>" data-nama="<?= e($r['nama_faskes']) ?>">Hapus</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="no-print">
            <ul class="pagination pagination-sm mb-0">
                <?php for ($i = max(1, $page - 3); $i <= min($pages, $page + 3); $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link" href="?<?= e(http_build_query(array_merge($_GET, ['page' => $i]))) ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    <?php endif; ?>
</div>

<!-- Modal Tambah Data -->
<datalist id="dlKabPenunjang">
    <?php foreach ($kabList as $kb): ?><option value="<?= e($kb) ?>"><?php endforeach; ?>
</datalist>

<div class="modal fade" id="modalSalinPenunjang" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="penunjang.php?jenis=<?= e($jenis) ?>&tahun=<?= (int)$tahun ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="salin_tahun">
            <div class="modal-header">
                <h5 class="modal-title">Salin Daftar <?= e($meta['label']) ?> ke Tahun <?= (int)$tahun ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Menyalin identitas <?= e($meta['label']) ?> dari tahun sebelumnya ke tahun <strong><?= (int)$tahun ?></strong> dengan status berkas kosong. Data yang kodenya sudah ada di tahun <?= (int)$tahun ?> tidak akan ditimpa.</p>
                <label class="form-label" for="selSumberTahunPj">Pilih Tahun Sumber</label>
                <select id="selSumberTahunPj" name="sumber_tahun" class="form-select" required>
                    <?php foreach (rk_daftar_tahun($pdo) as $thOpt): if ((int)$thOpt === $tahun) continue; ?>
                        <option value="<?= (int)$thOpt ?>" <?= (int)$thOpt === ($tahun - 1) ? 'selected' : '' ?>><?= (int)$thOpt ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Salin Data</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalTambahPenunjang" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" action="penunjang.php?jenis=<?= e($jenis) ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="tambah_faskes">
            <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
            <div class="modal-header">
                <h5 class="modal-title fs-6 fw-bold">Tambah <?= e($meta['label']) ?> Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Kode Faskes *</label>
                        <input type="text" name="kode_faskes" class="form-control form-control-sm rk-mono" required placeholder="Contoh: 0342A099">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Nama Faskes *</label>
                        <input type="text" name="nama_faskes" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nama Kab / Kota</label>
                        <input type="text" name="kab_kota" list="dlKabPenunjang" class="form-control form-control-sm" placeholder="Pilih atau ketik Kab/Kota">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Status Berkas</label>
                        <select name="berkas_status" class="form-select form-select-sm">
                            <option value="">-- Belum Diisi --</option>
                            <option value="LENGKAP">LENGKAP</option>
                            <option value="TIDAK_LENGKAP">TIDAK LENGKAP</option>
                        </select>
                    </div>
                    <?php if ($meta['has_alamat']): ?>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Alamat</label>
                            <input type="text" name="alamat" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Kecamatan</label>
                            <input type="text" name="kecamatan" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Kelurahan</label>
                            <input type="text" name="kelurahan" class="form-control form-control-sm">
                        </div>
                    <?php endif; ?>
                    <?php if ($meta['has_rekred']): ?>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Self Assessment</label>
                            <input type="text" name="self_assessment" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Tgl Pelaksanaan Rekredensialing</label>
                            <input type="date" name="tgl_rekredensialing" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Berkas Rekredensialing</label>
                            <select name="rekred_berkas_status" class="form-select form-select-sm">
                                <option value="">-- Belum Diisi --</option>
                                <option value="LENGKAP">LENGKAP</option>
                                <option value="TIDAK_LENGKAP">TIDAK LENGKAP</option>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" name="after" value="list" class="btn btn-sm btn-outline-primary">Simpan Saja</button>
                <button type="submit" name="after" value="popup" class="btn btn-sm btn-primary">Simpan &amp; Lanjut Checklist</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Popup Pengecekan Berkas (seperti FKTP / FKRTL) -->
<form method="post" id="frmHapusPenunjang" action="penunjang.php?jenis=<?= e($jenis) ?>&tahun=<?= (int)$tahun ?>" class="d-none">
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="hapus_faskes">
    <input type="hidden" name="penunjang_id" id="hapusPenunjangId" value="">
</form>

<div class="modal fade" id="mdlChecklist" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit <?= e($meta['label']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-0">
                <iframe title="Pengecekan berkas" src="about:blank" style="width:100%;height:78vh;border:0"></iframe>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const m = document.getElementById('mdlChecklist');
    if (!m) return;
    const fr = m.querySelector('iframe');
    const tt = m.querySelector('.modal-title');
    document.querySelectorAll('.btn-pj-edit').forEach(b => {
        b.addEventListener('click', () => {
            tt.textContent = b.dataset.nama;
            fr.src = 'penunjang.php?jenis=' + encodeURIComponent(b.dataset.jenis) + '&detail=' + encodeURIComponent(b.dataset.id) + '&embed=1';
        });
    });
    const autoOpenId = <?= (int) ($_GET['open'] ?? 0) ?>;
    if (autoOpenId > 0) {
        const btnTarget = document.querySelector('.btn-pj-edit[data-id="' + autoOpenId + '"]');
        tt.textContent = btnTarget ? btnTarget.dataset.nama : '<?= e($meta['label']) ?>';
        fr.src = 'penunjang.php?jenis=<?= e($jenis) ?>&detail=' + autoOpenId + '&embed=1';
        bootstrap.Modal.getOrCreateInstance(m).show();
        history.replaceState(null, '', 'penunjang.php?jenis=<?= e($jenis) ?>');
    }
    m.addEventListener('hidden.bs.modal', () => { fr.src = 'about:blank'; });
    window.addEventListener('message', ev => {
        if (ev.origin !== location.origin) return;
        if (ev.data === 'rk-close' || ev.data === 'rk-saved') {
            const inst = bootstrap.Modal.getInstance(m);
            if (inst) inst.hide();
        }
        if (ev.data === 'rk-saved') {
            setTimeout(() => location.reload(), 250);
        }
    });

    const frmHp = document.getElementById('frmHapusPenunjang');
    const inpHp = document.getElementById('hapusPenunjangId');
    document.querySelectorAll('.btn-pj-hapus').forEach(b => b.addEventListener('click', () => {
        const nama = b.dataset.nama || 'data ini';
        if (!confirm('Hapus data "' + nama + '" beserta semua lampirannya?')) return;
        inpHp.value = b.dataset.id;
        frmHp.submit();
    }));
});
</script>

<?php require __DIR__ . '/footer.php'; ?>
