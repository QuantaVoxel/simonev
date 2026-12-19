<?php

declare(strict_types=1);

/**
 * Partial komponen unggah berkas lampiran Yanfaskes 15 MB (SEC-04 / DESIGN.md 4.7).
 * Variabel wajib: $itemId (int), $files (array), $inlineExtensions (array), $e, $url.
 */

$itemId = (int) ($berkasItemId ?? 0);
$files = is_array($berkasFiles ?? null) ? $berkasFiles : [];
$inlineExts = is_array($inlineExtensions ?? null) ? $inlineExtensions : ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

$fmtSize = static function (int $bytes): string {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
    return $bytes . ' B';
};
?>
<div class="smv-berkas-box" data-smv-berkas-box="1" data-item-id="<?= $itemId ?>">
    <div class="smv-berkas-list">
        <?php foreach ($files as $fl):
            $bid = (int) ($fl['id'] ?? 0);
            $namaAsli = (string) ($fl['nama_asli'] ?? 'berkas');
            $uk = $fmtSize((int) ($fl['ukuran'] ?? 0));
            $ext = strtolower(pathinfo($namaAsli, PATHINFO_EXTENSION));
            $canInline = in_array($ext, $inlineExts, true);
            $showUrl = $url('/yanfaskes/berkas/' . $bid);
            $dlUrl = $url('/yanfaskes/berkas/' . $bid . '?dl=1');
        ?>
            <div class="smv-file-chip smv-berkas-chip" data-file-id="<?= $bid ?>">
                <i class="fa-solid <?= $canInline ? 'fa-file-lines' : 'fa-file-arrow-down' ?>" aria-hidden="true"></i>
                <span class="smv-berkas-name" title="<?= $e($namaAsli . ' (' . $uk . ')') ?>"><?= $e($namaAsli) ?></span>
                <span class="smv-berkas-size smv-num">(<?= $e($uk) ?>)</span>
                <span class="smv-berkas-actions">
                    <?php if ($canInline): ?>
                        <a href="<?= $e($showUrl) ?>" target="_blank" rel="noopener" class="smv-berkas-act" title="Pratinjau <?= $e($namaAsli) ?>">Lihat</a>
                    <?php endif; ?>
                    <a href="<?= $e($dlUrl) ?>" class="smv-berkas-act" title="Unduh <?= $e($namaAsli) ?>">Unduh</a>
                    <button type="button"
                            class="smv-berkas-del"
                            data-smv-berkas-del="1"
                            data-file-id="<?= $bid ?>"
                            data-file-name="<?= $e($namaAsli) ?>"
                            aria-label="Hapus <?= $e($namaAsli) ?>"
                            title="Hapus berkas">&times;</button>
                </span>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="smv-berkas-controls">
        <button type="button"
                class="smv-btn smv-btn-outline smv-btn-sm smv-berkas-upload-btn"
                data-smv-berkas-upload="1"
                data-item-id="<?= $itemId ?>">
            <i class="fa-solid fa-upload" aria-hidden="true"></i>
            <span>Upload Berkas</span>
        </button>
        <span class="smv-berkas-hint<?= $files !== [] ? ' d-none' : '' ?>" data-smv-berkas-empty="1">
            Maks 15 MB · PDF, Gambar, Word, Excel
        </span>
    </div>
    <div class="smv-field-error d-none" data-smv-berkas-error="1" role="alert"></div>
</div>
