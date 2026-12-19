<?php
// Membuat admin pertama. Hanya bisa dipakai saat tabel users masih kosong dan SETUP_KEY di config.php sudah diisi.
require_once __DIR__ . '/inc/bootstrap.php';
$pdo = db(); $err = ''; $ok = false;
try { $kosong = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0; }
catch (Throwable $ex) { exit('Tabel users belum ada. Import database.sql di phpMyAdmin terlebih dahulu.'); }
if (!$kosong) { http_response_code(403); exit('Setup sudah selesai. <a href="login.php">Masuk</a>'); }
if (strlen(SETUP_KEY) < 8) exit('Isi SETUP_KEY di config.php (minimal 8 karakter) terlebih dahulu, lalu muat ulang halaman ini.');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $u = trim((string)($_POST['username'] ?? '')); $n = trim((string)($_POST['nama'] ?? '')); $p = (string)($_POST['password'] ?? '');
    if (!hash_equals(SETUP_KEY, (string)($_POST['kunci'] ?? ''))) { sleep(1); $err = 'Kode setup salah.'; }
    elseif (!preg_match('/^[a-z0-9._!@#$%&*+=?~^-]{3,30}$/i', $u)) $err = 'Username 3-30 karakter: huruf, angka, dan simbol . _ - ! @ # $ % & * + = ? ~ ^ (tanpa spasi).';
    elseif ($n === '') $err = 'Nama wajib diisi.';
    elseif (strlen($p) < 8) $err = 'Password minimal 8 karakter.';
    elseif ($p !== (string)($_POST['password2'] ?? '')) $err = 'Konfirmasi password tidak sama.';
    else { $pdo->prepare("INSERT INTO users (username,nama,password_hash,divisi) VALUES (?,?,?,'admin')")->execute([$u, mb_substr($n, 0, 100), password_hash($p, PASSWORD_DEFAULT)]); $ok = true; }
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Setup - SIMONEV BPJS</title>
<link rel="icon" type="image/png" href="kepesertaan/assets/logo-bpjs.png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body style="min-height:100vh;display:flex;align-items:center;font-family:'Inter',sans-serif;background:linear-gradient(135deg,#0b223f,#0b4b4c 52%,#00723b)"><div class="container py-5" style="max-width:480px"><div class="card shadow-lg border-0 overflow-hidden" style="border-radius:16px"><div style="height:5px;background:linear-gradient(90deg,#1e255e 0%,#0b5698 48%,#009b4c 100%)"></div><div class="p-4"><div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom"><img src="kepesertaan/assets/logo-bpjs.png" alt="Logo BPJS Kesehatan" style="height:40px;width:40px;object-fit:contain"><div><h5 class="fw-bold mb-0">Buat admin pertama</h5><small class="text-muted">SIMONEV BPJS Kesehatan</small></div></div>
<?php if ($ok): ?><div class="alert alert-success">Admin dibuat. Kosongkan <code>SETUP_KEY</code> di <code>config.php</code>, lalu <a href="login.php">masuk</a> dan tambahkan akun tiap divisi di menu Pengguna.</div>
<?php else: ?><?php if ($err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>
<form method="post"><?= csrf_field() ?>
 <div class="mb-3"><label class="form-label fw-semibold small">Kode setup (SETUP_KEY di config.php)</label><input name="kunci" type="password" class="form-control" required></div>
 <div class="mb-3"><label class="form-label fw-semibold small">Username</label><input name="username" class="form-control" required maxlength="30"></div>
 <div class="mb-3"><label class="form-label fw-semibold small">Nama</label><input name="nama" class="form-control" required maxlength="100"></div>
 <div class="mb-3"><label class="form-label fw-semibold small">Password (min. 8 karakter)</label><input name="password" type="password" class="form-control" required></div>
 <div class="mb-3"><label class="form-label fw-semibold small">Ulangi password</label><input name="password2" type="password" class="form-control" required></div>
 <button class="btn w-100 text-white fw-semibold py-2" style="background:#008b45;border-radius:10px">Buat admin</button></form><?php endif; ?></div></div></div></body></html>
