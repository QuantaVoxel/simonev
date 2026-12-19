<?php

declare(strict_types=1);

$user = is_array($user ?? null) ? $user : [];
$nama = trim((string) ($user['nama'] ?? 'Pengguna'));
$username = trim((string) ($user['username'] ?? ''));
$divisi = strtolower((string) ($user['divisi'] ?? 'admin'));
$idPetugas = trim((string) ($user['id_petugas'] ?? ''));
$unitKerja = trim((string) ($user['unit_kerja'] ?? ''));
$divisiLabel = (string) ($divisiLabel ?? strtoupper($divisi));
$homeUrl = (string) ($homeUrl ?? '/admin/portal');
$error = (string) ($error ?? '');

$parts = preg_split('/\s+/', $nama) ?: [];
$initials = '';
foreach (array_slice($parts, 0, 2) as $part) {
    if ($part !== '') {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
}
if ($initials === '') {
    $initials = 'U';
}
?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="smv-card h-100 mb-0">
            <div class="smv-card-body text-center">
                <div class="smv-avatar-lg mx-auto mb-3" aria-hidden="true"><?= $e($initials) ?></div>
                <h2 class="h6 fw-bold mb-1" style="color: var(--color-text-heading);"><?= $e($nama) ?></h2>
                <div class="small text-muted mb-2">@<?= $e($username) ?></div>
                <span class="smv-badge smv-badge-info mb-3"><?= $e($divisiLabel) ?></span>

                <?php if ($idPetugas !== '' || $unitKerja !== ''): ?>
                    <div class="text-start small border-top pt-3 mt-2">
                        <?php if ($idPetugas !== ''): ?>
                            <div class="mb-1">
                                <span class="text-muted">ID Petugas:</span>
                                <strong><?= $e($idPetugas) ?></strong>
                            </div>
                        <?php endif; ?>
                        <?php if ($unitKerja !== ''): ?>
                            <div>
                                <span class="text-muted">Unit Kerja:</span>
                                <strong><?= $e($unitKerja) ?></strong>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <hr>
                <div class="text-start small text-muted">
                    <div class="mb-2 d-flex align-items-start gap-2">
                        <i class="fa-solid fa-circle-check text-success mt-1" aria-hidden="true"></i>
                        <span>Minimal 8 karakter</span>
                    </div>
                    <div class="mb-2 d-flex align-items-start gap-2">
                        <i class="fa-solid fa-circle-check text-success mt-1" aria-hidden="true"></i>
                        <span>Gabungkan huruf besar, huruf kecil, angka, dan simbol</span>
                    </div>
                    <div class="d-flex align-items-start gap-2">
                        <i class="fa-solid fa-circle-check text-success mt-1" aria-hidden="true"></i>
                        <span>Jangan memakai password yang sama dengan akun lain</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="smv-card mb-0">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-key" aria-hidden="true"></i></span>
                    <span>Ubah Password</span>
                </h2>
                <span class="small text-muted"><span class="smv-req" aria-hidden="true">*</span> Wajib diisi</span>
            </div>
            <div class="smv-card-body">
                <?php if ($error !== ''): ?>
                    <div class="smv-alert smv-alert-danger mb-3" role="alert" aria-live="assertive">
                        <div class="smv-alert-body">
                            <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                            <span><?= $e($error) ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= $e($url('/akun')) ?>" style="max-width: 480px;" data-validate novalidate>
                    <?= $csrfField() ?>

                    <div class="mb-3">
                        <label class="smv-label" for="current_password">
                            Password Lama <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <div class="input-group">
                            <input id="current_password"
                                   name="current_password"
                                   type="password"
                                   class="form-control"
                                   required
                                   autofocus
                                   autocomplete="current-password"
                                   placeholder="Masukkan password saat ini"
                                   data-msg-required="Password lama wajib diisi.">
                            <button type="button"
                                    class="btn btn-outline-secondary smv-toggle-pw"
                                    data-target="current_password"
                                    aria-pressed="false"
                                    aria-label="Tampilkan password lama">
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="smv-label" for="new_password">
                            Password Baru (min. 8 karakter) <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <div class="input-group">
                            <input id="new_password"
                                   name="new_password"
                                   type="password"
                                   class="form-control"
                                   required
                                   minlength="8"
                                   autocomplete="new-password"
                                   placeholder="Minimal 8 karakter"
                                   aria-describedby="smvPwMeterText"
                                   data-msg-required="Password baru wajib diisi.">
                            <button type="button"
                                    class="btn btn-outline-secondary smv-toggle-pw"
                                    data-target="new_password"
                                    aria-pressed="false"
                                    aria-label="Tampilkan password baru">
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="smv-pw-meter" aria-hidden="true">
                            <div id="smvPwMeterBar" class="smv-pw-meter-bar"></div>
                        </div>
                        <div id="smvPwMeterText" class="smv-help" aria-live="polite">Kekuatan password</div>
                    </div>

                    <div class="mb-4">
                        <label class="smv-label" for="new_password_confirmation">
                            Ulangi Password Baru <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <div class="input-group">
                            <input id="new_password_confirmation"
                                   name="new_password_confirmation"
                                   type="password"
                                   class="form-control"
                                   required
                                   minlength="8"
                                   autocomplete="new-password"
                                   placeholder="Ketik ulang password baru"
                                   data-match="new_password"
                                   aria-describedby="smvPwMatchText"
                                   data-msg-required="Konfirmasi password baru wajib diisi."
                                   data-msg-match="Konfirmasi password baru tidak sama.">
                            <button type="button"
                                    class="btn btn-outline-secondary smv-toggle-pw"
                                    data-target="new_password_confirmation"
                                    aria-pressed="false"
                                    aria-label="Tampilkan konfirmasi password baru">
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div id="smvPwMatchText" class="smv-help" aria-live="polite"></div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="smv-btn smv-btn-primary">
                            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                            <span>Simpan Password</span>
                        </button>
                        <a href="<?= $e($url($homeUrl)) ?>" class="smv-btn smv-btn-ghost">
                            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                            <span>Kembali</span>
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
(function () {
    'use strict';
    var pwInput = document.getElementById('new_password');
    var pwConfirm = document.getElementById('new_password_confirmation');
    var meterBar = document.getElementById('smvPwMeterBar');
    var meterText = document.getElementById('smvPwMeterText');
    var matchText = document.getElementById('smvPwMatchText');

    function updateMatch() {
        if (!pwInput || !pwConfirm || !matchText) {
            return;
        }
        if (pwConfirm.value === '') {
            matchText.textContent = '';
            matchText.style.color = '';
            return;
        }
        var ok = pwInput.value === pwConfirm.value;
        matchText.textContent = ok ? 'Password cocok.' : 'Password belum sama.';
        matchText.style.color = ok ? '#006934' : '#A61E2B';
    }

    if (pwInput && meterBar && meterText) {
        pwInput.addEventListener('input', function () {
            var val = pwInput.value;
            var score = 0;
            if (val.length >= 8) score++;
            if (val.length >= 12) score++;
            if (/[a-z]/.test(val) && /[A-Z]/.test(val)) score++;
            if (/\d/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val)) score++;

            var colors = ['#C62F3B', '#C62F3B', '#92400E', '#92400E', '#006934', '#006934'];
            var labels = ['Terlalu pendek', 'Lemah', 'Cukup', 'Cukup', 'Kuat', 'Sangat kuat'];

            meterBar.style.width = (val !== '' ? Math.max(12, score * 20) : 0) + '%';
            meterBar.style.backgroundColor = colors[score];
            meterText.textContent = val !== '' ? ('Kekuatan: ' + labels[score]) : 'Kekuatan password';
            updateMatch();
        });
    }

    if (pwConfirm) {
        pwConfirm.addEventListener('input', updateMatch);
    }
})();
</script>
HTML;
?>
