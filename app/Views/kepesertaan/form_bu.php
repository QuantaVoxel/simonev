<?php

declare(strict_types=1);

/**
 * View: Form Tambah / Edit Master Badan Usaha & Sub Unit.
 * Variabel: $mode, $isEdit, $idBu, $form, $subRows, $buChoices, $maxSubUnits, $formError, $fieldErrors.
 */

$isEditMode = !empty($isEdit);
$buId = (int) ($idBu ?? 0);
$formAction = $isEditMode
    ? $url('/kepesertaan/badan-usaha/' . $buId)
    : $url('/kepesertaan/badan-usaha');
$errors = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$maxSubs = max(1, (int) ($maxSubUnits ?? 50));

$renderErr = static function (string $field) use ($errors, $e): string {
    if (empty($errors[$field])) {
        return '';
    }
    return '<div class="smv-field-error" data-server-error="1" role="alert">'
        . '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> '
        . '<span>' . $e($errors[$field]) . '</span>'
        . '</div>';
};

$invalidAttr = static function (string $field) use ($errors): string {
    return !empty($errors[$field]) ? ' is-invalid" aria-invalid="true' : '"';
};
?>

<div class="smv-card" style="max-width: 1020px;">
    <div class="smv-card-head">
        <h2>
            <span class="smv-chip">
                <i class="fa-solid <?= $isEditMode ? 'fa-pen' : 'fa-plus' ?>" aria-hidden="true"></i>
            </span>
            <span>Identitas Badan Usaha</span>
        </h2>
        <small class="text-muted"><span class="smv-req">*</span> wajib diisi</small>
    </div>

    <div class="smv-card-body">
        <?php if (!empty($formError)): ?>
            <div class="smv-alert smv-alert-danger mb-4" role="alert">
                <div class="smv-alert-body">
                    <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                    <span><?= $e($formError) ?></span>
                </div>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= $e($formAction) ?>" id="buMasterForm" data-validate novalidate>
            <?= $csrfField() ?>
            <?php if ($isEditMode): ?>
                <input type="hidden" name="_method" value="PUT">
            <?php endif; ?>

            <div class="mb-3">
                <label class="smv-label" for="buNama">
                    Nama Badan Usaha / Perusahaan <span class="smv-req" aria-hidden="true">*</span>
                </label>
                <input
                    id="buNama"
                    name="nama_badan_usaha"
                    type="text"
                    class="form-control<?= !empty($errors['nama_badan_usaha']) ? ' is-invalid' : '' ?>"
                    <?= !empty($errors['nama_badan_usaha']) ? 'aria-invalid="true"' : '' ?>
                    required
                    maxlength="150"
                    placeholder="Cth: PT Makmur Jaya"
                    value="<?= $e($form['nama_badan_usaha'] ?? '') ?>"
                    data-msg-required="Nama Badan Usaha wajib diisi."
                    autofocus
                >
                <?= $renderErr('nama_badan_usaha') ?>
            </div>

            <div class="mb-3">
                <label class="smv-label" for="buPimpinan">
                    Nama Pimpinan / Direktur <span class="smv-req" aria-hidden="true">*</span>
                </label>
                <input
                    id="buPimpinan"
                    name="nama_pimpinan"
                    type="text"
                    class="form-control<?= !empty($errors['nama_pimpinan']) ? ' is-invalid' : '' ?>"
                    <?= !empty($errors['nama_pimpinan']) ? 'aria-invalid="true"' : '' ?>
                    required
                    maxlength="100"
                    placeholder="Cth: H. Ahmad Budiman"
                    value="<?= $e($form['nama_pimpinan'] ?? '') ?>"
                    data-msg-required="Nama Pimpinan wajib diisi."
                >
                <?= $renderErr('nama_pimpinan') ?>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="smv-label" for="buNib">
                        NIB <span class="text-muted fw-normal">(Nomor Induk Berusaha)</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text smv-input-group-text">
                            <i class="fa-solid fa-id-card" aria-hidden="true"></i>
                        </span>
                        <input
                            id="buNib"
                            name="nib"
                            type="text"
                            inputmode="numeric"
                            maxlength="20"
                            autocomplete="off"
                            class="form-control smv-mono<?= !empty($errors['nib']) ? ' is-invalid' : '' ?>"
                            <?= !empty($errors['nib']) ? 'aria-invalid="true"' : '' ?>
                            placeholder="Opsional, 13 digit angka"
                            value="<?= $e($form['nib'] ?? '') ?>"
                        >
                    </div>
                    <div class="smv-help">Opsional. Jika diisi, wajib tepat 13 digit angka.</div>
                    <?= $renderErr('nib') ?>
                </div>

                <div class="col-md-6">
                    <label class="smv-label" for="buNpwp">NPWP</label>
                    <div class="input-group">
                        <span class="input-group-text smv-input-group-text">
                            <i class="fa-solid fa-file-invoice" aria-hidden="true"></i>
                        </span>
                        <input
                            id="buNpwp"
                            name="npwp"
                            type="text"
                            inputmode="numeric"
                            maxlength="25"
                            autocomplete="off"
                            class="form-control smv-mono<?= !empty($errors['npwp']) ? ' is-invalid' : '' ?>"
                            <?= !empty($errors['npwp']) ? 'aria-invalid="true"' : '' ?>
                            placeholder="Opsional, 15 atau 16 digit (titik &amp; strip boleh)"
                            value="<?= $e($form['npwp'] ?? '') ?>"
                        >
                    </div>
                    <div class="smv-help">Opsional. NPWP 15 digit otomatis ditampilkan dengan format 99.999.999.9-999.999.</div>
                    <?= $renderErr('npwp') ?>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="smv-label" for="buNoHp">
                        Nomor Handphone / Telepon <span class="smv-req" aria-hidden="true">*</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text smv-input-group-text">
                            <i class="fa-solid fa-phone" aria-hidden="true"></i>
                        </span>
                        <input
                            id="buNoHp"
                            name="no_hp"
                            type="text"
                            class="form-control smv-num<?= !empty($errors['no_hp']) ? ' is-invalid' : '' ?>"
                            <?= !empty($errors['no_hp']) ? 'aria-invalid="true"' : '' ?>
                            required
                            maxlength="20"
                            placeholder="0812xxxxxxxx"
                            value="<?= $e($form['no_hp'] ?? '') ?>"
                            data-msg-required="Nomor Handphone / Telepon wajib diisi."
                        >
                    </div>
                    <?= $renderErr('no_hp') ?>
                </div>

                <div class="col-md-6">
                    <label class="smv-label" for="buEmail">
                        Alamat Email Perusahaan <span class="smv-req" aria-hidden="true">*</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text smv-input-group-text">
                            <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                        </span>
                        <input
                            id="buEmail"
                            name="email"
                            type="email"
                            class="form-control<?= !empty($errors['email']) ? ' is-invalid' : '' ?>"
                            <?= !empty($errors['email']) ? 'aria-invalid="true"' : '' ?>
                            required
                            maxlength="100"
                            placeholder="hrd@perusahaan.com"
                            value="<?= $e($form['email'] ?? '') ?>"
                            data-msg-required="Alamat email perusahaan wajib diisi."
                        >
                    </div>
                    <?= $renderErr('email') ?>
                </div>
            </div>

            <div class="mb-4">
                <label class="smv-label" for="buAlamat">
                    Alamat Lengkap Perusahaan <span class="smv-req" aria-hidden="true">*</span>
                </label>
                <textarea
                    id="buAlamat"
                    name="alamat"
                    rows="3"
                    class="form-control<?= !empty($errors['alamat']) ? ' is-invalid' : '' ?>"
                    <?= !empty($errors['alamat']) ? 'aria-invalid="true"' : '' ?>
                    required
                    maxlength="1000"
                    placeholder="Tuliskan alamat lengkap perusahaan beserta kode pos..."
                    data-msg-required="Alamat lengkap perusahaan wajib diisi."
                ><?= $e($form['alamat'] ?? '') ?></textarea>
                <?= $renderErr('alamat') ?>
            </div>

            <hr class="my-4" style="border-color: var(--color-border);">

            <!-- Pengelolaan Sub Unit (maksimal 50 baris) -->
            <div id="subUnitSection" data-max-subs="<?= $maxSubs ?>">
                <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-2">
                    <label class="smv-label mb-0" for="pilihSubBu">
                        Daftar Sub Unit / Cabang <span class="text-muted fw-normal">(opsional, maks. <?= $maxSubs ?> baris)</span>
                    </label>
                    <span id="subUnitCountBadge" class="smv-badge smv-badge-info smv-num">
                        <?= count($subRows ?? []) ?> / <?= $maxSubs ?> Sub Unit
                    </span>
                </div>

                <?= $renderErr('sub_units') ?>

                <div class="row g-2 mb-3 align-items-center">
                    <div class="col-md-7">
                        <select id="pilihSubBu" class="form-select">
                            <option value="">-- Pilih dari perusahaan yang sudah terdaftar --</option>
                            <?php foreach (($buChoices ?? []) as $choice): ?>
                                <option
                                    value="<?= (int) ($choice['id_bu'] ?? 0) ?>"
                                    data-nama="<?= $e($choice['nama_badan_usaha'] ?? '') ?>"
                                    data-alamat="<?= $e($choice['alamat'] ?? '') ?>"
                                >
                                    <?= $e($choice['nama_badan_usaha'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5 d-flex gap-2 flex-wrap">
                        <button type="button" id="btnPilihSub" class="smv-btn smv-btn-outline smv-btn-sm">
                            <i class="fa-solid fa-check" aria-hidden="true"></i>
                            <span>Pilih</span>
                        </button>
                        <button type="button" id="btnTambahSub" class="smv-btn smv-btn-outline smv-btn-sm">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            <span>Tambah sub unit baru</span>
                        </button>
                    </div>
                </div>
                <div class="smv-help mb-3">
                    Sub unit adalah cabang atau unit usaha dari Badan Usaha ini. Anda dapat memilih dari perusahaan terdaftar atau menambah baris baru secara manual.
                </div>

                <div class="smv-table-wrap border rounded mb-4">
                    <table class="smv-table" id="tabelSubUnit">
                        <thead>
                            <tr>
                                <th class="smv-col-num">No</th>
                                <th style="min-width: 220px;">Nama Sub Unit / Perusahaan <span class="smv-req">*</span></th>
                                <th style="min-width: 170px;">Kabupaten / Kota</th>
                                <th style="min-width: 250px;">Alamat</th>
                                <th class="text-center" style="width: 64px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="bodySubUnit"></tbody>
                    </table>
                    <div id="kosongSubUnit" class="smv-empty py-4">
                        <i class="fa-solid fa-sitemap" aria-hidden="true" style="font-size: 1.5rem;"></i>
                        <p class="mb-0 small">Belum ada sub unit ditambahkan.</p>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 flex-wrap pt-2">
                <a href="<?= $e($url('/kepesertaan/badan-usaha')) ?>" class="smv-btn smv-btn-ghost">
                    Batal
                </a>
                <button type="submit" class="smv-btn smv-btn-primary">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                    <span><?= $isEditMode ? 'Simpan Perubahan' : 'Simpan Data Master' ?></span>
                </button>
            </div>
        </form>
    </div>
</div>

<script type="application/json" id="initialSubUnitsData"><?= $js($subRows ?? []) ?></script>
