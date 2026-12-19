<?php

declare(strict_types=1);

/**
 * Layout Auth Shell: Digunakan oleh halaman Login (/login) dan Setup Awal (/setup).
 * Variabel yang didukung: $pageTitle, $authDivision, $authCaptionTitle, $authCaptionText, $extraScripts.
 */

$title = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — SIMONEV BPJS' : 'Masuk — SIMONEV BPJS';
$division = $authDivision ?? 'pkp';
$captionTitle = $authCaptionTitle ?? 'SIMONEV BPJS Kesehatan';
$captionText = $authCaptionText ?? 'Sistem Informasi Monitoring & Evaluasi Terpadu — Cabang Makassar (PKP · Kepesertaan · Yanfaskes).';
$viewDir = dirname(__DIR__);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= $e($csrfToken()) ?>">
    <title><?= $e($title) ?></title>
    <link rel="icon" type="image/jpeg" href="<?= $e($asset('img/LOGO-BPJS-Kesehatan.jpg')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('vendor/fontawesome/css/all.min.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('css/app.css')) ?>">
</head>
<body class="smv-auth-body" data-division="<?= $e($division) ?>" data-login-url="<?= $e($url('/login')) ?>">
    <div class="smv-brand-stripe" aria-hidden="true"></div>

    <main class="smv-auth-card" aria-label="Autentikasi SIMONEV BPJS">
        <section class="smv-auth-visual">
            <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                <div class="smv-auth-logo-wrap">
                    <img src="<?= $e($asset('img/logo-bpjs-horizontal.webp')) ?>" alt="BPJS Kesehatan" class="smv-auth-logo">
                </div>
                <span class="badge bg-white text-dark fw-bold px-3 py-2 rounded-pill">SIMONEV</span>
            </div>

            <img src="<?= $e($asset('img/hero-bpjs.jpg')) ?>" alt="Ilustrasi petugas dan dashboard SIMONEV BPJS" class="smv-auth-hero">

            <div class="smv-auth-caption">
                <h2><?= $e($captionTitle) ?></h2>
                <p><?= $e($captionText) ?></p>
            </div>
        </section>

        <section class="smv-auth-form-pane">
            <?php require $viewDir . '/partials/flash.php'; ?>
            <?= $content ?>
        </section>
    </main>

    <div id="smvToastContainer" class="smv-toast-container" aria-live="polite" aria-atomic="true"></div>

    <script src="<?= $e($asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
    <script src="<?= $e($asset('js/app.js')) ?>"></script>
    <?php if (!empty($extraScripts)): ?>
        <?= $extraScripts ?>
    <?php endif; ?>
</body>
</html>
