<?php

declare(strict_types=1);

/**
 * Layout Utama: App Shell Terpadu SIMONEV BPJS.
 * Variabel yang didukung: $pageTitle, $pageSubtitle, $breadcrumbs, $pageActions, $topbarExtra, $extraHead, $extraScripts.
 */

$title = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — SIMONEV BPJS' : 'SIMONEV BPJS Kesehatan';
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
    <?php if (!empty($extraHead)): ?>
        <?= $extraHead ?>
    <?php endif; ?>
</head>
<body data-login-url="<?= $e($url('/login?reason=inactive')) ?>">
    <a href="#main-content" class="smv-skip-link">Lewati ke konten utama</a>
    <div class="smv-brand-stripe" aria-hidden="true"></div>

    <div class="smv-shell">
        <?php require $viewDir . '/partials/sidebar.php'; ?>
        <div id="smvSidebarBackdrop" class="smv-sidebar-backdrop" aria-hidden="true"></div>

        <div class="smv-main">
            <?php require $viewDir . '/partials/topbar.php'; ?>

            <main id="main-content" class="smv-content" tabindex="-1">
                <?php if (!empty($breadcrumbs) && is_array($breadcrumbs)): ?>
                    <nav class="smv-breadcrumb" aria-label="Breadcrumb">
                        <ol>
                            <li><a href="<?= $e($url('/')) ?>">Beranda</a></li>
                            <?php
                            $items = array_values($breadcrumbs);
                            $labels = array_keys($breadcrumbs);
                            $lastIdx = count($breadcrumbs) - 1;
                            foreach ($labels as $idx => $label):
                                $href = $items[$idx];
                                $isLast = ($idx === $lastIdx);
                            ?>
                                <li>
                                    <?php if (!$isLast && is_string($href) && $href !== ''): ?>
                                        <a href="<?= $e($url($href)) ?>"><?= $e($label) ?></a>
                                    <?php else: ?>
                                        <span <?= $isLast ? 'aria-current="page"' : '' ?>><?= $e($label) ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </nav>
                <?php endif; ?>

                <?php if (!empty($pageTitle) || !empty($pageActions)): ?>
                    <div class="smv-page-header">
                        <div>
                            <?php if (!empty($pageTitle)): ?>
                                <h1 class="smv-page-title"><?= $e($pageTitle) ?></h1>
                            <?php endif; ?>
                            <?php if (!empty($pageSubtitle)): ?>
                                <p class="smv-page-subtitle"><?= $e($pageSubtitle) ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($pageActions)): ?>
                            <div class="smv-page-actions no-print">
                                <?= $pageActions ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php require $viewDir . '/partials/flash.php'; ?>

                <?= $content ?>
            </main>
        </div>
    </div>

    <div id="smvToastContainer" class="smv-toast-container" aria-live="polite" aria-atomic="true"></div>
    <?php require $viewDir . '/partials/confirm_modal.php'; ?>

    <script src="<?= $e($asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
    <script src="<?= $e($asset('js/app.js')) ?>"></script>
    <?php if (!empty($extraScripts)): ?>
        <?= $extraScripts ?>
    <?php endif; ?>
</body>
</html>
