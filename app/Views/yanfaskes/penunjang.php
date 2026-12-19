<?php

declare(strict_types=1);

use App\Services\PenunjangService;

/**
 * View: Pengelolaan Faskes Penunjang (Apotek, Lab, Optik) — Mode Daftar & Halaman Detail Penuh.
 */

$mode = (string) ($mode ?? 'list');
$jenis = (string) ($jenis ?? 'APOTEK');
$tahun = (int) ($tahun ?? 2026);
$meta = is_array($meta ?? null) ? $meta : [];
$itemsMeta = is_array($meta['items'] ?? null) ? $meta['items'] : [];
$hasAlamat = !empty($meta['has_alamat']);
$hasRekred = !empty($meta['has_rekred']);
$penunjangMetaAll = is_array($penunjangMetaAll ?? null) ? $penunjangMetaAll : [];
$statusMeta = is_array($statusMeta ?? null) ? $statusMeta : [];

if ($mode === 'detail'):
    $row = is_array($row ?? null) ? $row : [];
    $pid = (int) ($row['id'] ?? 0);
    $nilai = is_array($nilai ?? null) ? $nilai : [];
    $berkasMap = is_array($berkasMap ?? null) ? $berkasMap : [];
    $kl = is_array($kl ?? null) ? $kl : [];
    $kabList = is_array($kabList ?? null) ? $kabList : [];
    $selfBackUrl = (string) ($selfBackUrl ?? ('/yanfaskes/penunjang/' . $pid));
    $listBackUrl = (string) ($listBackUrl ?? ('/yanfaskes/penunjang?jenis=' . urlencode($jenis) . '&tahun=' . $tahun));
    $maxUploadBytes = (int) ($maxUploadBytes ?? (15 * 1024 * 1024));
    $berkasBadge = PenunjangService::berkasStatusBadge($row['berkas_status'] ?? 'BELUM');
    $currentBerkasStatus = PenunjangService::normalizeBerkasStatus($row['berkas_status'] ?? 'BELUM');
    $currentRekredStatus = PenunjangService::normalizeBerkasStatus($row['rekred_berkas_status'] ?? 'BELUM');

    ob_start();
    ?>
    <div class="d-flex flex-wrap align-items-center gap-2 no-print">
        <a href="<?= $e($url($listBackUrl)) ?>" class="smv-btn smv-btn-ghost">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Daftar</span>
        </a>
        <form method="post"
              action="<?= $e($url('/yanfaskes/penunjang/' . $pid)) ?>"
              class="m-0"
              data-confirm-title="Hapus Faskes Penunjang"
              data-confirm-message="Hapus data &quot;<?= $e((string) ($row['nama_faskes'] ?? '')) ?>&quot; beserta seluruh lampiran berkasnya?"
              data-confirm-label="Ya, Hapus">
            <?= $csrfField() ?>
            <input type="hidden" name="_method" value="DELETE">
            <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
            <button type="submit" class="smv-btn smv-btn-danger-soft">
                <i class="fa-solid fa-trash" aria-hidden="true"></i>
                <span>Hapus Data</span>
            </button>
        </form>
    </div>
    <?php
    $pageActions = (string) ob_get_clean();
    ?>

    <!-- Ringkasan Kelengkapan Otomatis -->
    <div class="smv-card mb-4">
        <div class="smv-card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="smv-badge smv-badge-info"><?= $e((string) ($meta['label'] ?? $jenis)) ?></span>
                    <span class="smv-badge <?= $e((string) ($kl['badge_class'] ?? 'smv-badge-neutral')) ?>">
                        <?= $e((string) ($kl['label'] ?? 'Belum Dicek')) ?>
                    </span>
                    <span class="small text-muted"><?= $e((string) ($kl['ket'] ?? '')) ?></span>
                </div>
                <div class="small fw-bold smv-num">
                    <?= (int) ($kl['terpenuhi'] ?? 0) ?> / <?= (int) ($kl['total'] ?? count($itemsMeta)) ?> butir terpenuhi (<?= (int) ($kl['persen'] ?? 0) ?>%)
                </div>
            </div>
            <div class="smv-progress">
                <div class="smv-progress-bar <?= $e((string) ($kl['bar_class'] ?? 'is-neutral')) ?>"
                     style="width: <?= (int) ($kl['persen'] ?? 0) ?>%"></div>
            </div>
        </div>
    </div>

    <datalist id="dlKabPenunjangDetail">
        <?php foreach ($kabList as $kb): ?>
            <option value="<?= $e((string) $kb) ?>">
        <?php endforeach; ?>
    </datalist>

    <!-- Form Utama Identitas & Checklist Kelengkapan Berkas -->
    <form method="post"
          action="<?= $e($url('/yanfaskes/penunjang/' . $pid)) ?>"
          id="formDetailPenunjang"
          data-validate="1">
        <?= $csrfField() ?>
        <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
        <input type="hidden" name="tahun" value="<?= $tahun ?>">

        <div class="smv-card mb-4">
            <div class="smv-card-head">
                <div>
                    <h2>
                        <span class="smv-chip"><i class="fa-solid fa-id-card" aria-hidden="true"></i></span>
                        <span>Identitas &amp; Status Berkas <?= $e((string) ($meta['label'] ?? $jenis)) ?></span>
                    </h2>
                    <div class="small text-muted mt-1">
                        <?= $e(implode(' · ', array_filter([(string) ($row['kode_faskes'] ?? ''), (string) ($meta['label'] ?? ''), (string) ($row['kab_kota'] ?? '')]))) ?>
                    </div>
                </div>
                <span class="smv-badge <?= $e($berkasBadge['badge_class']) ?>"><?= $e($berkasBadge['label']) ?></span>
            </div>
            <div class="smv-card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label for="pjDetailStatus" class="smv-label">Status Berkas</label>
                        <select id="pjDetailStatus" name="berkas_status" class="form-select">
                            <option value="BELUM" <?= $currentBerkasStatus === 'BELUM' ? 'selected' : '' ?>>Belum Dicek</option>
                            <option value="LENGKAP" <?= $currentBerkasStatus === 'LENGKAP' ? 'selected' : '' ?>>Lengkap</option>
                            <option value="TIDAK_LENGKAP" <?= $currentBerkasStatus === 'TIDAK_LENGKAP' ? 'selected' : '' ?>>Tidak Lengkap</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="pjDetailKode" class="smv-label">Kode Faskes <span class="smv-req" aria-hidden="true">*</span></label>
                        <input id="pjDetailKode"
                               type="text"
                               name="kode_faskes"
                               class="form-control smv-mono"
                               maxlength="40"
                               required
                               value="<?= $e((string) ($row['kode_faskes'] ?? '')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="pjDetailNama" class="smv-label">Nama Faskes <span class="smv-req" aria-hidden="true">*</span></label>
                        <input id="pjDetailNama"
                               type="text"
                               name="nama_faskes"
                               class="form-control"
                               maxlength="200"
                               required
                               value="<?= $e((string) ($row['nama_faskes'] ?? '')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="pjDetailKab" class="smv-label">Kab / Kota</label>
                        <input id="pjDetailKab"
                               type="text"
                               name="kab_kota"
                               list="dlKabPenunjangDetail"
                               class="form-control"
                               maxlength="120"
                               value="<?= $e((string) ($row['kab_kota'] ?? '')) ?>">
                    </div>

                    <?php if ($hasAlamat): ?>
                        <div class="col-md-6">
                            <label for="pjDetailAlamat" class="smv-label">Alamat</label>
                            <input id="pjDetailAlamat"
                                   type="text"
                                   name="alamat"
                                   class="form-control"
                                   maxlength="255"
                                   value="<?= $e((string) ($row['alamat'] ?? '')) ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="pjDetailKecamatan" class="smv-label">Kecamatan</label>
                            <input id="pjDetailKecamatan"
                                   type="text"
                                   name="kecamatan"
                                   class="form-control"
                                   maxlength="120"
                                   value="<?= $e((string) ($row['kecamatan'] ?? '')) ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="pjDetailKelurahan" class="smv-label">Kelurahan</label>
                            <input id="pjDetailKelurahan"
                                   type="text"
                                   name="kelurahan"
                                   class="form-control"
                                   maxlength="120"
                                   value="<?= $e((string) ($row['kelurahan'] ?? '')) ?>">
                        </div>
                    <?php endif; ?>

                    <?php if ($hasRekred): ?>
                        <div class="col-md-4">
                            <label for="pjDetailSelf" class="smv-label">Self Assessment</label>
                            <input id="pjDetailSelf"
                                   type="text"
                                   name="self_assessment"
                                   class="form-control"
                                   maxlength="60"
                                   placeholder="Contoh: Ada / 85"
                                   value="<?= $e((string) ($row['self_assessment'] ?? '')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="pjDetailTglRekred" class="smv-label">Tanggal Pelaksanaan Rekredensialing</label>
                            <input id="pjDetailTglRekred"
                                   type="date"
                                   name="tgl_rekredensialing"
                                   class="form-control"
                                   value="<?= $e((string) ($row['tgl_rekredensialing'] ?? '')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="pjDetailRekredStatus" class="smv-label">Berkas Rekredensialing</label>
                            <select id="pjDetailRekredStatus" name="rekred_berkas_status" class="form-select">
                                <option value="BELUM" <?= $currentRekredStatus === 'BELUM' ? 'selected' : '' ?>>Belum Dicek</option>
                                <option value="LENGKAP" <?= $currentRekredStatus === 'LENGKAP' ? 'selected' : '' ?>>Lengkap</option>
                                <option value="TIDAK_LENGKAP" <?= $currentRekredStatus === 'TIDAK_LENGKAP' ? 'selected' : '' ?>>Tidak Lengkap</option>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="smv-card mb-3">
            <div class="smv-card-head">
                <div>
                    <h2>
                        <span class="smv-chip"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
                        <span>Checklist Kelengkapan Berkas (<?= count($itemsMeta) ?> Butir Dokumen)</span>
                    </h2>
                    <div class="small text-muted mt-1">
                        Pilih status Ada / Tidak Ada, isi tanggal dokumen bila diperlukan, dan unggah lampiran berkas (maks. 15 MB per file).
                    </div>
                </div>
            </div>
            <div class="smv-table-wrap">
                <table class="smv-table">
                    <thead>
                        <tr>
                            <th scope="col" class="text-center" style="width: 48px;">No</th>
                            <th scope="col">Uraian Kelengkapan Berkas</th>
                            <th scope="col" style="width: 165px;">Status</th>
                            <th scope="col" style="width: 160px;">Tanggal Dokumen</th>
                            <th scope="col" style="width: 190px;">Catatan</th>
                            <th scope="col" style="width: 280px;">Lampiran File</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; foreach ($itemsMeta as $itemKey => $itemInfo):
                            $cur = $nilai[$itemKey] ?? ['status' => null, 'tanggal' => null, 'catatan' => null];
                            $curStatus = strtoupper(trim((string) ($cur['status'] ?? '')));
                            $curTanggal = (string) ($cur['tanggal'] ?? '');
                            $curCatatan = (string) ($cur['catatan'] ?? '');
                            $files = $berkasMap[$itemKey] ?? [];
                            $selectCls = $curStatus === 'ADA' ? 'is-ada' : ($curStatus === 'TIDAK_ADA' ? 'is-tidak-ada' : '');
                        ?>
                            <tr>
                                <td class="text-center text-muted smv-num"><?= $no++ ?></td>
                                <td>
                                    <div class="fw-medium"><?= $e((string) ($itemInfo['label'] ?? $itemKey)) ?></div>
                                    <?php if (!empty($itemInfo['date_hint'])): ?>
                                        <div class="small text-muted mt-1">
                                            <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                                            <span>Mengisi tanggal otomatis menandai status sebagai <strong>Ada</strong>.</span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <label for="pjItemStatus_<?= $e((string) $itemKey) ?>" class="visually-hidden">
                                        Status <?= $e((string) ($itemInfo['short'] ?? $itemKey)) ?>
                                    </label>
                                    <select id="pjItemStatus_<?= $e((string) $itemKey) ?>"
                                            name="item_status[<?= $e((string) $itemKey) ?>]"
                                            class="form-select form-select-sm smv-checklist-select <?= $e($selectCls) ?>"
                                            data-pj-status-select="1">
                                        <option value="" <?= $curStatus === '' ? 'selected' : '' ?>>— Belum Diisi —</option>
                                        <option value="ADA" <?= $curStatus === 'ADA' ? 'selected' : '' ?>>Ada</option>
                                        <option value="TIDAK_ADA" <?= $curStatus === 'TIDAK_ADA' ? 'selected' : '' ?>>Tidak Ada</option>
                                    </select>
                                </td>
                                <td>
                                    <label for="pjItemTgl_<?= $e((string) $itemKey) ?>" class="visually-hidden">
                                        Tanggal <?= $e((string) ($itemInfo['short'] ?? $itemKey)) ?>
                                    </label>
                                    <input id="pjItemTgl_<?= $e((string) $itemKey) ?>"
                                           type="date"
                                           name="item_tanggal[<?= $e((string) $itemKey) ?>]"
                                           class="form-control form-control-sm"
                                           value="<?= $e($curTanggal) ?>">
                                </td>
                                <td>
                                    <label for="pjItemCatatan_<?= $e((string) $itemKey) ?>" class="visually-hidden">
                                        Catatan <?= $e((string) ($itemInfo['short'] ?? $itemKey)) ?>
                                    </label>
                                    <input id="pjItemCatatan_<?= $e((string) $itemKey) ?>"
                                           type="text"
                                           name="item_catatan[<?= $e((string) $itemKey) ?>]"
                                           class="form-control form-control-sm"
                                           maxlength="255"
                                           placeholder="Catatan opsional"
                                           value="<?= $e($curCatatan) ?>">
                                </td>
                                <td>
                                    <?php if ($files !== []): ?>
                                        <div class="d-flex flex-column gap-1 mb-2">
                                            <?php foreach ($files as $bf):
                                                $bfId = (int) ($bf['id'] ?? 0);
                                                $bfName = (string) ($bf['nama_asli'] ?? 'berkas');
                                                $bfSize = PenunjangService::formatBytes((int) ($bf['ukuran'] ?? 0));
                                            ?>
                                                <div class="smv-file-chip-row">
                                                    <div class="text-truncate" style="max-width: 165px;">
                                                        <a href="<?= $e($url('/yanfaskes/penunjang/berkas/' . $bfId . '?view=1')) ?>"
                                                           target="_blank"
                                                           rel="noopener noreferrer"
                                                           class="fw-semibold text-decoration-none"
                                                           title="<?= $e($bfName) ?>">
                                                            <?= $e($bfName) ?>
                                                        </a>
                                                        <span class="text-muted smv-num">(<?= $e($bfSize) ?>)</span>
                                                    </div>
                                                    <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                                        <a href="<?= $e($url('/yanfaskes/penunjang/berkas/' . $bfId . '?dl=1')) ?>"
                                                           class="smv-btn smv-btn-ghost smv-btn-sm py-0 px-2"
                                                           title="Unduh berkas"
                                                           aria-label="Unduh <?= $e($bfName) ?>">
                                                            <i class="fa-solid fa-download" aria-hidden="true"></i>
                                                        </a>
                                                        <button type="button"
                                                                class="smv-btn smv-btn-danger-soft smv-btn-sm py-0 px-2"
                                                                data-pj-delete-berkas="1"
                                                                data-berkas-id="<?= $bfId ?>"
                                                                data-berkas-name="<?= $e($bfName) ?>"
                                                                title="Hapus lampiran"
                                                                aria-label="Hapus <?= $e($bfName) ?>">
                                                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="small text-muted mb-2">Belum ada lampiran</div>
                                    <?php endif; ?>

                                    <button type="button"
                                            class="smv-btn smv-btn-outline smv-btn-sm w-100"
                                            data-pj-upload-btn="1"
                                            data-item-key="<?= $e((string) $itemKey) ?>"
                                            data-item-label="<?= $e((string) ($itemInfo['short'] ?? $itemKey)) ?>">
                                        <i class="fa-solid fa-upload" aria-hidden="true"></i>
                                        <span>Unggah Berkas</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="smv-sticky-savebar no-print">
            <div class="small text-muted">
                Perubahan identitas dan seluruh <?= count($itemsMeta) ?> butir checklist disimpan sekaligus.
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= $e($url($listBackUrl)) ?>" class="smv-btn smv-btn-ghost">Batal</a>
                <button type="submit" class="smv-btn smv-btn-primary">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                    <span>Simpan Perubahan</span>
                </button>
            </div>
        </div>
    </form>

    <!-- Form Terpisah Hapus Lampiran Berkas -->
    <form method="post" action="<?= $e($url('/yanfaskes/penunjang/berkas/hapus')) ?>" id="formHapusBerkasPenunjang" class="d-none">
        <?= $csrfField() ?>
        <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
        <input type="hidden" name="penunjang_id" value="<?= $pid ?>">
        <input type="hidden" name="back" value="<?= $e($selfBackUrl) ?>">
        <input type="hidden" name="berkas_id" id="hapusPenunjangBerkasId" value="">
    </form>

    <!-- Modal Unggah Lampiran Berkas (Maks. 15 MB) -->
    <div class="modal fade" id="modalUploadBerkasPenunjang" tabindex="-1" aria-labelledby="modalUploadBerkasTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post"
                  action="<?= $e($url('/yanfaskes/penunjang/berkas/upload')) ?>"
                  enctype="multipart/form-data"
                  id="formUploadBerkasPenunjang"
                  data-max-bytes="<?= $maxUploadBytes ?>"
                  class="modal-content">
                <?= $csrfField() ?>
                <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
                <input type="hidden" name="penunjang_id" value="<?= $pid ?>">
                <input type="hidden" name="back" value="<?= $e($selfBackUrl) ?>">
                <input type="hidden" name="item_key" id="uploadPenunjangItemKey" value="">
                <div class="modal-header">
                    <h3 id="modalUploadBerkasTitle" class="modal-title h6 fw-bold">
                        Unggah Lampiran: <span id="uploadPenunjangItemLabel"></span>
                    </h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label for="uploadPenunjangFile" class="smv-label">
                        Pilih Berkas Lampiran <span class="smv-req" aria-hidden="true">*</span>
                    </label>
                    <input id="uploadPenunjangFile"
                           type="file"
                           name="berkas"
                           class="form-control"
                           required
                           accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx">
                    <div class="smv-help mt-2">
                        Format yang didukung: PDF, JPG, JPEG, PNG, WEBP, DOC, DOCX, XLS, XLSX · Maksimal <strong>15 MB</strong>.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="smv-btn smv-btn-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="smv-btn smv-btn-primary">
                        <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
                        <span>Unggah Berkas</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

<?php else: ?>
    <?php
    $filters = is_array($filters ?? null) ? $filters : ['q' => '', 'kab' => '', 'kl' => '', 'status' => ''];
    $kabList = is_array($kabList ?? null) ? $kabList : [];
    $rows = is_array($rows ?? null) ? $rows : [];
    $klMap = is_array($klMap ?? null) ? $klMap : [];
    $berkasCounts = is_array($berkasCounts ?? null) ? $berkasCounts : [];
    $sourceYears = is_array($sourceYears ?? null) ? $sourceYears : [];
    $totalRows = (int) ($pagination['total'] ?? count($rows));

    ob_start();
    ?>
    <div class="d-flex flex-wrap align-items-center gap-2 no-print">
        <button type="button"
                class="smv-btn smv-btn-outline"
                data-bs-toggle="modal"
                data-bs-target="#modalSalinPenunjang">
            <i class="fa-solid fa-copy" aria-hidden="true"></i>
            <span>Salin dari Tahun Lain</span>
        </button>
        <button type="button"
                class="smv-btn smv-btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#modalTambahPenunjang">
            <i class="fa-solid fa-plus" aria-hidden="true"></i>
            <span>Tambah <?= $e((string) ($meta['label'] ?? $jenis)) ?></span>
        </button>
    </div>
    <?php
    $pageActions = (string) ob_get_clean();
    ?>

    <!-- Pemilih Sub-Jenis Penunjang: Apotek | Lab | Optik -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3 no-print">
        <nav class="smv-seg" aria-label="Pilih sub-jenis Faskes Penunjang">
            <?php foreach ($penunjangMetaAll as $jKode => $jMeta):
                $isActive = ($jenis === $jKode);
            ?>
                <a href="<?= $e($url('/yanfaskes/penunjang?jenis=' . urlencode((string) $jKode) . '&tahun=' . $tahun)) ?>"
                   class="smv-seg-link<?= $isActive ? ' is-active' : '' ?>"
                   <?= $isActive ? 'aria-current="page"' : '' ?>>
                    <?= $e((string) ($jMeta['label'] ?? $jKode)) ?>
                    <span class="ms-1 opacity-75 smv-num">(<?= count((array) ($jMeta['items'] ?? [])) ?> butir)</span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="small text-muted">
            Menampilkan data tahun <strong class="smv-num"><?= $tahun ?></strong>
        </div>
    </div>

    <!-- Filter Multi-Kriteria -->
    <form method="get" action="<?= $e($url('/yanfaskes/penunjang')) ?>" class="smv-card mb-3 no-print">
        <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
        <input type="hidden" name="tahun" value="<?= $tahun ?>">
        <div class="smv-card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label for="pjFilterSearch" class="smv-label">Pencarian</label>
                    <div class="smv-search">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input id="pjFilterSearch"
                               type="text"
                               name="q"
                               class="form-control"
                               placeholder="Cari nama, kode faskes, atau kab/kota..."
                               value="<?= $e((string) ($filters['q'] ?? '')) ?>">
                    </div>
                </div>
                <div class="col-md-2">
                    <label for="pjFilterKab" class="smv-label">Kab / Kota</label>
                    <select id="pjFilterKab" name="kab" class="form-select">
                        <option value="">Semua Kab/Kota</option>
                        <?php foreach ($kabList as $kb): ?>
                            <option value="<?= $e((string) $kb) ?>" <?= ($filters['kab'] ?? '') === $kb ? 'selected' : '' ?>>
                                <?= $e((string) $kb) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="pjFilterKl" class="smv-label">Kelengkapan Data</label>
                    <select id="pjFilterKl" name="kl" class="form-select">
                        <option value="">Semua Kelengkapan</option>
                        <?php foreach ($statusMeta as $klKode => $klDef): ?>
                            <option value="<?= $e((string) $klKode) ?>" <?= ($filters['kl'] ?? '') === $klKode ? 'selected' : '' ?>>
                                <?= $e((string) ($klDef['label'] ?? $klKode)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="pjFilterStatus" class="smv-label">Status Berkas</label>
                    <div class="d-flex gap-2">
                        <select id="pjFilterStatus" name="status" class="form-select">
                            <option value="">Semua Status</option>
                            <option value="LENGKAP" <?= ($filters['status'] ?? '') === 'LENGKAP' ? 'selected' : '' ?>>Lengkap</option>
                            <option value="TIDAK_LENGKAP" <?= ($filters['status'] ?? '') === 'TIDAK_LENGKAP' ? 'selected' : '' ?>>Tidak Lengkap</option>
                            <option value="BELUM" <?= ($filters['status'] ?? '') === 'BELUM' ? 'selected' : '' ?>>Belum Dicek</option>
                        </select>
                        <button type="submit" class="smv-btn smv-btn-primary">Cari</button>
                        <?php if (($filters['q'] ?? '') !== '' || ($filters['kab'] ?? '') !== '' || ($filters['kl'] ?? '') !== '' || ($filters['status'] ?? '') !== ''): ?>
                            <a href="<?= $e($url('/yanfaskes/penunjang?jenis=' . urlencode($jenis) . '&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-ghost">Reset</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <!-- Tabel Daftar Faskes Penunjang -->
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-prescription-bottle-medical" aria-hidden="true"></i></span>
                <span>Daftar <?= $e((string) ($meta['label'] ?? $jenis)) ?></span>
            </h2>
            <span class="small text-muted smv-num"><strong><?= $totalRows ?></strong> <?= $e((string) ($meta['label'] ?? $jenis)) ?> ditemukan</span>
        </div>

        <?php if ($rows === []): ?>
            <div class="smv-card-body">
                <div class="smv-empty">
                    <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                    <h3 class="h6 fw-bold mb-1">Belum Ada Data <?= $e((string) ($meta['label'] ?? $jenis)) ?></h3>
                    <p class="mb-3">
                        Tidak ada data <?= $e((string) ($meta['label'] ?? $jenis)) ?> pada tahun <?= $tahun ?> yang sesuai filter saat ini.
                    </p>
                    <div class="d-flex justify-content-center flex-wrap gap-2">
                        <button type="button"
                                class="smv-btn smv-btn-primary smv-btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#modalTambahPenunjang">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            <span>Tambah <?= $e((string) ($meta['label'] ?? $jenis)) ?></span>
                        </button>
                        <?php if (($filters['q'] ?? '') !== '' || ($filters['kab'] ?? '') !== '' || ($filters['kl'] ?? '') !== '' || ($filters['status'] ?? '') !== ''): ?>
                            <a href="<?= $e($url('/yanfaskes/penunjang?jenis=' . urlencode($jenis) . '&tahun=' . $tahun)) ?>"
                               class="smv-btn smv-btn-ghost smv-btn-sm">
                                Reset Filter
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="smv-table-wrap">
                <table class="smv-table">
                    <thead>
                        <tr>
                            <th scope="col">Faskes</th>
                            <th scope="col">Kab / Kota</th>
                            <?php if ($hasAlamat): ?>
                                <th scope="col">Lokasi</th>
                            <?php elseif ($hasRekred): ?>
                                <th scope="col">Rekredensialing</th>
                            <?php endif; ?>
                            <th scope="col">Status Berkas</th>
                            <th scope="col">Kelengkapan Data</th>
                            <th scope="col" class="text-center">Lampiran</th>
                            <th scope="col" class="text-end no-print">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $pid = (int) ($r['id'] ?? 0);
                            $klRow = $klMap[$pid] ?? ['status' => 'BELUM_DICEK', 'label' => 'Belum Dicek', 'badge_class' => 'smv-badge-neutral', 'bar_class' => 'is-belum-dicek', 'terpenuhi' => 0, 'total' => count($itemsMeta), 'persen' => 0];
                            $berkasBadge = PenunjangService::berkasStatusBadge($r['berkas_status'] ?? 'BELUM');
                            $fileCnt = (int) ($berkasCounts[$pid] ?? 0);
                        ?>
                            <tr>
                                <td style="min-width: 210px;">
                                    <div class="fw-semibold"><?= $e((string) ($r['nama_faskes'] ?? '')) ?></div>
                                    <div class="small text-muted smv-mono"><?= $e((string) ($r['kode_faskes'] ?? '')) ?></div>
                                </td>
                                <td class="text-nowrap">
                                    <?= $e((string) (($r['kab_kota'] ?? '') !== '' ? $r['kab_kota'] : '—')) ?>
                                </td>
                                <?php if ($hasAlamat): ?>
                                    <td style="min-width: 200px;">
                                        <div class="small"><?= $e((string) (($r['alamat'] ?? '') !== '' ? $r['alamat'] : '—')) ?></div>
                                        <?php if (!empty($r['kecamatan']) || !empty($r['kelurahan'])): ?>
                                            <div class="small text-muted">
                                                <?= $e(implode(' · ', array_filter([(string) ($r['kecamatan'] ?? ''), (string) ($r['kelurahan'] ?? '')]))) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                <?php elseif ($hasRekred): ?>
                                    <?php
                                    $tglRek = PenunjangService::formatTanggal($r['tgl_rekredensialing'] ?? null);
                                    $rekStatus = PenunjangService::normalizeBerkasStatus($r['rekred_berkas_status'] ?? 'BELUM');
                                    $rekBadge = PenunjangService::berkasStatusBadge($rekStatus);
                                    ?>
                                    <td class="text-nowrap">
                                        <div class="small smv-num"><?= $tglRek !== '' ? $e($tglRek) : '<span class="text-muted">—</span>' ?></div>
                                        <?php if ($rekStatus !== 'BELUM'): ?>
                                            <div class="mt-1">
                                                <span class="smv-badge <?= $e($rekBadge['badge_class']) ?>"><?= $e($rekBadge['label']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($r['self_assessment'])): ?>
                                            <div class="small text-muted mt-1">SA: <?= $e((string) $r['self_assessment']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <span class="smv-badge <?= $e($berkasBadge['badge_class']) ?>"><?= $e($berkasBadge['label']) ?></span>
                                </td>
                                <td style="min-width: 195px;">
                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                        <span class="smv-badge <?= $e((string) ($klRow['badge_class'] ?? 'smv-badge-neutral')) ?>">
                                            <?= $e((string) ($klRow['label'] ?? 'Belum Dicek')) ?>
                                        </span>
                                        <span class="small fw-semibold smv-num">
                                            <?= (int) ($klRow['terpenuhi'] ?? 0) ?>/<?= (int) ($klRow['total'] ?? count($itemsMeta)) ?>
                                            (<?= (int) ($klRow['persen'] ?? 0) ?>%)
                                        </span>
                                    </div>
                                    <div class="smv-progress">
                                        <div class="smv-progress-bar <?= $e((string) ($klRow['bar_class'] ?? 'is-belum-dicek')) ?>"
                                             style="width: <?= (int) ($klRow['persen'] ?? 0) ?>%"></div>
                                    </div>
                                </td>
                                <td class="text-center text-nowrap">
                                    <?php if ($fileCnt > 0): ?>
                                        <span class="smv-badge smv-badge-info smv-num"><?= $fileCnt ?> file</span>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap no-print">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="<?= $e($url('/yanfaskes/penunjang/' . $pid)) ?>"
                                           class="smv-btn smv-btn-primary smv-btn-sm">
                                            <i class="fa-solid fa-clipboard-check" aria-hidden="true"></i>
                                            <span>Checklist</span>
                                        </a>
                                        <form method="post"
                                              action="<?= $e($url('/yanfaskes/penunjang/' . $pid)) ?>"
                                              class="m-0"
                                              data-confirm-title="Hapus Faskes Penunjang"
                                              data-confirm-message="Hapus data &quot;<?= $e((string) ($r['nama_faskes'] ?? '')) ?>&quot; beserta seluruh lampiran berkasnya?"
                                              data-confirm-label="Ya, Hapus">
                                            <?= $csrfField() ?>
                                            <input type="hidden" name="_method" value="DELETE">
                                            <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
                                            <button type="submit"
                                                    class="smv-btn-icon is-danger"
                                                    title="Hapus <?= $e((string) ($r['nama_faskes'] ?? '')) ?>"
                                                    aria-label="Hapus <?= $e((string) ($r['nama_faskes'] ?? '')) ?>">
                                                <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php require dirname(__DIR__) . '/partials/pagination.php'; ?>
        <?php endif; ?>
    </div>

    <datalist id="dlKabPenunjang">
        <?php foreach ($kabList as $kb): ?>
            <option value="<?= $e((string) $kb) ?>">
        <?php endforeach; ?>
    </datalist>

    <!-- Modal Salin dari Tahun Lain -->
    <div class="modal fade" id="modalSalinPenunjang" tabindex="-1" aria-labelledby="modalSalinPenunjangTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="<?= $e($url('/yanfaskes/penunjang/salin-tahun')) ?>" class="modal-content">
                <?= $csrfField() ?>
                <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
                <input type="hidden" name="tahun" value="<?= $tahun ?>">
                <div class="modal-header">
                    <h3 id="modalSalinPenunjangTitle" class="modal-title h6 fw-bold">
                        Salin Daftar <?= $e((string) ($meta['label'] ?? $jenis)) ?> ke Tahun <?= $tahun ?>
                    </h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">
                        Menyalin identitas master <?= $e((string) ($meta['label'] ?? $jenis)) ?> dari tahun sumber ke tahun
                        <strong class="smv-num"><?= $tahun ?></strong> dengan status awal <strong>Belum Dicek</strong>.
                        Kode faskes yang sudah ada di tahun <?= $tahun ?> tidak akan ditimpa.
                    </p>
                    <label for="selSumberTahunPj" class="smv-label">
                        Pilih Tahun Sumber <span class="smv-req" aria-hidden="true">*</span>
                    </label>
                    <select id="selSumberTahunPj" name="sumber_tahun" class="form-select" required>
                        <?php foreach ($sourceYears as $yrOpt): ?>
                            <option value="<?= (int) $yrOpt ?>" <?= (int) $yrOpt === ($tahun - 1) ? 'selected' : '' ?>>
                                <?= (int) $yrOpt ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="smv-btn smv-btn-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="smv-btn smv-btn-primary">
                        <i class="fa-solid fa-copy" aria-hidden="true"></i>
                        <span>Salin Data</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Tambah Faskes Penunjang Baru -->
    <div class="modal fade" id="modalTambahPenunjang" tabindex="-1" aria-labelledby="modalTambahPenunjangTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form method="post" action="<?= $e($url('/yanfaskes/penunjang')) ?>" class="modal-content" data-validate="1">
                <?= $csrfField() ?>
                <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
                <input type="hidden" name="tahun" value="<?= $tahun ?>">
                <div class="modal-header">
                    <h3 id="modalTambahPenunjangTitle" class="modal-title h6 fw-bold">
                        Tambah <?= $e((string) ($meta['label'] ?? $jenis)) ?> Baru (<?= $tahun ?>)
                    </h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="pjAddKode" class="smv-label">Kode Faskes <span class="smv-req" aria-hidden="true">*</span></label>
                            <input id="pjAddKode"
                                   type="text"
                                   name="kode_faskes"
                                   class="form-control smv-mono"
                                   maxlength="40"
                                   required
                                   placeholder="Contoh: 0342A099">
                        </div>
                        <div class="col-md-8">
                            <label for="pjAddNama" class="smv-label">Nama Faskes <span class="smv-req" aria-hidden="true">*</span></label>
                            <input id="pjAddNama"
                                   type="text"
                                   name="nama_faskes"
                                   class="form-control"
                                   maxlength="200"
                                   required
                                   placeholder="Nama <?= $e((string) ($meta['label'] ?? $jenis)) ?>">
                        </div>
                        <div class="col-md-6">
                            <label for="pjAddKab" class="smv-label">Kab / Kota</label>
                            <input id="pjAddKab"
                                   type="text"
                                   name="kab_kota"
                                   list="dlKabPenunjang"
                                   class="form-control"
                                   maxlength="120"
                                   placeholder="Pilih atau ketik Kab/Kota">
                        </div>
                        <div class="col-md-6">
                            <label for="pjAddStatus" class="smv-label">Status Berkas</label>
                            <select id="pjAddStatus" name="berkas_status" class="form-select">
                                <option value="BELUM" selected>Belum Dicek</option>
                                <option value="LENGKAP">Lengkap</option>
                                <option value="TIDAK_LENGKAP">Tidak Lengkap</option>
                            </select>
                        </div>

                        <?php if ($hasAlamat): ?>
                            <div class="col-12">
                                <label for="pjAddAlamat" class="smv-label">Alamat</label>
                                <input id="pjAddAlamat" type="text" name="alamat" class="form-control" maxlength="255">
                            </div>
                            <div class="col-md-6">
                                <label for="pjAddKecamatan" class="smv-label">Kecamatan</label>
                                <input id="pjAddKecamatan" type="text" name="kecamatan" class="form-control" maxlength="120">
                            </div>
                            <div class="col-md-6">
                                <label for="pjAddKelurahan" class="smv-label">Kelurahan</label>
                                <input id="pjAddKelurahan" type="text" name="kelurahan" class="form-control" maxlength="120">
                            </div>
                        <?php endif; ?>

                        <?php if ($hasRekred): ?>
                            <div class="col-md-4">
                                <label for="pjAddSelf" class="smv-label">Self Assessment</label>
                                <input id="pjAddSelf" type="text" name="self_assessment" class="form-control" maxlength="60" placeholder="Contoh: Ada / 85">
                            </div>
                            <div class="col-md-4">
                                <label for="pjAddTglRekred" class="smv-label">Tgl Pelaksanaan Rekredensialing</label>
                                <input id="pjAddTglRekred" type="date" name="tgl_rekredensialing" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label for="pjAddRekredStatus" class="smv-label">Berkas Rekredensialing</label>
                                <select id="pjAddRekredStatus" name="rekred_berkas_status" class="form-select">
                                    <option value="BELUM" selected>Belum Dicek</option>
                                    <option value="LENGKAP">Lengkap</option>
                                    <option value="TIDAK_LENGKAP">Tidak Lengkap</option>
                                </select>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="smv-btn smv-btn-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="after" value="list" class="smv-btn smv-btn-outline">Simpan</button>
                    <button type="submit" name="after" value="detail" class="smv-btn smv-btn-primary">Simpan &amp; Buka Checklist</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
