<?php

declare(strict_types=1);

$inApp = (bool) ($inAppLayout ?? false);
$backUrl = (string) ($backUrl ?? $url('/'));
$msg = (string) ($message ?? 'Halaman yang Anda cari tidak tersedia atau telah dipindahkan.');
?>
<?php if (!$inApp): ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>404 — Halaman Tidak Ditemukan | SIMONEV BPJS</title>
    <link rel="icon" type="image/jpeg" href="<?= $e($asset('img/LOGO-BPJS-Kesehatan.jpg')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('vendor/fontawesome/css/all.min.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('css/app.css')) ?>">
</head>
<body class="smv-auth-body">
    <div class="smv-brand-stripe" aria-hidden="true"></div>
    <main class="container" style="max-width: 560px;">
<?php endif; ?>

        <div class="smv-card text-center">
            <div class="smv-card-body p-5">
                <div class="smv-modal-icon is-warning mx-auto mb-3" aria-hidden="true">
                    <i class="fa-solid fa-compass"></i>
                </div>
                <span class="smv-badge smv-badge-warning mb-3">Kode 404</span>
                <h1 class="h3 fw-bold mb-2">Halaman Tidak Ditemukan</h1>
                <p class="text-muted mb-4"><?= $e($msg) ?></p>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                    <a href="<?= $e($backUrl) ?>" class="smv-btn smv-btn-primary">
                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                        <span>Kembali ke Beranda</span>
                    </a>
                </div>
            </div>
        </div>

<?php if (!$inApp): ?>
    </main>
</body>
</html>
<?php endif; ?>
