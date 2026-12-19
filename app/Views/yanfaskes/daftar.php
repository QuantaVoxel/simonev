<?php

declare(strict_types=1);

/**
 * View: Daftar FKTP & FKRTL (/yanfaskes/daftar?jenis=FKTP|FKRTL).
 */

$jenis = (string) ($jenis ?? 'FKTP');
$tahun = (int) ($tahun ?? 2026);
$filters = is_array($filters ?? null) ? $filters : [];
$items = is_array($items ?? null) ? $items : [];
$klMap = is_array($klMap ?? null) ? $klMap : [];
$total = (int) ($total ?? 0);
$kabs = is_array($kabs ?? null) ? $kabs : [];
$tipes = is_array($tipes ?? null) ? $tipes : [];
$sourceYears = is_array($sourceYears ?? null) ? $sourceYears : [];
$statusMeta = is_array($statusMeta ?? null) ? $statusMeta : [];
$berkasStatusMeta = is_array($berkasStatusMeta ?? null) ? $berkasStatusMeta : [];
$fkrtlBagian = is_array($fkrtlBagian ?? null) ? $fkrtlBagian : [];
$totBagian = is_array($totBagian ?? null) ? $totBagian : [];
$skorMap = is_array($skorMap ?? null) ? $skorMap : [];
$fkrtlStats = is_array($fkrtlStats ?? null) ? $fkrtlStats : ['ada' => [], 'tidak' => [], 'layanan' => []];
$topFkrtl = is_array($topFkrtl ?? null) ? $topFkrtl : [];

$hasActiveFilter = ($filters['q'] ?? '') !== ''
    || ($filters['kab'] ?? '') !== ''
    || ($filters['tipe'] ?? '') !== ''
    || ($filters['kl'] ?? '') !== ''
    || ($filters['status'] ?? '') !== '';

ob_start();
?>
<button type="button"
        class="smv-btn smv-btn-outline smv-btn-sm"
        data-bs-toggle="modal"
        data-bs-target="#mdlSalinTahun">
    <i class="fa-solid fa-copy" aria-hidden="true"></i>
    <span>Salin dari Tahun Lain</span>
</button>
<a href="<?= $e($url('/yanfaskes/faskes/tambah?jenis=' . rawurlencode($jenis) . '&tahun=' . $tahun)) ?>"
   class="smv-btn smv-btn-primary smv-btn-sm">
    <i class="fa-solid fa-plus" aria-hidden="true"></i>
    <span>Tambah <?= $e($jenis) ?></span>
</a>
<button type="button" class="smv-btn smv-btn-ghost smv-btn-sm" data-smv-print="1">
    <i class="fa-solid fa-print" aria-hidden="true"></i>
    <span>Cetak</span>
</button>
<?php
$pageActions = (string) ob_get_clean();
?>

<!-- Filter Multi-Kriteria -->
<form method="get" action="<?= $e($url('/yanfaskes/daftar')) ?>" class="smv-card mb-4 no-print">
    <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
    <input type="hidden" name="tahun" value="<?= $tahun ?>">
    <div class="smv-card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="filterQ" class="smv-label">Cari Nama / Kode</label>
                <input id="filterQ"
                       type="search"
                       name="q"
                       class="form-control form-control-sm"
                       value="<?= $e((string) ($filters['q'] ?? '')) ?>"
                       placeholder="Ketik nama atau kode faskes...">
            </div>
            <div class="col-md-2">
                <label for="filterKab" class="smv-label">Kab/Kota</label>
                <select id="filterKab" name="kab" class="form-select form-select-sm">
                    <option value="">Semua Kab/Kota</option>
                    <?php foreach ($kabs as $kOpt): ?>
                        <option value="<?= $e((string) $kOpt) ?>" <?= ($filters['kab'] ?? '') === $kOpt ? 'selected' : '' ?>>
                            <?= $e((string) $kOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="filterTipe" class="smv-label">Tipe Faskes</label>
                <select id="filterTipe" name="tipe" class="form-select form-select-sm">
                    <option value="">Semua Tipe</option>
                    <?php foreach ($tipes as $tOpt): ?>
                        <option value="<?= $e((string) $tOpt) ?>" <?= ($filters['tipe'] ?? '') === $tOpt ? 'selected' : '' ?>>
                            <?= $e((string) $tOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="filterKl" class="smv-label">Kelengkapan Data</label>
                <select id="filterKl" name="kl" class="form-select form-select-sm">
                    <option value="">Semua Kelengkapan</option>
                    <?php foreach ($statusMeta as $klKey => $klDef): ?>
                        <option value="<?= $e((string) $klKey) ?>" <?= ($filters['kl'] ?? '') === $klKey ? 'selected' : '' ?>>
                            <?= $e((string) ($klDef['label'] ?? $klKey)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="filterStatus" class="smv-label">Status Berkas</label>
                <select id="filterStatus" name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <?php foreach (['LENGKAP' => 'Lengkap', 'TIDAK LENGKAP' => 'Tidak Lengkap', 'BELUM' => 'Belum Dicek'] as $stKey => $stLbl): ?>
                        <option value="<?= $e($stKey) ?>" <?= ($filters['status'] ?? '') === $stKey ? 'selected' : '' ?>>
                            <?= $e($stLbl) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="smv-btn smv-btn-primary smv-btn-sm flex-fill">Cari</button>
                <?php if ($hasActiveFilter): ?>
                    <a href="<?= $e($url('/yanfaskes/daftar?jenis=' . rawurlencode($jenis) . '&tahun=' . $tahun)) ?>"
                       class="smv-btn smv-btn-ghost smv-btn-sm"
                       title="Reset filter">Reset</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<?php if ($jenis === 'FKRTL'): ?>
    <?php if ($totBagian === []): ?>
        <div class="smv-alert smv-alert-warning">
            <div class="smv-alert-body">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <span>Master butir checklist FKRTL belum tersedia. Jalankan seeder inti terlebih dahulu.</span>
            </div>
        </div>
    <?php endif; ?>

    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-hospital" aria-hidden="true"></i></span>
                <span>Daftar FKRTL &amp; Capaian Checklist</span>
            </h2>
            <span class="small text-muted smv-num"><strong><?= $total ?></strong> FKRTL ditemukan</span>
        </div>
        <div class="smv-table-wrap">
            <table class="smv-table">
                <thead>
                    <tr>
                        <th scope="col" rowspan="2">Rumah Sakit</th>
                        <th scope="col" rowspan="2">Kab/Kota</th>
                        <th scope="col" rowspan="2" class="text-center">Skor</th>
                        <th scope="col" rowspan="2">Berkas</th>
                        <th scope="col" rowspan="2" style="min-width: 190px;">Kelengkapan Data</th>
                        <?php foreach ($fkrtlBagian as $bKode => $bInfo): ?>
                            <th scope="col" class="text-center"><?= $e((string) $bKode) ?>. <?= $e((string) ($bInfo[0] ?? '')) ?></th>
                        <?php endforeach; ?>
                        <th scope="col" rowspan="2" class="text-center">Tidak Ada</th>
                        <th scope="col" rowspan="2" class="text-end no-print">Aksi</th>
                    </tr>
                    <tr class="small text-muted">
                        <?php foreach ($fkrtlBagian as $bKode => $_): ?>
                            <th scope="col" class="text-center fw-normal smv-num">ada / <?= (int) ($totBagian[$bKode] ?? 0) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items === []): ?>
                        <tr>
                            <td colspan="12">
                                <div class="smv-empty">
                                    <i class="fa-solid fa-hospital" aria-hidden="true"></i>
                                    <h3 class="h6 fw-bold mb-1">
                                        <?= $hasActiveFilter ? 'Tidak Ada FKRTL yang Cocok dengan Filter' : 'Belum Ada Data FKRTL Tahun ' . $tahun ?>
                                    </h3>
                                    <p class="mb-3">
                                        <?= $hasActiveFilter
                                            ? 'Ubah kata kunci pencarian atau reset filter untuk melihat seluruh data.'
                                            : 'Tambahkan FKRTL baru atau salin daftar master dari tahun sebelumnya.' ?>
                                    </p>
                                    <?php if ($hasActiveFilter): ?>
                                        <a href="<?= $e($url('/yanfaskes/daftar?jenis=FKRTL&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-outline smv-btn-sm">Reset Filter</a>
                                    <?php else: ?>
                                        <a href="<?= $e($url('/yanfaskes/faskes/tambah?jenis=FKRTL&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-primary smv-btn-sm">+ Tambah FKRTL</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php else: foreach ($items as $row):
                        $fid = (int) $row['id'];
                        $kl = $klMap[$fid] ?? ['status' => 'BELUM_DICEK', 'label' => 'Belum Dicek', 'badge_class' => 'smv-badge-neutral', 'bar_class' => 'is-belum-dicek', 'persen' => 0];
                        $stBerkas = (string) ($row['status_berkas'] ?? 'BELUM');
                        $stMeta = $berkasStatusMeta[$stBerkas] ?? $berkasStatusMeta['BELUM'] ?? ['label' => $stBerkas, 'badge_class' => 'smv-badge-neutral'];
                        $skorVal = $skorMap[$fid] ?? null;
                        $skorStr = ($skorVal !== null && $skorVal !== '')
                            ? rtrim(rtrim(number_format((float) $skorVal, 1, ',', ''), '0'), ',')
                            : '—';
                        $semuaTidak = 0;
                    ?>
                        <tr>
                            <td style="min-width: 190px;">
                                <div class="fw-semibold"><?= $e((string) $row['nama']) ?></div>
                                <div class="small text-muted">
                                    <span class="smv-mono"><?= $e((string) $row['kode']) ?></span>
                                    <?php if (!empty($row['tipe'])): ?>
                                        · <?= $e((string) $row['tipe']) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-nowrap"><?= $e((string) ($row['kab_kota'] ?: '—')) ?></td>
                            <td class="text-center smv-num fw-semibold"><?= $e($skorStr) ?></td>
                            <td class="small">
                                <span class="smv-badge <?= $e((string) $stMeta['badge_class']) ?>"><?= $e((string) $stMeta['label']) ?></span>
                                <?php if (!empty($row['pengiriman'])): ?>
                                    <div class="text-muted mt-1"><?= $e((string) $row['pengiriman']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <span class="smv-badge <?= $e((string) $kl['badge_class']) ?>"><?= $e((string) $kl['label']) ?></span>
                                    <span class="small fw-semibold smv-num"><?= (int) $kl['persen'] ?>%</span>
                                </div>
                                <div class="smv-progress">
                                    <div class="smv-progress-bar <?= $e((string) $kl['bar_class']) ?>" style="width: <?= (int) $kl['persen'] ?>%"></div>
                                </div>
                            </td>
                            <?php foreach ($fkrtlBagian as $bKode => $_):
                                $on = $bKode === 'A' || !empty($fkrtlStats['layanan'][$fid][$bKode]);
                                $adaCnt = (int) ($fkrtlStats['ada'][$fid][$bKode] ?? 0);
                                $tdkCnt = (int) ($fkrtlStats['tidak'][$fid][$bKode] ?? 0);
                                if ($on) {
                                    $semuaTidak += $tdkCnt;
                                }
                                $totB = (int) ($totBagian[$bKode] ?? 0);
                            ?>
                                <td class="text-center smv-num">
                                    <?php if (!$on): ?>
                                        <span class="text-muted" title="Layanan tidak diselenggarakan">–</span>
                                    <?php else: ?>
                                        <span class="<?= ($totB > 0 && $adaCnt === $totB) ? 'text-success fw-bold' : '' ?>"><?= $adaCnt ?></span>
                                        <?php if ($tdkCnt > 0): ?>
                                            <span class="text-danger small">(<?= $tdkCnt ?> tidak)</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td class="text-center smv-num fw-semibold">
                                <?= $semuaTidak > 0 ? '<span class="text-danger">' . $semuaTidak . '</span>' : '—' ?>
                            </td>
                            <td class="text-end text-nowrap no-print">
                                <a href="<?= $e($url('/yanfaskes/faskes/' . $fid . '/checklist')) ?>"
                                   class="smv-btn smv-btn-primary smv-btn-sm">
                                    <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                                    <span>Checklist</span>
                                </a>
                                <a href="<?= $e($url('/yanfaskes/faskes/' . $fid . '/edit')) ?>"
                                   class="smv-btn-icon is-info"
                                   title="Ubah Identitas &amp; Profil Tim"
                                   aria-label="Ubah Identitas <?= $e((string) $row['nama']) ?>">
                                    <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                </a>
                                <form method="post"
                                      action="<?= $e($url('/yanfaskes/faskes/' . $fid)) ?>"
                                      class="d-inline"
                                      data-confirm-title="Hapus data FKRTL?"
                                      data-confirm-message="Anda akan menghapus <?= $e((string) $row['nama']) ?> beserta seluruh nilai checklist dan berkas lampirannya. Tindakan ini tidak dapat dibatalkan."
                                      data-confirm-label="Ya, Hapus">
                                    <?= $csrfField() ?>
                                    <input type="hidden" name="_method" value="DELETE">
                                    <button type="submit"
                                            class="smv-btn-icon is-danger"
                                            title="Hapus FKRTL"
                                            aria-label="Hapus <?= $e((string) $row['nama']) ?>">
                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <div class="smv-card-body py-2 border-top small text-muted">
            Tanda <strong>–</strong> = layanan tambahan tidak diselenggarakan RS tersebut (tidak dihitung). Angka hijau = seluruh butir bagian sudah &ldquo;Ada&rdquo;.
        </div>
        <?php require dirname(__DIR__) . '/partials/pagination.php'; ?>
    </div>

    <!-- Top 10 Butir FKRTL Paling Sering Tidak Ada -->
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i></span>
                <span>Top 10 Butir FKRTL Paling Sering &ldquo;Tidak Ada&rdquo;</span>
            </h2>
        </div>
        <div class="smv-table-wrap">
            <table class="smv-table">
                <thead>
                    <tr>
                        <th scope="col" style="width: 90px;">Bagian</th>
                        <th scope="col">Butir Persyaratan</th>
                        <th scope="col" class="text-end" style="width: 130px;">Jumlah RS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($topFkrtl === []): ?>
                        <tr>
                            <td colspan="3" class="text-center text-muted py-4">
                                Belum ada butir yang ditandai &ldquo;Tidak Ada&rdquo; pada filter saat ini.
                            </td>
                        </tr>
                    <?php else: foreach ($topFkrtl as $tf): ?>
                        <tr>
                            <td><span class="smv-badge smv-badge-info">Bagian <?= $e((string) $tf['bagian']) ?></span></td>
                            <td><?= $e(trim((string) $tf['nomor'] . ' ' . (string) $tf['teks'])) ?></td>
                            <td class="text-end smv-num"><strong><?= (int) $tf['n'] ?></strong> RS</td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <!-- Daftar FKTP -->
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-clinic-medical" aria-hidden="true"></i></span>
                <span>Daftar FKTP</span>
            </h2>
            <span class="small text-muted smv-num"><strong><?= $total ?></strong> FKTP ditemukan</span>
        </div>
        <div class="smv-table-wrap">
            <table class="smv-table">
                <thead>
                    <tr>
                        <th scope="col">Faskes</th>
                        <th scope="col">Kab/Kota</th>
                        <th scope="col">Tipe</th>
                        <th scope="col">Status Berkas</th>
                        <th scope="col" style="min-width: 200px;">Kelengkapan Data</th>
                        <th scope="col" class="text-center">Alat/Obat Tidak Ada</th>
                        <th scope="col">PIC</th>
                        <th scope="col">Catatan</th>
                        <th scope="col" class="text-end no-print">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items === []): ?>
                        <tr>
                            <td colspan="9">
                                <div class="smv-empty">
                                    <i class="fa-solid fa-clinic-medical" aria-hidden="true"></i>
                                    <h3 class="h6 fw-bold mb-1">
                                        <?= $hasActiveFilter ? 'Tidak Ada FKTP yang Cocok dengan Filter' : 'Belum Ada Data FKTP Tahun ' . $tahun ?>
                                    </h3>
                                    <p class="mb-3">
                                        <?= $hasActiveFilter
                                            ? 'Ubah kata kunci pencarian atau reset filter untuk melihat seluruh data.'
                                            : 'Tambahkan FKTP baru atau salin daftar master dari tahun sebelumnya.' ?>
                                    </p>
                                    <?php if ($hasActiveFilter): ?>
                                        <a href="<?= $e($url('/yanfaskes/daftar?jenis=FKTP&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-outline smv-btn-sm">Reset Filter</a>
                                    <?php else: ?>
                                        <a href="<?= $e($url('/yanfaskes/faskes/tambah?jenis=FKTP&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-primary smv-btn-sm">+ Tambah FKTP</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php else: foreach ($items as $row):
                        $fid = (int) $row['id'];
                        $kl = $klMap[$fid] ?? ['status' => 'BELUM_DICEK', 'label' => 'Belum Dicek', 'badge_class' => 'smv-badge-neutral', 'bar_class' => 'is-belum-dicek', 'persen' => 0];
                        $stBerkas = (string) ($row['status_berkas'] ?? 'BELUM');
                        $stMeta = $berkasStatusMeta[$stBerkas] ?? $berkasStatusMeta['BELUM'] ?? ['label' => $stBerkas, 'badge_class' => 'smv-badge-neutral'];
                        $kurang = (int) ($row['kurang'] ?? 0);
                        $catatanSingkat = trim(preg_replace('/\s+/u', ' ', (string) ($row['catatan_rekred'] ?? '')) ?? '');
                    ?>
                        <tr>
                            <td style="min-width: 190px;">
                                <div class="fw-semibold"><?= $e((string) $row['nama']) ?></div>
                                <div class="small text-muted smv-mono"><?= $e((string) $row['kode']) ?></div>
                            </td>
                            <td class="text-nowrap"><?= $e((string) ($row['kab_kota'] ?: '—')) ?></td>
                            <td class="small"><?= $e((string) ($row['tipe'] ?: '—')) ?></td>
                            <td>
                                <span class="smv-badge <?= $e((string) $stMeta['badge_class']) ?>"><?= $e((string) $stMeta['label']) ?></span>
                            </td>
                            <td>
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <span class="smv-badge <?= $e((string) $kl['badge_class']) ?>"><?= $e((string) $kl['label']) ?></span>
                                    <span class="small fw-semibold smv-num"><?= (int) $kl['persen'] ?>%</span>
                                </div>
                                <div class="smv-progress">
                                    <div class="smv-progress-bar <?= $e((string) $kl['bar_class']) ?>" style="width: <?= (int) $kl['persen'] ?>%"></div>
                                </div>
                            </td>
                            <td class="text-center smv-num fw-semibold">
                                <?= $kurang > 0 ? '<span class="text-danger">' . $kurang . '</span>' : '—' ?>
                            </td>
                            <td class="small"><?= $e((string) ($row['pic'] ?: '—')) ?></td>
                            <td class="small text-muted" style="max-width: 220px;" title="<?= $e($catatanSingkat) ?>">
                                <?= $catatanSingkat !== '' ? $e(mb_strimwidth($catatanSingkat, 0, 80, '…')) : '—' ?>
                            </td>
                            <td class="text-end text-nowrap no-print">
                                <a href="<?= $e($url('/yanfaskes/faskes/' . $fid . '/detail')) ?>"
                                   class="smv-btn smv-btn-primary smv-btn-sm">
                                    <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                                    <span>Detail</span>
                                </a>
                                <a href="<?= $e($url('/yanfaskes/faskes/' . $fid . '/edit')) ?>"
                                   class="smv-btn-icon is-info"
                                   title="Ubah Identitas"
                                   aria-label="Ubah Identitas <?= $e((string) $row['nama']) ?>">
                                    <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                </a>
                                <form method="post"
                                      action="<?= $e($url('/yanfaskes/faskes/' . $fid)) ?>"
                                      class="d-inline"
                                      data-confirm-title="Hapus data FKTP?"
                                      data-confirm-message="Anda akan menghapus <?= $e((string) $row['nama']) ?> beserta seluruh isian butir dan berkas lampirannya. Tindakan ini tidak dapat dibatalkan."
                                      data-confirm-label="Ya, Hapus">
                                    <?= $csrfField() ?>
                                    <input type="hidden" name="_method" value="DELETE">
                                    <button type="submit"
                                            class="smv-btn-icon is-danger"
                                            title="Hapus FKTP"
                                            aria-label="Hapus <?= $e((string) $row['nama']) ?>">
                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php require dirname(__DIR__) . '/partials/pagination.php'; ?>
    </div>
<?php endif; ?>

<!-- Modal Salin dari Tahun Lain -->
<div class="modal fade" id="mdlSalinTahun" tabindex="-1" aria-labelledby="mdlSalinTahunTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="<?= $e($url('/yanfaskes/faskes/salin-tahun')) ?>" class="modal-content" data-validate="1">
            <?= $csrfField() ?>
            <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
            <input type="hidden" name="target_tahun" value="<?= $tahun ?>">
            <div class="modal-header">
                <h2 id="mdlSalinTahunTitle" class="modal-title h5 fw-bold">
                    Salin Daftar <?= $e($jenis) ?> ke Tahun <?= $tahun ?>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Menyalin identitas master faskes (kode, nama, kab/kota, alamat, tipe, jumlah peserta, PIC) dari tahun lain ke tahun
                    <strong><?= $tahun ?></strong> dengan status awal <strong>Belum Dicek</strong> (<code>BELUM</code>).
                    Faskes dengan kode yang sudah terdaftar pada tahun <?= $tahun ?> tidak akan ditimpa.
                </p>
                <div class="mb-2">
                    <label for="selSumberTahun" class="smv-label">Pilih Tahun Sumber <span class="smv-req" aria-hidden="true">*</span></label>
                    <select id="selSumberTahun" name="sumber_tahun" class="form-select" required>
                        <option value="">-- Pilih tahun sumber --</option>
                        <?php foreach ($sourceYears as $thOpt): ?>
                            <option value="<?= (int) $thOpt ?>"><?= (int) $thOpt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="smv-btn smv-btn-ghost" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="smv-btn smv-btn-primary">
                    <i class="fa-solid fa-copy" aria-hidden="true"></i>
                    <span>Salin Data ke <?= $tahun ?></span>
                </button>
            </div>
        </form>
    </div>
</div>
