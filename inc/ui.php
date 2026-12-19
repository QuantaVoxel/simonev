<?php
// Kerangka halaman untuk halaman tingkat atas (portal, pengguna, akun). Modul punya tampilan sendiri.
require_once __DIR__ . '/bootstrap.php';

function ui_inisial(string $nama): string {
    $nama = trim($nama) !== '' ? trim($nama) : 'U';
    return strtoupper(function_exists('mb_substr') ? mb_substr($nama, 0, 1) : substr($nama, 0, 1));
}

/** $aktif: 'portal' | 'pengguna' | 'pengaturan' | 'akun' */
function ui_head(string $judul, string $aktif = ''): void {
    $nama = (string)($_SESSION['nama'] ?? '');
    $admin = is_admin();
    $labelDivisi = $admin ? 'Administrator' : (DIVISI[$_SESSION['divisi_key'] ?? '']['label'] ?? '');
    $ikon = ['pkp' => 'fa-comments', 'kepesertaan' => 'fa-file-invoice-dollar', 'yanfaskes' => 'fa-hospital'];
    $cls = fn(string $k) => $aktif === $k ? ' active' : '';
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> - SIMONEV BPJS</title>
<link rel="icon" type="image/png" href="<?= e(app_url('kepesertaan/assets/logo-bpjs.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
:root{
  --p:#008b45;--pd:#006934;--ps:#e6f6ee;
  --ac:#0b5698;--acs:#eaf3fb;--navy:#162552;
  --sb:#0b2340;--sb2:#083834;--sb3:#072d28;
  --bg:#f2f6f7;--bd:#e0e8e6;--tx:#182622;--mu:#60706a;
  --dg:#c62f3b;--dgs:#fdecee;
  --sw:266px;--th:66px;--r:14px;
  --sh:0 1px 2px rgba(11,35,64,.04),0 6px 20px rgba(11,35,64,.05);
}
body.ad{background:var(--bg);color:var(--tx);font-family:'Inter','Segoe UI',system-ui,Arial,sans-serif;font-size:14px;-webkit-font-smoothing:antialiased}
body.ad h1,body.ad h2,body.ad h3,body.ad h5,body.ad h6{font-family:'Plus Jakarta Sans','Inter',sans-serif}
.ad :focus-visible{outline:3px solid rgba(11,86,152,.35);outline-offset:2px;border-radius:6px}
.ad-side{
  position:fixed;inset:0 auto 0 0;width:var(--sw);z-index:1040;
  background:linear-gradient(180deg,var(--sb) 0%,var(--sb2) 55%,var(--sb3) 100%);
  color:#d9e9e5;display:flex;flex-direction:column;transition:transform .28s ease;
  box-shadow:4px 0 24px rgba(8,24,42,.12);
}
.ad-side::before{content:"";height:4px;flex:none;background:linear-gradient(90deg,#1e255e 0%,#0b5698 48%,#00a859 100%)}
.ad-brand{display:flex;align-items:center;gap:12px;padding:0 20px;height:62px;border-bottom:1px solid rgba(255,255,255,.09);text-decoration:none;color:#fff}
.ad-brand:hover{color:#fff}
.ad-mark{width:42px;height:42px;border-radius:11px;background:#fff;display:grid;place-items:center;flex:none;padding:4px;overflow:hidden;box-shadow:0 3px 10px rgba(0,0,0,.22)}
.ad-mark img{width:100%;height:100%;object-fit:contain;display:block}
.ad-brand strong{display:block;font-size:14.5px;font-weight:800;letter-spacing:-.1px;line-height:1.2}
.ad-brand span.s{font-size:11px;color:#9ac0cc;font-weight:500}
.ad-nav{padding:16px 12px;overflow-y:auto;flex:1}
.ad-lbl{font-size:10.5px;text-transform:uppercase;letter-spacing:1.2px;color:#7da6b2;padding:10px 12px 6px;font-weight:700}
.ad-link{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:10px;color:#cde0e2;text-decoration:none;font-weight:500;font-size:13.5px;margin-bottom:3px;position:relative;white-space:nowrap;transition:background .16s,color .16s,transform .16s}
.ad-link i{width:18px;text-align:center;font-size:15px;opacity:.88}.ad-link:hover{background:rgba(255,255,255,.09);color:#fff}
.ad-link.active{background:rgba(255,255,255,.15);color:#fff;font-weight:600;box-shadow:inset 0 1px 0 rgba(255,255,255,.08)}
.ad-link.active::before{content:"";position:absolute;left:-12px;top:7px;bottom:7px;width:4px;border-radius:0 4px 4px 0;background:#22c55e;box-shadow:0 0 10px rgba(34,197,94,.6)}
.ad-foot{padding:14px 20px;border-top:1px solid rgba(255,255,255,.09);font-size:11px;color:#8ab1bc}
.ad-ov{position:fixed;inset:0;background:rgba(8,24,38,.5);z-index:1035;opacity:0;visibility:hidden;transition:opacity .25s,visibility .25s}
.ad-top{
  position:fixed;top:0;left:var(--sw);right:0;height:var(--th);z-index:1030;
  background:rgba(255,255,255,.94);backdrop-filter:saturate(1.4) blur(10px);
  border-bottom:1px solid var(--bd);display:flex;align-items:center;justify-content:space-between;padding:0 26px;
}
.ad-top::before{content:"";position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,#1e255e 0%,#0b5698 48%,#009b4c 100%)}
.ad-tg{width:40px;height:40px;border:1px solid var(--bd);background:#fff;border-radius:10px;display:none;place-items:center;color:var(--tx);cursor:pointer}
.ad-user{display:flex;align-items:center;gap:12px;background:none;border:1px solid transparent;padding:5px 10px;border-radius:12px;text-align:right;cursor:pointer;transition:background .15s,border-color .15s}
.ad-user:hover{background:#f3f8f7;border-color:var(--bd)}
.ad-ava{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;flex:none;background:linear-gradient(135deg,var(--ac),var(--p));color:#fff;font-weight:700;font-size:14px;box-shadow:0 2px 8px rgba(11,86,152,.22)}
.ad-um strong{display:block;font-size:13px;text-transform:uppercase;letter-spacing:.2px;line-height:1.25;color:var(--tx)}.ad-um span{font-size:11.5px;color:var(--mu)}
.ad-menu{border:1px solid var(--bd);border-radius:12px;box-shadow:0 14px 36px rgba(11,35,64,.14);padding:6px;min-width:215px}.ad-menu .dropdown-item{border-radius:8px;font-size:13px;padding:9px 12px}
.ad-main{margin-left:var(--sw);padding-top:var(--th);min-height:100vh}
.ad-content{padding:28px;max-width:1280px;margin:0 auto}
.ad-crumb{font-size:12.5px;color:var(--mu);margin-bottom:6px}.ad-crumb a{color:var(--mu);text-decoration:none}.ad-crumb a:hover{color:var(--ac)}.ad-crumb .sep{margin:0 6px;opacity:.5}
.ad-ph{display:flex;flex-wrap:wrap;gap:14px;justify-content:space-between;align-items:flex-end;margin-bottom:22px}
.ad-ph h1{font-size:22px;font-weight:800;margin:0;letter-spacing:-.3px;color:#11233b}.ad-ph p{margin:3px 0 0;color:var(--mu)}
.ad-card{background:#fff;border:1px solid var(--bd);border-radius:var(--r);box-shadow:var(--sh);margin-bottom:22px;overflow:hidden}
.ad-ch{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:16px 22px;border-bottom:1px solid var(--bd);background:#fbfdfd}
.ad-ch h2{font-size:15px;font-weight:700;margin:0;display:flex;align-items:center;gap:10px;color:#11233b}
.ad-chip{width:32px;height:32px;border-radius:9px;display:grid;place-items:center;font-size:14px;background:var(--ps);color:var(--p);flex:none}
.ad-cb{padding:22px}
.ad-stat{display:flex;gap:16px;align-items:center;padding:22px;height:100%}
.ad-sico{width:56px;height:56px;border-radius:15px;display:grid;place-items:center;font-size:22px;flex:none}
.ad-sico.g{background:var(--ps);color:var(--p)}.ad-sico.b{background:var(--acs);color:var(--ac)}.ad-sico.r{background:var(--dgs);color:var(--dg)}
.ad-sl{font-size:12.5px;color:var(--mu);font-weight:600}.ad-sv{font-size:28px;font-weight:800;letter-spacing:-.5px;line-height:1.15;color:#11233b;font-variant-numeric:tabular-nums}.ad-sn{font-size:12px;color:var(--mu)}
.ad-mod{display:block;text-decoration:none!important;color:var(--tx)!important;padding:22px;height:100%;border-top:4px solid var(--w);transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease}
.ad-mod:hover{transform:translateY(-3px);box-shadow:0 14px 30px rgba(11,35,64,.11)}
.ad-mod .ic{width:50px;height:50px;border-radius:14px;display:grid;place-items:center;font-size:20px;margin-bottom:14px;background:color-mix(in srgb,var(--w) 12%,white);color:var(--w)}
.ad-mod h3{font-size:16.5px;font-weight:800;margin:0 0 4px;color:#11233b}.ad-mod p{color:var(--mu);margin:0 0 14px;font-size:13px;min-height:38px}
.ad-mod .ft{display:flex;justify-content:space-between;align-items:center;font-size:12.5px;color:var(--mu);border-top:1px solid var(--bd);padding-top:12px}
.ad-mod .go{color:var(--w);font-weight:700}
.ad-tbl-w{overflow:auto}.ad-tbl{width:100%;border-collapse:separate;border-spacing:0;font-size:13px;margin:0}
.ad-tbl thead th{background:#f2f7f6;color:#23433b;font-weight:700;font-size:11.5px;text-transform:uppercase;letter-spacing:.45px;padding:12px 16px;border-bottom:1px solid var(--bd);white-space:nowrap}
.ad-tbl tbody td{padding:12px 16px;border-bottom:1px solid #edf2f0;vertical-align:middle}.ad-tbl tbody tr:hover td{background:#f5faf8}
.ad-tbl .num{width:48px;text-align:center;color:var(--mu)}
.ad-pu{display:flex;align-items:center;gap:12px}.ad-pu .ava{width:36px;height:36px;font-size:13px}
.ad-pu b{display:block;font-weight:600;color:#11233b}.ad-pu small{color:var(--mu)}
.ad-b{display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:700;letter-spacing:.3px;padding:4px 10px;border-radius:999px;text-transform:uppercase;white-space:nowrap}
.ad-b.on{background:var(--ps);color:var(--pd)}.ad-b.off{background:#eef2f0;color:var(--mu)}.ad-b.me{background:var(--acs);color:var(--ac)}
.ad-empty{text-align:center;padding:40px 16px;color:var(--mu)}.ad-empty i{font-size:32px;color:#b7c9c0;display:block;margin-bottom:10px}
.ad .form-label{font-size:12.5px;font-weight:600;color:#334740;margin-bottom:6px}
.ad .form-control,.ad .form-select{border-color:#d1ded8;border-radius:10px;font-size:14px;padding:.55rem .85rem}
.ad .form-select{padding-right:2.25rem}
.ad .form-control:focus,.ad .form-select:focus{border-color:var(--p);box-shadow:0 0 0 .22rem rgba(0,139,69,.15)}
.ad .input-group-text,.ad .input-group .btn{border-color:#d1ded8}.ad .input-group-text{background:#f4f8f7;color:var(--mu)}
.ad .btn{border-radius:10px;font-weight:600;font-size:13.5px;padding:.5rem 1.05rem;display:inline-flex;align-items:center;gap:8px;justify-content:center;transition:all .15s ease}
.ad .btn-sm{font-size:12.5px;padding:.38rem .75rem}
.ad .btn-kp{background:var(--p);border-color:var(--p);color:#fff;box-shadow:0 2px 6px rgba(0,139,69,.22)}.ad .btn-kp:hover{background:var(--pd);border-color:var(--pd);color:#fff}
.ad .btn-kpo{background:#fff;border:1px solid #b9d5c8;color:var(--pd)}.ad .btn-kpo:hover{background:var(--ps);border-color:var(--p);color:var(--pd)}
.ad .btn-gh{background:#fff;border:1px solid var(--bd);color:var(--tx)}.ad .btn-gh:hover{background:#f2f6f5}
.ad .btn-ic{width:34px;height:34px;padding:0;border-radius:9px;background:#fff;border:1px solid var(--bd)}
.ad .btn-ic.warn{color:#8a5a0d}.ad .btn-ic.warn:hover{background:#fdf3e1;border-color:#e5c88e}
.ad .btn-ic.blue{color:var(--ac)}.ad .btn-ic.blue:hover{background:var(--acs);border-color:#b7d1ea}
.ad .btn-ic.red{color:var(--dg)}.ad .btn-ic.red:hover{background:var(--dgs);border-color:#f0b8be}
.ad .btn-ic.gray{color:var(--mu)}.ad .btn-ic.gray:hover{background:#eef2f0}
.ad .alert{border:0;border-radius:11px;font-size:13.5px;display:flex;align-items:center;gap:10px}
.ad .alert-success{background:var(--ps);color:var(--pd)}.ad .alert-danger{background:var(--dgs);color:var(--dg)}
.ad .modal-content{border:0;border-radius:16px;box-shadow:0 24px 60px rgba(8,24,42,.3)}
.ad-mi{width:56px;height:56px;border-radius:50%;display:grid;place-items:center;font-size:22px;margin:0 auto 14px}
.ad-mi.red{background:var(--dgs);color:var(--dg)}.ad-mi.blue{background:var(--acs);color:var(--ac)}
.ad-search{position:relative;min-width:260px}.ad-search i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--mu);font-size:13px}
.ad .ad-search .form-control{padding-left:36px}
.ad-hint{display:flex;gap:10px;align-items:flex-start;background:var(--acs);color:#124472;border-radius:11px;padding:12px 15px;font-size:12.5px}
.ad-meter{height:6px;border-radius:6px;background:#eef2f0;overflow:hidden;margin-top:8px}.ad-meter i{display:block;height:100%;width:0;border-radius:6px;transition:width .2s,background .2s}
.ad-welcome{
  background:linear-gradient(125deg,#132a5c 0%,#0b5698 48%,#008b45 100%);
  color:#fff;border-radius:var(--r);padding:28px 30px;margin-bottom:22px;
  display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;
  box-shadow:0 10px 28px rgba(11,35,64,.16);position:relative;overflow:hidden;
}
.ad-welcome::after{content:"";position:absolute;right:-40px;top:-40px;width:190px;height:190px;border-radius:50%;background:rgba(255,255,255,.07);pointer-events:none}
.ad-welcome h1{font-size:23px;font-weight:800;margin:0 0 4px;letter-spacing:-.2px}.ad-welcome p{margin:0;opacity:.9}
.ad-welcome .btn{background:#fff;color:#11233b;border:0;font-weight:700;box-shadow:0 4px 12px rgba(0,0,0,.15);position:relative;z-index:1}
.ad-welcome .btn:hover{background:#f2f7f5;color:var(--pd)}
@media (max-width:991.98px){.ad-side{transform:translateX(-100%)}.ad-top{left:0;padding:0 16px}.ad-main{margin-left:0}.ad-content{padding:20px 16px}.ad-tg{display:grid}.ad-um{display:none}
body.ad-open .ad-side{transform:none;box-shadow:12px 0 40px rgba(0,0,0,.3)}body.ad-open .ad-ov{opacity:1;visibility:visible}.ad-search{min-width:100%}}
@media print{.ad-side,.ad-top,.ad-ov,.no-print{display:none!important}.ad-main{margin:0;padding:0}}
</style></head>
<body class="ad">
<aside class="ad-side" aria-label="Navigasi">
 <a class="ad-brand" href="<?= e(home_url()) ?>"><span class="ad-mark"><img src="<?= e(app_url('kepesertaan/assets/logo-bpjs.png')) ?>" alt="Logo BPJS Kesehatan"></span><span><strong>SIMONEV BPJS</strong><span class="s">Cabang Makassar</span></span></a>
 <nav class="ad-nav">
  <?php if ($admin): ?>
   <div class="ad-lbl">Administrasi</div>
   <a class="ad-link<?= $cls('portal') ?>" href="<?= e(app_url('portal.php')) ?>"><i class="fas fa-th-large"></i> Portal Admin</a>
   <a class="ad-link<?= $cls('pengguna') ?>" href="<?= e(app_url('pengguna.php')) ?>"><i class="fas fa-users-cog"></i> Kelola Pengguna</a>
   <a class="ad-link<?= $cls('pengaturan') ?>" href="<?= e(app_url('pengaturan.php')) ?>"><i class="fas fa-sliders-h"></i> Pengaturan</a>
   <div class="ad-lbl mt-2">Modul Divisi</div>
   <?php foreach (DIVISI as $k => $d): ?>
    <a class="ad-link" href="<?= e(app_url($d['home'])) ?>"><i class="fas <?= e($ikon[$k] ?? 'fa-folder') ?>"></i> <?= e($d['label']) ?></a>
   <?php endforeach; ?>
  <?php else: ?>
   <div class="ad-lbl">Menu</div>
   <a class="ad-link" href="<?= e(home_url()) ?>"><i class="fas fa-arrow-left"></i> Kembali ke Modul</a>
  <?php endif; ?>
  <div class="ad-lbl mt-2">Akun Saya</div>
  <a class="ad-link<?= $cls('akun') ?>" href="<?= e(app_url('akun.php')) ?>"><i class="fas fa-key"></i> Ganti Password</a>
 </nav>
 <div class="ad-foot">SIMONEV BPJS &middot; <?= $admin ? 'Administrator' : 'Pegawai' ?></div>
</aside>
<div class="ad-ov" id="adOv"></div>
<header class="ad-top no-print">
 <button class="ad-tg" id="adTg" type="button" aria-label="Menu"><i class="fas fa-bars"></i></button>
 <span></span>
 <div class="dropdown">
  <button class="ad-user" type="button" data-bs-toggle="dropdown" aria-expanded="false">
   <span class="ad-um"><strong><?= e($nama) ?></strong><span><?= e($labelDivisi) ?></span></span>
   <span class="ad-ava"><?= e(ui_inisial($nama)) ?></span><i class="fas fa-chevron-down small text-muted"></i>
  </button>
  <ul class="dropdown-menu dropdown-menu-end ad-menu mt-2">
   <li><a class="dropdown-item" href="<?= e(app_url('akun.php')) ?>"><i class="fas fa-key me-2 text-muted"></i> Ganti Password</a></li>
   <?php if ($admin): ?><li><a class="dropdown-item" href="<?= e(app_url('portal.php')) ?>"><i class="fas fa-th-large me-2 text-muted"></i> Portal Admin</a></li><li><a class="dropdown-item" href="<?= e(app_url('pengaturan.php')) ?>"><i class="fas fa-sliders-h me-2 text-muted"></i> Pengaturan</a></li><?php if (is_file(__DIR__ . '/../backup.php')): ?><li><a class="dropdown-item" href="<?= e(app_url('backup.php')) ?>"><i class="fas fa-database me-2 text-muted"></i> Backup &amp; Keamanan</a></li><?php endif; ?><?php endif; ?>
   <li><hr class="dropdown-divider"></li>
   <li><form method="post" action="<?= e(app_url('logout.php')) ?>"><?= csrf_field() ?><button class="dropdown-item text-danger fw-semibold"><i class="fas fa-sign-out-alt me-2"></i> Keluar</button></form></li>
  </ul>
 </div>
</header>
<main class="ad-main"><div class="ad-content">
<?php }

/** Judul halaman + breadcrumb + tombol aksi (HTML aksi harus sudah aman). */
function ui_pagehead(string $judul, string $sub = '', array $crumb = [], string $aksi = ''): void {
    echo '<div class="ad-ph no-print"><div><div class="ad-crumb"><a href="' . e(home_url()) . '"><i class="fas fa-home"></i></a>';
    foreach ($crumb as $t => $h) echo '<span class="sep">/</span>' . ($h ? '<a href="' . e($h) . '">' . e($t) . '</a>' : '<span>' . e($t) . '</span>');
    echo '</div><h1>' . e($judul) . '</h1>' . ($sub !== '' ? '<p>' . e($sub) . '</p>' : '') . '</div>';
    if ($aksi !== '') echo '<div class="d-flex flex-wrap gap-2">' . $aksi . '</div>';
    echo '</div>';
}

/** Lencana divisi berwarna */
function ui_badge_divisi(string $k): string {
    $w = DIVISI[$k]['warna'] ?? '#475569'; $l = DIVISI[$k]['label'] ?? ($k === 'admin' ? 'Admin' : $k);
    return '<span class="ad-b" style="background:' . e($w) . '1a;color:' . e($w) . '">' . e($l) . '</span>';
}

function ui_foot(string $extraJs = ''): void { ?>
</div></main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function(){var b=document.body;var t=document.getElementById('adTg');if(t)t.addEventListener('click',function(){b.classList.toggle('ad-open')});
var o=document.getElementById('adOv');if(o)o.addEventListener('click',function(){b.classList.remove('ad-open')});
document.addEventListener('keydown',function(e){if(e.key==='Escape')b.classList.remove('ad-open')});})();
</script>
<?= $extraJs ?>
</body></html>
<?php }
