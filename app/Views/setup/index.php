<?php

declare(strict_types=1);

$checks = $preflight['checks'] ?? [];
$preflightOk = (bool) ($preflight['ok'] ?? false);
$tablesReady = (bool) ($tablesReady ?? false);
$isLocalEnv = (bool) ($isLocalEnv ?? false);
$old = is_array($old ?? null) ? $old : [];
$error = (string) ($error ?? '');
?>

<div class="d-flex align-items-center justify-content-between gap-2 mb-3 flex-wrap">
    <span class="smv-badge smv-badge-info">
        <i class="fa-solid fa-wrench" aria-hidden="true"></i>
        <span>SETUP AWAL</span>
    </span>
    <span class="small fw-semibold text-muted d-inline-flex align-items-center gap-2">
        <span class="smv-live-dot" aria-hidden="true"></span>
        <span>Administrator Pertama</span>
    </span>
</div>

<h1 class="h4 fw-bold mb-1" style="color: var(--color-text-heading);">Buat Akun Admin Pertama</h1>
<p class="small text-muted mb-3">
    Lengkapi formulir berikut untuk membuat akun Administrator pertama dan mengunci halaman setup secara otomatis.
</p>

<?php if ($error !== ''): ?>
    <div class="smv-alert smv-alert-danger mb-3" role="alert" aria-live="assertive">
        <div class="smv-alert-body">
            <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
            <span><?= $e($error) ?></span>
        </div>
    </div>
<?php endif; ?>

<details class="mb-3" <?= (!$preflightOk || !$tablesReady) ? 'open' : '' ?>>
    <summary class="small fw-semibold text-muted" style="cursor: pointer;">
        <i class="fa-solid fa-stethoscope me-1" aria-hidden="true"></i>
        Status Prasyarat Sistem (<?= $preflightOk && $tablesReady ? 'Semua siap' : 'Perlu perhatian' ?>)
    </summary>
    <ul class="smv-preflight-list mt-2">
        <?php foreach ($checks as $item): ?>
            <?php
            $statusKey = (string) ($item['status'] ?? 'warn');
            $badgeClass = match ($statusKey) {
                'ok' => 'smv-badge-success',
                'fail' => 'smv-badge-danger',
                default => 'smv-badge-warning',
            };
            $badgeLabel = match ($statusKey) {
                'ok' => 'OK',
                'fail' => 'Gagal',
                default => 'Info',
            };
            ?>
            <li class="smv-preflight-item">
                <div>
                    <div class="fw-semibold" style="color: var(--color-text-heading);"><?= $e($item['label'] ?? '') ?></div>
                    <div class="text-muted" style="font-size: 0.75rem;"><?= $e($item['detail'] ?? '') ?></div>
                </div>
                <span class="smv-badge <?= $e($badgeClass) ?>"><?= $e($badgeLabel) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</details>

<?php if (!$tablesReady): ?>
    <div class="smv-alert smv-alert-warning mb-3" role="status">
        <div class="smv-alert-body">
            <i class="fa-solid fa-database mt-1" aria-hidden="true"></i>
            <div>
                <div class="fw-semibold">Tabel database belum terbentuk</div>
                <div class="small">
                    Jalankan migrasi terlebih dahulu sebelum membuat akun administrator.
                </div>
            </div>
        </div>
    </div>

    <?php if ($isLocalEnv): ?>
        <form method="post" action="<?= $e($url('/setup')) ?>" class="mb-3">
            <?= $csrfField() ?>
            <input type="hidden" name="action" value="migrate">
            <button type="submit" class="smv-btn smv-btn-secondary w-100">
                <i class="fa-solid fa-play" aria-hidden="true"></i>
                <span>Jalankan Migrasi &amp; Data Awal</span>
            </button>
        </form>
    <?php else: ?>
        <div class="small text-muted border rounded p-3 bg-light">
            Jalankan perintah <code>php bin/console migrate &amp;&amp; php bin/console db:seed</code> melalui terminal, lalu muat ulang halaman ini.
        </div>
    <?php endif; ?>
<?php else: ?>
    <form method="post" action="<?= $e($url('/setup')) ?>" data-validate novalidate>
        <?= $csrfField() ?>
        <input type="hidden" name="action" value="create_admin">

        <div class="mb-3">
            <label class="smv-label" for="setup_key">
                Kode Setup (<code>SETUP_KEY</code> di <code>.env</code>) <span class="smv-req" aria-hidden="true">*</span>
            </label>
            <div class="input-group">
                <input id="setup_key"
                       name="setup_key"
                       type="password"
                       class="form-control"
                       required
                       minlength="8"
                       autocomplete="off"
                       placeholder="Masukkan SETUP_KEY dari berkas .env"
                       data-msg-required="Kode SETUP_KEY wajib diisi.">
                <button type="button"
                        class="btn btn-outline-secondary smv-toggle-pw"
                        data-target="setup_key"
                        aria-pressed="false"
                        aria-label="Tampilkan kode setup">
                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div class="mb-3">
            <label class="smv-label" for="username">
                Username Admin <span class="smv-req" aria-hidden="true">*</span>
            </label>
            <input id="username"
                   name="username"
                   type="text"
                   class="form-control"
                   required
                   minlength="3"
                   maxlength="40"
                   autocomplete="username"
                   value="<?= $e($old['username'] ?? '') ?>"
                   placeholder="Contoh: admin"
                   data-msg-required="Username admin wajib diisi.">
            <div class="smv-help">3–40 karakter tanpa spasi (huruf, angka, titik, garis bawah, atau tanda hubung).</div>
        </div>

        <div class="mb-3">
            <label class="smv-label" for="nama">
                Nama Lengkap <span class="smv-req" aria-hidden="true">*</span>
            </label>
            <input id="nama"
                   name="nama"
                   type="text"
                   class="form-control"
                   required
                   minlength="2"
                   maxlength="100"
                   autocomplete="name"
                   value="<?= $e($old['nama'] ?? '') ?>"
                   placeholder="Contoh: Administrator Cabang"
                   data-msg-required="Nama lengkap wajib diisi.">
        </div>

        <div class="mb-3">
            <label class="smv-label" for="password">
                Password <span class="smv-req" aria-hidden="true">*</span>
            </label>
            <div class="input-group">
                <input id="password"
                       name="password"
                       type="password"
                       class="form-control"
                       required
                       minlength="8"
                       autocomplete="new-password"
                       placeholder="Minimal 8 karakter"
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
            <label class="smv-label" for="password_confirmation">
                Ulangi Password <span class="smv-req" aria-hidden="true">*</span>
            </label>
            <div class="input-group">
                <input id="password_confirmation"
                       name="password_confirmation"
                       type="password"
                       class="form-control"
                       required
                       minlength="8"
                       autocomplete="new-password"
                       placeholder="Ketik ulang password"
                       data-match="password"
                       data-msg-required="Konfirmasi password wajib diisi."
                       data-msg-match="Konfirmasi password tidak sama.">
                <button type="button"
                        class="btn btn-outline-secondary smv-toggle-pw"
                        data-target="password_confirmation"
                        aria-pressed="false"
                        aria-label="Tampilkan konfirmasi password">
                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <button type="submit" class="smv-btn smv-btn-primary smv-auth-submit w-100">
            <i class="fa-solid fa-user-shield" aria-hidden="true"></i>
            <span>Buat Admin Pertama</span>
        </button>
    </form>
<?php endif; ?>

<div class="text-center small text-muted mt-3 pt-3 border-top">
    Sudah memiliki akun? <a href="<?= $e($url('/login')) ?>" class="fw-semibold">Masuk ke halaman login</a>
</div>
