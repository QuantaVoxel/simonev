<?php

declare(strict_types=1);

/**
 * View: Form Tambah / Ubah Identitas Faskes FKTP & FKRTL.
 */

$mode = (string) ($mode ?? 'create');
$faskesId = (int) ($faskesId ?? 0);
$jenis = (string) ($jenis ?? 'FKTP');
$tahun = (int) ($tahun ?? 2026);
$form = is_array($form ?? null) ? $form : [];
$profil = is_array($profil ?? null) ? $profil : [];
$kabs = is_array($kabs ?? null) ? $kabs : [];
$tipes = is_array($tipes ?? null) ? $tipes : [];
$cancelUrl = (string) ($cancelUrl ?? '/yanfaskes/daftar?jenis=' . $jenis);
$formError = $formError ?? null;
$fieldErrors = is_array($fieldErrors ?? null) ? $fieldErrors : [];

$actionUrl = $mode === 'edit'
    ? '/yanfaskes/faskes/' . $faskesId
    : '/yanfaskes/faskes';
?>

<?php if ($formError !== null && $formError !== ''): ?>
    <div class="smv-alert smv-alert-danger" role="alert">
        <div class="smv-alert-body">
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <span><?= $e($formError) ?></span>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= $e($url($actionUrl)) ?>" data-validate="1">
    <?= $csrfField() ?>
    <?php if ($mode === 'create'): ?>
        <input type="hidden" name="jenis" value="<?= $e($jenis) ?>">
        <input type="hidden" name="tahun" value="<?= $tahun ?>">
    <?php endif; ?>

    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-hospital-user" aria-hidden="true"></i></span>
                <span>Identitas Dasar <?= $e($jenis) ?> (Periode <?= $tahun ?>)</span>
            </h2>
            <span class="smv-badge smv-badge-info"><?= $e($jenis) ?></span>
        </div>
        <div class="smv-card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label for="fKode" class="smv-label">Kode Faskes <span class="smv-req" aria-hidden="true">*</span></label>
                    <input id="fKode"
                           name="kode"
                           type="text"
                           maxlength="20"
                           required
                           class="form-control smv-mono<?= isset($fieldErrors['kode']) ? ' is-invalid' : '' ?>"
                           value="<?= $e((string) ($form['kode'] ?? '')) ?>"
                           placeholder="Cth: 01980001">
                    <?php if (isset($fieldErrors['kode'])): ?>
                        <div class="smv-field-error" data-server-error="1"><?= $e($fieldErrors['kode']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-9">
                    <label for="fNama" class="smv-label">Nama Faskes <span class="smv-req" aria-hidden="true">*</span></label>
                    <input id="fNama"
                           name="nama"
                           type="text"
                           maxlength="150"
                           required
                           class="form-control<?= isset($fieldErrors['nama']) ? ' is-invalid' : '' ?>"
                           value="<?= $e((string) ($form['nama'] ?? '')) ?>"
                           placeholder="Nama lengkap fasilitas kesehatan">
                    <?php if (isset($fieldErrors['nama'])): ?>
                        <div class="smv-field-error" data-server-error="1"><?= $e($fieldErrors['nama']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4">
                    <label for="fKabKota" class="smv-label">Kab/Kota</label>
                    <input id="fKabKota"
                           name="kab_kota"
                           type="text"
                           maxlength="60"
                           list="dl-kab"
                           class="form-control"
                           value="<?= $e((string) ($form['kab_kota'] ?? '')) ?>">
                    <datalist id="dl-kab">
                        <?php foreach ($kabs as $kOpt): ?>
                            <option value="<?= $e((string) $kOpt) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <div class="col-md-4">
                    <label for="fKecamatan" class="smv-label">Kecamatan</label>
                    <input id="fKecamatan"
                           name="kecamatan"
                           type="text"
                           maxlength="60"
                           class="form-control"
                           value="<?= $e((string) ($form['kecamatan'] ?? '')) ?>">
                </div>

                <div class="col-md-4">
                    <label for="fKelurahan" class="smv-label">Kelurahan</label>
                    <input id="fKelurahan"
                           name="kelurahan"
                           type="text"
                           maxlength="60"
                           class="form-control"
                           value="<?= $e((string) ($form['kelurahan'] ?? '')) ?>">
                </div>

                <div class="col-md-8">
                    <label for="fAlamat" class="smv-label">Alamat</label>
                    <input id="fAlamat"
                           name="alamat"
                           type="text"
                           maxlength="255"
                           class="form-control"
                           value="<?= $e((string) ($form['alamat'] ?? '')) ?>">
                </div>

                <div class="col-md-4">
                    <label for="fTipe" class="smv-label">Tipe Faskes</label>
                    <input id="fTipe"
                           name="tipe"
                           type="text"
                           maxlength="40"
                           list="dl-tipe"
                           class="form-control"
                           value="<?= $e((string) ($form['tipe'] ?? '')) ?>">
                    <datalist id="dl-tipe">
                        <?php foreach ($tipes as $tOpt): ?>
                            <option value="<?= $e((string) $tOpt) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <div class="col-md-3">
                    <label for="fJumlahPeserta" class="smv-label">Jumlah Peserta</label>
                    <input id="fJumlahPeserta"
                           name="jumlah_peserta"
                           type="text"
                           inputmode="numeric"
                           class="form-control smv-num"
                           value="<?= $e((string) ($form['jumlah_peserta'] ?? '')) ?>">
                </div>

                <div class="col-md-3">
                    <label for="fStatusBerkas" class="smv-label">Status Berkas</label>
                    <select id="fStatusBerkas" name="status_berkas" class="form-select">
                        <?php foreach (['BELUM' => 'Belum Dicek', 'LENGKAP' => 'Lengkap', 'TIDAK LENGKAP' => 'Tidak Lengkap'] as $stVal => $stLabel): ?>
                            <option value="<?= $e($stVal) ?>" <?= ($form['status_berkas'] ?? 'BELUM') === $stVal ? 'selected' : '' ?>>
                                <?= $e($stLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label for="fPengiriman" class="smv-label">Pengiriman Berkas</label>
                    <input id="fPengiriman"
                           name="pengiriman"
                           type="text"
                           maxlength="60"
                           class="form-control"
                           value="<?= $e((string) ($form['pengiriman'] ?? '')) ?>"
                           placeholder="mis. Sudah Mengirim">
                </div>

                <div class="col-md-3">
                    <label for="fJadwal" class="smv-label">Jadwal</label>
                    <input id="fJadwal"
                           name="jadwal"
                           type="text"
                           maxlength="60"
                           class="form-control"
                           value="<?= $e((string) ($form['jadwal'] ?? '')) ?>"
                           placeholder="mis. 26/10/2026 09.00">
                </div>

                <div class="col-md-6">
                    <label for="fPic" class="smv-label">PIC</label>
                    <input id="fPic"
                           name="pic"
                           type="text"
                           maxlength="100"
                           class="form-control"
                           value="<?= $e((string) ($form['pic'] ?? '')) ?>">
                </div>

                <div class="col-12">
                    <label for="fCatatanRekred" class="smv-label">Catatan Hasil Rekredensialing</label>
                    <textarea id="fCatatanRekred"
                              name="catatan_rekred"
                              rows="4"
                              maxlength="2000"
                              class="form-control"><?= $e((string) ($form['catatan_rekred'] ?? '')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <?php if ($jenis === 'FKRTL'): ?>
        <div class="smv-card">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-users-line" aria-hidden="true"></i></span>
                    <span>Profil Tim &amp; Skor Kepatuhan FKRTL</span>
                </h2>
                <span class="small text-muted">Disimpan ke <code>rk_fkrtl_profil</code></span>
            </div>
            <div class="smv-card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label for="fSkorKepatuhan" class="smv-label">Skor Kepatuhan (0–100)</label>
                        <input id="fSkorKepatuhan"
                               name="skor_kepatuhan"
                               type="text"
                               inputmode="decimal"
                               class="form-control smv-num<?= isset($fieldErrors['skor_kepatuhan']) ? ' is-invalid' : '' ?>"
                               value="<?= $e((string) ($profil['skor_kepatuhan'] ?? '')) ?>"
                               placeholder="mis. 88,5">
                        <?php if (isset($fieldErrors['skor_kepatuhan'])): ?>
                            <div class="smv-field-error" data-server-error="1"><?= $e($fieldErrors['skor_kepatuhan']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-3">
                        <label for="fTglJadwal" class="smv-label">Tanggal Jadwal Visitasi</label>
                        <input id="fTglJadwal"
                               name="tgl_jadwal"
                               type="date"
                               class="form-control<?= isset($fieldErrors['tgl_jadwal']) ? ' is-invalid' : '' ?>"
                               value="<?= $e((string) ($profil['tgl_jadwal'] ?? '')) ?>">
                        <?php if (isset($fieldErrors['tgl_jadwal'])): ?>
                            <div class="smv-field-error" data-server-error="1"><?= $e($fieldErrors['tgl_jadwal']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-3">
                        <label for="fWaktuJadwal" class="smv-label">Waktu Jadwal</label>
                        <input id="fWaktuJadwal"
                               name="waktu_jadwal"
                               type="text"
                               maxlength="40"
                               class="form-control"
                               value="<?= $e((string) ($profil['waktu_jadwal'] ?? '')) ?>"
                               placeholder="mis. 09.00 - 12.00 WITA">
                    </div>

                    <div class="col-md-3">
                        <label for="fTimKetua" class="smv-label">Ketua Tim</label>
                        <input id="fTimKetua"
                               name="tim_ketua"
                               type="text"
                               maxlength="60"
                               class="form-control"
                               value="<?= $e((string) ($profil['tim_ketua'] ?? '')) ?>">
                    </div>

                    <div class="col-md-4">
                        <label for="fTimTelp" class="smv-label">Telepon Tim</label>
                        <input id="fTimTelp"
                               name="tim_telp"
                               type="text"
                               maxlength="30"
                               class="form-control"
                               value="<?= $e((string) ($profil['tim_telp'] ?? '')) ?>">
                    </div>

                    <div class="col-md-8">
                        <label for="fTimAnggota" class="smv-label">Anggota Tim</label>
                        <input id="fTimAnggota"
                               name="tim_anggota"
                               type="text"
                               maxlength="200"
                               class="form-control"
                               value="<?= $e((string) ($profil['tim_anggota'] ?? '')) ?>"
                               placeholder="Pisahkan nama anggota dengan koma">
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= $e($url($cancelUrl)) ?>" class="smv-btn smv-btn-ghost">Batal</a>
        <button type="submit" class="smv-btn smv-btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
            <span><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Simpan & Lanjutkan' ?></span>
        </button>
    </div>
</form>
