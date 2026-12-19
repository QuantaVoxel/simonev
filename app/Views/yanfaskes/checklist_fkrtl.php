<?php

declare(strict_types=1);

/**
 * View: Halaman Penuh Checklist FKRTL (Bagian A-E + Layanan Tambahan + Profil Tim + Unggah Berkas 15 MB).
 */

$faskes = is_array($faskes ?? null) ? $faskes : [];
$faskesId = (int) ($faskes['id'] ?? 0);
$tahun = (int) ($tahun ?? 2026);
$profil = is_array($profil ?? null) ? $profil : [];
$groupedItems = is_array($groupedItems ?? null) ? $groupedItems : [];
$activeServices = is_array($activeServices ?? null) ? $activeServices : ['A' => true];
$summaryByBagian = is_array($summaryByBagian ?? null) ? $summaryByBagian : [];
$totals = is_array($totals ?? null) ? $totals : ['ada' => 0, 'tidak' => 0, 'kosong' => 0, 'total' => 0];
$klStatus = is_array($klStatus ?? null) ? $klStatus : [];
$fkrtlBagian = is_array($fkrtlBagian ?? null) ? $fkrtlBagian : [];
$berkasMap = is_array($berkasMap ?? null) ? $berkasMap : [];
$berkasStatusMeta = is_array($berkasStatusMeta ?? null) ? $berkasStatusMeta : [];
$uploadMaxBytes = (int) ($uploadMaxBytes ?? 15728640);
$inlineExtensions = is_array($inlineExtensions ?? null) ? $inlineExtensions : ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

$berkasConfig = [
    'faskesId' => $faskesId,
    'jenis' => 'FKRTL',
    'uploadUrl' => $url('/yanfaskes/berkas/upload'),
    'showUrlBase' => $url('/yanfaskes/berkas/'),
    'deleteUrlBase' => $url('/yanfaskes/berkas/'),
    'maxBytes' => $uploadMaxBytes,
    'inlineExtensions' => $inlineExtensions,
];

$judulResmi = [
    'A' => 'DOKUMEN PERSYARATAN UTAMA',
    'B' => 'DOKUMEN PERSYARATAN TAMBAHAN BAGI RUMAH SAKIT YANG MENYELENGGARAKAN PELAYANAN HEMODIALISA',
    'C' => 'DOKUMEN PERSYARATAN TAMBAHAN UNTUK RUMAH SAKIT YANG MENYELENGGARAKAN PELAYANAN LABORATORIUM KATETERISASI / CATHLAB',
    'D' => 'DOKUMEN PERSYARATAN TAMBAHAN UNTUK RUMAH SAKIT YANG MENYELENGGARAKAN PELAYANAN KEMOTERAPI',
    'E' => 'DOKUMEN PERSYARATAN TAMBAHAN UNTUK RUMAH SAKIT YANG MENYELENGGARAKAN PELAYANAN RADIOTERAPI',
];

$stBerkas = (string) ($faskes['status_berkas'] ?? 'BELUM');
$stMeta = $berkasStatusMeta[$stBerkas] ?? ['label' => $stBerkas, 'badge_class' => 'smv-badge-neutral'];

ob_start();
?>
<a href="<?= $e($url('/yanfaskes/daftar?jenis=FKRTL&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-ghost smv-btn-sm">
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

<?php if ($groupedItems === []): ?>
    <div class="smv-alert smv-alert-warning" role="alert">
        <div class="smv-alert-body">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            <span>Master butir checklist FKRTL belum tersedia. Jalankan seeder inti terlebih dahulu.</span>
        </div>
    </div>
<?php endif; ?>

<!-- Kartu Ringkasan Rumah Sakit & Skor Kelengkapan -->
<div class="smv-card">
    <div class="smv-card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-1"><?= $e((string) ($faskes['nama'] ?? '')) ?></h2>
                <div class="small text-muted mb-2">
                    <span class="smv-mono"><?= $e((string) ($faskes['kode'] ?? '')) ?></span>
                    <?php if (!empty($faskes['tipe'])): ?> · <?= $e((string) $faskes['tipe']) ?><?php endif; ?>
                    <?php if (!empty($faskes['kab_kota'])): ?> · <?= $e((string) $faskes['kab_kota']) ?><?php endif; ?>
                    · <span class="smv-badge <?= $e((string) $stMeta['badge_class']) ?>"><?= $e((string) $stMeta['label']) ?></span>
                </div>
                <div class="d-flex flex-wrap gap-2 small">
                    <span class="smv-badge smv-badge-success smv-num">Ada: <?= (int) $totals['ada'] ?></span>
                    <span class="smv-badge smv-badge-danger smv-num">Tidak Ada: <?= (int) $totals['tidak'] ?></span>
                    <span class="smv-badge smv-badge-neutral smv-num">Belum diisi: <?= (int) $totals['kosong'] ?></span>
                    <span class="text-muted smv-num align-self-center">dari <?= (int) $totals['total'] ?> butir layanan aktif</span>
                </div>
            </div>
            <div class="text-end">
                <div class="small text-muted fw-semibold mb-1">Kelengkapan Checklist</div>
                <div class="d-flex align-items-center justify-content-end gap-2 mb-1">
                    <span class="smv-badge <?= $e((string) ($klStatus['badge_class'] ?? 'smv-badge-neutral')) ?>">
                        <?= $e((string) ($klStatus['label'] ?? 'Belum Dicek')) ?>
                    </span>
                    <span class="fs-4 fw-bold smv-num"><?= (int) ($klStatus['persen'] ?? 0) ?>%</span>
                </div>
                <div class="small text-muted"><?= $e((string) ($klStatus['ket'] ?? '')) ?></div>
            </div>
        </div>
        <div class="smv-progress">
            <div class="smv-progress-bar <?= $e((string) ($klStatus['bar_class'] ?? 'is-neutral')) ?>"
                 style="width: <?= (int) ($klStatus['persen'] ?? 0) ?>%"></div>
        </div>
    </div>
</div>

<form method="post" action="<?= $e($url('/yanfaskes/faskes/' . $faskesId . '/checklist')) ?>">
    <?= $csrfField() ?>

    <!-- Profil Tim & Skor Kepatuhan FKRTL (rk_fkrtl_profil) -->
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-users-line" aria-hidden="true"></i></span>
                <span>Profil Tim &amp; Skor Kepatuhan FKRTL</span>
            </h2>
            <span class="small text-muted">
                <?php if (!empty($faskes['pengiriman'])): ?>Berkas: <?= $e((string) $faskes['pengiriman']) ?> · <?php endif; ?>
                <?php if (!empty($faskes['pic'])): ?>PIC: <?= $e((string) $faskes['pic']) ?><?php endif; ?>
            </span>
        </div>
        <div class="smv-card-body">
            <div class="row g-3">
                <div class="col-md-2">
                    <label for="clSkorKepatuhan" class="smv-label">Skor Kepatuhan (0–100)</label>
                    <input id="clSkorKepatuhan"
                           name="skor_kepatuhan"
                           type="text"
                           inputmode="decimal"
                           class="form-control form-control-sm smv-num"
                           value="<?= $e((string) ($profil['skor_kepatuhan'] ?? '')) ?>"
                           placeholder="mis. 88,5">
                </div>
                <div class="col-md-2">
                    <label for="clTglJadwal" class="smv-label">Tgl Jadwal</label>
                    <input id="clTglJadwal"
                           name="tgl_jadwal"
                           type="date"
                           class="form-control form-control-sm"
                           value="<?= $e((string) ($profil['tgl_jadwal'] ?? '')) ?>">
                </div>
                <div class="col-md-2">
                    <label for="clWaktuJadwal" class="smv-label">Waktu Jadwal</label>
                    <input id="clWaktuJadwal"
                           name="waktu_jadwal"
                           type="text"
                           maxlength="40"
                           class="form-control form-control-sm"
                           value="<?= $e((string) ($profil['waktu_jadwal'] ?? '')) ?>"
                           placeholder="09.00 - 12.00">
                </div>
                <div class="col-md-2">
                    <label for="clTimKetua" class="smv-label">Ketua Tim</label>
                    <input id="clTimKetua"
                           name="tim_ketua"
                           type="text"
                           maxlength="60"
                           class="form-control form-control-sm"
                           value="<?= $e((string) ($profil['tim_ketua'] ?? '')) ?>">
                </div>
                <div class="col-md-2">
                    <label for="clTimTelp" class="smv-label">Telepon Tim</label>
                    <input id="clTimTelp"
                           name="tim_telp"
                           type="text"
                           maxlength="30"
                           class="form-control form-control-sm"
                           value="<?= $e((string) ($profil['tim_telp'] ?? '')) ?>">
                </div>
                <div class="col-md-2">
                    <label for="clTimAnggota" class="smv-label">Anggota Tim</label>
                    <input id="clTimAnggota"
                           name="tim_anggota"
                           type="text"
                           maxlength="200"
                           class="form-control form-control-sm"
                           value="<?= $e((string) ($profil['tim_anggota'] ?? '')) ?>"
                           placeholder="Pisahkan koma">
                </div>
            </div>
        </div>
    </div>

    <!-- Tabel Checklist Bagian A s.d. E -->
    <?php foreach ($fkrtlBagian as $bKode => $bInfo):
        $rowsBagian = $groupedItems[$bKode] ?? [];
        if ($rowsBagian === []) {
            continue;
        }
        $isActive = !empty($activeServices[$bKode]);
        $s = $summaryByBagian[$bKode] ?? ['ada' => 0, 'tidak' => 0, 'kosong' => 0, 'total' => 0];
        $pendek = (string) ($bInfo[0] ?? $bKode);
        $panjang = (string) ($bInfo[1] ?? $pendek);
    ?>
        <div class="smv-card">
            <div class="smv-card-head smv-fkrtl-band">
                <div>
                    <h3 class="h6 fw-bold mb-1">
                        <?= $e((string) $bKode) ?>. <?= $e($judulResmi[$bKode] ?? strtoupper($panjang)) ?>
                    </h3>
                    <?php if ($bKode !== 'A'): ?>
                        <div class="form-check mb-0 no-print">
                            <input class="form-check-input"
                                   type="checkbox"
                                   name="layanan[]"
                                   value="<?= $e((string) $bKode) ?>"
                                   id="layanan-<?= $e((string) $bKode) ?>"
                                   <?= $isActive ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="layanan-<?= $e((string) $bKode) ?>">
                                Rumah sakit ini menyelenggarakan layanan <strong><?= $e(strtolower($pendek)) ?></strong> (butir ikut dihitung ke skor kelengkapan)
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="d-flex gap-1 text-nowrap">
                    <?php if ($isActive): ?>
                        <span class="smv-badge smv-badge-success smv-num">Ada <?= (int) $s['ada'] ?></span>
                        <span class="smv-badge smv-badge-danger smv-num">Tidak <?= (int) $s['tidak'] ?></span>
                        <span class="smv-badge smv-badge-neutral smv-num">Kosong <?= (int) $s['kosong'] ?></span>
                    <?php else: ?>
                        <span class="smv-badge smv-badge-neutral">Tidak Diselenggarakan</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="smv-table-wrap">
                <table class="smv-table smv-fkrtl-table">
                    <colgroup>
                        <col>
                        <col style="width: 170px;">
                        <col class="no-print" style="width: 280px;">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Dokumen Persyaratan</th>
                            <th scope="col" class="text-center">Ada / Tidak Ada</th>
                            <th scope="col" class="text-center no-print">Berkas Lampiran</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $subLast = null;
                        $grupLast = null;
                        foreach ($rowsBagian as $it):
                            $sub = (string) ($it['sub'] ?? '');
                            $grup = (string) ($it['grup'] ?? '');
                            if ($sub !== '' && $sub !== $subLast):
                                $subLast = $sub;
                                $grupLast = null;
                        ?>
                            <tr class="smv-fkrtl-sub">
                                <td colspan="3">
                                    <?= $sub === 'I'
                                        ? 'I. PERSYARATAN ADMINISTRASI' . ($bKode === 'A' ? '' : ' MUTLAK')
                                        : 'II. PERSYARATAN TEKNIS' ?>
                                </td>
                            </tr>
                        <?php endif;
                            if ($grup !== '' && $grup !== $grupLast):
                                $grupLast = $grup;
                        ?>
                            <tr class="smv-fkrtl-grup">
                                <td colspan="3"><?= $e($grup) ?></td>
                            </tr>
                        <?php endif;
                            $itemId = (int) $it['id'];
                            $level = max(1, (int) ($it['level'] ?? 1));
                            $padStyle = 'padding-left:' . (($level - 1) * 1.5) . 'rem';
                            $noTampil = (string) ($it['nomor_tampil'] ?? '');
                            $teks = (string) ($it['teks_bersih'] ?? $it['teks'] ?? '');
                            $tipe = (string) ($it['tipe'] ?? 'INPUT');
                            $nilai = (string) ($it['nilai'] ?? '');
                        ?>
                            <?php if ($tipe === 'INPUT'): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex gap-2" style="<?= $e($padStyle) ?>">
                                            <?php if ($noTampil !== ''): ?>
                                                <span class="smv-fkrtl-no"><?= $e($noTampil) ?></span>
                                            <?php endif; ?>
                                            <label for="fkrtl-item-<?= $itemId ?>" class="mb-0"><?= $e($teks) ?></label>
                                        </div>
                                    </td>
                                    <td>
                                        <select id="fkrtl-item-<?= $itemId ?>"
                                                name="item[<?= $itemId ?>]"
                                                class="form-select form-select-sm smv-cl-select">
                                            <option value="">—</option>
                                            <option value="ADA" <?= $nilai === 'ADA' ? 'selected' : '' ?>>Ada</option>
                                            <option value="TIDAK" <?= $nilai === 'TIDAK' ? 'selected' : '' ?>>Tidak Ada</option>
                                        </select>
                                    </td>
                                    <td class="no-print">
                                        <?php
                                        $berkasItemId = $itemId;
                                        $berkasFiles = $berkasMap[$itemId] ?? [];
                                        require __DIR__ . '/_berkas_box.php';
                                        ?>
                                    </td>
                                </tr>
                            <?php elseif ($tipe === 'JUDUL'): ?>
                                <tr>
                                    <td colspan="3">
                                        <div class="d-flex gap-2 fw-semibold" style="<?= $e($padStyle) ?>">
                                            <?php if ($noTampil !== ''): ?>
                                                <span class="smv-fkrtl-no"><?= $e($noTampil) ?></span>
                                            <?php endif; ?>
                                            <span><?= $e($teks) ?></span>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <tr>
                                    <td colspan="3">
                                        <div class="small fst-italic text-muted" style="<?= $e($padStyle) ?>">
                                            <?= $e((string) ($it['teks'] ?? '')) ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>

    <!-- Catatan & Ketentuan Soft Copy -->
    <div class="smv-card">
        <div class="smv-card-body">
            <div class="small text-muted mb-3">
                <strong>Catatan Ketentuan Berkas:</strong>
                <ol class="mb-0 mt-1">
                    <li>Setiap file diberi nama secara berurutan sesuai daftar di atas (dipisahkan per folder, misal FOLDER Persyaratan Mutlak dan FOLDER Persyaratan Teknis).</li>
                    <li>Lampiran SIP dokter dan SIK tenaga kesehatan diurutkan sesuai list yang dibuat oleh rumah sakit.</li>
                    <li>Untuk foto (JPEG/JPG) dan video, pastikan sudah diberi nama agar mudah disesuaikan dengan berkas pendukung.</li>
                </ol>
            </div>
            <label for="clCatatanRekred" class="smv-label">Catatan Hasil Rekredensialing</label>
            <textarea id="clCatatanRekred"
                      name="catatan_rekred"
                      rows="4"
                      maxlength="2000"
                      class="form-control"
                      placeholder="1. ..."><?= $e((string) ($faskes['catatan_rekred'] ?? '')) ?></textarea>
        </div>
    </div>

    <div class="smv-sticky-bar no-print">
        <a href="<?= $e($url('/yanfaskes/faskes/' . $faskesId . '/edit')) ?>" class="smv-btn smv-btn-outline me-auto">
            <i class="fa-solid fa-pen" aria-hidden="true"></i>
            <span>Ubah Identitas</span>
        </a>
        <button type="button" class="smv-btn smv-btn-ghost" data-smv-print="1">Cetak</button>
        <a href="<?= $e($url('/yanfaskes/daftar?jenis=FKRTL&tahun=' . $tahun)) ?>" class="smv-btn smv-btn-ghost">Batal</a>
        <button type="submit" class="smv-btn smv-btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
            <span>Simpan Perubahan</span>
        </button>
    </div>
</form>
