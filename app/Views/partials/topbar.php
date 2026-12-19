<?php

declare(strict_types=1);

/**
 * Partial: Topbar App Shell.
 * Variabel opsional: $currentUser, $topbarExtra.
 */

$user = $currentUser ?? ($_SESSION['user'] ?? [
    'nama' => (string) ($_SESSION['nama'] ?? 'Pengguna'),
    'username' => (string) ($_SESSION['username'] ?? 'user'),
    'divisi' => (string) ($_SESSION['divisi'] ?? 'admin'),
]);

$nama = trim((string) ($user['nama'] ?? 'Pengguna'));
$username = trim((string) ($user['username'] ?? ''));
$divisi = strtolower((string) ($user['divisi'] ?? 'admin'));

$roleBadgeMap = [
    'admin' => 'Administrator',
    'pkp' => 'PKP — SiBlast',
    'kepesertaan' => 'Kepesertaan — PDTT',
    'yanfaskes' => 'Yanfaskes',
];
$roleLabel = $roleBadgeMap[$divisi] ?? strtoupper($divisi);

$requestPath = $currentPath ?? (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
if ($scriptDir !== '/' && $scriptDir !== '.' && $scriptDir !== '' && str_starts_with($requestPath, $scriptDir)) {
    $requestPath = substr($requestPath, strlen($scriptDir)) ?: '/';
}

$isYanfaskesNav = (($activeDivisi ?? '') === 'yanfaskes') || str_starts_with($requestPath, '/yanfaskes');
$yfNav = is_array($yanfaskesTopbar ?? null) ? $yanfaskesTopbar : [];
$yfRoutePath = (string) ($yfNav['routePath'] ?? (str_starts_with($requestPath, '/yanfaskes/rekap') ? '/yanfaskes/rekap' : '/yanfaskes'));
$yfJenis = strtoupper((string) ($yfNav['jenis'] ?? ($_SESSION['rk_jenis'] ?? 'FKTP')));
if (!in_array($yfJenis, ['FKTP', 'FKRTL'], true)) {
    $yfJenis = 'FKTP';
}
$yfTab = (string) ($yfNav['tab'] ?? (($_GET['tab'] ?? '') === 'penunjang' ? 'penunjang' : ''));
$yfTahun = (int) ($yfNav['tahun'] ?? ($_SESSION['rk_tahun'] ?? 2026));
if ($yfTahun < 2020 || $yfTahun > 2100) {
    $yfTahun = 2026;
}
$yfYears = is_array($yfNav['years'] ?? null) && $yfNav['years'] !== []
    ? $yfNav['years']
    : range(2026, max(2029, $yfTahun + 1));
$yfPreservedQuery = is_array($yfNav['preservedQuery'] ?? null) ? $yfNav['preservedQuery'] : [];

$yfSwitchBase = in_array($yfRoutePath, ['/yanfaskes', '/yanfaskes/dashboard', '/yanfaskes/rekap'], true)
    ? ($yfRoutePath === '/yanfaskes/dashboard' ? '/yanfaskes' : $yfRoutePath)
    : '/yanfaskes';

// Buat inisial 1-2 huruf untuk avatar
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
<header class="smv-topbar">
    <div class="smv-topbar-left">
        <button id="smvSidebarToggle"
                type="button"
                class="smv-hamburger"
                aria-controls="smvSidebar"
                aria-expanded="false"
                aria-label="Buka menu navigasi">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>

        <span class="smv-role-pill is-<?= $e($divisi) ?>">
            <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
            <span><?= $e($roleLabel) ?></span>
        </span>

        <?php if ($isYanfaskesNav): ?>
            <nav class="smv-seg" aria-label="Pilih kategori Yanfaskes">
                <a href="<?= $e($url($yfSwitchBase . '?jenis=FKTP')) ?>"
                   class="smv-seg-link<?= ($yfTab !== 'penunjang' && $yfJenis === 'FKTP') ? ' is-active' : '' ?>"
                   <?= ($yfTab !== 'penunjang' && $yfJenis === 'FKTP') ? 'aria-current="page"' : '' ?>>FKTP</a>
                <a href="<?= $e($url($yfSwitchBase . '?jenis=FKRTL')) ?>"
                   class="smv-seg-link<?= ($yfTab !== 'penunjang' && $yfJenis === 'FKRTL') ? ' is-active' : '' ?>"
                   <?= ($yfTab !== 'penunjang' && $yfJenis === 'FKRTL') ? 'aria-current="page"' : '' ?>>FKRTL</a>
                <a href="<?= $e($url($yfSwitchBase . '?tab=penunjang')) ?>"
                   class="smv-seg-link<?= $yfTab === 'penunjang' ? ' is-active' : '' ?>"
                   <?= $yfTab === 'penunjang' ? 'aria-current="page"' : '' ?>>Penunjang</a>
            </nav>

            <form method="get" action="<?= $e($url($yfRoutePath)) ?>" class="smv-year-form">
                <?php foreach ($yfPreservedQuery as $pk => $pv): ?>
                    <?php if (in_array((string) $pk, ['tahun', 'page', 'detail', 'open'], true) || is_array($pv) || (string) $pv === '') { continue; } ?>
                    <input type="hidden" name="<?= $e((string) $pk) ?>" value="<?= $e((string) $pv) ?>">
                <?php endforeach; ?>
                <label for="smvYanfaskesTahun" class="smv-year-label">Tahun</label>
                <select id="smvYanfaskesTahun"
                        name="tahun"
                        class="form-select form-select-sm smv-year-select smv-num"
                        aria-label="Pilih tahun periode Yanfaskes"
                        data-smv-autosubmit="1">
                    <?php foreach ($yfYears as $yrOpt): ?>
                        <option value="<?= (int) $yrOpt ?>" <?= (int) $yrOpt === $yfTahun ? 'selected' : '' ?>>
                            <?= (int) $yrOpt ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="smv-btn smv-btn-ghost smv-btn-sm">Terapkan</button></noscript>
            </form>
        <?php endif; ?>

        <?php if (!empty($topbarExtra)): ?>
            <?= $topbarExtra ?>
        <?php endif; ?>
    </div>

    <div class="smv-topbar-right">
        <div class="dropdown">
            <button type="button"
                    class="smv-user-btn dropdown-toggle"
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                    aria-label="Menu akun pengguna">
                <span class="smv-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="smv-user-name"><?= $e($nama) ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li class="px-3 py-2 border-bottom">
                    <div class="fw-semibold small"><?= $e($nama) ?></div>
                    <?php if ($username !== ''): ?>
                        <div class="text-muted" style="font-size: 0.75rem;">@<?= $e($username) ?> · <?= $e($roleLabel) ?></div>
                    <?php endif; ?>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="<?= $e($url('/akun')) ?>">
                        <i class="fa-solid fa-key fa-fw text-muted" aria-hidden="true"></i>
                        <span>Ganti Password</span>
                    </a>
                </li>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <form method="post" action="<?= $e($url('/logout')) ?>" class="m-0">
                        <?= $csrfField() ?>
                        <button type="submit" class="dropdown-item d-flex align-items-center gap-2 py-2 text-danger">
                            <i class="fa-solid fa-right-from-bracket fa-fw" aria-hidden="true"></i>
                            <span>Keluar</span>
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
