<?php
require_once __DIR__ . '/inc/ui.php';
require_login(); $pdo = db(); $msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $lama = (string)($_POST['lama'] ?? ''); $baru = (string)($_POST['baru'] ?? '');
    $h = $pdo->prepare('SELECT password_hash FROM users WHERE id=?'); $h->execute([$_SESSION['user_id']]); $hash = $h->fetchColumn();
    if (!$hash || !password_verify($lama, $hash)) $err = 'Password lama salah.';
    elseif (strlen($baru) < 8) $err = 'Password baru minimal 8 karakter.';
    elseif ($baru !== (string)($_POST['baru2'] ?? '')) $err = 'Konfirmasi password tidak sama.';
    else { $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($baru, PASSWORD_DEFAULT), $_SESSION['user_id']]); $msg = 'Password diganti.'; }
}

$labelDivisi = is_admin() ? 'Administrator' : (DIVISI[$_SESSION['divisi_key'] ?? '']['label'] ?? '');
ui_head('Ganti Password', 'akun');
ui_pagehead('Ganti Password', 'Gunakan password yang kuat dan jangan dibagikan kepada siapa pun.', ['Akun Saya' => '', 'Ganti Password' => '']);
?>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="ad-card h-100">
            <div class="ad-cb text-center">
                <span class="ad-ava mx-auto mb-3" style="width:76px;height:76px;font-size:30px"><?= e(ui_inisial((string)($_SESSION['nama'] ?? ''))); ?></span>
                <h2 class="h6 fw-bold mb-1"><?= e($_SESSION['nama'] ?? ''); ?></h2>
                <div class="text-muted mb-2">@<?= e($_SESSION['username'] ?? ''); ?></div>
                <?= ui_badge_divisi(is_admin() ? 'admin' : (string)($_SESSION['divisi_key'] ?? '')); ?>
                <hr>
                <div class="text-start small text-muted">
                    <div class="mb-2"><i class="fas fa-circle-check text-success me-2"></i>Minimal 8 karakter</div>
                    <div class="mb-2"><i class="fas fa-circle-check text-success me-2"></i>Gabungkan huruf besar, kecil, angka, dan simbol</div>
                    <div><i class="fas fa-circle-check text-success me-2"></i>Jangan memakai password yang sama dengan akun lain</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="ad-card">
            <div class="ad-ch"><h2><span class="ad-chip"><i class="fas fa-key"></i></span> Ubah Password</h2></div>
            <div class="ad-cb">
                <?php if ($msg): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i><div><?= e($msg) ?></div></div><?php endif; ?>
                <?php if ($err): ?><div class="alert alert-danger"><i class="fas fa-circle-exclamation"></i><div><?= e($err) ?></div></div><?php endif; ?>
                <form method="post" style="max-width:460px"><?= csrf_field() ?>
                    <div class="mb-3"><label class="form-label" for="pLama">Password lama</label>
                        <div class="input-group"><input id="pLama" type="password" name="lama" class="form-control" required autocomplete="current-password" autofocus>
                            <button type="button" class="btn btn-gh px-3" data-toggle-pass="pLama" aria-label="Tampilkan password"><i class="fas fa-eye"></i></button></div></div>
                    <div class="mb-3"><label class="form-label" for="pBaru">Password baru (min. 8)</label>
                        <div class="input-group"><input id="pBaru" type="password" name="baru" class="form-control" required autocomplete="new-password">
                            <button type="button" class="btn btn-gh px-3" data-toggle-pass="pBaru" aria-label="Tampilkan password"><i class="fas fa-eye"></i></button></div>
                        <div class="ad-meter"><i id="kekuatan"></i></div><div class="form-text" id="kekuatanTeks">Kekuatan password</div></div>
                    <div class="mb-4"><label class="form-label" for="pBaru2">Ulangi password baru</label>
                        <div class="input-group"><input id="pBaru2" type="password" name="baru2" class="form-control" required autocomplete="new-password">
                            <button type="button" class="btn btn-gh px-3" data-toggle-pass="pBaru2" aria-label="Tampilkan password"><i class="fas fa-eye"></i></button></div>
                        <div class="form-text" id="samaTeks"></div></div>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-kp px-4"><i class="fas fa-save"></i> Simpan Password</button>
                        <a class="btn btn-gh px-4" href="<?= e(home_url()) ?>">Kembali</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php
ui_foot(<<<'JS'
<script>
document.querySelectorAll('[data-toggle-pass]').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.getAttribute('data-toggle-pass')); var t = i.type === 'password';
        i.type = t ? 'text' : 'password'; b.querySelector('i').className = t ? 'fas fa-eye-slash' : 'fas fa-eye';
    });
});
var baru = document.getElementById('pBaru'), baru2 = document.getElementById('pBaru2');
baru.addEventListener('input', function () {
    var v = baru.value, s = 0;
    if (v.length >= 8) s++; if (v.length >= 12) s++; if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++; if (/\d/.test(v)) s++; if (/[^A-Za-z0-9]/.test(v)) s++;
    var w = ['#c62f3b', '#c62f3b', '#c88a1b', '#c88a1b', '#0f7b4a', '#0f7b4a'][s], t = ['Terlalu pendek', 'Lemah', 'Cukup', 'Cukup', 'Kuat', 'Sangat kuat'][s];
    var k = document.getElementById('kekuatan'); k.style.width = (v ? Math.max(12, s * 20) : 0) + '%'; k.style.background = w;
    document.getElementById('kekuatanTeks').textContent = v ? 'Kekuatan: ' + t : 'Kekuatan password'; cek();
});
function cek() {
    var el = document.getElementById('samaTeks');
    if (!baru2.value) { el.textContent = ''; return; }
    var ok = baru.value === baru2.value; el.textContent = ok ? 'Password cocok.' : 'Password belum sama.'; el.style.color = ok ? '#0a5c37' : '#c62f3b';
}
baru2.addEventListener('input', cek);
</script>
JS);
