<?php

declare(strict_types=1);

/**
 * View: Portal Admin (GET /portal & /admin/portal).
 * Variabel dari PortalController: $namaAdmin, $summary, $modules, $recentLogins, $systemInfo.
 */

$pageActions = '<a href="' . $e($url('/pengguna')) . '" class="smv-btn smv-btn-primary">'
    . '<i class="fa-solid fa-user-plus" aria-hidden="true"></i>'
    . '<span>Kelola Pengguna</span>'
    . '</a>';

$divisiBadgeMap = [
    'admin' => ['label' => 'Admin', 'class' => 'smv-badge-info'],
    'pkp' => ['label' => 'PKP', 'class' => 'smv-badge-success'],
    'kepesertaan' => ['label' => 'Kepesertaan', 'class' => 'smv-badge-info'],
    'yanfaskes' => ['label' => 'Yanfaskes', 'class' => 'smv-badge-warning'],
];

$initials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $out .= mb_strtoupper(mb_substr($part, 0, 1));
        }
    }
    return $out !== '' ? $out : 'U';
};
?>

<div class="smv-card mb-4">
    <div class="smv-card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <h2 class="h5 fw-bold mb-1">Selamat datang, <?= $e($namaAdmin ?? 'Administrator') ?></h2>
            <p class="text-muted mb-0">
                Portal admin SIMONEV BPJS Cabang Makassar. Pilih modul divisi atau kelola akun dan pengaturan sistem.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <span class="smv-badge smv-badge-neutral">
                PHP <?= $e($systemInfo['php_version'] ?? PHP_VERSION) ?>
            </span>
            <span class="smv-badge smv-badge-neutral">
                DB <?= $e($systemInfo['db_version'] ?? '-') ?>
            </span>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="smv-stat-card">
            <div class="smv-stat-icon is-blue" aria-hidden="true">
                <i class="fa-solid fa-users"></i>
            </div>
            <div>
                <div class="smv-stat-label">Total Pengguna</div>
                <div class="smv-stat-value smv-num"><?= (int) ($summary['total'] ?? 0) ?></div>
                <div class="smv-stat-sub">Semua divisi dan admin</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="smv-stat-card">
            <div class="smv-stat-icon is-green" aria-hidden="true">
                <i class="fa-solid fa-user-check"></i>
            </div>
            <div>
                <div class="smv-stat-label">Akun Aktif</div>
                <div class="smv-stat-value smv-num"><?= (int) ($summary['aktif'] ?? 0) ?></div>
                <div class="smv-stat-sub">Dapat masuk saat ini</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="smv-stat-card">
            <div class="smv-stat-icon is-red" aria-hidden="true">
                <i class="fa-solid fa-user-slash"></i>
            </div>
            <div>
                <div class="smv-stat-label">Akun Nonaktif</div>
                <div class="smv-stat-value smv-num"><?= (int) ($summary['nonaktif'] ?? 0) ?></div>
                <div class="smv-stat-sub">Akses ditangguhkan</div>
            </div>
        </div>
    </div>
</div>

<div class="d-flex align-items-center justify-content-between mb-3">
    <h2 class="h6 fw-bold mb-0">Pintu Masuk Modul &amp; Administrasi</h2>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($modules as $mod): ?>
        <div class="col-md-6 col-xl-4">
            <a href="<?= $e($url((string) $mod['url'])) ?>" class="smv-mod-card is-<?= $e($mod['key']) ?>">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="smv-chip" aria-hidden="true">
                        <i class="<?= $e($mod['icon']) ?>"></i>
                    </span>
                    <span class="smv-badge <?= $e($mod['status_class']) ?>">
                        <?= $e($mod['status_label']) ?>
                    </span>
                </div>
                <h3><?= $e($mod['title']) ?></h3>
                <p><?= $e($mod['description']) ?></p>
                <div class="smv-mod-foot">
                    <span>
                        <i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i>
                        <?= $e($mod['meta']) ?>
                    </span>
                    <span class="fw-semibold text-primary">
                        Buka <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                    </span>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="smv-card h-100">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>
                    <span>Login Terakhir</span>
                </h2>
                <span class="small text-muted">6 aktivitas terbaru</span>
            </div>
            <div class="smv-card-body p-0">
                <?php if (!empty($recentLogins)): ?>
                    <div class="smv-table-wrap">
                        <table class="smv-table">
                            <thead>
                                <tr>
                                    <th>Pengguna</th>
                                    <th>Divisi</th>
                                    <th>Waktu Masuk</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentLogins as $row): ?>
                                    <?php
                                    $divKey = strtolower((string) ($row['divisi'] ?? 'admin'));
                                    $badge = $divisiBadgeMap[$divKey] ?? ['label' => strtoupper($divKey), 'class' => 'smv-badge-neutral'];
                                    $loginAt = (string) ($row['login_terakhir'] ?? '');
                                    $formattedTime = $loginAt !== '' ? date('d/m/Y H:i', strtotime($loginAt)) : '-';
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="smv-avatar" aria-hidden="true"><?= $e($initials((string) ($row['nama'] ?? ''))) ?></span>
                                                <div>
                                                    <div class="fw-semibold"><?= $e($row['nama'] ?? '') ?></div>
                                                    <div class="small text-muted">@<?= $e($row['username'] ?? '') ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="smv-badge <?= $e($badge['class']) ?>"><?= $e($badge['label']) ?></span>
                                        </td>
                                        <td class="text-muted smv-num"><?= $e($formattedTime) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="smv-empty">
                        <i class="fa-solid fa-clock" aria-hidden="true"></i>
                        <p class="mb-0">Belum ada riwayat login yang tercatat.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="smv-card h-100">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-bolt" aria-hidden="true"></i></span>
                    <span>Akses Cepat</span>
                </h2>
            </div>
            <div class="smv-card-body d-grid gap-2">
                <a href="<?= $e($url('/pengguna')) ?>" class="smv-btn smv-btn-outline justify-content-start">
                    <i class="fa-solid fa-user-plus fa-fw" aria-hidden="true"></i>
                    <span>Tambah atau kelola akun pegawai</span>
                </a>
                <a href="<?= $e($url('/pengaturan')) ?>" class="smv-btn smv-btn-outline justify-content-start">
                    <i class="fa-solid fa-sliders fa-fw" aria-hidden="true"></i>
                    <span>Pengaturan iuran &amp; judul BAR</span>
                </a>
                <a href="<?= $e($url('/admin/backup')) ?>" class="smv-btn smv-btn-outline justify-content-start">
                    <i class="fa-solid fa-database fa-fw" aria-hidden="true"></i>
                    <span>Backup database &amp; lampiran (.zip)</span>
                </a>
                <a href="<?= $e($url('/akun')) ?>" class="smv-btn smv-btn-outline justify-content-start">
                    <i class="fa-solid fa-key fa-fw" aria-hidden="true"></i>
                    <span>Ganti password akun saya</span>
                </a>
                <div class="smv-alert smv-alert-info mt-2 mb-0" role="note">
                    <div class="smv-alert-body">
                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                        <span>
                            Akun terkunci otomatis 10 menit setelah 5 kali salah password. Admin dapat mereset password sekaligus membuka kunci dari menu Kelola Pengguna.
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
