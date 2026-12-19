<?php

declare(strict_types=1);

use App\Core\Flash;

/**
 * Partial: Render seluruh flash message dari sesi sebagai banner aksesibel.
 */

$allFlash = Flash::all();
if ($allFlash === []) {
    return;
}

$variantMap = [
    'flash_ok' => ['variant' => 'success', 'icon' => 'fa-solid fa-circle-check', 'autohide' => true],
    'ok' => ['variant' => 'success', 'icon' => 'fa-solid fa-circle-check', 'autohide' => true],
    'success' => ['variant' => 'success', 'icon' => 'fa-solid fa-circle-check', 'autohide' => true],
    'flash_err' => ['variant' => 'danger', 'icon' => 'fa-solid fa-circle-exclamation', 'autohide' => false],
    'err' => ['variant' => 'danger', 'icon' => 'fa-solid fa-circle-exclamation', 'autohide' => false],
    'error' => ['variant' => 'danger', 'icon' => 'fa-solid fa-circle-exclamation', 'autohide' => false],
    'warning' => ['variant' => 'warning', 'icon' => 'fa-solid fa-triangle-exclamation', 'autohide' => false],
    'info' => ['variant' => 'info', 'icon' => 'fa-solid fa-circle-info', 'autohide' => true],
];

foreach ($allFlash as $key => $message):
    if ($message === '') {
        continue;
    }
    $meta = $variantMap[$key] ?? ['variant' => 'info', 'icon' => 'fa-solid fa-circle-info', 'autohide' => true];
    $variant = $meta['variant'];
    $role = $variant === 'danger' ? 'alert' : 'status';
    $live = $variant === 'danger' ? 'assertive' : 'polite';
?>
<div class="smv-alert smv-alert-<?= $e($variant) ?>"
     role="<?= $e($role) ?>"
     aria-live="<?= $e($live) ?>"
     <?= $meta['autohide'] ? 'data-autohide="1"' : '' ?>>
    <div class="smv-alert-body">
        <i class="<?= $e($meta['icon']) ?> mt-1" aria-hidden="true"></i>
        <span><?= $e($message) ?></span>
    </div>
    <button type="button" class="smv-alert-close" aria-label="Tutup pesan">
        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
    </button>
</div>
<?php endforeach; ?>
