<?php

declare(strict_types=1);

/**
 * View: Halaman Penuh Detail FKTP (5 Kelompok + Indikator Wajib + Unggah Berkas 15 MB).
 */

$faskes = is_array($faskes ?? null) ? $faskes : [];
$faskesId = (int) ($faskes['id'] ?? 0);
$tahun = (int) ($tahun ?? 2026);
$klStatus = is_array($klStatus ?? null) ? $klStatus : [];
$groupedItems = is_array($groupedItems ?? null) ? $groupedItems : [];
$kelompokLabels = is_array($kelompokLabels ?? null) ? $kelompokLabels : [];
$berkasMap = is_array($berkasMap ?? null) ? $berkasMap : [];
$berkasStatusMeta = is_array($berkasStatusMeta ?? null) ? $berkasStatusMeta : [];
$uploadMaxBytes = (int) ($uploadMaxBytes ?? 15728640);
$inlineExtensions = is_array($inlineExtensions ?? null) ? $inlineExtensions : ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

$berkasConfig = [
    'faskesId' => $faskesId,
    'jenis' => 'FKTP',
    'uploadUrl' => $url('/yanfaskes/berkas/upload'),
    'showUrlBase' => $url('/yanfaskes/berkas/'),
    'deleteUrlBase' => $url('/yanfaskes/berkas/'),
    'maxBytes' => $uploadMaxBytes,
    'inlineExtensions' => $inlineExtensions,
];

$stBerkas = (string) ($faskes['status_berkas'] ?? 'BELUM');
$stMeta = $berkasStatusMeta[$stBerkas] ?? ['label' => $stBerkas, 'badge_class' => 'smv-badge-neutral'];

ob_start();
?>
<a href="<?= $e($url('/yanfaskes/daftar?jenis=FKTP&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-ghost smv-btn-sm">
    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
    <span>Kembali ke Daftar</span>
</a>
<a href="<?= $e($url('/yanfaskes/faskes/' . $faskesId . '/edit')) ?>" class="smv-btn smv-btn-outline smv-btn-sm">
    <i class="fa-solid fa-pen" aria-hidden="true"></i>
    <span>Ubah Identitas</span>
</a>
<button type="button" class="smv-btn smv-btn-ghost smv-btn-sm" data-smv-print="1">
    <i class="fa-solid fa-print" aria-hidden="true"></i>
    <span>Cetak</span>
</button>
<?php
$pageActions = (string) ob_get_clean();
?>

<script type="application/json" id="smvBerkasConfig"><?= $js($berkasConfig) ?></script>
<input type="file"
       id="smvBerkasPicker"
       class="d-none"
       aria-label="Pilih berkas untuk diunggah"
       accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx">

<!-- Kartu Skor Kelengkapan FKTP -->
<div class="smv-card">
    <div class="smv-card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-2">
            <div>
                <div class="small text-muted fw-semibold mb-1">Status Kelengkapan Data Otomatis (Butir Wajib = 1)</div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="smv-badge <?= $e((string) ($klStatus['badge_class'] ?? 'smv-badge-neutral')) ?>">
                        <?= $e((string) ($klStatus['label'] ?? 'Belum Dicek')) ?>
                    </span>
                    <span class="small text-muted"><?= $e((string) ($klStatus['ket'] ?? '')) ?></span>
                </div>
            </div>
            <div class="text-end">
                <div class="fs-3 fw-bold smv-num"><?= (int) ($klStatus['persen'] ?? 0) ?>%</div>
                <div class="small text-muted smv-num">
                    Terpenuhi <?= (int) ($klStatus['terpenuhi'] ?? 0) ?> / <?= (int) ($klStatus['total'] ?? 0) ?> syarat wajib
                </div>
            </div>
        </div>
        <div class="smv-progress">
            <div class="smv-progress-bar <?= $e((string) ($klStatus['bar_class'] ?? 'is-neutral')) ?>"
                 style="width: <?= (int) ($klStatus['persen'] ?? 0) ?>%"></div>
        </div>
    </div>
</div>

<form method="post" action="<?= $e($url('/yanfaskes/faskes/' . $faskesId . '/detail')) ?>">
    <?= $csrfField() ?>

    <!-- Identitas Ringkas & Catatan Rekredensialing -->
    <div class="smv-card">
        <div class="smv-card-head">
            <div>
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-clinic-medical" aria-hidden="true"></i></span>
                    <span><?= $e((string) ($faskes['nama'] ?? '')) ?></span>
                </h2>
                <div class="small text-muted mt-1">
                    <span class="smv-mono"><?= $e((string) ($faskes['kode'] ?? '')) ?></span>
                    <?php if (!empty($faskes['tipe'])): ?> · <?= $e((string) $faskes['tipe']) ?><?php endif; ?>
                    <?php if (!empty($faskes['kecamatan']) || !empty($faskes['kab_kota'])): ?>
                        · <?= $e(implode(', ', array_filter([(string) ($faskes['kecamatan'] ?? ''), (string) ($faskes['kab_kota'] ?? '')]))) ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="smv-badge smv-badge-info">FKTP <?= $tahun ?></span>
                <span class="smv-badge <?= $e((string) $stMeta['badge_class']) ?>"><?= $e((string) $stMeta['label']) ?></span>
            </div>
        </div>
        <div class="smv-card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label for="detStatusBerkas" class="smv-label">Status Berkas</label>
                    <select id="detStatusBerkas" name="status_berkas" class="form-select">
                        <?php foreach (['BELUM' => 'Belum Dicek', 'LENGKAP' => 'Lengkap', 'TIDAK LENGKAP' => 'Tidak Lengkap'] as $stVal => $stLbl): ?>
                            <option value="<?= $e($stVal) ?>" <?= $stBerkas === $stVal ? 'selected' : '' ?>><?= $e($stLbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="detPengiriman" class="smv-label">Pengiriman Berkas</label>
                    <input id="detPengiriman"
                           name="pengiriman"
                           type="text"
                           maxlength="60"
                           class="form-control"
                           value="<?= $e((string) ($faskes['pengiriman'] ?? '')) ?>"
                           placeholder="mis. Sudah Mengirim">
                </div>
                <div class="col-md-3">
                    <label for="detJadwal" class="smv-label">Jadwal Rekredensialing</label>
                    <input id="detJadwal"
                           name="jadwal"
                           type="text"
                           maxlength="60"
                           class="form-control"
                           value="<?= $e((string) ($faskes['jadwal'] ?? '')) ?>">
                </div>
                <div class="col-md-3">
                    <label for="detPic" class="smv-label">PIC</label>
                    <input id="detPic"
                           name="pic"
                           type="text"
                           maxlength="100"
                           class="form-control"
                           value="<?= $e((string) ($faskes['pic'] ?? '')) ?>">
                </div>
                <div class="col-md-3">
                    <label for="detPeserta" class="smv-label">Jumlah Peserta</label>
                    <input id="detPeserta"
                           name="jumlah_peserta"
                           type="text"
                           inputmode="numeric"
                           class="form-control smv-num"
                           value="<?= $e((string) ($faskes['jumlah_peserta'] ?? '')) ?>">
                </div>
                <div class="col-md-9">
                    <label for="detAlamat" class="smv-label">Alamat</label>
                    <input id="detAlamat"
                           name="alamat"
                           type="text"
                           maxlength="255"
                           class="form-control"
                           value="<?= $e((string) ($faskes['alamat'] ?? '')) ?>">
                </div>
                <div class="col-12">
                    <label for="detCatatan" class="smv-label">Catatan Hasil Rekredensialing</label>
                    <textarea id="detCatatan"
                              name="catatan_rekred"
                              rows="3"
                              maxlength="2000"
                              class="form-control"
                              placeholder="1. ..."><?= $e((string) ($faskes['catatan_rekred'] ?? '')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <!-- 5 Accordion Kelompok Butir FKTP -->
    <div class="accordion mb-4" id="accFktp">
        <?php $accNo = 0; foreach ($kelompokLabels as $kelompok => $labelKelompok):
            $list = $groupedItems[$kelompok] ?? [];
            if ($list === []) {
                continue;
            }
            $accNo++;
            $wajibCount = 0;
            foreach ($list as $it) {
                if ((int) ($it['wajib'] ?? 1) === 1 && $kelompok !== 'USG') {
                    $wajibCount++;
                }
            }
        ?>
            <div class="accordion-item">
                <h2 class="accordion-header" id="heading-<?= $e($kelompok) ?>">
                    <button class="accordion-button<?= $accNo > 1 ? ' collapsed' : '' ?>"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#collapse-<?= $e($kelompok) ?>"
                            aria-expanded="<?= $accNo === 1 ? 'true' : 'false' ?>"
                            aria-controls="collapse-<?= $e($kelompok) ?>">
                        <span class="fw-bold me-2"><?= $e($labelKelompok) ?></span>
                        <span class="smv-badge smv-badge-neutral smv-num me-2"><?= count($list) ?> butir</span>
                        <?php if ($kelompok === 'USG'): ?>
                            <span class="smv-badge smv-badge-info">Informasi (Non-syarat)</span>
                        <?php elseif ($wajibCount < count($list)): ?>
                            <span class="smv-badge smv-badge-info smv-num"><?= $wajibCount ?> wajib</span>
                        <?php endif; ?>
                    </button>
                </h2>
                <div id="collapse-<?= $e($kelompok) ?>"
                     class="accordion-collapse collapse<?= $accNo === 1 ? ' show' : '' ?>"
                     aria-labelledby="heading-<?= $e($kelompok) ?>">
                    <div class="accordion-body">
                        <div class="row g-3">
                            <?php foreach ($list as $it):
                                $itemId = (int) $it['id'];
                                $inputType = (string) ($it['input_type'] ?? 'teks');
                                $nilai = trim((string) ($it['nilai'] ?? ''));
                                $lower = strtolower($nilai);
                                $isWajib = (int) ($it['wajib'] ?? 1) === 1 && $kelompok !== 'USG';
                                $fieldId = 'fktp-item-' . $itemId;
                            ?>
                                <div class="col-md-6 col-xl-4">
                                    <div class="smv-fktp-item-card h-100">
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <label for="<?= $e($fieldId) ?>" class="small fw-semibold mb-0">
                                                <?= $e((string) ($it['nama_bersih'] ?? $it['nama'])) ?>
                                            </label>
                                            <?php if ($isWajib): ?>
                                                <span class="smv-badge smv-badge-success smv-badge-xs flex-shrink-0" title="Butir wajib dihitung ke skor kelengkapan">Wajib</span>
                                            <?php else: ?>
                                                <span class="smv-badge smv-badge-neutral smv-badge-xs flex-shrink-0" title="Tidak dihitung ke skor wajib">Opsional</span>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($inputType === 'ada'): ?>
                                            <select id="<?= $e($fieldId) ?>" name="item[<?= $itemId ?>]" class="form-select form-select-sm smv-cl-select">
                                                <option value="">— Belum diisi —</option>
                                                <option value="ADA" <?= $nilai === 'ADA' ? 'selected' : '' ?>>Ada</option>
                                                <option value="TIDAK" <?= $nilai === 'TIDAK' ? 'selected' : '' ?>>Tidak Ada</option>
                                            </select>
                                        <?php elseif ($inputType === 'pilih'):
                                            $sel = $nilai === '' ? '' : (in_array($lower, ['1', 'ada', 'a'], true) ? '1' : (in_array($lower, ['0', 'tidak ada', 'tidak'], true) ? '0' : '__lain'));
                                        ?>
                                            <select id="<?= $e($fieldId) ?>" name="item[<?= $itemId ?>]" class="form-select form-select-sm smv-cl-select smv-cl-pil">
                                                <option value="">— Belum diisi —</option>
                                                <option value="1" <?= $sel === '1' ? 'selected' : '' ?>>Ada</option>
                                                <option value="0" <?= $sel === '0' ? 'selected' : '' ?>>Tidak Ada</option>
                                                <option value="__lain" <?= $sel === '__lain' ? 'selected' : '' ?>>Lainnya (tanggal / keterangan)</option>
                                            </select>
                                            <input type="text"
                                                   name="item_lain[<?= $itemId ?>]"
                                                   maxlength="255"
                                                   class="form-control form-control-sm mt-2 smv-cl-lain<?= $sel === '__lain' ? '' : ' d-none' ?>"
                                                   value="<?= $sel === '__lain' ? $e($nilai) : '' ?>"
                                                   placeholder="Isi tanggal atau keterangan..."
                                                   aria-label="Keterangan <?= $e((string) ($it['nama_bersih'] ?? $it['nama'])) ?>">
                                        <?php else: ?>
                                            <input id="<?= $e($fieldId) ?>"
                                                   type="text"
                                                   name="item[<?= $itemId ?>]"
                                                   maxlength="255"
                                                   class="form-control form-control-sm"
                                                   value="<?= $e($nilai) ?>"
                                                   placeholder="angka / tanggal / keterangan">
                                        <?php endif; ?>

                                        <?php if ($kelompok === 'DOKUMEN'): ?>
                                            <div class="mt-2 no-print">
                                                <?php
                                                $berkasItemId = $itemId;
                                                $berkasFiles = $berkasMap[$itemId] ?? [];
                                                require __DIR__ . '/_berkas_box.php';
                                                ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="smv-sticky-bar no-print">
        <a href="<?= $e($url('/yanfaskes/daftar?jenis=FKTP&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-ghost">Kembali</a>
        <button type="submit" class="smv-btn smv-btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
            <span>Simpan Perubahan</span>
        </button>
    </div>
</form>
