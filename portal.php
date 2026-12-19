<?php
require_once __DIR__ . '/inc/ui.php';
require_admin();
$pdo = db();

// Ringkasan akun per divisi
$hit = [];
foreach ($pdo->query('SELECT divisi, COUNT(*) AS total, SUM(aktif) AS aktif FROM users GROUP BY divisi') as $r) $hit[$r['divisi']] = $r;
$total = 0; $aktif = 0;
foreach ($hit as $r) { $total += (int)$r['total']; $aktif += (int)$r['aktif']; }
$nonaktif = $total - $aktif;
$terakhir = $pdo->query('SELECT nama, username, divisi, login_terakhir FROM users WHERE login_terakhir IS NOT NULL ORDER BY login_terakhir DESC LIMIT 6')->fetchAll();
$ikon = ['pkp' => 'fa-comments', 'kepesertaan' => 'fa-file-invoice-dollar', 'yanfaskes' => 'fa-hospital'];

ui_head('Portal Admin', 'portal');
?>
<div class="ad-welcome no-print">
    <div>
        <h1>Selamat datang, <?= e($_SESSION['nama'] ?? 'Admin') ?></h1>
        <p>Portal admin SIMONEV BPJS. Pilih modul divisi atau kelola akun pegawai.</p>
    </div>
    <a class="btn" href="<?= e(app_url('pengguna.php')) ?>"><i class="fas fa-user-plus"></i> Kelola Pengguna</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="ad-card mb-0 h-100"><div class="ad-stat">
        <div class="ad-sico g"><i class="fas fa-users"></i></div>
        <div><div class="ad-sl">Total Pengguna</div><div class="ad-sv"><?= $total; ?></div><div class="ad-sn">Semua divisi dan admin</div></div>
    </div></div></div>
    <div class="col-md-4"><div class="ad-card mb-0 h-100"><div class="ad-stat">
        <div class="ad-sico b"><i class="fas fa-user-check"></i></div>
        <div><div class="ad-sl">Akun Aktif</div><div class="ad-sv"><?= $aktif; ?></div><div class="ad-sn">Dapat login saat ini</div></div>
    </div></div></div>
    <div class="col-md-4"><div class="ad-card mb-0 h-100"><div class="ad-stat">
        <div class="ad-sico r"><i class="fas fa-user-slash"></i></div>
        <div><div class="ad-sl">Akun Nonaktif</div><div class="ad-sv"><?= $nonaktif; ?></div><div class="ad-sn">Tidak dapat login</div></div>
    </div></div></div>
</div>

<h2 class="h6 fw-bold mb-3">Modul Divisi</h2>
<div class="row g-3 mb-4">
<?php foreach (DIVISI as $k => $d): $h = $hit[$k] ?? ['total' => 0, 'aktif' => 0]; ?>
    <div class="col-md-4">
        <a href="<?= e(app_url($d['home'])) ?>" class="ad-card ad-mod mb-0" style="--w:<?= e($d['warna']) ?>">
            <div class="ic"><i class="fas <?= e($ikon[$k] ?? 'fa-folder') ?>"></i></div>
            <h3><?= e($d['label']) ?></h3>
            <p><?= e($d['desc']) ?></p>
            <div class="ft"><span><i class="fas fa-user me-1"></i> <?= (int)$h['aktif']; ?> akun aktif</span><span class="go">Buka modul <i class="fas fa-arrow-right ms-1"></i></span></div>
        </a>
    </div>
<?php endforeach; ?>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="ad-card h-100">
            <div class="ad-ch"><h2><span class="ad-chip"><i class="fas fa-clock-rotate-left"></i></span> Login Terakhir</h2></div>
            <?php if ($terakhir): ?>
            <div class="ad-tbl-w">
                <table class="ad-tbl">
                    <thead><tr><th>Pengguna</th><th>Divisi</th><th>Waktu</th></tr></thead>
                    <tbody>
                    <?php foreach ($terakhir as $r): ?>
                        <tr>
                            <td><div class="ad-pu"><span class="ad-ava ava"><?= e(ui_inisial($r['nama'])); ?></span><div><b><?= e($r['nama']); ?></b><small>@<?= e($r['username']); ?></small></div></div></td>
                            <td><?= ui_badge_divisi($r['divisi']); ?></td>
                            <td class="text-muted"><?= e(date('d/m/Y H:i', strtotime($r['login_terakhir']))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="ad-empty"><i class="fas fa-clock"></i>Belum ada riwayat login.</div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="ad-card h-100">
            <div class="ad-ch"><h2><span class="ad-chip"><i class="fas fa-bolt"></i></span> Akses Cepat</h2></div>
            <div class="ad-cb d-grid gap-2">
                <a class="btn btn-kpo justify-content-start" href="<?= e(app_url('pengguna.php')) ?>"><i class="fas fa-user-plus"></i> Tambah akun pegawai</a>
                <a class="btn btn-kpo justify-content-start" href="<?= e(app_url('pengaturan.php')) ?>"><i class="fas fa-sliders-h"></i> Pengaturan iuran &amp; BAR</a>
                <?php if (is_file(__DIR__ . '/backup.php')): ?><a class="btn btn-kpo justify-content-start" href="<?= e(app_url('backup.php')) ?>"><i class="fas fa-database"></i> Backup database &amp; lampiran</a><?php endif; ?>
                <a class="btn btn-kpo justify-content-start" href="<?= e(app_url('akun.php')) ?>"><i class="fas fa-key"></i> Ganti password saya</a>
                <div class="ad-hint mt-2"><i class="fas fa-shield-halved mt-1"></i><span>Akun terkunci otomatis 10 menit setelah 5 kali salah password. Admin dapat mereset password dari halaman Kelola Pengguna.</span></div>
            </div>
        </div>
    </div>
</div>
<?php ui_foot();
