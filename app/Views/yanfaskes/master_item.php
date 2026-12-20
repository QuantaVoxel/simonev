<?php

declare(strict_types=1);

/**
 * View: Pengelola Master Butir Pemeriksaan FKTP (rk_item) & Toggle Wajib.
 */

$groupedItems = is_array($groupedItems ?? null) ? $groupedItems : [];
$totalFiltered = (int) ($totalFiltered ?? 0);
$kelompokFilter = (string) ($kelompokFilter ?? '');
$search = (string) ($search ?? '');
$wajibFilter = (string) ($wajibFilter ?? '');
$kelompokOrder = is_array($kelompokOrder ?? null) ? $kelompokOrder : ['DOKUMEN', 'USG', 'ALAT', 'OBAT', 'KOMITMEN'];
$kelompokLabels = is_array($kelompokLabels ?? null) ? $kelompokLabels : [];
$summary = is_array($summary ?? null) ? $summary : ['total' => 0, 'wajib' => 0, 'opsional' => 0, 'per_kelompok' => []];
$requiredCount = (int) ($requiredCount ?? 0);
$hasActiveFilter = $kelompokFilter !== '' || $search !== '' || $wajibFilter !== '';

$masterConfig = [
    'toggleUrlBase' => $url('/yanfaskes/master-item/'),
    'labelUrlBase' => $url('/yanfaskes/master-item/'),
];

ob_start();
?>
<a href="<?= $e($url('/yanfaskes')) ?>" class="smv-btn smv-btn-ghost smv-btn-sm">
    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
    <span>Dashboard Yanfaskes</span>
</a>
<a href="<?= $e($url('/yanfaskes/daftar?jenis=FKTP')) ?>" class="smv-btn smv-btn-outline smv-btn-sm">
    <i class="fa-solid fa-clinic-medical" aria-hidden="true"></i>
    <span>Daftar FKTP</span>
</a>
<?php
$pageActions = (string) ob_get_clean();
?>

<script type="application/json" id="smvMasterItemConfig"><?= $js($masterConfig) ?></script>

<!-- Ringkasan Statistik Master Butir -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="smv-card h-100">
            <div class="smv-card-body">
                <div class="small text-muted fw-semibold mb-1">Total Master Butir</div>
                <div class="fs-3 fw-bold smv-num" id="smvMasterTotalAll"><?= (int) ($summary['total'] ?? 0) ?></div>
                <div class="small text-muted">Struktur tetap 105 kolom CSV</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="smv-card h-100">
            <div class="smv-card-body">
                <div class="small text-muted fw-semibold mb-1">Status Wajib</div>
                <div class="fs-3 fw-bold text-success smv-num" id="smvMasterTotalWajib"><?= (int) ($summary['wajib'] ?? 0) ?></div>
                <div class="small text-muted">Butir bertanda wajib = 1</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="smv-card h-100">
            <div class="smv-card-body">
                <div class="small text-muted fw-semibold mb-1">Status Opsional</div>
                <div class="fs-3 fw-bold text-secondary smv-num" id="smvMasterTotalOpsional"><?= (int) ($summary['opsional'] ?? 0) ?></div>
                <div class="small text-muted">Dikecualikan dari skor wajib</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="smv-card h-100 border-start border-4 border-success">
            <div class="smv-card-body">
                <div class="small text-muted fw-semibold mb-1">Syarat Aktif Kelengkapan FKTP</div>
                <div class="fs-3 fw-bold smv-num" id="smvMasterRequiredCount"><?= $requiredCount ?></div>
                <div class="small text-muted">Dihitung otomatis di Dashboard &amp; Rekap</div>
            </div>
        </div>
    </div>
</div>

<!-- Catatan Dampak & Kompatibilitas CSV -->
<div class="smv-alert is-info mb-4" role="note">
    <div class="smv-alert-body">
        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
        <div>
            <strong>Dampak Pengaturan:</strong>
            Mengubah status <strong>Wajib / Opsional</strong> langsung memperbarui perhitungan kelengkapan otomatis FKTP pada Dashboard, Rekapitulasi, dan Daftar FKTP.
            Menyunting <strong>Label Tampilan</strong> hanya mengubah nama tampilan di layar dan tetap mempertahankan <code>kolom_no</code> serta <code>header_asli</code> untuk kompatibilitas Export/Import CSV 105 kolom.
        </div>
    </div>
</div>

<!-- Filter & Pencarian -->
<div class="smv-card mb-4">
    <div class="smv-card-body">
        <form method="get" action="<?= $e($url('/yanfaskes/master-item')) ?>" class="row g-3 align-items-end">
            <div class="col-md-5">
                <label for="filterMasterQ" class="smv-label">Cari Label, Header Asli, atau Nomor Kolom</label>
                <input id="filterMasterQ"
                       type="search"
                       name="q"
                       value="<?= $e($search) ?>"
                       class="form-control"
                       placeholder="Contoh: SIP, Izin Operasional, Propranolol, atau 103...">
            </div>
            <div class="col-md-3">
                <label for="filterMasterKelompok" class="smv-label">Kelompok</label>
                <select id="filterMasterKelompok" name="kelompok" class="form-select">
                    <option value="">Semua Kelompok</option>
                    <?php foreach ($kelompokOrder as $kel): ?>
                        <?php $kelLabel = (string) ($kelompokLabels[$kel] ?? $kel); ?>
                        <option value="<?= $e($kel) ?>" <?= $kelompokFilter === $kel ? 'selected' : '' ?>>
                            <?= $e($kel . ' — ' . $kelLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="filterMasterWajib" class="smv-label">Status Wajib</label>
                <select id="filterMasterWajib" name="wajib" class="form-select">
                    <option value="">Semua Status</option>
                    <option value="1" <?= $wajibFilter === '1' ? 'selected' : '' ?>>Wajib (1)</option>
                    <option value="0" <?= $wajibFilter === '0' ? 'selected' : '' ?>>Opsional (0)</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="smv-btn smv-btn-primary w-100">
                    <i class="fa-solid fa-filter" aria-hidden="true"></i>
                    <span>Filter</span>
                </button>
                <?php if ($hasActiveFilter): ?>
                    <a href="<?= $e($url('/yanfaskes/master-item')) ?>"
                       class="smv-btn smv-btn-ghost"
                       title="Reset filter"
                       aria-label="Reset filter">
                        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php if ($groupedItems === []): ?>
    <div class="smv-card">
        <div class="smv-card-body text-center py-5">
            <div class="fs-2 text-muted mb-2"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></div>
            <h2 class="h6 fw-bold">Tidak ada butir pemeriksaan yang cocok</h2>
            <p class="small text-muted mb-3">Coba ubah kata kunci pencarian atau reset filter kelompok/status.</p>
            <a href="<?= $e($url('/yanfaskes/master-item')) ?>" class="smv-btn smv-btn-outline smv-btn-sm">
                Tampilkan Semua Butir
            </a>
        </div>
    </div>
<?php else: ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="small text-muted">
            Menampilkan <strong class="smv-num"><?= $totalFiltered ?></strong> butir pemeriksaan
            <?php if ($hasActiveFilter): ?> (terfilter)<?php endif; ?>.
        </div>
    </div>

    <?php foreach ($groupedItems as $kel => $rows): ?>
        <?php $kelTitle = (string) ($kelompokLabels[$kel] ?? $kel); ?>
        <div class="smv-card mb-4" data-master-group="<?= $e($kel) ?>">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-list-check"></i></span>
                    <span><?= $e($kelTitle) ?></span>
                    <span class="smv-badge smv-badge-neutral"><?= $e($kel) ?></span>
                </h2>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <?php if ($kel === 'USG'): ?>
                        <span class="smv-badge smv-badge-warning">Non-syarat kelengkapan otomatis</span>
                    <?php endif; ?>
                    <span class="smv-badge smv-badge-info smv-num"><?= count($rows) ?> butir</span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 90px;">Kolom</th>
                            <th>Label Tampilan &amp; Header CSV Asli</th>
                            <th style="width: 210px;">Status Kelengkapan</th>
                            <th class="text-end" style="width: 140px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $item): ?>
                            <?php
                            $itemId = (int) $item['id'];
                            $kolomNo = (int) $item['kolom_no'];
                            $isWajib = ((int) $item['wajib']) === 1;
                            $eligibleSyarat = !empty($item['eligible_syarat']);
                            $namaTampil = (string) ($item['nama_bersih'] !== '' ? $item['nama_bersih'] : $item['nama']);
                            $headerAsli = (string) ($item['header_asli'] ?? '');
                            $switchId = 'wajibSwitch_' . $itemId;
                            ?>
                            <tr data-master-row="<?= $itemId ?>">
                                <td class="smv-num smv-mono fw-semibold text-muted">#<?= $kolomNo ?></td>
                                <td>
                                    <div class="fw-semibold" data-master-label-text><?= $e($namaTampil) ?></div>
                                    <?php if (!$eligibleSyarat): ?>
                                        <span class="smv-badge smv-badge-neutral mt-1">
                                            Non-syarat skor otomatis
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($headerAsli !== '' && $headerAsli !== (string) $item['nama']): ?>
                                        <div class="small text-muted mt-1">
                                            Header CSV asli: <code><?= $e($headerAsli) ?></code>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="form-check form-switch d-flex align-items-center gap-2 mb-0">
                                        <input class="form-check-input"
                                               type="checkbox"
                                               role="switch"
                                               id="<?= $e($switchId) ?>"
                                               data-master-toggle-wajib="1"
                                               data-item-id="<?= $itemId ?>"
                                               data-kolom-no="<?= $kolomNo ?>"
                                               data-item-name="<?= $e($namaTampil) ?>"
                                               data-eligible="<?= $eligibleSyarat ? '1' : '0' ?>"
                                               <?= $isWajib ? 'checked' : '' ?>>
                                        <label class="form-check-label small fw-semibold" for="<?= $e($switchId) ?>">
                                            <span data-master-wajib-badge
                                                  class="smv-badge <?= $isWajib ? 'smv-badge-success' : 'smv-badge-neutral' ?>">
                                                <?= $isWajib ? 'Wajib (1)' : 'Opsional (0)' ?>
                                            </span>
                                        </label>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <button type="button"
                                            class="smv-btn smv-btn-outline smv-btn-sm"
                                            data-master-edit-label="1"
                                            data-item-id="<?= $itemId ?>"
                                            data-kolom-no="<?= $kolomNo ?>"
                                            data-item-nama="<?= $e((string) $item['nama']) ?>"
                                            data-header-asli="<?= $e($headerAsli) ?>">
                                        <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                        <span>Ubah Label</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<!-- Modal Ubah Label Tampilan Butir -->
<div class="modal fade"
     id="smvMasterLabelModal"
     tabindex="-1"
     aria-labelledby="smvMasterLabelModalTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="smvMasterLabelForm" method="post" action="<?= $e($url('/yanfaskes/master-item/0/label')) ?>">
                <?= $csrfField() ?>
                <input type="hidden" id="smvMasterLabelItemId" name="id" value="">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 fw-bold" id="smvMasterLabelModalTitle">Ubah Label Tampilan Butir</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <div class="small text-muted">
                            Nomor Kolom CSV: <strong class="smv-mono smv-num" id="smvMasterLabelKolom">#-</strong>
                        </div>
                        <div class="small text-muted mt-1" id="smvMasterLabelHeaderWrap">
                            Header CSV asli (tetap dipertahankan): <code id="smvMasterLabelHeader">-</code>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label for="smvMasterLabelInput" class="smv-label">Label Tampilan</label>
                        <input id="smvMasterLabelInput"
                               type="text"
                               name="nama"
                               class="form-control"
                               maxlength="255"
                               required>
                        <div class="form-text">
                            Maksimal 255 karakter. Perubahan ini tidak mengubah struktur kolom maupun header ekspor CSV 105 kolom.
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="smv-btn smv-btn-ghost smv-btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" id="smvMasterLabelSubmit" class="smv-btn smv-btn-primary smv-btn-sm">
                        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                        <span>Simpan Label</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
