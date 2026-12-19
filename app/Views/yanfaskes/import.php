<?php

declare(strict_types=1);

/**
 * View: Import Data CSV Yanfaskes (/yanfaskes/import).
 */

$tahun = (int) ($tahun ?? 2026);
$jenis = (string) ($jenis ?? 'FKTP');
$report = is_array($report ?? null) ? $report : null;
$importError = is_string($importError ?? null) && $importError !== '' ? $importError : null;
$maxMb = (int) round(((int) ($maxBytes ?? (15 * 1024 * 1024))) / (1024 * 1024));

$pageActions = '<a href="' . $e($url('/yanfaskes/daftar?jenis=' . rawurlencode($jenis) . '&tahun=' . $tahun)) . '" class="smv-btn smv-btn-outline smv-btn-sm">'
    . '<i class="fa-solid fa-table-list" aria-hidden="true"></i>'
    . '<span>Lihat Daftar ' . $e($jenis) . '</span>'
    . '</a>'
    . '<a href="' . $e($url('/yanfaskes/export?pilih=1&tahun=' . $tahun)) . '" class="smv-btn smv-btn-ghost smv-btn-sm">'
    . '<i class="fa-solid fa-file-export" aria-hidden="true"></i>'
    . '<span>Pusat Export</span>'
    . '</a>';

$steps = [
    [
        'no' => '1',
        'title' => 'Simpan Sheet sebagai CSV UTF-8',
        'desc' => 'Buka sheet FKTP atau FKRTL di Excel, lalu pilih File → Save As → CSV UTF-8. Satu sheet per file; sheet FKRTL terdeteksi otomatis dari kolom Kode FKRTL.',
    ],
    [
        'no' => '2',
        'title' => 'Unggah & Deteksi Otomatis',
        'desc' => 'Pemisah titik koma (;) atau koma (,) dan UTF-8 BOM dibersihkan otomatis. Data faskes dicocokkan melalui Kode Faskes dan Tahun aktif.',
    ],
    [
        'no' => '3',
        'title' => 'Normalisasi Nilai Pemeriksaan',
        'desc' => 'Variasi penulisan "Ada"/"Tidak Ada" (mis. A, Ad, da, tdk ada) dirapikan otomatis. Nilai yang tidak dikenali dikosongkan dan dicatat.',
    ],
    [
        'no' => '4',
        'title' => 'Ekspor Nilai Rumus Terlebih Dahulu',
        'desc' => 'Kolom Jumlah Peserta di Excel asli sering berisi rumus lintas file; salin/tempel sebagai nilai (Paste Values) sebelum ekspor CSV.',
    ],
];
?>

<div class="smv-card mb-4">
    <div class="smv-card-head">
        <h2>
            <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-file-import"></i></span>
            <span>Import Data dari Excel (CSV)</span>
        </h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="smv-badge smv-badge-info">Jenis Aktif: <?= $e($jenis) ?></span>
            <span class="smv-badge smv-badge-success smv-num">Tahun: <?= $tahun ?></span>
        </div>
    </div>
    <div class="smv-card-body">
        <div class="row g-3 mb-4">
            <?php foreach ($steps as $step): ?>
                <div class="col-md-6 col-xl-3">
                    <div class="border rounded-3 p-3 h-100 bg-light">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="smv-badge smv-badge-success">Langkah <?= $e($step['no']) ?></span>
                        </div>
                        <h3 class="h6 fw-bold mb-1"><?= $e($step['title']) ?></h3>
                        <p class="small text-muted mb-0"><?= $e($step['desc']) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($importError !== null): ?>
            <div class="alert alert-danger d-flex align-items-start gap-2" role="alert">
                <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                <div><?= $e($importError) ?></div>
            </div>
        <?php endif; ?>

        <form method="post"
              action="<?= $e($url('/yanfaskes/import')) ?>"
              enctype="multipart/form-data"
              class="row g-3 align-items-end">
            <?= $csrfField() ?>
            <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
            <input type="hidden" name="tahun" value="<?= $tahun ?>">

            <div class="col-md-7 col-lg-6">
                <label for="csvFile" class="smv-label">Pilih Berkas CSV (maks. <?= $maxMb ?> MB)</label>
                <input id="csvFile"
                       type="file"
                       name="csv"
                       accept=".csv,text/csv"
                       class="form-control"
                       required>
                <div class="form-text">
                    Data hasil impor akan disimpan ke periode tahun <strong class="smv-num"><?= $tahun ?></strong>
                    (mode default <strong class="smv-num"><?= $e($jenis) ?></strong> bila bukan sheet FKRTL).
                </div>
            </div>

            <div class="col-auto">
                <button type="submit" class="smv-btn smv-btn-primary">
                    <i class="fa-solid fa-upload" aria-hidden="true"></i>
                    <span>Proses Import CSV</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($report !== null): ?>
    <?php
    $mode = (string) ($report['mode'] ?? 'FKTP');
    $baru = (int) ($report['baru'] ?? 0);
    $update = (int) ($report['update'] ?? 0);
    $dilewati = (int) ($report['dilewati'] ?? 0);
    $bedaJenis = (int) ($report['beda_jenis'] ?? 0);
    $kodeDiganti = (int) ($report['kode_diganti'] ?? 0);
    $dikoreksi = (int) ($report['dikoreksi'] ?? 0);
    $invalidList = is_array($report['invalid'] ?? null) ? $report['invalid'] : [];
    ?>
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-clipboard-check"></i></span>
                <span>Laporan Hasil Impor</span>
            </h2>
            <span class="smv-badge smv-badge-info">
                Sheet <?= $e($mode) ?> · Delimiter <?= $e((string) ($report['delimiter'] ?? ';')) ?>
            </span>
        </div>
        <div class="smv-card-body">
            <?php if ($mode === 'FKRTL'): ?>
                <div class="alert alert-success py-2 px-3 small mb-3">
                    <i class="fa-solid fa-hospital me-1" aria-hidden="true"></i>
                    Berkas terbaca otomatis sebagai sheet <strong>FKRTL</strong> (daftar rumah sakit) pada tahun
                    <strong class="smv-num"><?= (int) ($report['tahun'] ?? $tahun) ?></strong>.
                </div>
            <?php else: ?>
                <div class="alert alert-success py-2 px-3 small mb-3">
                    <i class="fa-solid fa-clinic-medical me-1" aria-hidden="true"></i>
                    Berkas diproses sebagai sheet <strong><?= $e((string) ($report['jenis'] ?? $jenis)) ?></strong> pada tahun
                    <strong class="smv-num"><?= (int) ($report['tahun'] ?? $tahun) ?></strong>.
                </div>
            <?php endif; ?>

            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3">
                    <div class="smv-stat-card">
                        <div class="smv-stat-icon is-green"><i class="fa-solid fa-plus" aria-hidden="true"></i></div>
                        <div>
                            <div class="smv-stat-label">Faskes Baru</div>
                            <div class="smv-stat-value smv-num"><?= $baru ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="smv-stat-card">
                        <div class="smv-stat-icon is-blue"><i class="fa-solid fa-rotate" aria-hidden="true"></i></div>
                        <div>
                            <div class="smv-stat-label">Diperbarui</div>
                            <div class="smv-stat-value smv-num"><?= $update ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="smv-stat-card">
                        <div class="smv-stat-icon is-amber"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i></div>
                        <div>
                            <div class="smv-stat-label">Dikoreksi Otomatis</div>
                            <div class="smv-stat-value smv-num"><?= $dikoreksi ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="smv-stat-card">
                        <div class="smv-stat-icon is-slate"><i class="fa-solid fa-forward" aria-hidden="true"></i></div>
                        <div>
                            <div class="smv-stat-label">Baris Dilewati</div>
                            <div class="smv-stat-value smv-num"><?= $dilewati ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($bedaJenis > 0): ?>
                <div class="alert alert-danger py-2 px-3 small mb-2">
                    Dilewati karena kode sudah dipakai oleh jenis faskes lain: <strong class="smv-num"><?= $bedaJenis ?></strong> baris.
                </div>
            <?php endif; ?>

            <?php if ($kodeDiganti > 0): ?>
                <div class="alert alert-info py-2 px-3 small mb-2">
                    Rumah sakit lama (nama sama) yang kodenya diganti otomatis ke kode asli: <strong class="smv-num"><?= $kodeDiganti ?></strong> faskes.
                </div>
            <?php endif; ?>

            <?php if ($invalidList !== []): ?>
                <div class="alert alert-warning mb-0 mt-3">
                    <div class="fw-bold mb-2">
                        Isian tidak dikenali (dikosongkan otomatis, periksa manual) — maksimal 50 entri ditampilkan:
                    </div>
                    <div class="smv-table-wrap bg-white rounded">
                        <table class="smv-table">
                            <thead>
                                <tr>
                                    <th scope="col">Kode Faskes</th>
                                    <th scope="col">Butir Pemeriksaan</th>
                                    <th scope="col">Isi Asli</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($invalidList as $inv): ?>
                                    <tr>
                                        <td class="smv-num fw-semibold"><?= $e((string) ($inv[0] ?? '')) ?></td>
                                        <td><?= $e((string) ($inv[1] ?? '')) ?></td>
                                        <td><code><?= $e((string) ($inv[2] ?? '')) ?></code></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-success mb-0 mt-3 py-2 px-3 small">
                    <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>
                    Seluruh nilai pemeriksaan berhasil dikenali tanpa error format.
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
