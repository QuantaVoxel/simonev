<?php

declare(strict_types=1);

$divisions = is_array($divisions ?? null) ? $divisions : [];
$selectedDivisi = (string) ($selectedDivisi ?? 'pkp');
$hasExplicitDivision = (bool) ($hasExplicitDivision ?? false);
$oldUsername = (string) ($oldUsername ?? '');
$error = (string) ($error ?? '');
$tablesReady = (bool) ($tablesReady ?? true);
$needsSetup = (bool) ($needsSetup ?? false);
$setupAvailable = (bool) ($setupAvailable ?? false);
$activeLabel = $hasExplicitDivision && isset($divisions[$selectedDivisi])
    ? (string) $divisions[$selectedDivisi]['label']
    : 'Pilih level akses';
?>

<div class="d-flex align-items-center justify-content-between gap-2 mb-3 flex-wrap">
    <span class="smv-badge smv-badge-info">
        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
        <span>SIGN IN</span>
    </span>
    <span class="small fw-semibold text-muted d-inline-flex align-items-center gap-2">
        <span class="smv-live-dot" aria-hidden="true"></span>
        <span id="smvLoginLiveLabel"><?= $e($activeLabel) ?></span>
    </span>
</div>

<h1 class="h4 fw-bold mb-1" style="color: var(--color-text-heading);">SIMONEV BPJS Kesehatan</h1>
<p class="small text-muted mb-3">Masuk dengan akun Anda dan pilih level akses divisi.</p>

<?php if ($error !== ''): ?>
    <div class="smv-alert smv-alert-danger mb-3" role="alert" aria-live="assertive">
        <div class="smv-alert-body">
            <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
            <span><?= $e($error) ?></span>
        </div>
    </div>
<?php endif; ?>

<?php if (!$tablesReady): ?>
    <div class="smv-alert smv-alert-warning mb-3" role="status">
        <div class="smv-alert-body">
            <i class="fa-solid fa-database mt-1" aria-hidden="true"></i>
            <span>Database belum siap. Jalankan <code>php bin/console migrate</code> dan periksa konfigurasi <code>.env</code>.</span>
        </div>
    </div>
<?php elseif ($needsSetup): ?>
    <div class="smv-alert smv-alert-warning mb-3" role="status">
        <div class="smv-alert-body">
            <i class="fa-solid fa-user-plus mt-1" aria-hidden="true"></i>
            <span>
                Belum ada akun administrator aktif.
                <?php if ($setupAvailable): ?>
                    Buat akun admin pertama melalui <a href="<?= $e($url('/setup')) ?>" class="fw-semibold text-decoration-underline">halaman Setup Awal</a>.
                <?php else: ?>
                    Isi <code>SETUP_KEY</code> di <code>.env</code> lalu buka <code>/setup</code> atau jalankan <code>php bin/console make:admin</code>.
                <?php endif; ?>
            </span>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= $e($url('/login')) ?>" autocomplete="on" data-validate novalidate>
    <?= $csrfField() ?>

    <div class="mb-3">
        <label class="smv-label" for="username">
            Username <span class="smv-req" aria-hidden="true">*</span>
        </label>
        <div class="input-group">
            <span class="input-group-text smv-input-group-text" aria-hidden="true">
                <i class="fa-solid fa-user"></i>
            </span>
            <input id="username"
                   name="username"
                   type="text"
                   class="form-control"
                   required
                   maxlength="40"
                   autofocus
                   autocomplete="username"
                   value="<?= $e($oldUsername) ?>"
                   placeholder="Masukkan username"
                   data-msg-required="Username wajib diisi.">
        </div>
    </div>

    <div class="mb-3">
        <label class="smv-label" for="password">
            Password <span class="smv-req" aria-hidden="true">*</span>
        </label>
        <div class="input-group">
            <span class="input-group-text smv-input-group-text" aria-hidden="true">
                <i class="fa-solid fa-lock"></i>
            </span>
            <input id="password"
                   name="password"
                   type="password"
                   class="form-control"
                   required
                   autocomplete="current-password"
                   placeholder="Masukkan password"
                   data-msg-required="Password wajib diisi.">
            <button type="button"
                    class="btn btn-outline-secondary smv-toggle-pw"
                    data-target="password"
                    aria-pressed="false"
                    aria-label="Tampilkan password">
                <i class="fa-regular fa-eye" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <div class="mb-4">
        <label class="smv-label" for="divisi">
            Level Akses <span class="smv-req" aria-hidden="true">*</span>
        </label>
        <div class="input-group">
            <span class="input-group-text smv-input-group-text" aria-hidden="true">
                <i class="fa-solid fa-layer-group"></i>
            </span>
            <select id="divisi"
                    name="divisi"
                    class="form-select"
                    required
                    data-msg-required="Silakan pilih level akses divisi.">
                <option value="" disabled <?= $hasExplicitDivision ? '' : 'selected' ?>>Pilih level akses...</option>
                <?php foreach ($divisions as $key => $info): ?>
                    <option value="<?= $e($key) ?>"
                            data-label="<?= $e($info['label'] ?? $key) ?>"
                            <?= ($hasExplicitDivision && $key === $selectedDivisi) ? 'selected' : '' ?>>
                        <?= $e($info['label'] ?? $key) ?> — <?= $e($info['desc'] ?? '') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <button type="submit" class="smv-btn smv-btn-primary smv-auth-submit w-100">
        <i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i>
        <span>Masuk ke Aplikasi</span>
    </button>
</form>

<div class="text-center small text-muted mt-3 pt-3 border-top">
    Lupa password atau akun terkunci? Hubungi administrator.
</div>

<?php
$extraScripts = <<<'HTML'
<script>
(function () {
    'use strict';
    var sel = document.getElementById('divisi');
    var liveLabel = document.getElementById('smvLoginLiveLabel');
    if (!sel) {
        return;
    }

    function syncDivision() {
        var opt = sel.options[sel.selectedIndex];
        var val = sel.value || 'pkp';
        document.body.setAttribute('data-division', val);
        if (liveLabel) {
            liveLabel.textContent = (opt && opt.value)
                ? (opt.getAttribute('data-label') || opt.textContent)
                : 'Pilih level akses';
        }
    }

    sel.addEventListener('change', syncDivision);
})();
</script>
HTML;
?>
