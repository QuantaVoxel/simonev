<?php

declare(strict_types=1);

/**
 * Partial: Sidebar navigasi dinamis berdasarkan divisi pengguna.
 * Variabel opsional: $currentUser, $currentPath, $activeDivisi.
 */

$user = $currentUser ?? ($_SESSION['user'] ?? [
    'nama' => (string) ($_SESSION['nama'] ?? 'Pengguna'),
    'username' => (string) ($_SESSION['username'] ?? ''),
    'divisi' => (string) ($_SESSION['divisi'] ?? 'admin'),
]);

$userDivisi = strtolower((string) ($user['divisi'] ?? 'admin'));
$requestPath = $currentPath ?? (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');

// Normalisasi bila berjalan di subdirektori (mis. /simonev-bpjs/public/pkp)
$scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
if ($scriptDir !== '/' && $scriptDir !== '.' && $scriptDir !== '' && str_starts_with($requestPath, $scriptDir)) {
    $requestPath = substr($requestPath, strlen($scriptDir)) ?: '/';
}

// Tentukan konteks modul aktif (admin dapat membuka modul divisi lain)
$contextDivisi = $activeDivisi ?? $userDivisi;
if ($userDivisi === 'admin') {
    if (str_starts_with($requestPath, '/pkp')) {
        $contextDivisi = 'pkp';
    } elseif (str_starts_with($requestPath, '/kepesertaan')) {
        $contextDivisi = 'kepesertaan';
    } elseif (str_starts_with($requestPath, '/yanfaskes')) {
        $contextDivisi = 'yanfaskes';
    } else {
        $contextDivisi = 'admin';
    }
}

$menusByDivisi = [
    'admin' => [
        'Administrasi' => [
            ['label' => 'Portal Admin', 'path' => '/admin/portal', 'icon' => 'fa-solid fa-gauge-high'],
            ['label' => 'Kelola Pengguna', 'path' => '/admin/pengguna', 'icon' => 'fa-solid fa-users-gear'],
            ['label' => 'Pengaturan', 'path' => '/admin/pengaturan', 'icon' => 'fa-solid fa-sliders'],
            ['label' => 'Backup Database', 'path' => '/admin/backup', 'icon' => 'fa-solid fa-database'],
        ],
        'Modul Divisi' => [
            ['label' => 'PKP — SiBlast', 'path' => '/pkp', 'icon' => 'fa-solid fa-paper-plane'],
            ['label' => 'Kepesertaan — PDTT', 'path' => '/kepesertaan', 'icon' => 'fa-solid fa-building-user'],
            ['label' => 'Yanfaskes — Rekredensialing', 'path' => '/yanfaskes', 'icon' => 'fa-solid fa-hospital'],
        ],
        'Akun Saya' => [
            ['label' => 'Ganti Password', 'path' => '/akun', 'icon' => 'fa-solid fa-key'],
        ],
    ],
    'pkp' => [
        'Layanan Blast' => [
            ['label' => 'Beranda Modul', 'path' => '/pkp', 'icon' => 'fa-solid fa-house'],
            ['label' => 'SiBlast-WE', 'path' => '/pkp?modul=siblast', 'icon' => 'fa-solid fa-paper-plane'],
            ['label' => 'SiBlast-AutoDebit', 'path' => '/pkp?modul=autodebit', 'icon' => 'fa-solid fa-credit-card'],
            ['label' => 'SiBlast-REHAB', 'path' => '/pkp?modul=rehab', 'icon' => 'fa-solid fa-hand-holding-heart'],
        ],
        'Rekapitulasi' => [
            ['label' => 'Rekap PPU BU', 'path' => '/pkp/rekap-bu', 'icon' => 'fa-solid fa-table-list'],
            ['label' => 'Rekap PPU PN', 'path' => '/pkp/rekap-pn', 'icon' => 'fa-solid fa-file-invoice'],
            ['label' => 'Menu LUNAS', 'path' => '/pkp/lunas', 'icon' => 'fa-solid fa-circle-check'],
        ],
        'Akun Saya' => [
            ['label' => 'Ganti Password', 'path' => '/akun', 'icon' => 'fa-solid fa-key'],
        ],
    ],
    'kepesertaan' => [
        'Menu Utama' => [
            ['label' => 'Dashboard', 'path' => '/kepesertaan', 'icon' => 'fa-solid fa-chart-pie'],
        ],
        'Data Badan Usaha' => [
            ['label' => 'Data Perusahaan', 'path' => '/kepesertaan/badan-usaha', 'icon' => 'fa-solid fa-building'],
            ['label' => 'Form Rekonsiliasi PDTT', 'path' => '/kepesertaan/rekonsiliasi', 'icon' => 'fa-solid fa-scale-balanced'],
        ],
        'Lainnya' => [
            ['label' => 'Dokumen & Panduan', 'path' => '/kepesertaan/panduan', 'icon' => 'fa-solid fa-book-open'],
        ],
        'Akun Saya' => [
            ['label' => 'Ganti Password', 'path' => '/akun', 'icon' => 'fa-solid fa-key'],
        ],
    ],
    'yanfaskes' => [
        'Ringkasan' => [
            ['label' => 'Dashboard', 'path' => '/yanfaskes', 'icon' => 'fa-solid fa-chart-line'],
            ['label' => 'Rekapitulasi', 'path' => '/yanfaskes/rekap', 'icon' => 'fa-solid fa-table'],
        ],
        'Data Faskes' => [
            ['label' => 'Daftar FKTP', 'path' => '/yanfaskes/daftar?jenis=FKTP', 'icon' => 'fa-solid fa-clinic-medical'],
            ['label' => 'Daftar FKRTL', 'path' => '/yanfaskes/daftar?jenis=FKRTL', 'icon' => 'fa-solid fa-hospital'],
        ],
        'Faskes Penunjang' => [
            ['label' => 'Dashboard Penunjang', 'path' => '/yanfaskes?tab=penunjang', 'icon' => 'fa-solid fa-stethoscope'],
            ['label' => 'Rekap Penunjang', 'path' => '/yanfaskes/rekap?tab=penunjang', 'icon' => 'fa-solid fa-clipboard-list'],
            ['label' => 'Apotek / Lab / Optik', 'path' => '/yanfaskes/penunjang', 'icon' => 'fa-solid fa-prescription-bottle-medical'],
        ],
        'Data & Berkas' => [
            ['label' => 'Master Butir FKTP', 'path' => '/yanfaskes/master-item', 'icon' => 'fa-solid fa-list-check'],
            ['label' => 'Import CSV', 'path' => '/yanfaskes/import', 'icon' => 'fa-solid fa-file-import'],
            ['label' => 'Pusat Export CSV/ZIP', 'path' => '/yanfaskes/export?pilih=1', 'icon' => 'fa-solid fa-file-export'],
        ],
        'Akun Saya' => [
            ['label' => 'Ganti Password', 'path' => '/akun', 'icon' => 'fa-solid fa-key'],
        ],
    ],
];

$groups = $menusByDivisi[$contextDivisi] ?? $menusByDivisi['admin'];

// Jika admin sedang membuka modul divisi, tambahkan pintasan Administrasi di atas
if ($userDivisi === 'admin' && $contextDivisi !== 'admin') {
    $groups = array_merge([
        'Administrasi' => [
            ['label' => 'Kembali ke Portal Admin', 'path' => '/admin/portal', 'icon' => 'fa-solid fa-arrow-left'],
            ['label' => 'Kelola Pengguna', 'path' => '/admin/pengguna', 'icon' => 'fa-solid fa-users-gear'],
        ],
    ], $groups);
}

$divisionLabels = [
    'admin' => 'Administrator',
    'pkp' => 'Divisi PKP',
    'kepesertaan' => 'Divisi Kepesertaan',
    'yanfaskes' => 'Divisi Yanfaskes',
];

$requestQuery = is_array($currentQuery ?? null) ? $currentQuery : $_GET;

$isMenuActive = static function (string $itemPath) use ($requestPath, $requestQuery): bool {
    $itemBase = (string) (parse_url($itemPath, PHP_URL_PATH) ?: '/');
    $itemQueryStr = (string) (parse_url($itemPath, PHP_URL_QUERY) ?? '');
    $aliases = [
        '/admin/portal' => ['/portal', '/admin/portal'],
        '/admin/pengguna' => ['/pengguna', '/admin/pengguna'],
        '/admin/pengaturan' => ['/pengaturan', '/admin/pengaturan'],
        '/admin/backup' => ['/backup', '/admin/backup'],
    ];
    if (isset($aliases[$itemBase]) && in_array($requestPath, $aliases[$itemBase], true)) {
        return true;
    }
    if ($itemQueryStr !== '') {
        if ($requestPath !== $itemBase) {
            return false;
        }
        parse_str($itemQueryStr, $expectedQuery);
        foreach ($expectedQuery as $k => $v) {
            if ((string) ($requestQuery[$k] ?? '') !== (string) $v) {
                return false;
            }
        }
        return true;
    }
    if ($itemPath === '/pkp' && $requestPath === '/pkp') {
        $modul = trim((string) ($requestQuery['modul'] ?? $requestQuery['module'] ?? ''));
        return $modul === '';
    }
    if ($itemPath === '/yanfaskes' && in_array($requestPath, ['/yanfaskes', '/yanfaskes/dashboard'], true)) {
        return ($requestQuery['tab'] ?? '') !== 'penunjang';
    }
    if ($itemPath === '/yanfaskes?tab=penunjang' && in_array($requestPath, ['/yanfaskes', '/yanfaskes/dashboard'], true)) {
        return ($requestQuery['tab'] ?? '') === 'penunjang';
    }
    if ($itemPath === '/yanfaskes/rekap' && $requestPath === '/yanfaskes/rekap') {
        return ($requestQuery['tab'] ?? '') !== 'penunjang';
    }
    if ($itemPath === $requestPath) {
        return true;
    }
    if ($itemBase !== '/' && $requestPath === $itemBase) {
        return true;
    }
    return false;
};
?>
<aside id="smvSidebar" class="smv-sidebar" aria-label="Menu navigasi utama">
    <div class="smv-sb-brand">
        <img src="<?= $e($asset('img/LOGO-BPJS-Kesehatan.jpg')) ?>" alt="Logo BPJS Kesehatan" class="smv-sb-brand-logo">
        <div>
            <div class="smv-sb-brand-title">SIMONEV BPJS</div>
            <div class="smv-sb-brand-sub">Cabang Makassar</div>
        </div>
        <button id="smvSidebarClose" type="button" class="smv-sb-close" aria-label="Tutup menu navigasi">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <nav class="smv-sb-nav">
        <?php foreach ($groups as $groupName => $items): ?>
            <div class="smv-sb-group"><?= $e($groupName) ?></div>
            <ul class="smv-sb-list">
                <?php foreach ($items as $item): ?>
                    <?php $active = $isMenuActive($item['path']); ?>
                    <li>
                        <a href="<?= $e($url($item['path'])) ?>"
                           class="smv-sb-link<?= $active ? ' is-active' : '' ?>"
                           <?= $active ? 'aria-current="page"' : '' ?>>
                            <i class="<?= $e($item['icon']) ?> fa-fw" aria-hidden="true"></i>
                            <span><?= $e($item['label']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    </nav>

    <div class="smv-sb-footer">
        <span>SIMONEV v1.0</span>
        <span><?= $e($divisionLabels[$userDivisi] ?? strtoupper($userDivisi)) ?></span>
    </div>
</aside>
