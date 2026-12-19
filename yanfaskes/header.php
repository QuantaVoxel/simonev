<?php require_once __DIR__ . '/config.php'; require_login_modul(); $judul = $judul ?? 'Rekredensialing'; $jenis_nav = jenis_aktif(); $tahun_nav = tahun_aktif(); $daftar_tahun = rk_daftar_tahun(db());
$skrip = basename($_SERVER['SCRIPT_NAME']);
$di_penunjang = ($skrip === 'penunjang.php');
$di_dash_penunjang = ($skrip === 'dashboard.php' && ($_GET['tab'] ?? '') === 'penunjang');
$di_rekap_penunjang = ($skrip === 'rekap.php' && ($_GET['tab'] ?? '') === 'penunjang');
$di_tab_penunjang = ($di_dash_penunjang || $di_rekap_penunjang);
$penunjang_nav = strtoupper(trim((string)($_GET['jenis'] ?? 'APOTEK')));
if (!in_array($penunjang_nav, ['APOTEK', 'LAB', 'OPTIK'], true)) $penunjang_nav = 'APOTEK';

// Ikon garis (SVG satu warna, mengikuti warna teks)
if (!function_exists('rk_ikon')) {
    function rk_ikon(string $n, int $u = 18): string {
        static $p = [
            'grid'      => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
            'chart'     => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
            'home'      => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
            'hospital'  => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M12 8v8M8 12h8"/>',
            'pill'      => '<path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"/><path d="m8.5 8.5 7 7"/>',
            'flask'     => '<path d="M9 3h6"/><path d="M10 3v6l-5 9a2 2 0 0 0 1.7 3h10.6a2 2 0 0 0 1.7-3l-5-9V3"/><path d="M7.5 14h9"/>',
            'eye'       => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
            'clipboard' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>',
            'upload'    => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
            'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
            'users'     => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            'layout'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/>',
            'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
            'menu'      => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
            'shield'    => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        ];
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $u . '" height="' . $u . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
    }
}

$export_href = $di_penunjang
    ? ('export.php?jenis=' . urlencode($penunjang_nav))
    : ($di_tab_penunjang ? 'export.php?jenis=PENUNJANG' : 'export.php');
$di_daftar = in_array($skrip, ['index.php', 'detail.php', 'faskes_form.php'], true);
$di_fkrtl = ($di_daftar && $jenis_nav === 'FKRTL') || in_array($skrip, ['fkrtl_rekap.php', 'checklist.php'], true);
$menu = [
    'Ringkasan'  => [['Dashboard', 'dashboard.php', 'grid', $skrip === 'dashboard.php' && !$di_dash_penunjang], ['Rekap', 'rekap.php', 'chart', $skrip === 'rekap.php' && !$di_rekap_penunjang]],
    'Data Faskes' => [['Daftar FKTP', 'index.php?jenis=FKTP', 'home', $di_daftar && $jenis_nav === 'FKTP'],
                      ['Daftar FKRTL', 'index.php?jenis=FKRTL', 'hospital', $di_fkrtl]],
    'Faskes Penunjang' => [
                      ['Dashboard Penunjang', 'dashboard.php?tab=penunjang', 'grid', $di_dash_penunjang],
                      ['Rekap Penunjang', 'rekap.php?tab=penunjang', 'chart', $di_rekap_penunjang],
                      ['Apotek', 'penunjang.php?jenis=APOTEK', 'pill', $di_penunjang && $penunjang_nav === 'APOTEK'],
                      ['Lab', 'penunjang.php?jenis=LAB', 'flask', $di_penunjang && $penunjang_nav === 'LAB'],
                      ['Optik', 'penunjang.php?jenis=OPTIK', 'eye', $di_penunjang && $penunjang_nav === 'OPTIK'],
    ],
    'Data'       => [['Import', 'import.php', 'upload', $skrip === 'import.php'],
                     ['Export CSV', $export_href, 'download', false],
                     ['Pusat Export', 'export.php?pilih=1', 'clipboard', $skrip === 'export.php']],
];
if (is_admin()) $menu['Administrasi'] = [['Portal', app_url('portal.php'), 'layout', false], ['Pengguna', app_url('pengguna.php'), 'users', false]];

// Tombol jenis faskes (FKTP/FKRTL): halaman yang bergantung jenis tetap di halaman yang sama; halaman rincian kembali ke daftar
$jenis_di_halaman = in_array($skrip, ['dashboard.php', 'index.php', 'rekap.php', 'import.php'], true);
$nama_user = (string)($_SESSION['nama'] ?? ''); $inisial = mb_strtoupper(mb_substr($nama_user !== '' ? $nama_user : 'U', 0, 1));
$divisi_user = is_admin() ? 'Admin' : (DIVISI[$_SESSION['divisi_key'] ?? '']['label'] ?? '');
?>
<!doctype html>
<html lang="id"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> - SIMONEV BPJS</title>
<link rel="icon" type="image/png" href="<?= e(app_url('kepesertaan/assets/logo-bpjs.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="tema.css?v=<?= (int)@filemtime(__DIR__ . '/tema.css') ?>" rel="stylesheet">
</head><body>
<div class="rk-shell">
<aside class="rk-side no-print" id="rkSide" aria-label="Menu utama">
  <a class="rk-brand" href="dashboard.php"><span class="rk-logo"><img src="<?= e(app_url('kepesertaan/assets/logo-bpjs.png')) ?>" alt="Logo BPJS Kesehatan"></span><span><b>SIMONEV BPJS</b><small>Rekredensialing</small></span></a>
  <nav class="rk-nav">
  <?php foreach ($menu as $grup => $butir): ?>
    <div class="rk-label"><?= e($grup) ?></div>
    <?php foreach ($butir as [$lbl, $href, $ik, $aktif]): ?>
    <a href="<?= e($href) ?>" class="<?= $aktif ? 'aktif' : '' ?>" <?= $aktif ? 'aria-current="page"' : '' ?>><?= rk_ikon($ik) ?><span><?= e($lbl) ?></span></a>
    <?php endforeach; ?>
  <?php endforeach; ?>
  </nav>
  <div class="rk-user">
    <div class="d-flex align-items-center gap-2 mb-2"><span class="rk-av"><?= e($inisial) ?></span>
      <div class="min-w-0"><a class="nama" href="<?= e(app_url('akun.php')) ?>" title="Ganti password"><?= e($nama_user) ?></a><small><?= e($divisi_user) ?></small></div></div>
    <form method="post" action="<?= e(app_url('logout.php')) ?>"><?= csrf_field() ?><button class="btn-keluar"><?= rk_ikon('logout', 16) ?> Keluar</button></form>
  </div>
</aside>
<div class="rk-overlay no-print" id="rkOverlay"></div>
<div class="rk-main">
<header class="rk-top no-print">
  <button class="rk-burger" id="rkBurger" type="button" aria-label="Buka menu"><?= rk_ikon('menu', 20) ?></button>
  <div class="rk-crumb">Yanfaskes &nbsp;/&nbsp; <b><?= e($judul) ?></b></div>
  <div class="rk-seg" role="group" aria-label="Jenis faskes">
  <?php if ($di_penunjang): ?>
    <?php foreach (['APOTEK' => 'Apotek', 'LAB' => 'Lab', 'OPTIK' => 'Optik'] as $pj => $pl): ?>
      <a href="penunjang.php?jenis=<?= e($pj) ?>" class="<?= $pj === $penunjang_nav ? 'aktif' : '' ?>"><?= e($pl) ?></a>
    <?php endforeach; ?>
  <?php else: ?>
    <?php foreach (JENIS_FASKES as $j): $h = $jenis_di_halaman ? $skrip . '?jenis=' . $j : 'index.php?jenis=' . $j; ?>
      <a href="<?= e($h) ?>" class="<?= (!$di_tab_penunjang && $j === $jenis_nav) ? 'aktif' : '' ?>"><?= e($j) ?></a>
    <?php endforeach; ?>
    <?php if (in_array($skrip, ['dashboard.php', 'rekap.php'], true)): ?>
      <a href="<?= e($skrip) ?>?tab=penunjang" class="<?= $di_tab_penunjang ? 'aktif' : '' ?>">Penunjang</a>
    <?php endif; ?>
  <?php endif; ?>
  </div>
  <?php
  $tahun_di_halaman = in_array($skrip, ['dashboard.php', 'index.php', 'rekap.php', 'import.php', 'penunjang.php', 'export.php'], true);
  $tahun_action = $tahun_di_halaman ? $skrip : 'index.php';
  $tahun_params = $tahun_di_halaman ? $_GET : ['jenis' => $jenis_nav];
  unset($tahun_params['tahun'], $tahun_params['page'], $tahun_params['detail'], $tahun_params['open']);
  ?>
  <form method="get" action="<?= e($tahun_action) ?>" class="d-flex align-items-center gap-1 ms-2">
    <?php foreach ($tahun_params as $pk => $pv): if (is_array($pv)) continue; ?>
      <input type="hidden" name="<?= e((string)$pk) ?>" value="<?= e((string)$pv) ?>">
    <?php endforeach; ?>
    <label for="rkTahunSel" class="small text-muted fw-semibold d-none d-sm-inline">Tahun</label>
    <select id="rkTahunSel" name="tahun" class="form-select form-select-sm" style="width:auto;min-width:84px;font-weight:600" onchange="this.form.submit()" aria-label="Pilih tahun periode">
      <?php foreach ($daftar_tahun as $thOpt): ?>
        <option value="<?= (int)$thOpt ?>" <?= (int)$thOpt === $tahun_nav ? 'selected' : '' ?>><?= (int)$thOpt ?></option>
      <?php endforeach; ?>
    </select>
  </form>
</header>
<main class="rk-content">
