<?php
require_once __DIR__ . '/inc/bootstrap.php';
if (!empty($_SESSION['user_id'])) redirect(is_admin() ? 'portal.php' : (DIVISI[$_SESSION['divisi_key']]['home'] ?? 'portal.php'));
$pilihan = DIVISI + ['admin' => ['label' => 'Admin', 'warna' => '#1D2B64', 'desc' => 'Kelola pengguna & semua modul']];
$dipilih = $_POST['divisi'] ?? ($_GET['divisi'] ?? 'pkp'); if (!isset($pilihan[$dipilih])) $dipilih = 'pkp';
$sudahPilih = isset($_POST['divisi']) || isset($_GET['divisi']); // untuk menampilkan placeholder "Pilih level akses"
$err = ''; $pdo = db();
try { $adaUser = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0; }
catch (Throwable $ex) { $adaUser = null; $err = 'Database belum siap. Import database.sql dan periksa config.php.'; }

if ($err === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $u = trim((string)($_POST['username'] ?? '')); $p = (string)($_POST['password'] ?? '');
    $s = $pdo->prepare('SELECT *, (terkunci_sampai IS NOT NULL AND terkunci_sampai > NOW()) AS terkunci FROM users WHERE username=? AND aktif=1');
    $s->execute([$u]); $row = $s->fetch();
    $ok = password_verify($p, $row['password_hash'] ?? '$2y$10$y2aJsWjHhRzAUCg0X0RNL.b3pbbZywyb7mi71A2fDjcrTwxoBF5Yy'); // tetap dijalankan agar waktu respons sama
    if ($row && (int)$row['terkunci'] === 1) {
        $err = 'Terlalu banyak percobaan gagal. Coba lagi dalam 10 menit.';
    } elseif ($row && $ok) {
        $div = $row['divisi'];
        if ($div !== 'admin' && $div !== $dipilih) {
            $err = 'Akun ini tidak terdaftar pada divisi ' . $pilihan[$dipilih]['label'] . '.';
        } else {
            $pdo->prepare('UPDATE users SET gagal=0, terkunci_sampai=NULL, login_terakhir=NOW() WHERE id=?')->execute([$row['id']]);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$row['id']; $_SESSION['username'] = $row['username']; $_SESSION['nama'] = $row['nama'];
            $_SESSION['divisi_key'] = $div;
            redirect($div === 'admin' && $dipilih === 'admin' ? 'portal.php' : (DIVISI[$dipilih]['home']));
        }
    } else {
        if ($row) $pdo->prepare('UPDATE users SET gagal=gagal+1, terkunci_sampai=IF(gagal>=5, DATE_ADD(NOW(), INTERVAL 10 MINUTE), terkunci_sampai), gagal=IF(gagal>=5,0,gagal) WHERE id=?')->execute([$row['id']]);
        usleep(400000); $err = 'Username atau password salah.';
    }
}
$warna = $pilihan[$dipilih]['warna'];
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Masuk - SIMONEV BPJS</title>
<link rel="icon" type="image/png" href="kepesertaan/assets/logo-bpjs.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root{--c:<?= e($warna) ?>;--bpjs-navy:#162552;--bpjs-blue:#0b5698;--bpjs-green:#008b45}
*{box-sizing:border-box}
body{
  margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px 16px;
  font-family:'Inter','Segoe UI',system-ui,sans-serif;color:#182622;
  background:linear-gradient(135deg,#081d38 0%,#0b466b 48%,#00743d 100%);
  -webkit-font-smoothing:antialiased;position:relative;overflow-x:hidden;
}

/* Latar belakang hidup */
.bg-mesh{position:fixed;inset:0;overflow:hidden;pointer-events:none;z-index:0}
.bg-mesh::before{
  content:"";position:absolute;inset:0;opacity:.08;
  background-image:radial-gradient(#ffffff 1.1px, transparent 1.1px);background-size:26px 26px;
}
.orb{position:absolute;border-radius:50%;filter:blur(70px);opacity:.45;animation:orbFloat 14s ease-in-out infinite alternate}
.orb.o1{width:440px;height:440px;background:#00a859;top:-120px;left:-100px}
.orb.o2{width:460px;height:460px;background:#0b5698;bottom:-130px;right:-100px;animation-delay:-5s}
.orb.o3{width:280px;height:280px;background:#34d399;top:40%;left:48%;opacity:.2;animation-delay:-9s}
@keyframes orbFloat{
  0%{transform:translate(0,0) scale(1)}
  100%{transform:translate(28px,-24px) scale(1.08)}
}
@keyframes cardRise{
  from{opacity:0;transform:translateY(16px) scale(.985)}
  to{opacity:1;transform:translateY(0) scale(1)}
}
@keyframes heroFloat{
  0%,100%{transform:translateY(0)}
  50%{transform:translateY(-6px)}
}

.wrap{width:100%;max-width:1010px;position:relative;z-index:1;animation:cardRise .55s cubic-bezier(.22,1,.36,1) both}
.kartu{
  background:#fff;border-radius:24px;overflow:hidden;
  box-shadow:0 30px 76px rgba(4,16,34,.46),0 2px 12px rgba(4,16,34,.18);
  border:1px solid rgba(255,255,255,.3);
}
.bpjs-stripe{height:5px;background:linear-gradient(90deg,#1e255e 0%,#0b5698 48%,#00a859 100%)}
.split{display:grid;grid-template-columns:1.05fr 1fr;min-height:520px}

/* Panel Kiri: Showcase Visual SIMONEV BPJS */
.showcase{
  background:linear-gradient(160deg,#f5f9fc 0%,#edf6f4 100%);
  padding:32px 32px 28px;border-right:1px solid #e3ecea;
  display:flex;flex-direction:column;justify-content:space-between;position:relative;overflow:hidden;
}
.showcase::after{
  content:"";position:absolute;width:300px;height:300px;border-radius:50%;
  background:radial-gradient(circle,rgba(0,155,76,.08),transparent 70%);
  right:-90px;bottom:-90px;pointer-events:none;
}
.brand-top{display:flex;align-items:center;justify-content:space-between;gap:12px;position:relative;z-index:1}
.brand-top img{height:38px;width:auto;max-width:100%;object-fit:contain}
.brand-pill{
  font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;
  color:#0b5698;background:#e4effa;border:1px solid #c7def5;border-radius:999px;padding:4px 11px;white-space:nowrap;
}
.illus-box{
  flex:1;display:grid;place-items:center;padding:18px 0;position:relative;z-index:1;
}
.illus-box img{
  width:100%;max-width:390px;height:auto;display:block;
  mix-blend-mode:multiply;animation:heroFloat 6s ease-in-out infinite;
}
.showcase-foot{
  background:rgba(255,255,255,.82);border:1px solid #dce7e5;border-radius:16px;
  padding:14px 16px;position:relative;z-index:1;backdrop-filter:blur(6px);
}
.showcase-foot strong{
  display:block;font-family:'Plus Jakarta Sans','Inter',sans-serif;font-size:15px;font-weight:800;color:#11233b;margin-bottom:2px;
}
.showcase-foot span{display:block;font-size:12.5px;color:#5d6f69}

/* Panel Kanan: Form Sign In */
.panel{padding:36px 36px 30px;display:flex;flex-direction:column;justify-content:center;background:#fff}
.panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:20px}
.tab-signin{
  background:color-mix(in srgb,var(--c) 12%,white);color:var(--c);border:1px solid color-mix(in srgb,var(--c) 26%,white);
  font-family:'Plus Jakarta Sans','Inter',sans-serif;font-weight:700;padding:6px 14px;border-radius:999px;
  display:inline-flex;align-items:center;font-size:11.5px;letter-spacing:.4px;transition:all .22s ease;white-space:nowrap;
}
.live-badge{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:#5a6c64}
.live-badge i{width:8px;height:8px;border-radius:50%;background:var(--c);display:inline-block;transition:background .22s}
.panel h5{font-family:'Plus Jakarta Sans','Inter',sans-serif;font-weight:800;font-size:21px;color:#11233b;margin-bottom:4px;letter-spacing:-.2px}
.panel .sub{font-size:13.5px;color:#62736c;margin-bottom:22px}

.lbl{font-size:12.5px;font-weight:600;color:#2f423a;margin-bottom:6px;display:block}
.field{position:relative;margin-bottom:17px}
.field .form-control,.field .form-select{
  height:46px;font-size:14.5px;border-radius:11px;border:1px solid #d2ddd7;background:#f9fcfb;
  color:#1c2b25;transition:border-color .18s,box-shadow .18s,background .18s;
}
.field .form-control{padding-left:40px;padding-right:42px}
.field .form-select{padding-left:40px;padding-right:36px}
.field .form-control:focus,.field .form-select:focus{
  background:#fff;border-color:var(--c);box-shadow:0 0 0 3.5px color-mix(in srgb,var(--c) 18%,transparent);
}
.field .ico-l{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#788a82;font-size:13.5px;pointer-events:none;transition:color .18s}
.field:focus-within .ico-l{color:var(--c)}
.field .btn-eye{
  position:absolute;right:6px;top:50%;transform:translateY(-50%);border:0;background:transparent;
  color:#788a82;width:34px;height:34px;border-radius:8px;display:grid;place-items:center;cursor:pointer;
}
.field .btn-eye:hover{background:#eef4f1;color:#1c2b25}
.btn-masuk{
  position:relative;overflow:hidden;
  background:linear-gradient(135deg,var(--c),color-mix(in srgb,var(--c) 76%,#0b223f));
  color:#fff;border:0;border-radius:11px;padding:12px 24px;font-size:14.5px;font-weight:700;width:100%;
  box-shadow:0 10px 24px color-mix(in srgb,var(--c) 30%,transparent);
  transition:transform .18s ease,filter .18s ease;
}
.btn-masuk::after{
  content:"";position:absolute;top:0;left:-100%;width:60%;height:100%;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.24),transparent);
  transition:left .55s ease;
}
.btn-masuk:hover{filter:brightness(.95);color:#fff;transform:translateY(-1.5px)}
.btn-masuk:hover::after{left:140%}
.alert{border:0;border-radius:11px;font-size:13px}
.foot{border-top:1px solid #ebf0ed;margin-top:16px;padding-top:13px;text-align:center;font-size:12.5px;color:#6c7d76}

@media (max-width:899.98px){
  .wrap{max-width:500px}
  .split{grid-template-columns:1fr;min-height:auto}
  .showcase{padding:22px 22px 18px;border-right:0;border-bottom:1px solid #e3ecea}
  .illus-box{padding:10px 0}
  .illus-box img{max-width:250px}
  .panel{padding:24px 22px 20px}
}
@media (max-width:480px){
  .panel{padding:20px 18px}
}
</style></head>
<body>
<div class="bg-mesh" aria-hidden="true"><div class="orb o1"></div><div class="orb o2"></div><div class="orb o3"></div></div>
<div class="wrap"><div class="kartu">
 <div class="bpjs-stripe"></div>
 <div class="split">
  <section class="showcase" aria-label="Identitas SIMONEV BPJS">
   <div class="brand-top">
    <img src="logo-bpjs-horizontal.webp" alt="BPJS Kesehatan" onerror="this.onerror=null;this.src='LOGO-BPJS-Kesehatan.jpg'">
    <span class="brand-pill">SIMONEV</span>
   </div>
   <div class="illus-box">
    <img src="hero-bpjs.jpg?v=2" alt="Ilustrasi Monitoring dan Evaluasi BPJS Kesehatan">
   </div>
   <div class="showcase-foot">
    <strong>SIMONEV BPJS Kesehatan</strong>
    <span>PKP &middot; Kepesertaan &middot; Yanfaskes</span>
   </div>
  </section>

  <section class="panel">
   <div class="panel-head">
    <div class="tab-signin"><i class="fa-solid fa-shield-halved me-2"></i> SIGN IN</div>
    <div class="live-badge"><i></i><span id="liveLvlText"><?= $sudahPilih ? e($pilihan[$dipilih]['label']) : 'Pilih level akses' ?></span></div>
   </div>
   <h5>SIMONEV BPJS Kesehatan</h5>
   <p class="sub">Masuk dengan akun Anda dan pilih level akses</p>
   <?php if ($err): ?><div class="alert alert-danger py-2 px-3 d-flex align-items-center gap-2"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($err) ?></span></div><?php endif; ?>
   <?php if ($adaUser === false): ?><div class="alert alert-warning py-2 px-3 small">Belum ada pengguna. Buat admin pertama lewat <a href="setup.php" class="fw-semibold">setup.php</a>.</div><?php endif; ?>

   <form method="post" autocomplete="on"><?= csrf_field() ?>
    <label class="lbl" for="username">Username</label>
    <div class="field"><i class="fa-solid fa-user ico-l"></i><input id="username" name="username" class="form-control" required maxlength="40" autofocus autocomplete="username" placeholder="Masukkan username"></div>

    <label class="lbl" for="password">Password</label>
    <div class="field"><i class="fa-solid fa-lock ico-l"></i><input id="password" name="password" type="password" class="form-control" required autocomplete="current-password" placeholder="Masukkan password"><button type="button" class="btn-eye" id="togglePwd" aria-label="Tampilkan password"><i class="fa-regular fa-eye"></i></button></div>

    <label class="lbl" for="divisi">Level</label>
    <div class="field">
     <i class="fa-solid fa-layer-group ico-l"></i>
     <select id="divisi" name="divisi" class="form-select" required>
      <option value="" disabled <?= $sudahPilih ? '' : 'selected' ?>>Pilih level akses</option>
      <?php foreach ($pilihan as $k => $d): ?>
       <option value="<?= e($k) ?>" data-warna="<?= e($d['warna']) ?>" <?= ($sudahPilih && $k === $dipilih) ? 'selected' : '' ?>><?= e($d['label']) ?></option>
      <?php endforeach; ?>
     </select>
    </div>

    <div class="pt-1"><button class="btn btn-masuk">Sign In <i class="fa-solid fa-arrow-right-to-bracket ms-2"></i></button></div>
   </form>
   <div class="foot">Lupa password? Hubungi admin.</div>
  </section>
 </div>
</div></div>
<script>
(function () {
  var sel = document.getElementById('divisi');
  var liveTxt = document.getElementById('liveLvlText');

  function syncLevel() {
    var opt = sel.options[sel.selectedIndex];
    var w = opt ? opt.getAttribute('data-warna') : '';
    if (w) document.documentElement.style.setProperty('--c', w);
    if (liveTxt) liveTxt.textContent = (opt && opt.value) ? opt.textContent : 'Pilih level akses';
  }

  sel.addEventListener('change', syncLevel);

  document.getElementById('togglePwd').addEventListener('click', function () {
    var p = document.getElementById('password'), i = this.querySelector('i');
    var show = p.type === 'password';
    p.type = show ? 'text' : 'password';
    i.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
  });
})();
</script>
</body></html>
