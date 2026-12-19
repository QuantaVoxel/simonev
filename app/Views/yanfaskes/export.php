<?php

declare(strict_types=1);

/**
 * View: Pusat Export Data CSV & ZIP Yanfaskes (/yanfaskes/export?pilih=1).
 */

$tahun = (int) ($tahun ?? 2026);
$kab = (string) ($kab ?? '');
$exportData = is_array($exportData ?? null) ? $exportData : [];
$kabs = is_array($exportData['kabs'] ?? null) ? $exportData['kabs'] : [];
$counts = is_array($exportData['counts'] ?? null) ? $exportData['counts'] : [];
$zipAvailable = !empty($exportData['zipAvailable']);

$buildExportUrl = static function (string $jenis) use ($url, $tahun, $kab): string {
    $params = ['jenis' => $jenis, 'tahun' => $tahun];
    if ($kab !== '') {
        $params['kab'] = $kab;
    }

    return $url('/yanfaskes/export?' . http_build_query($params));
};

ob_start();
?>
<form method="get" action="<?= $e($url('/yanfaskes/export')) ?>" class="d-flex flex-wrap align-items-center gap-2 no-print">
    <input type="hidden" name="pilih" value="1">
    <input type="hidden" name="tahun" value="<?= $tahun ?>">
    <label for="exportFilterKab" class="visually-hidden">Filter Kab/Kota</label>
    <select id="exportFilterKab" name="kab" class="form-select form-select-sm" style="width:auto" data-smv-autosubmit="1">
        <option value="">Semua Kab/Kota</option>
        <?php foreach ($kabs as $kOpt): ?>
            <option value="<?= $e((string) $kOpt) ?>" <?= $kab === $kOpt ? 'selected' : '' ?>>
                <?= $e((string) $kOpt) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php if ($kab !== ''): ?>
        <a href="<?= $e($url('/yanfaskes/export?pilih=1&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-ghost smv-btn-sm">
            Reset
        </a>
    <?php endif; ?>
    <noscript><button type="submit" class="smv-btn smv-btn-outline smv-btn-sm">Terapkan</button></noscript>
</form>
<?php
$pageActions = (string) ob_get_clean();

$cards = [
    [
        'jenis' => 'FKTP',
        'judul' => 'FKTP (105 Kolom)',
        'sub' => 'Fasilitas Kesehatan Tingkat Pertama sesuai tata letak Excel asli',
        'jumlah' => (int) ($counts['FKTP'] ?? 0),
        'icon' => 'fa-solid fa-clinic-medical',
        'badgeClass' => 'smv-badge-info',
    ],
    [
        'jenis' => 'FKRTL',
        'judul' => 'FKRTL (Bagian A–E)',
        'sub' => 'Fasilitas Kesehatan Rujukan Tingkat Lanjutan (1 baris per RS)',
        'jumlah' => (int) ($counts['FKRTL'] ?? 0),
        'icon' => 'fa-solid fa-hospital',
        'badgeClass' => 'smv-badge-info',
    ],
    [
        'jenis' => 'APOTEK',
        'judul' => 'Apotek',
        'sub' => 'Faskes Penunjang Apotek Mitra (9 butir dokumen & rekredensialing)',
        'jumlah' => (int) ($counts['APOTEK'] ?? 0),
        'icon' => 'fa-solid fa-prescription-bottle-medical',
        'badgeClass' => 'smv-badge-success',
    ],
    [
        'jenis' => 'LAB',
        'judul' => 'Laboratorium',
        'sub' => 'Faskes Penunjang Laboratorium (identitas alamat & 6 butir)',
        'jumlah' => (int) ($counts['LAB'] ?? 0),
        'icon' => 'fa-solid fa-flask',
        'badgeClass' => 'smv-badge-success',
    ],
    [
        'jenis' => 'OPTIK',
        'judul' => 'Optik',
        'sub' => 'Faskes Penunjang Optik (status berkas & 9 butir dokumen)',
        'jumlah' => (int) ($counts['OPTIK'] ?? 0),
        'icon' => 'fa-solid fa-glasses',
        'badgeClass' => 'smv-badge-success',
    ],
    [
        'jenis' => 'PENUNJANG',
        'judul' => 'Penunjang (Gabungan)',
        'sub' => 'Rekap ringkas lengkap Apotek, Laboratorium, dan Optik',
        'jumlah' => (int) ($counts['PENUNJANG'] ?? 0),
        'icon' => 'fa-solid fa-layer-group',
        'badgeClass' => 'smv-badge-neutral',
    ],
];
?>

<div class="smv-card mb-4 border-start border-4 border-success">
    <div class="smv-card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="h6 fw-bold mb-0">
                        Paket Lengkap Semua Faskes (FKTP + FKRTL + Apotek + Lab + Optik)
                    </h2>
                    <span class="smv-badge smv-badge-success smv-num">
                        <?= (int) ($counts['SEMUA'] ?? 0) ?> total faskes
                    </span>
                </div>
                <p class="small text-muted mb-0">
                    <?php if ($zipAvailable): ?>
                        Mengunduh seluruh 6 dataset CSV ber-BOM UTF-8 (pemisah <code>;</code>) dalam satu arsip <code>.zip</code>
                        <?php if ($kab !== ''): ?>
                            untuk wilayah <strong><?= $e($kab) ?></strong>
                        <?php endif; ?>
                        tahun <strong class="smv-num"><?= $tahun ?></strong>.
                    <?php else: ?>
                        Ekstensi PHP <code>ZipArchive</code> tidak aktif; tombol ini mengunduh CSV gabungan Penunjang sebagai fallback.
                    <?php endif; ?>
                </p>
            </div>
            <a href="<?= $e($buildExportUrl('SEMUA')) ?>" class="smv-btn smv-btn-primary">
                <i class="fa-solid fa-file-zipper" aria-hidden="true"></i>
                <span><?= $zipAvailable ? 'Unduh Paket Lengkap (.zip)' : 'Unduh CSV Gabungan (Fallback)' ?></span>
            </a>
        </div>
    </div>
</div>

<div class="row g-3">
    <?php foreach ($cards as $card): ?>
        <div class="col-md-6 col-lg-4">
            <div class="smv-card h-100">
                <div class="smv-card-head">
                    <h3>
                        <span class="smv-chip" aria-hidden="true"><i class="<?= $e($card['icon']) ?>"></i></span>
                        <span><?= $e($card['judul']) ?></span>
                    </h3>
                    <span class="smv-badge <?= $e($card['badgeClass']) ?> smv-num">
                        <?= (int) $card['jumlah'] ?> faskes
                    </span>
                </div>
                <div class="smv-card-body d-flex flex-column">
                    <p class="small text-muted mb-3"><?= $e($card['sub']) ?></p>
                    <div class="mt-auto">
                        <a href="<?= $e($buildExportUrl($card['jenis'])) ?>" class="smv-btn smv-btn-outline w-100">
                            <i class="fa-solid fa-download" aria-hidden="true"></i>
                            <span>Unduh CSV <?= $e($card['judul']) ?></span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
