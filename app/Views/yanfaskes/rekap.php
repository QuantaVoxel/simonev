<?php

declare(strict_types=1);

/**
 * View: Rekapitulasi Tabular Yanfaskes (/yanfaskes/rekap).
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
<form method="get" action="<?= $e($url('/yanfaskes/rekap')) ?>" class="d-flex flex-wrap align-items-center gap-2 no-print">
    <?php if ($tab === 'penunjang'): ?>
        <input type="hidden" name="tab" value="penunjang">
        <label for="rekapPenunjangJenis" class="visually-hidden">Filter jenis penunjang</label>
        <select id="rekapPenunjangJenis" name="pjenis" class="form-select form-select-sm" style="width:auto" data-smv-autosubmit="1">
            <option value="">Semua Jenis Penunjang</option>
            <?php foreach (($penunjangMetaAll ?? []) as $jKode => $jMeta): ?>
                <option value="<?= $e((string) $jKode) ?>" <?= $pjenis === $jKode ? 'selected' : '' ?>>
                    <?= $e((string) ($jMeta['label'] ?? $jKode)) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php $kabOptions = $penunjangData['kabs'] ?? []; ?>
    <?php else: ?>
        <?php $kabOptions = $rekapData['kabs'] ?? []; ?>
    <?php endif; ?>

    <label for="rekapFilterKab" class="visually-hidden">Filter Kab/Kota</label>
    <select id="rekapFilterKab" name="kab" class="form-select form-select-sm" style="width:auto" data-smv-autosubmit="1">
        <option value="">Semua Kab/Kota</option>
        <?php foreach ($kabOptions as $kOpt): ?>
            <option value="<?= $e((string) $kOpt) ?>" <?= $kab === $kOpt ? 'selected' : '' ?>>
                <?= $e((string) $kOpt) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <?php if ($kab !== '' || $pjenis !== ''): ?>
        <a href="<?= $e($url($tab === 'penunjang' ? '/yanfaskes/rekap?tab=penunjang' : '/yanfaskes/rekap')) ?>" class="smv-btn smv-btn-ghost smv-btn-sm">
            Reset
        </a>
    <?php endif; ?>

    <a href="<?= $e($url($tab === 'penunjang' ? '/yanfaskes?tab=penunjang' : '/yanfaskes')) ?>" class="smv-btn smv-btn-outline smv-btn-sm">
        <i class="fa-solid fa-chart-line" aria-hidden="true"></i>
        <span>Dashboard</span>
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
    $tot = (int) ($pj['total'] ?? 0);
    $klRing = $pj['kl_ring'] ?? [];
    ?>
    <!-- 4 Kartu KPI Status Berkas Penunjang -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-blue"><i class="fa-solid fa-prescription-bottle-medical" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Total Penunjang</div>
                    <div class="smv-stat-value smv-num"><?= $tot ?></div>
                    <div class="smv-stat-sub">Tahun <?= $tahun ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-green"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Berkas Lengkap</div>
                    <div class="smv-stat-value smv-num"><?= (int) ($pj['lengkap'] ?? 0) ?></div>
                    <div class="smv-stat-sub smv-num"><?= $e((string) ($pj['pct_lkp'] ?? 0)) ?>% dari total</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-red"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Tidak Lengkap</div>
                    <div class="smv-stat-value smv-num"><?= (int) ($pj['tidak_lengkap'] ?? 0) ?></div>
                    <div class="smv-stat-sub">Status berkas manual</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-amber"><i class="fa-solid fa-clock" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Belum Dicek</div>
                    <div class="smv-stat-value smv-num"><?= (int) ($pj['belum'] ?? 0) ?></div>
                    <div class="smv-stat-sub smv-num">Progres cek: <?= $e((string) ($pj['pct_cek'] ?? 0)) ?>%</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Status Kelengkapan Otomatis 4 Level per Kab/Kota -->
    <div class="smv-card">
        <div class="smv-card-head">
            <div>
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
                    <span>Status Kelengkapan Data per Faskes Penunjang</span>
                </h2>
                <div class="small text-muted mt-1">Dihitung per faskes berdasarkan pemenuhan butir dokumen (Apotek 9 butir, Lab 6 butir, Optik 9 butir).</div>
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

            <div class="smv-table-wrap border rounded-3">
                <table class="smv-table">
                    <thead>
                        <tr>
                            <th scope="col">Kab/Kota</th>
                            <th scope="col" class="text-center">Total</th>
                            <?php foreach ($statusOrder as $stKey): ?>
                                <th scope="col" class="text-center"><?= $e((string) ($statusMeta[$stKey]['label'] ?? $stKey)) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $perKlKab = $pj['per_kl_kab'] ?? []; ?>
                        <?php if ($perKlKab === []): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data penunjang pada tahun <?= $tahun ?>.</td></tr>
                        <?php else: foreach ($perKlKab as $kabName => $row): ?>
                            <tr>
                                <td class="fw-semibold"><?= $e((string) $kabName) ?></td>
                                <td class="text-center smv-num fw-semibold"><?= (int) $row['total'] ?></td>
                                <?php foreach ($statusOrder as $stKey): ?>
                                    <td class="text-center smv-num"><?= !empty($row[$stKey]) ? (int) $row[$stKey] : '—' ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="smv-card mb-4">
                <div class="smv-card-head">
                    <h3>Rekap per Jenis Faskes Penunjang</h3>
                </div>
                <div class="smv-table-wrap">
                    <table class="smv-table">
                        <thead>
                            <tr>
                                <th scope="col">Jenis</th>
                                <th scope="col" class="text-center">Total</th>
                                <th scope="col" class="text-center">Lengkap</th>
                                <th scope="col" class="text-center">Tidak Lengkap</th>
                                <th scope="col" class="text-center">Belum Dicek</th>
                                <th scope="col" class="text-end">% Lengkap</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (($pj['per_jenis'] ?? []) as $jKode => $rj):
                                if ($pjenis !== '' && $pjenis !== $jKode) { continue; }
                                $pctJ = !empty($rj['total']) ? round($rj['lengkap'] / $rj['total'] * 100, 1) : 0;
                            ?>
                                <tr>
                                    <td class="fw-semibold"><?= $e((string) $rj['label']) ?></td>
                                    <td class="text-center smv-num"><?= (int) $rj['total'] ?></td>
                                    <td class="text-center smv-num text-success"><?= (int) $rj['lengkap'] ?></td>
                                    <td class="text-center smv-num text-danger"><?= (int) $rj['tidak_lengkap'] ?></td>
                                    <td class="text-center smv-num"><?= (int) $rj['belum'] ?></td>
                                    <td class="text-end smv-num fw-semibold"><?= $pctJ ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="smv-card mb-0">
                <div class="smv-card-head">
                    <h3>Status Berkas per Kab/Kota</h3>
                </div>
                <div class="smv-table-wrap">
                    <table class="smv-table">
                        <thead>
                            <tr>
                                <th scope="col">Kab/Kota</th>
                                <th scope="col" class="text-center">Total</th>
                                <th scope="col" class="text-center">Lengkap</th>
                                <th scope="col" class="text-center">Tidak Lengkap</th>
                                <th scope="col" class="text-center">Belum Dicek</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $perKabBerkas = $pj['per_kab_berkas'] ?? []; ?>
                            <?php if ($perKabBerkas === []): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data.</td></tr>
                            <?php else: foreach ($perKabBerkas as $kabName => $rb): ?>
                                <tr>
                                    <td class="fw-semibold"><?= $e((string) $kabName) ?></td>
                                    <td class="text-center smv-num"><?= (int) $rb['total'] ?></td>
                                    <td class="text-center smv-num text-success"><?= (int) $rb['LENGKAP'] ?></td>
                                    <td class="text-center smv-num text-danger"><?= (int) $rb['TIDAK_LENGKAP'] ?></td>
                                    <td class="text-center smv-num"><?= (int) $rb['BELUM'] ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="smv-card h-100 mb-0">
                <div class="smv-card-head">
                    <h3>10 Butir Dokumen Paling Sering Belum Lengkap</h3>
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
                                <tr><td colspan="3" class="text-center text-muted py-4">Seluruh dokumen telah lengkap.</td></tr>
                            <?php else: foreach ($kurang as $ki): ?>
                                <tr>
                                    <td><?= $e((string) $ki['label']) ?></td>
                                    <td><span class="smv-badge smv-badge-neutral"><?= $e((string) $ki['jenis']) ?></span></td>
                                    <td class="text-end smv-num"><strong><?= (int) $ki['n'] ?></strong></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

<?php else: ?>
    <?php
    $d = $rekapData ?? [];
    $stats = $d['stats'] ?? ['total' => 0, 'lengkap' => 0, 'tidak_lengkap' => 0, 'belum' => 0];
    $klRing = $d['klRing'] ?? [];
    $pjRingkas = $d['penunjangSummary'] ?? [];
    ?>

    <!-- 4 Kartu KPI Status Berkas Manual -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-blue"><i class="fa-solid fa-hospital" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Total <?= $e($jenis) ?></div>
                    <div class="smv-stat-value smv-num"><?= (int) $stats['total'] ?></div>
                    <div class="smv-stat-sub">Tahun <?= $tahun ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-green"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Berkas Lengkap</div>
                    <div class="smv-stat-value smv-num"><?= (int) $stats['lengkap'] ?></div>
                    <div class="smv-stat-sub smv-num"><?= $e((string) ($d['pctLkp'] ?? 0)) ?>% dari total</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-red"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Tidak Lengkap</div>
                    <div class="smv-stat-value smv-num"><?= (int) $stats['tidak_lengkap'] ?></div>
                    <div class="smv-stat-sub">Status berkas manual</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-amber"><i class="fa-solid fa-clock" aria-hidden="true"></i></div>
                <div>
                    <div class="smv-stat-label">Belum Dicek</div>
                    <div class="smv-stat-value smv-num"><?= (int) $stats['belum'] ?></div>
                    <div class="smv-stat-sub">Menunggu pemeriksaan</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Status Kelengkapan Data Otomatis per Faskes & Kab/Kota -->
    <div class="smv-card">
        <div class="smv-card-head">
            <div>
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
                    <span>Status Kelengkapan Data Otomatis <?= $e($jenis) ?></span>
                </h2>
                <div class="small text-muted mt-1">
                    Setiap <?= $e($jenis) ?> dihitung independen: persyaratan wajib yang terpenuhi dibanding total persyaratan wajib faskes tersebut.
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

            <div class="smv-table-wrap border rounded-3">
                <table class="smv-table">
                    <thead>
                        <tr>
                            <th scope="col">Kab/Kota</th>
                            <th scope="col" class="text-center">Total</th>
                            <?php foreach ($statusOrder as $stKey): ?>
                                <th scope="col" class="text-center"><?= $e((string) ($statusMeta[$stKey]['label'] ?? $stKey)) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $perKlKab = $d['perKlKab'] ?? []; ?>
                        <?php if ($perKlKab === []): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data <?= $e($jenis) ?> pada tahun <?= $tahun ?>.</td></tr>
                        <?php else: foreach ($perKlKab as $kabName => $row): ?>
                            <tr>
                                <td class="fw-semibold"><?= $e((string) $kabName) ?></td>
                                <td class="text-center smv-num fw-semibold"><?= (int) $row['total'] ?></td>
                                <?php foreach ($statusOrder as $stKey): ?>
                                    <td class="text-center smv-num"><?= !empty($row[$stKey]) ? (int) $row[$stKey] : '—' ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tabel Rekap Tipe Faskes, Kab/Kota, dan Top 10 Butir -->
    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="smv-card mb-4">
                <div class="smv-card-head">
                    <h3>Rekap per Tipe Faskes</h3>
                </div>
                <div class="smv-table-wrap">
                    <table class="smv-table">
                        <thead>
                            <tr>
                                <th scope="col">Tipe Faskes</th>
                                <th scope="col" class="text-center">Total</th>
                                <th scope="col" class="text-center">Lengkap</th>
                                <th scope="col" class="text-center">Tidak Lengkap</th>
                                <th scope="col" class="text-center">Belum Dicek</th>
                                <th scope="col" class="text-end">% Lengkap</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $perTipe = $d['perTipeBerkas'] ?? []; ?>
                            <?php if ($perTipe === []): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data tipe faskes.</td></tr>
                            <?php else: foreach ($perTipe as $row):
                                $pctRow = $row['total'] > 0 ? round($row['lengkap'] / $row['total'] * 100, 1) : 0;
                            ?>
                                <tr>
                                    <td class="fw-semibold"><?= $e((string) $row['group_label']) ?></td>
                                    <td class="text-center smv-num"><?= (int) $row['total'] ?></td>
                                    <td class="text-center smv-num text-success"><?= (int) $row['lengkap'] ?></td>
                                    <td class="text-center smv-num text-danger"><?= (int) $row['tidak_lengkap'] ?></td>
                                    <td class="text-center smv-num"><?= (int) $row['belum'] ?></td>
                                    <td class="text-end smv-num fw-semibold"><?= $pctRow ?>%</td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="smv-card mb-0">
                <div class="smv-card-head">
                    <h3>Rekap per Kab/Kota</h3>
                </div>
                <div class="smv-table-wrap">
                    <table class="smv-table">
                        <thead>
                            <tr>
                                <th scope="col">Kab/Kota</th>
                                <th scope="col" class="text-center">Total</th>
                                <th scope="col" class="text-center">Lengkap</th>
                                <th scope="col" class="text-center">Tidak Lengkap</th>
                                <th scope="col" class="text-center">Belum Dicek</th>
                                <th scope="col" class="text-end">% Lengkap</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $perKab = $d['perKabBerkas'] ?? []; ?>
                            <?php if ($perKab === []): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data Kab/Kota.</td></tr>
                            <?php else: foreach ($perKab as $row):
                                $pctRow = $row['total'] > 0 ? round($row['lengkap'] / $row['total'] * 100, 1) : 0;
                            ?>
                                <tr>
                                    <td class="fw-semibold"><?= $e((string) $row['group_label']) ?></td>
                                    <td class="text-center smv-num"><?= (int) $row['total'] ?></td>
                                    <td class="text-center smv-num text-success"><?= (int) $row['lengkap'] ?></td>
                                    <td class="text-center smv-num text-danger"><?= (int) $row['tidak_lengkap'] ?></td>
                                    <td class="text-center smv-num"><?= (int) $row['belum'] ?></td>
                                    <td class="text-end smv-num fw-semibold"><?= $pctRow ?>%</td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="smv-card h-100 mb-0">
                <div class="smv-card-head">
                    <h3>10 Butir Persyaratan yang Paling Sering &ldquo;Tidak Ada&rdquo;</h3>
                </div>
                <div class="smv-table-wrap">
                    <table class="smv-table">
                        <thead>
                            <tr>
                                <th scope="col">Butir</th>
                                <th scope="col">Kelompok</th>
                                <th scope="col" class="text-end">Jumlah Faskes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $topItems = $d['topItems'] ?? []; ?>
                            <?php if ($topItems === []): ?>
                                <tr><td colspan="3" class="text-center text-muted py-4">Belum ada butir yang tercatat &ldquo;Tidak Ada&rdquo;.</td></tr>
                            <?php else: foreach ($topItems as $ti): ?>
                                <tr>
                                    <td><?= $e((string) $ti['nama']) ?></td>
                                    <td><span class="smv-badge smv-badge-neutral"><?= $e((string) $ti['kelompok_label']) ?></span></td>
                                    <td class="text-end smv-num"><strong><?= (int) $ti['n'] ?></strong></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Rekap Lintas Kategori: Faskes Penunjang -->
    <div class="smv-card">
        <div class="smv-card-head">
            <div>
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-stethoscope" aria-hidden="true"></i></span>
                    <span>Rekap Faskes Penunjang (Apotek, Lab, Optik)<?= $kab !== '' ? ' — ' . $e($kab) : '' ?></span>
                </h2>
                <div class="small text-muted mt-1 smv-num">
                    Total keseluruhan: <strong><?= (int) ($pjRingkas['total'] ?? 0) ?></strong> faskes
                    (Lengkap: <strong><?= (int) ($pjRingkas['lengkap'] ?? 0) ?></strong>,
                    Tidak Lengkap: <strong><?= (int) ($pjRingkas['tidak_lengkap'] ?? 0) ?></strong>,
                    Belum Dicek: <strong><?= (int) ($pjRingkas['belum'] ?? 0) ?></strong>)
                </div>
            </div>
            <a href="<?= $e($url('/yanfaskes/rekap?tab=penunjang' . ($kab !== '' ? '&kab=' . urlencode($kab) : ''))) ?>" class="smv-btn smv-btn-secondary smv-btn-sm no-print">
                <span>Lihat Rekap Penunjang Lengkap</span>
                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
        <div class="smv-table-wrap">
            <table class="smv-table">
                <thead>
                    <tr>
                        <th scope="col">Jenis Faskes Penunjang</th>
                        <th scope="col" class="text-center">Total</th>
                        <th scope="col" class="text-center">Lengkap</th>
                        <th scope="col" class="text-center">Tidak Lengkap</th>
                        <th scope="col" class="text-center">Belum Dicek</th>
                        <th scope="col" class="text-end">% Lengkap</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($pjRingkas['per_jenis'] ?? []) as $rj):
                        $pctJ = !empty($rj['total']) ? round($rj['lengkap'] / $rj['total'] * 100, 1) : 0;
                    ?>
                        <tr>
                            <td class="fw-semibold"><?= $e((string) $rj['label']) ?></td>
                            <td class="text-center smv-num"><?= (int) $rj['total'] ?></td>
                            <td class="text-center smv-num text-success"><?= (int) $rj['lengkap'] ?></td>
                            <td class="text-center smv-num text-danger"><?= (int) $rj['tidak_lengkap'] ?></td>
                            <td class="text-center smv-num"><?= (int) $rj['belum'] ?></td>
                            <td class="text-end smv-num fw-semibold"><?= $pctJ ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
