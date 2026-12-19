<?php
require_once __DIR__ . '/inc/ui.php';
require_admin(); $pdo = db(); $msg = ''; $err = '';
// Data kepegawaian (ID Petugas & Unit Kerja): kolom dibuat otomatis bila belum ada
try {
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'id_petugas'")->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN id_petugas VARCHAR(30) NULL AFTER nama, ADD COLUMN unit_kerja VARCHAR(100) NULL AFTER id_petugas");
    }
} catch (PDOException $ex) { $err = 'Kolom ID Petugas / Unit Kerja belum bisa dibuat otomatis. Jalankan perintah ALTER TABLE di database.sql.'; }
// Validasi isian opsional ID Petugas & Unit Kerja (kosong = belum diisi)
function cek_kepegawaian(string $idp, string $unit): string {
    if ($idp !== '' && !preg_match('/^[A-Za-z0-9._\/ -]{1,30}$/', $idp)) return 'ID Petugas maksimal 30 karakter: huruf, angka, spasi, titik, garis bawah, strip, atau garis miring.';
    if (mb_strlen($unit) > 100) return 'Unit Kerja maksimal 100 karakter.';
    return '';
}
$semua = DIVISI + ['admin' => ['label' => 'Admin']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $aksi = $_POST['aksi'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($aksi === 'tambah') {
        $u = trim((string)($_POST['username'] ?? '')); $n = trim((string)($_POST['nama'] ?? '')); $p = (string)($_POST['password'] ?? ''); $d = (string)($_POST['divisi'] ?? '');
        $idp = trim((string)($_POST['id_petugas'] ?? '')); $unit = trim((string)($_POST['unit_kerja'] ?? ''));
        if ($d !== 'kepesertaan') { $idp = ''; $unit = ''; }   // hanya dipakai di modul Kepesertaan
        if (!preg_match('/^[a-z0-9._!@#$%&*+=?~^-]{3,30}$/i', $u)) $err = 'Username 3-30 karakter: huruf, angka, dan simbol . _ - ! @ # $ % & * + = ? ~ ^ (tanpa spasi).';
        elseif ($n === '') $err = 'Nama wajib diisi.';
        elseif (!isset($semua[$d])) $err = 'Divisi tidak valid.';
        elseif (strlen($p) < 8) $err = 'Password minimal 8 karakter.';
        elseif (($err = cek_kepegawaian($idp, $unit)) !== '') { }
        else try { $pdo->prepare('INSERT INTO users (username,nama,id_petugas,unit_kerja,password_hash,divisi) VALUES (?,?,?,?,?,?)')->execute([$u, mb_substr($n, 0, 100), $idp !== '' ? $idp : null, $unit !== '' ? $unit : null, password_hash($p, PASSWORD_DEFAULT), $d]); $msg = 'Pengguna ditambahkan.'; }
        catch (PDOException $ex) { $err = 'Username sudah dipakai.'; }
    } elseif ($aksi === 'edit') {
        // Hanya admin (halaman ini require_admin): ubah nama, ID Petugas, dan Unit Kerja
        $n = trim((string)($_POST['nama'] ?? '')); $idp = trim((string)($_POST['id_petugas'] ?? '')); $unit = trim((string)($_POST['unit_kerja'] ?? ''));
        $q = $pdo->prepare('SELECT divisi FROM users WHERE id=?'); $q->execute([$id]); $dv = $q->fetchColumn();
        if ($dv === false) $err = 'Pengguna tidak ditemukan.';
        elseif ($n === '') $err = 'Nama wajib diisi.';
        elseif ($dv !== 'kepesertaan') { $pdo->prepare('UPDATE users SET nama=? WHERE id=?')->execute([mb_substr($n, 0, 100), $id]); $msg = 'Data pengguna diperbarui.'; }
        elseif (($err = cek_kepegawaian($idp, $unit)) !== '') { }
        else { $pdo->prepare('UPDATE users SET nama=?, id_petugas=?, unit_kerja=? WHERE id=?')->execute([mb_substr($n, 0, 100), $idp !== '' ? $idp : null, $unit !== '' ? $unit : null, $id]); $msg = 'Data pengguna diperbarui.'; }
    } elseif ($id === (int)$_SESSION['user_id'] && in_array($aksi, ['nonaktif', 'hapus'], true)) {
        $err = 'Akun yang sedang dipakai tidak bisa dinonaktifkan atau dihapus.';
    } elseif ($aksi === 'nonaktif') { $pdo->prepare('UPDATE users SET aktif=1-aktif WHERE id=?')->execute([$id]); $msg = 'Status akun diubah.'; }
    elseif ($aksi === 'reset') {
        $p = (string)($_POST['password'] ?? '');
        if (strlen($p) < 8) $err = 'Password baru minimal 8 karakter.';
        else { $pdo->prepare('UPDATE users SET password_hash=?, gagal=0, terkunci_sampai=NULL WHERE id=?')->execute([password_hash($p, PASSWORD_DEFAULT), $id]); $msg = 'Password direset.'; }
    } elseif ($aksi === 'hapus') { $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]); $msg = 'Pengguna dihapus.'; }
}
$daftar = $pdo->query('SELECT id,username,nama,id_petugas,unit_kerja,divisi,aktif,login_terakhir FROM users ORDER BY divisi,username')->fetchAll();

$tot = count($daftar); $nAktif = 0; foreach ($daftar as $r) if ($r['aktif']) $nAktif++;
$gagalTambah = $err !== '' && (($_POST['aksi'] ?? '') === 'tambah');
$vU = $gagalTambah ? (string)($_POST['username'] ?? '') : ''; $vN = $gagalTambah ? (string)($_POST['nama'] ?? '') : ''; $vD = $gagalTambah ? (string)($_POST['divisi'] ?? '') : 'kepesertaan';
$vI = $gagalTambah ? (string)($_POST['id_petugas'] ?? '') : ''; $vK = $gagalTambah ? (string)($_POST['unit_kerja'] ?? '') : '';

ui_head('Kelola Pengguna', 'pengguna');
ui_pagehead('Kelola Pengguna', 'Buat akun login untuk setiap pegawai dan atur hak aksesnya per divisi.', ['Administrasi' => '', 'Kelola Pengguna' => ''],
    '<a href="#formTambah" class="btn btn-kp"><i class="fas fa-user-plus"></i> Tambah Pengguna</a>');
?>
<?php if ($msg): ?><div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle"></i><div><?= e($msg) ?></div><button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Tutup"></button></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-circle-exclamation"></i><div><?= e($err) ?></div><button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Tutup"></button></div><?php endif; ?>

<div class="ad-card" id="formTambah">
    <div class="ad-ch"><h2><span class="ad-chip"><i class="fas fa-user-plus"></i></span> Tambah Pengguna Baru</h2><small class="text-muted">Password minimal 8 karakter</small></div>
    <div class="ad-cb">
        <form method="post" class="row g-3 align-items-end"><?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
            <div class="col-md-3"><label class="form-label" for="fUser">Username</label>
                <input id="fUser" name="username" class="form-control" required maxlength="30" placeholder="cth: andi.fadli" value="<?= e($vU) ?>" autocomplete="off"></div>
            <div class="col-md-3"><label class="form-label" for="fNama">Nama Lengkap</label>
                <input id="fNama" name="nama" class="form-control" required maxlength="100" placeholder="cth: Andi Muhammad Fadli" value="<?= e($vN) ?>"></div>
            <div class="col-md-2"><label class="form-label" for="fDiv">Divisi</label>
                <select id="fDiv" name="divisi" class="form-select"><?php foreach ($semua as $k => $d): ?><option value="<?= e($k) ?>"<?= $vD === $k ? ' selected' : '' ?>><?= e($d['label']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3"><label class="form-label" for="fPass">Password Sementara</label>
                <div class="input-group">
                    <input id="fPass" name="password" type="password" class="form-control" required autocomplete="new-password" placeholder="min. 8 karakter">
                    <button type="button" class="btn btn-gh px-2" data-toggle-pass="fPass" title="Tampilkan/sembunyikan" aria-label="Tampilkan password"><i class="fas fa-eye"></i></button>
                    <button type="button" class="btn btn-gh px-2" data-acak="fPass" title="Buat password acak" aria-label="Buat password acak"><i class="fas fa-dice"></i></button>
                </div></div>
            <div class="col-md-1"><button class="btn btn-kp w-100" title="Tambah pengguna" aria-label="Tambah pengguna"><i class="fas fa-plus"></i></button></div>
            <div class="col-md-3 kep-only"><label class="form-label" for="fIdp">ID Petugas / NIK <span class="text-muted fw-normal">(opsional)</span></label>
                <input id="fIdp" name="id_petugas" class="form-control" maxlength="30" placeholder="cth: KPS-241123" value="<?= e($vI) ?>" autocomplete="off"></div>
            <div class="col-md-5 kep-only"><label class="form-label" for="fUnit">Unit Kerja <span class="text-muted fw-normal">(opsional)</span></label>
                <input id="fUnit" name="unit_kerja" class="form-control" maxlength="100" placeholder="cth: Sistem Informasi - Kepesertaan" value="<?= e($vK) ?>"></div>
        </form>
        <div class="ad-hint mt-3"><i class="fas fa-circle-info mt-1"></i><span>Berikan password sementara ini kepada pegawai, lalu minta mereka menggantinya sendiri lewat menu <strong>Ganti Password</strong> saat pertama kali masuk. Tombol <i class="fas fa-dice"></i> membuat password acak yang kuat.</span></div>
    </div>
</div>

<div class="ad-card">
    <div class="ad-ch">
        <h2><span class="ad-chip"><i class="fas fa-users"></i></span> Daftar Pengguna <span class="ad-b on"><?= $tot ?> akun</span> <span class="ad-b off"><?= $tot - $nAktif ?> nonaktif</span></h2>
        <div class="d-flex flex-wrap gap-2">
            <select id="fltDivisi" class="form-select form-select-sm" style="width:auto" aria-label="Filter divisi">
                <option value="">Semua divisi</option><?php foreach ($semua as $k => $d): ?><option value="<?= e($k) ?>"><?= e($d['label']) ?></option><?php endforeach; ?>
            </select>
            <div class="ad-search"><i class="fas fa-search"></i><input id="cariUser" type="search" class="form-control form-control-sm" placeholder="Cari nama atau username..." aria-label="Cari pengguna"></div>
        </div>
    </div>
    <div class="ad-tbl-w">
        <table class="ad-tbl" id="tblUser">
            <thead><tr><th class="num">No</th><th>Pengguna</th><th>Divisi</th><th>ID Petugas &amp; Unit Kerja</th><th>Status</th><th>Login Terakhir</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            <?php $no = 1; foreach ($daftar as $r): $saya = ((int)$r['id'] === (int)$_SESSION['user_id']); ?>
                <tr data-divisi="<?= e($r['divisi']) ?>">
                    <td class="num"><?= $no++; ?></td>
                    <td><div class="ad-pu"><span class="ad-ava ava"><?= e(ui_inisial($r['nama'])); ?></span><div><b><?= e($r['nama']); ?> <?php if ($saya): ?><span class="ad-b me">Anda</span><?php endif; ?></b><small>@<?= e($r['username']); ?></small></div></div></td>
                    <td><?= ui_badge_divisi($r['divisi']); ?></td>
                    <td><?php if ($r['divisi'] !== 'kepesertaan'): ?><span class="opacity-50">-</span><?php elseif ($r['id_petugas'] || $r['unit_kerja']): ?><b class="d-block" style="font-weight:600"><?= e($r['id_petugas'] ?: '-') ?></b><small class="text-muted"><?= e($r['unit_kerja'] ?: '-') ?></small><?php else: ?><span class="opacity-50">Belum diisi</span><?php endif; ?></td>
                    <td><?= $r['aktif'] ? '<span class="ad-b on"><i class="fas fa-circle" style="font-size:7px"></i> Aktif</span>' : '<span class="ad-b off"><i class="fas fa-circle" style="font-size:7px"></i> Nonaktif</span>' ?></td>
                    <td class="text-muted"><?= $r['login_terakhir'] ? e(date('d/m/Y H:i', strtotime($r['login_terakhir']))) : '<span class="opacity-50">Belum pernah</span>'; ?></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-ic warn" title="Edit data" aria-label="Edit data <?= e($r['username']) ?>" data-bs-toggle="modal" data-bs-target="#modalEdit" data-id="<?= (int)$r['id'] ?>" data-nama="<?= e($r['nama']) ?>" data-idp="<?= e($r['id_petugas'] ?? '') ?>" data-unit="<?= e($r['unit_kerja'] ?? '') ?>" data-kep="<?= $r['divisi'] === 'kepesertaan' ? '1' : '0' ?>"><i class="fas fa-pen"></i></button>
                        <button type="button" class="btn btn-ic blue" title="Reset password" aria-label="Reset password <?= e($r['username']) ?>" data-bs-toggle="modal" data-bs-target="#modalReset" data-id="<?= (int)$r['id'] ?>" data-nama="<?= e($r['nama']) ?>"><i class="fas fa-key"></i></button>
                        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aksi" value="nonaktif">
                            <button class="btn btn-ic <?= $r['aktif'] ? 'warn' : 'gray' ?>" title="<?= $r['aktif'] ? 'Nonaktifkan akun' : 'Aktifkan akun' ?>" aria-label="<?= $r['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?> <?= e($r['username']) ?>"><i class="fas <?= $r['aktif'] ? 'fa-user-slash' : 'fa-user-check' ?>"></i></button></form>
                        <button type="button" class="btn btn-ic red" title="Hapus akun" aria-label="Hapus <?= e($r['username']) ?>" data-bs-toggle="modal" data-bs-target="#modalHapusUser" data-id="<?= (int)$r['id'] ?>" data-nama="<?= e($r['nama']) ?>"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
            <?php endforeach; ?>
            <tr id="kosongUser" style="display:none"><td colspan="7"><div class="ad-empty"><i class="fas fa-search"></i>Tidak ada pengguna yang cocok.</div></td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Edit data pengguna -->
<div class="modal fade" id="modalEdit" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered" style="max-width:480px">
    <form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="aksi" value="edit"><input type="hidden" name="id" id="idEdit" value="">
        <div class="modal-body p-4">
            <div class="ad-mi blue" style="background:#fdf3e1;color:#8a5a0d"><i class="fas fa-pen"></i></div>
            <h5 class="fw-bold text-center mb-1">Edit data pengguna</h5>
            <p class="text-muted text-center mb-3">Ubah data akun pegawai.</p>
            <div class="mb-3"><label class="form-label" for="eNama">Nama Lengkap</label><input id="eNama" name="nama" class="form-control" required maxlength="100"></div>
            <div id="bagianKep">
                <div class="mb-3"><label class="form-label" for="eIdp">ID Petugas / NIK</label><input id="eIdp" name="id_petugas" class="form-control" maxlength="30" placeholder="cth: KPS-241123" autocomplete="off"></div>
                <div><label class="form-label" for="eUnit">Unit Kerja</label><input id="eUnit" name="unit_kerja" class="form-control" maxlength="100" placeholder="cth: Sistem Informasi - Kepesertaan"></div>
            </div>
            <div class="ad-hint" id="catatNonKep" style="display:none"><i class="fas fa-circle-info mt-1"></i><span>ID Petugas dan Unit Kerja hanya dipakai untuk akun divisi Kepesertaan.</span></div>
        </div>
        <div class="modal-footer border-0 justify-content-center pt-0 pb-4 gap-2"><button type="button" class="btn btn-gh px-4" data-bs-dismiss="modal">Batal</button><button class="btn btn-kp px-4"><i class="fas fa-save"></i> Simpan</button></div>
    </form></div></div>

<!-- Reset password -->
<div class="modal fade" id="modalReset" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered" style="max-width:420px">
    <form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="aksi" value="reset"><input type="hidden" name="id" id="idReset" value="">
        <div class="modal-body p-4">
            <div class="ad-mi blue"><i class="fas fa-key"></i></div>
            <h5 class="fw-bold text-center mb-1">Reset password</h5>
            <p class="text-muted text-center mb-3">Atur password baru untuk <strong id="namaReset"></strong>.</p>
            <label class="form-label" for="passReset">Password baru (min. 8 karakter)</label>
            <div class="input-group">
                <input id="passReset" name="password" type="password" class="form-control" required autocomplete="new-password">
                <button type="button" class="btn btn-gh px-2" data-toggle-pass="passReset" aria-label="Tampilkan password"><i class="fas fa-eye"></i></button>
                <button type="button" class="btn btn-gh px-2" data-acak="passReset" aria-label="Buat password acak" title="Buat password acak"><i class="fas fa-dice"></i></button>
            </div>
            <div class="form-text">Akun yang terkunci otomatis dibuka kembali saat direset.</div>
        </div>
        <div class="modal-footer border-0 justify-content-center pt-0 pb-4 gap-2"><button type="button" class="btn btn-gh px-4" data-bs-dismiss="modal">Batal</button><button class="btn btn-kp px-4"><i class="fas fa-save"></i> Simpan Password</button></div>
    </form></div></div>

<!-- Hapus pengguna -->
<div class="modal fade" id="modalHapusUser" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered" style="max-width:420px">
    <form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" id="idHapusUser" value="">
        <div class="modal-body text-center p-4">
            <div class="ad-mi red"><i class="fas fa-trash"></i></div>
            <h5 class="fw-bold mb-2">Hapus pengguna?</h5>
            <p class="text-muted mb-0">Akun <strong id="namaHapusUser"></strong> akan dihapus permanen dan tidak dapat dibatalkan. Bila hanya ingin mencabut akses sementara, gunakan <strong>Nonaktifkan</strong>.</p>
        </div>
        <div class="modal-footer border-0 justify-content-center pt-0 pb-4 gap-2"><button type="button" class="btn btn-gh px-4" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger px-4"><i class="fas fa-trash"></i> Ya, Hapus</button></div>
    </form></div></div>

<?php
ui_foot(<<<'JS'
<script>
document.querySelectorAll('[data-toggle-pass]').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.getAttribute('data-toggle-pass')); var t = i.type === 'password';
        i.type = t ? 'text' : 'password'; b.querySelector('i').className = t ? 'fas fa-eye-slash' : 'fas fa-eye';
    });
});
document.querySelectorAll('[data-acak]').forEach(function (b) {
    b.addEventListener('click', function () {
        var abc = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789', o = '', r = new Uint32Array(12);
        (window.crypto || window.msCrypto).getRandomValues(r);
        for (var k = 0; k < r.length; k++) o += abc[r[k] % abc.length];
        var i = document.getElementById(b.getAttribute('data-acak')); i.value = o; i.type = 'text';
        var m = document.querySelector('[data-toggle-pass="' + i.id + '"] i'); if (m) m.className = 'fas fa-eye-slash';
    });
});
document.getElementById('modalEdit').addEventListener('show.bs.modal', function (e) {
    var b = e.relatedTarget;
    document.getElementById('idEdit').value = b.getAttribute('data-id');
    document.getElementById('eNama').value = b.getAttribute('data-nama');
    document.getElementById('eIdp').value = b.getAttribute('data-idp');
    document.getElementById('eUnit').value = b.getAttribute('data-unit');
    var kep = b.getAttribute('data-kep') === '1';
    document.getElementById('bagianKep').style.display = kep ? '' : 'none';
    document.getElementById('catatNonKep').style.display = kep ? 'none' : '';
    document.getElementById('eIdp').disabled = !kep; document.getElementById('eUnit').disabled = !kep;
});
function togKepTambah() {
    var on = document.getElementById('fDiv').value === 'kepesertaan';
    document.querySelectorAll('.kep-only').forEach(function (el) { el.style.display = on ? '' : 'none'; el.querySelector('input').disabled = !on; });
}
document.getElementById('fDiv').addEventListener('change', togKepTambah); togKepTambah();
document.getElementById('modalReset').addEventListener('show.bs.modal', function (e) {
    document.getElementById('idReset').value = e.relatedTarget.getAttribute('data-id');
    document.getElementById('namaReset').textContent = e.relatedTarget.getAttribute('data-nama');
    var p = document.getElementById('passReset'); p.value = ''; p.type = 'password';
});
document.getElementById('modalHapusUser').addEventListener('show.bs.modal', function (e) {
    document.getElementById('idHapusUser').value = e.relatedTarget.getAttribute('data-id');
    document.getElementById('namaHapusUser').textContent = e.relatedTarget.getAttribute('data-nama');
});
function saring() {
    var q = document.getElementById('cariUser').value.toLowerCase().trim(), d = document.getElementById('fltDivisi').value, ada = false;
    document.querySelectorAll('#tblUser tbody tr[data-divisi]').forEach(function (tr) {
        var ok = (d === '' || tr.getAttribute('data-divisi') === d) && tr.textContent.toLowerCase().indexOf(q) !== -1;
        tr.style.display = ok ? '' : 'none'; if (ok) ada = true;
    });
    document.getElementById('kosongUser').style.display = ada ? 'none' : '';
}
document.getElementById('cariUser').addEventListener('input', saring);
document.getElementById('fltDivisi').addEventListener('change', saring);
</script>
JS);
