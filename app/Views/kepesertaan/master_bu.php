<?php

declare(strict_types=1);

/**
 * View: Master Data Badan Usaha & Sub Unit (GET /kepesertaan/badan-usaha).
 * Variabel: $items, $totalAll, $search, $pagination.
 */

$totalFiltered = (int) ($pagination['total'] ?? 0);
$page = max(1, (int) ($pagination['page'] ?? 1));
$perPage = max(1, (int) ($pagination['perPage'] ?? 25));
$startNo = (($page - 1) * $perPage) + 1;
$csrfValue = $csrfToken();
?>

<div id="buMasterRoot"
     class="smv-card"
     data-base-url="<?= $e($url('/kepesertaan/badan-usaha')) ?>"
     data-csrf="<?= $e($csrfValue) ?>">
    <div class="smv-card-head">
        <h2>
            <span class="smv-chip"><i class="fa-solid fa-building" aria-hidden="true"></i></span>
            <span>Master Database Badan Usaha</span>
            <span id="buTotalBadge" class="smv-badge smv-badge-success smv-num"><?= $totalFiltered ?> data</span>
        </h2>

        <form method="get"
              action="<?= $e($url('/kepesertaan/badan-usaha')) ?>"
              id="buSearchForm"
              class="d-flex align-items-center gap-2 flex-wrap">
            <div class="smv-search">
                <label for="buSearchInput" class="visually-hidden">Cari Badan Usaha atau Sub Unit</label>
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    id="buSearchInput"
                    name="q"
                    type="search"
                    class="form-control form-control-sm"
                    placeholder="Cari nama BU, NIB, NPWP, pimpinan, kontak, alamat, atau sub unit..."
                    value="<?= $e($search ?? '') ?>"
                    aria-label="Cari Badan Usaha atau Sub Unit"
                >
            </div>
            <button type="submit" class="smv-btn smv-btn-outline smv-btn-sm">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <span>Cari</span>
            </button>
            <a id="buResetSearchBtn"
               href="<?= $e($url('/kepesertaan/badan-usaha')) ?>"
               class="smv-btn smv-btn-ghost smv-btn-sm<?= ($search ?? '') === '' ? ' d-none' : '' ?>">
                Reset
            </a>
        </form>
    </div>

    <div class="smv-table-wrap">
        <table class="smv-table" id="buMasterTable">
            <thead>
                <tr>
                    <th class="smv-col-num">No</th>
                    <th style="min-width: 220px;">Nama Perusahaan</th>
                    <th style="min-width: 160px;">Nama Pimpinan</th>
                    <th style="min-width: 210px;">Kontak</th>
                    <th style="min-width: 240px;">Alamat Perusahaan</th>
                    <th class="text-center" style="min-width: 140px;">Sub Unit</th>
                    <th class="text-end" style="width: 110px;">Aksi</th>
                </tr>
            </thead>
            <tbody id="buTableBody">
                <?php if (!empty($items)): ?>
                    <?php $no = $startNo; ?>
                    <?php foreach ($items as $row): ?>
                        <?php
                        $idBu = (int) ($row['id_bu'] ?? 0);
                        $namaBu = (string) ($row['nama_badan_usaha'] ?? '');
                        $nib = (string) ($row['nib'] ?? '');
                        $npwpFmt = (string) ($row['npwp_formatted'] ?? '');
                        $subs = is_array($row['sub_units'] ?? null) ? $row['sub_units'] : [];
                        $subCount = count($subs);
                        ?>
                        <tr data-bu-row="<?= $idBu ?>">
                            <td class="smv-col-num"><?= $no++ ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= $e($namaBu) ?></div>
                                <?php if ($nib !== ''): ?>
                                    <div class="small text-muted smv-mono">NIB: <?= $e($nib) ?></div>
                                <?php endif; ?>
                                <?php if ($npwpFmt !== ''): ?>
                                    <div class="small text-muted smv-mono">NPWP: <?= $e($npwpFmt) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($row['nama_pimpinan'] ?? '') ?></td>
                            <td>
                                <div>
                                    <i class="fa-solid fa-phone text-muted me-1" aria-hidden="true"></i>
                                    <span class="smv-num"><?= $e($row['no_hp'] ?? '') ?></span>
                                </div>
                                <div class="small text-muted">
                                    <i class="fa-regular fa-envelope me-1" aria-hidden="true"></i>
                                    <span><?= $e($row['email'] ?? '') ?></span>
                                </div>
                            </td>
                            <td class="text-muted"><?= $e($row['alamat'] ?? '') ?></td>
                            <td class="text-center">
                                <?php if ($subCount > 0): ?>
                                    <button
                                        type="button"
                                        class="smv-btn smv-btn-ghost smv-btn-sm"
                                        data-toggle-sub="<?= $idBu ?>"
                                        aria-expanded="false"
                                        aria-controls="sub-row-<?= $idBu ?>"
                                    >
                                        <i class="fa-solid fa-sitemap" aria-hidden="true"></i>
                                        <span class="smv-num"><?= $subCount ?> sub unit</span>
                                        <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    <a href="<?= $e($url('/kepesertaan/badan-usaha/' . $idBu . '/edit')) ?>"
                                       class="smv-btn-icon is-edit"
                                       title="Edit perusahaan"
                                       aria-label="Edit <?= $e($namaBu) ?>">
                                        <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                    </a>
                                    <form method="post"
                                          action="<?= $e($url('/kepesertaan/badan-usaha/' . $idBu)) ?>"
                                          class="d-inline"
                                          data-confirm-title="Hapus Data Perusahaan?"
                                          data-confirm-message="Anda akan menghapus <?= $e($namaBu) ?> beserta <?= $subCount > 0 ? $subCount . ' sub unitnya' : 'seluruh datanya' ?> dari Master Badan Usaha. Tindakan ini tidak dapat dibatalkan."
                                          data-confirm-label="Ya, Hapus"
                                          data-confirm-variant="danger">
                                        <?= $csrfField() ?>
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button type="submit"
                                                class="smv-btn-icon is-danger"
                                                title="Hapus perusahaan"
                                                aria-label="Hapus <?= $e($namaBu) ?>">
                                            <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php if ($subCount > 0): ?>
                            <tr id="sub-row-<?= $idBu ?>" class="smv-sub-row" hidden>
                                <td></td>
                                <td colspan="6" style="background: var(--color-surface-alt);">
                                    <div class="fw-semibold mb-2 small">
                                        <i class="fa-solid fa-sitemap me-2 text-muted" aria-hidden="true"></i>
                                        <span>Daftar Sub Unit dari <?= $e($namaBu) ?></span>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="smv-table bg-white border rounded mb-0">
                                            <thead>
                                                <tr>
                                                    <th class="smv-col-num">No</th>
                                                    <th>Nama Perusahaan / Sub Unit</th>
                                                    <th>Kabupaten / Kota</th>
                                                    <th>Alamat</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($subs as $idx => $sb): ?>
                                                    <tr>
                                                        <td class="smv-col-num"><?= $idx + 1 ?></td>
                                                        <td class="fw-semibold"><?= $e($sb['nama_sub_unit'] ?? '') ?></td>
                                                        <td><?= $e(($sb['kabupaten_kota'] ?? '') !== '' ? $sb['kabupaten_kota'] : '-') ?></td>
                                                        <td class="text-muted"><?= $e(($sb['alamat'] ?? '') !== '' ? $sb['alamat'] : '-') ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php elseif ((int) ($totalAll ?? 0) === 0): ?>
                    <tr>
                        <td colspan="7">
                            <div class="smv-empty">
                                <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                <p class="fw-semibold mb-2">Belum ada data perusahaan.</p>
                                <p class="small mb-3">Tambahkan perusahaan pertama untuk mulai mengelola Master Badan Usaha &amp; Sub Unit.</p>
                                <a href="<?= $e($url('/kepesertaan/badan-usaha/tambah')) ?>" class="smv-btn smv-btn-primary smv-btn-sm">
                                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                    <span>Tambah Perusahaan</span>
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <td colspan="7">
                            <div class="smv-empty">
                                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                <p class="fw-semibold mb-2">Tidak ada data yang cocok dengan filter saat ini.</p>
                                <a href="<?= $e($url('/kepesertaan/badan-usaha')) ?>" class="smv-btn smv-btn-outline smv-btn-sm">
                                    Reset Filter
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div id="buPaginationWrap">
        <?php require dirname(__DIR__) . '/partials/pagination.php'; ?>
    </div>
</div>
