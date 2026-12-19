<?php

declare(strict_types=1);

/**
 * View: Dashboard Analitik Yanfaskes (/yanfaskes).
 * Mendukung mode FKTP, FKRTL, dan tab Penunjang (Apotek, Lab, Optik).
 */

$tab = (string) ($tab ?? '');
$tahun = (int) ($tahun ?? 2026);
$jenis = (string) ($jenis ?? 'FKTP');
$kab = (string) ($kab ?? '');
$pjenis = (string) ($pjenis ?? '');
$statusMeta = is_array($statusMeta ?? null) ? $statusMeta : [];

$statusOrder = ['LENGKAP', 'PROSES', 'BELUM_LENGKAP', 'BELUM_DICEK'];

ob_start();
?>
<form method="get" action="<?= $e($url('/yanfaskes')) ?>" class="d-flex flex-wrap align-items-center gap-2 no-print">
    <?php if ($tab === 'penunjang'): ?>
        <input type="hidden" name="tab" value="penunjang">
        <label for="filterPenunjangJenis" class="visually-hidden">Filter jenis penunjang</label>
        <select id="filterPenunjangJenis" name="pjenis" class="form-select form-select-sm" style="width:auto" data-smv-autosubmit="1">
            <option value="">Semua Jenis (Apotek, Lab, Optik)</option>
            <?php foreach (($penunjangMetaAll ?? []) as $jKode => $jMeta): ?>
                <option value="<?= $e((string) $jKode) ?>" <?= $pjenis === $jKode ? 'selected' : '' ?>>
                    <?= $e((string) ($jMeta['label'] ?? $jKode)) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php $kabOptions = $penunjangData['kabs'] ?? []; ?>
    <?php else: ?>
        <?php $kabOptions = $dashboardData['kabs'] ?? []; ?>
    <?php endif; ?>

    <label for="filterKabDash" class="visually-hidden">Filter Kab/Kota</label>
    <select id="filterKabDash" name="kab" class="form-select form-select-sm" style="width:auto" data-smv-autosubmit="1">
        <option value="">Semua Kab/Kota</option>
        <?php foreach ($kabOptions as $kOpt): ?>
            <option value="<?= $e((string) $kOpt) ?>" <?= $kab === $kOpt ? 'selected' : '' ?>>
                <?= $e((string) $kOpt) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <?php if ($kab !== '' || $pjenis !== ''): ?>
        <a href="<?= $e($url($tab === 'penunjang' ? '/yanfaskes?tab=penunjang' : '/yanfaskes')) ?>" class="smv-btn smv-btn-ghost smv-btn-sm">
            Reset
        </a>
    <?php endif; ?>

    <a href="<?= $e($url($tab === 'penunjang' ? '/yanfaskes/rekap?tab=penunjang' : '/yanfaskes/rekap')) ?>" class="smv-btn smv-btn-outline smv-btn-sm">
        <i class="fa-solid fa-table" aria-hidden="true"></i>
        <span>Rekapitulasi</span>
    </a>

    <button type="button" class="smv-btn smv-btn-ghost smv-btn-sm" data-smv-print="1">
        <i class="fa-solid fa-print" aria-hidden="true"></i>
        <span>Cetak</span>
    </button>
</form>
<?php
$pageActions = (string) ob_get_clean();
?>

<?php if ($tab === 'penunjang'): ?>
    <?php
    $pj = $penunjangData ?? [];
    $pjTotal = (int) ($pj['total'] ?? 0);
    $klRing = $pj['kl_ring'] ?? [];
    $charts = $pj['charts'] ?? ['hasData' => false];
    ?>
    <script type="application/json" id="yanfaskesChartsData"><?= $js($charts) ?></script>

    <!-- 5 Kartu KPI Penunjang -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-blue"><i class="fa-solid fa-prescription-bottle-medical" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Total Faskes Penunjang</div>
                    <div class="smv-stat-value smv-num"><?= $pjTotal ?></div>
                    <div class="smv-stat-sub">Apotek, Lab &amp; Optik (<?= $tahun ?>)</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-green"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Berkas Lengkap</div>
                    <div class="smv-stat-value smv-num"><?= (int) ($pj['lengkap'] ?? 0) ?></div>
                    <div class="smv-stat-sub smv-num"><?= $e((string) ($pj['pct_lkp'] ?? 0)) ?>% dari total</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-red"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Tidak Lengkap</div>
                    <div class="smv-stat-value smv-num"><?= (int) ($pj['tidak_lengkap'] ?? 0) ?></div>
                    <div class="smv-stat-sub">Perlu tindak lanjut berkas</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-6 col-xl">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-amber"><i class="fa-solid fa-clock" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Belum Verifikasi</div>
                    <div class="smv-stat-value smv-num"><?= (int) ($pj['belum'] ?? 0) ?></div>
                    <div class="smv-stat-sub smv-num">Progres cek: <?= $e((string) ($pj['pct_cek'] ?? 0)) ?>%</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-blue"><i class="fa-solid fa-paperclip" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Lampiran File</div>
                    <div class="smv-stat-value smv-num"><?= (int) ($pj['berkas_total'] ?? 0) ?></div>
                    <div class="smv-stat-sub">Total dokumen terunggah</div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($pjTotal === 0): ?>
        <div class="smv-card">
            <div class="smv-card-body">
                <div class="smv-empty">
                    <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                    <h2 class="h6 fw-bold mb-1">Belum Ada Data Faskes Penunjang pada Tahun <?= $tahun ?></h2>
                    <p class="mb-0">Silakan pilih tahun periode lain di topbar atau ubah filter Kab/Kota / Jenis Penunjang.</p>
                </div>
            </div>
        </div>
    <?php else: ?>
        <!-- Progress Bar Bertumpuk 4 Status Kelengkapan -->
        <div class="smv-card">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
                    <span>Progres Kelengkapan Butir Faskes Penunjang</span>
                </h2>
                <span class="small text-muted smv-num">
                    <strong><?= $e((string) ($pj['pct_selesai'] ?? 0)) ?>%</strong> selesai diperiksa seluruh butirnya
                </span>
            </div>
            <div class="smv-card-body">
                <div class="smv-stacked-progress mb-3" role="group" aria-label="Proporsi 4 status kelengkapan Faskes Penunjang">
                    <?php foreach ($statusOrder as $stKey):
                        $meta = $statusMeta[$stKey] ?? [];
                        $cnt = (int) ($klRing[$stKey] ?? 0);
                        $w = $pjTotal > 0 ? round($cnt / $pjTotal * 100, 2) : 0;
                    ?>
                        <div class="smv-stacked-seg <?= $e((string) ($meta['bar_class'] ?? '')) ?>"
                             style="width: <?= $w ?>%"
                             title="<?= $e((string) ($meta['label'] ?? $stKey)) ?>: <?= $cnt ?> faskes"></div>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex flex-wrap gap-3 small">
                    <?php foreach ($statusOrder as $stKey):
                        $meta = $statusMeta[$stKey] ?? [];
                        $cnt = (int) ($klRing[$stKey] ?? 0);
                        $pct = $pjTotal > 0 ? round($cnt / $pjTotal * 100) : 0;
                    ?>
                        <span class="d-inline-flex align-items-center gap-2">
                            <span class="smv-badge <?= $e((string) ($meta['badge_class'] ?? 'smv-badge-neutral')) ?>">
                                <?= $e((string) ($meta['label'] ?? $stKey)) ?>
                            </span>
                            <strong class="smv-num"><?= $cnt ?></strong>
                            <span class="text-muted smv-num">(<?= $pct ?>%)</span>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Ringkasan per Jenis Penunjang (Apotek, Lab, Optik) -->
        <div class="row g-3 mb-4">
            <?php foreach (($pj['per_jenis'] ?? []) as $jKode => $jData):
                $pctItemJ = !empty($jData['item_slot']) ? round($jData['item_ada'] / $jData['item_slot'] * 100, 1) : 0;
            ?>
                <div class="col-md-4">
                    <div class="smv-card h-100 mb-0">
                        <div class="smv-card-head">
                            <h3><?= $e((string) ($jData['label'] ?? $jKode)) ?></h3>
                            <span class="smv-badge smv-badge-info smv-num"><?= (int) ($jData['item_count'] ?? 0) ?> butir/faskes</span>
                        </div>
                        <div class="smv-card-body">
                            <div class="row text-center g-2 mb-3">
                                <div class="col-3">
                                    <div class="small text-muted">Total</div>
                                    <div class="fs-5 fw-bold smv-num"><?= (int) ($jData['total'] ?? 0) ?></div>
                                </div>
                                <div class="col-3">
                                    <div class="small text-muted">Lengkap</div>
                                    <div class="fs-5 fw-bold text-success smv-num"><?= (int) ($jData['lengkap'] ?? 0) ?></div>
                                </div>
                                <div class="col-3">
                                    <div class="small text-muted">Tdk Lkp</div>
                                    <div class="fs-5 fw-bold text-danger smv-num"><?= (int) ($jData['tidak_lengkap'] ?? 0) ?></div>
                                </div>
                                <div class="col-3">
                                    <div class="small text-muted">Belum</div>
                                    <div class="fs-5 fw-bold text-secondary smv-num"><?= (int) ($jData['belum'] ?? 0) ?></div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between small text-muted mb-1">
                                <span>Kelengkapan butir dokumen</span>
                                <strong class="smv-num"><?= $pctItemJ ?>%</strong>
                            </div>
                            <div class="smv-progress">
                                <div class="smv-progress-bar" style="width: <?= $pctItemJ ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Grafik Chart.js Lokal -->
        <div class="row g-3 mb-4">
            <div class="col-lg-4">
                <div class="smv-card h-100 mb-0">
                    <div class="smv-card-head">
                        <h3>Komposisi Status Kelengkapan</h3>
                    </div>
                    <div class="smv-card-body">
                        <div class="smv-chart-box"><canvas id="cPjStatus" data-smv-chart="1"></canvas></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="smv-card h-100 mb-0">
                    <div class="smv-card-head">
                        <h3>Status per Jenis Penunjang</h3>
                    </div>
                    <div class="smv-card-body">
                        <div class="smv-chart-box"><canvas id="cPjJenis" data-smv-chart="1"></canvas></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="smv-card h-100 mb-0">
                    <div class="smv-card-head">
                        <h3>Sebaran per Kab/Kota</h3>
                    </div>
                    <div class="smv-card-body">
                        <div class="smv-chart-box"><canvas id="cPjKab" data-smv-chart="1"></canvas></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Prioritas Tindak Lanjut & Top 10 Item Belum Lengkap -->
        <div class="row g-3 mb-4">
            <div class="col-lg-7">
                <div class="smv-card h-100 mb-0">
                    <div class="smv-card-head">
                        <h3>Faskes Penunjang Prioritas Tindak Lanjut</h3>
                        <span class="small text-muted">Maks. 12 prioritas teratas</span>
                    </div>
                    <div class="smv-table-wrap">
                        <table class="smv-table">
                            <thead>
                                <tr>
                                    <th scope="col">Jenis</th>
                                    <th scope="col">Faskes</th>
                                    <th scope="col">Kab/Kota</th>
                                    <th scope="col">Status &amp; Kelengkapan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $butuh = $pj['butuh_tindak'] ?? []; ?>
                                <?php if ($butuh === []): ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-4">
                                            Seluruh faskes penunjang telah lengkap dokumen dan berkasnya.
                                        </td>
                                    </tr>
                                <?php else: foreach ($butuh as $bt): $kl = $bt['kl']; ?>
                                    <tr>
                                        <td><span class="smv-badge smv-badge-info"><?= $e((string) $bt['jenis_label']) ?></span></td>
                                        <td>
                                            <div class="fw-semibold"><?= $e((string) $bt['nama']) ?></div>
                                            <div class="small text-muted smv-mono"><?= $e((string) $bt['kode']) ?></div>
                                        </td>
                                        <td><?= $e((string) ($bt['kab_kota'] !== '' ? $bt['kab_kota'] : '—')) ?></td>
                                        <td style="min-width: 190px;">
                                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                                <span class="smv-badge <?= $e((string) $kl['badge_class']) ?>"><?= $e((string) $kl['label']) ?></span>
                                                <span class="small fw-semibold smv-num"><?= (int) $kl['terpenuhi'] ?>/<?= (int) $kl['total'] ?> (<?= (int) $kl['persen'] ?>%)</span>
                                            </div>
                                            <div class="smv-progress">
                                                <div class="smv-progress-bar <?= $e((string) $kl['bar_class']) ?>" style="width: <?= (int) $kl['persen'] ?>%"></div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="smv-card h-100 mb-0">
                    <div class="smv-card-head">
                        <h3>Top 10 Butir Paling Sering Belum Lengkap</h3>
                    </div>
                    <div class="smv-table-wrap">
                        <table class="smv-table">
                            <thead>
                                <tr>
                                    <th scope="col">Butir Dokumen</th>
                                    <th scope="col">Jenis</th>
                                    <th scope="col" class="text-end">Belum Lengkap</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $kurang = $pj['kurang_item'] ?? []; ?>
                                <?php if ($kurang === []): ?>
                                    <tr>
                                        <td colspan="3" class="text-center text-muted py-4">Semua butir dokumen penunjang sudah terpenuhi.</td>
                                    </tr>
                                <?php else: foreach ($kurang as $ki): ?>
                                    <tr>
                                        <td><?= $e((string) $ki['label']) ?></td>
                                        <td><span class="smv-badge smv-badge-neutral"><?= $e((string) $ki['jenis']) ?></span></td>
                                        <td class="text-end text-nowrap smv-num"><strong><?= (int) $ki['n'] ?></strong> faskes</td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

<?php else: ?>
    <?php
    $d = $dashboardData ?? [];
    $stats = $d['stats'] ?? ['total' => 0, 'lengkap' => 0, 'tidak_lengkap' => 0, 'belum' => 0, 'peserta' => 0];
    $klTotal = (int) ($d['klTotal'] ?? 0);
    $klRing = $d['klRing'] ?? [];
    $charts = $d['charts'] ?? ['hasData' => false];
    $pjRingkas = $d['penunjangSummary'] ?? [];
    ?>
    <script type="application/json" id="yanfaskesChartsData"><?= $js($charts) ?></script>

    <?php if ((int) $stats['total'] === 0): ?>
        <div class="smv-card">
            <div class="smv-card-body">
                <div class="smv-empty">
                    <i class="fa-solid fa-hospital" aria-hidden="true"></i>
                    <h2 class="h6 fw-bold mb-1">Belum Ada Data <?= $e($jenis) ?> pada Tahun <?= $tahun ?></h2>
                    <p class="mb-0">
                        Pilih tahun periode lain melalui pemilih <strong>Tahun</strong> di topbar atau beralih ke kategori lain (<strong>FKTP | FKRTL | Penunjang</strong>).
                    </p>
                </div>
            </div>
        </div>
    <?php else: ?>
        <!-- 5 Kartu KPI FKTP / FKRTL -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-4 col-xl">
                <div class="smv-stat-card">
                    <div class="smv-stat-icon is-blue"><i class="fa-solid fa-hospital" aria-hidden="true"></i></div>
                    <div>
                        <div class="smv-stat-label">Total <?= $e($jenis) ?></div>
                        <div class="smv-stat-value smv-num"><?= (int) $stats['total'] ?></div>
                        <div class="smv-stat-sub">Periode tahun <?= $tahun ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="smv-stat-card">
                    <div class="smv-stat-icon is-green"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
                    <div>
                        <div class="smv-stat-label">Berkas Lengkap</div>
                        <div class="smv-stat-value smv-num"><?= (int) $stats['lengkap'] ?></div>
                        <div class="smv-stat-sub smv-num"><?= $e((string) ($d['pctLkp'] ?? 0)) ?>% dari total</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="smv-stat-card">
                    <div class="smv-stat-icon is-red"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i></div>
                    <div>
                        <div class="smv-stat-label">Tidak Lengkap</div>
                        <div class="smv-stat-value smv-num"><?= (int) $stats['tidak_lengkap'] ?></div>
                        <div class="smv-stat-sub">Perlu tindak lanjut</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-6 col-xl">
                <div class="smv-stat-card">
                    <div class="smv-stat-icon is-amber"><i class="fa-solid fa-clock" aria-hidden="true"></i></div>
                    <div>
                        <div class="smv-stat-label">Belum Dicek</div>
                        <div class="smv-stat-value smv-num"><?= (int) $stats['belum'] ?></div>
                        <div class="smv-stat-sub smv-num">Progres cek: <?= $e((string) ($d['pctCek'] ?? 0)) ?>%</div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-6 col-xl">
                <div class="smv-stat-card">
                    <div class="smv-stat-icon is-blue"><i class="fa-solid fa-users" aria-hidden="true"></i></div>
                    <div>
                        <div class="smv-stat-label">Total Peserta Terdata</div>
                        <div class="smv-stat-value smv-num"><?= $e(number_format((int) $stats['peserta'], 0, ',', '.')) ?></div>
                        <div class="smv-stat-sub">Akumulasi peserta faskes</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Progress Bar Bertumpuk 4 Status -->
        <div class="smv-card">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-bars-progress" aria-hidden="true"></i></span>
                    <span>Progres Kelengkapan Data <?= $e($jenis) ?></span>
                </h2>
                <span class="small text-muted smv-num">
                    <strong><?= $e((string) ($d['pctSelesai'] ?? 0)) ?>%</strong> faskes selesai diperiksa
                </span>
            </div>
            <div class="smv-card-body">
                <div class="smv-stacked-progress mb-3" role="group" aria-label="Proporsi 4 status kelengkapan faskes">
                    <?php foreach ($statusOrder as $stKey):
                        $meta = $statusMeta[$stKey] ?? [];
                        $cnt = (int) ($klRing[$stKey] ?? 0);
                        $w = $klTotal > 0 ? round($cnt / $klTotal * 100, 2) : 0;
                    ?>
                        <div class="smv-stacked-seg <?= $e((string) ($meta['bar_class'] ?? '')) ?>"
                             style="width: <?= $w ?>%"
                             title="<?= $e((string) ($meta['label'] ?? $stKey)) ?>: <?= $cnt ?> faskes"></div>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex flex-wrap gap-3 small mb-2">
                    <?php foreach ($statusOrder as $stKey):
                        $meta = $statusMeta[$stKey] ?? [];
                        $cnt = (int) ($klRing[$stKey] ?? 0);
                        $pct = $klTotal > 0 ? round($cnt / $klTotal * 100) : 0;
                    ?>
                        <span class="d-inline-flex align-items-center gap-2">
                            <span class="smv-badge <?= $e((string) ($meta['badge_class'] ?? 'smv-badge-neutral')) ?>">
                                <?= $e((string) ($meta['label'] ?? $stKey)) ?>
                            </span>
                            <strong class="smv-num"><?= $cnt ?></strong>
                            <span class="text-muted smv-num">(<?= $pct ?>%)</span>
                        </span>
                    <?php endforeach; ?>
                </div>
                <p class="small text-muted mb-0">
                    Selesai diperiksa = Lengkap + Belum Lengkap. Sedang dalam Proses = sebagian butir wajib sudah diperiksa.
                </p>
            </div>
        </div>

        <!-- Status Kelengkapan Data per Faskes & Daftar Prioritas -->
        <div class="smv-card">
            <div class="smv-card-head">
                <div>
                    <h2>
                        <span class="smv-chip"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></span>
                        <span>Status Kelengkapan Data per Faskes</span>
                    </h2>
                    <div class="small text-muted mt-1">
                        Dihitung independen per <?= $e($jenis) ?> berdasarkan persyaratan wajib yang terpenuhi (berbeda dengan Status Berkas manual).
                    </div>
                </div>
            </div>
            <div class="smv-card-body">
                <div class="row g-3 mb-4">
                    <?php foreach ($statusOrder as $stKey):
                        $meta = $statusMeta[$stKey] ?? [];
                        $cnt = (int) ($klRing[$stKey] ?? 0);
                    ?>
                        <div class="col-6 col-lg-3">
                            <div class="smv-mini-kl-card <?= $e((string) ($meta['bar_class'] ?? '')) ?>">
                                <div class="mb-2">
                                    <span class="smv-badge <?= $e((string) ($meta['badge_class'] ?? 'smv-badge-neutral')) ?>">
                                        <?= $e((string) ($meta['label'] ?? $stKey)) ?>
                                    </span>
                                </div>
                                <div class="fs-3 fw-bold smv-num lh-1 mb-1"><?= $cnt ?></div>
                                <div class="small text-muted">faskes</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <h3 class="h6 fw-bold mb-2">
                    Daftar Faskes Prioritas Tindak Lanjut
                    <small class="text-muted fw-normal">(maks. 10 teratas, persentase terendah lebih dulu)</small>
                </h3>
                <div class="smv-table-wrap border rounded-3">
                    <table class="smv-table">
                        <thead>
                            <tr>
                                <th scope="col">Faskes</th>
                                <th scope="col">Kab/Kota</th>
                                <th scope="col">Tipe</th>
                                <th scope="col" style="min-width: 220px;">Status &amp; Kelengkapan</th>
                                <th scope="col">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $prioritas = $d['prioritas'] ?? []; ?>
                            <?php if ($prioritas === []): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">
                                        Tidak ada faskes yang berstatus Sedang dalam Proses atau Belum Lengkap.
                                    </td>
                                </tr>
                            <?php else: foreach ($prioritas as $row): $kl = $row['kl']; ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= $e((string) $row['nama']) ?></div>
                                        <div class="small text-muted smv-mono"><?= $e((string) $row['kode']) ?></div>
                                    </td>
                                    <td><?= $e((string) ($row['kab_kota'] !== '' ? $row['kab_kota'] : '—')) ?></td>
                                    <td><?= $e((string) ($row['tipe'] !== '' ? $row['tipe'] : '—')) ?></td>
                                    <td>
                                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                            <span class="smv-badge <?= $e((string) $kl['badge_class']) ?>"><?= $e((string) $kl['label']) ?></span>
                                            <span class="small fw-semibold smv-num"><?= (int) $kl['persen'] ?>%</span>
                                        </div>
                                        <div class="smv-progress">
                                            <div class="smv-progress-bar <?= $e((string) $kl['bar_class']) ?>" style="width: <?= (int) $kl['persen'] ?>%"></div>
                                        </div>
                                    </td>
                                    <td class="small text-muted"><?= $e((string) $kl['ket']) ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Grafik Chart.js Lokal -->
        <div class="row g-3 mb-4">
            <div class="col-lg-4">
                <div class="smv-card h-100 mb-0">
                    <div class="smv-card-head">
                        <h3>Komposisi Status Kelengkapan</h3>
                    </div>
                    <div class="smv-card-body">
                        <div class="smv-chart-box"><canvas id="cStatus" data-smv-chart="1"></canvas></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="smv-card h-100 mb-0">
                    <div class="smv-card-head">
                        <h3>Status Kelengkapan per Kab/Kota</h3>
                    </div>
                    <div class="smv-card-body">
                        <div class="smv-chart-box"><canvas id="cKab" data-smv-chart="1"></canvas></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="smv-card h-100 mb-0">
                    <div class="smv-card-head">
                        <h3>Status Kelengkapan per Tipe Faskes</h3>
                    </div>
                    <div class="smv-card-body">
                        <div class="smv-chart-box"><canvas id="cTipe" data-smv-chart="1"></canvas></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="smv-card h-100 mb-0">
                    <div class="smv-card-head">
                        <h3>Top 10 Butir Paling Sering &ldquo;Tidak Ada&rdquo;</h3>
                    </div>
                    <div class="smv-table-wrap">
                        <table class="smv-table">
                            <thead>
                                <tr>
                                    <th scope="col">Butir Persyaratan</th>
                                    <th scope="col">Kelompok</th>
                                    <th scope="col" class="text-end">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $topItems = $d['topItems'] ?? []; ?>
                                <?php if ($topItems === []): ?>
                                    <tr>
                                        <td colspan="3" class="text-center text-muted py-4">
                                            Belum ada butir yang tercatat &ldquo;Tidak Ada&rdquo;.
                                        </td>
                                    </tr>
                                <?php else: foreach ($topItems as $ti): ?>
                                    <tr>
                                        <td><?= $e((string) $ti['nama']) ?></td>
                                        <td><span class="smv-badge smv-badge-neutral"><?= $e((string) $ti['kelompok_label']) ?></span></td>
                                        <td class="text-end text-nowrap smv-num"><strong><?= (int) $ti['n'] ?></strong> faskes</td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Beban Kerja PIC -->
        <div class="smv-card">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-user-check" aria-hidden="true"></i></span>
                    <span>Beban Kerja per PIC</span>
                </h2>
                <span class="small text-muted">Sisa = berkas belum lengkap</span>
            </div>
            <div class="smv-table-wrap">
                <table class="smv-table">
                    <thead>
                        <tr>
                            <th scope="col">Nama PIC</th>
                            <th scope="col" class="text-center">Total Faskes</th>
                            <th scope="col" class="text-center">Lengkap</th>
                            <th scope="col" class="text-center">Sisa</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $picLoad = $d['picLoad'] ?? []; ?>
                        <?php if ($picLoad === []): ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">Kolom PIC belum terisi pada data tahun ini.</td>
                            </tr>
                        <?php else: foreach ($picLoad as $pic): ?>
                            <tr>
                                <td class="fw-semibold"><?= $e((string) $pic['pic']) ?></td>
                                <td class="text-center smv-num"><?= (int) $pic['total'] ?></td>
                                <td class="text-center text-success smv-num"><?= (int) $pic['lengkap'] ?></td>
                                <td class="text-center smv-num"><strong><?= (int) $pic['sisa'] ?></strong></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="smv-card-body py-2 border-top small text-muted">
                PIC dihitung sesuai isi kolom PIC pada masing-masing faskes.
            </div>
        </div>
    <?php endif; ?>

    <!-- Kartu Ringkasan Lintas Kategori: Faskes Penunjang -->
    <div class="smv-card">
        <div class="smv-card-head">
            <div>
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-stethoscope" aria-hidden="true"></i></span>
                    <span>Ringkasan Lintas Kategori: Faskes Penunjang<?= $kab !== '' ? ' — ' . $e($kab) : '' ?></span>
                </h2>
                <div class="small text-muted mt-1 smv-num">
                    Total terdata: <strong><?= (int) ($pjRingkas['total'] ?? 0) ?></strong> faskes ·
                    Lengkap: <strong class="text-success"><?= (int) ($pjRingkas['lengkap'] ?? 0) ?></strong> ·
                    Tidak Lengkap: <strong class="text-danger"><?= (int) ($pjRingkas['tidak_lengkap'] ?? 0) ?></strong> ·
                    Lampiran: <strong><?= (int) ($pjRingkas['berkas_total'] ?? 0) ?></strong> file
                </div>
            </div>
            <a href="<?= $e($url('/yanfaskes?tab=penunjang' . ($kab !== '' ? '&kab=' . urlencode($kab) : ''))) ?>" class="smv-btn smv-btn-secondary smv-btn-sm no-print">
                <span>Lihat Dashboard Penunjang</span>
                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
        <div class="smv-card-body">
            <div class="row g-3">
                <?php foreach (($pjRingkas['per_jenis'] ?? []) as $jKode => $jData):
                    $pctItemJ = !empty($jData['item_slot']) ? round($jData['item_ada'] / $jData['item_slot'] * 100, 1) : 0;
                ?>
                    <div class="col-md-4">
                        <div class="border rounded-3 p-3 h-100 bg-light">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold"><?= $e((string) ($jData['label'] ?? $jKode)) ?></span>
                                <span class="small text-muted smv-num"><?= (int) ($jData['item_count'] ?? 0) ?> butir</span>
                            </div>
                            <div class="d-flex gap-3 small mb-2 smv-num">
                                <span>Total: <strong><?= (int) ($jData['total'] ?? 0) ?></strong></span>
                                <span class="text-success">Lengkap: <strong><?= (int) ($jData['lengkap'] ?? 0) ?></strong></span>
                                <span class="text-danger">Tdk Lkp: <strong><?= (int) ($jData['tidak_lengkap'] ?? 0) ?></strong></span>
                            </div>
                            <div class="d-flex justify-content-between small text-muted mb-1">
                                <span>Kelengkapan butir dokumen</span>
                                <strong class="smv-num"><?= $pctItemJ ?>%</strong>
                            </div>
                            <div class="smv-progress">
                                <div class="smv-progress-bar" style="width: <?= $pctItemJ ?>%"></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>
