<?php

declare(strict_types=1);

/**
 * Partial: Paginasi standar (25 baris/halaman).
 * Variabel: $pagination = ['page' => 1, 'perPage' => 25, 'total' => 0, 'baseUrl' => '/...', 'query' => []]
 */

if (empty($pagination) || !is_array($pagination)) {
    return;
}

$total = max(0, (int) ($pagination['total'] ?? 0));
$perPage = max(1, (int) ($pagination['perPage'] ?? 25));
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($totalPages, max(1, (int) ($pagination['page'] ?? 1)));
$baseUrl = (string) ($pagination['baseUrl'] ?? '/');
$query = is_array($pagination['query'] ?? null) ? $pagination['query'] : [];

$start = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
$end = min($total, $page * $perPage);

$buildPageUrl = static function (int $targetPage) use ($baseUrl, $query, $url): string {
    $params = array_merge($query, ['page' => $targetPage]);
    return $url($baseUrl) . '?' . http_build_query($params);
};

// Hitung jendela nomor halaman (maksimal 5 tombol tengah)
$windowStart = max(1, $page - 2);
$windowEnd = min($totalPages, $page + 2);
?>
<div class="smv-pagination no-print">
    <div>
        Menampilkan <strong class="smv-num"><?= $start ?>–<?= $end ?></strong> dari <strong class="smv-num"><?= $total ?></strong> data
    </div>

    <?php if ($totalPages > 1): ?>
        <nav aria-label="Navigasi halaman">
            <ul class="smv-page-list">
                <li>
                    <a class="smv-page-link<?= $page <= 1 ? ' is-disabled' : '' ?>"
                       href="<?= $e($page <= 1 ? '#' : $buildPageUrl($page - 1)) ?>"
                       aria-label="Halaman sebelumnya"
                       <?= $page <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>>
                        <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                    </a>
                </li>

                <?php if ($windowStart > 1): ?>
                    <li><a class="smv-page-link" href="<?= $e($buildPageUrl(1)) ?>">1</a></li>
                    <?php if ($windowStart > 2): ?>
                        <li><span class="px-1 text-muted" aria-hidden="true">…</span></li>
                    <?php endif; ?>
                <?php endif; ?>

                <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                    <li>
                        <a class="smv-page-link<?= $p === $page ? ' is-active' : '' ?>"
                           href="<?= $e($buildPageUrl($p)) ?>"
                           <?= $p === $page ? 'aria-current="page"' : '' ?>>
                            <?= $p ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <?php if ($windowEnd < $totalPages): ?>
                    <?php if ($windowEnd < $totalPages - 1): ?>
                        <li><span class="px-1 text-muted" aria-hidden="true">…</span></li>
                    <?php endif; ?>
                    <li><a class="smv-page-link" href="<?= $e($buildPageUrl($totalPages)) ?>"><?= $totalPages ?></a></li>
                <?php endif; ?>

                <li>
                    <a class="smv-page-link<?= $page >= $totalPages ? ' is-disabled' : '' ?>"
                       href="<?= $e($page >= $totalPages ? '#' : $buildPageUrl($page + 1)) ?>"
                       aria-label="Halaman berikutnya"
                       <?= $page >= $totalPages ? 'aria-disabled="true" tabindex="-1"' : '' ?>>
                        <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
</div>
