<?php
// Koneksi mysqli untuk modul Kepesertaan; memakai pengaturan dan sesi login bersama.
require_once dirname(__DIR__) . '/inc/bootstrap.php';
require_divisi('kepesertaan');

$koneksi = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if (!$koneksi) { error_log('Kepesertaan: ' . mysqli_connect_error()); die('Koneksi database gagal. Periksa config.php.'); }
mysqli_set_charset($koneksi, 'utf8mb4');

// Migrasi otomatis: kolom tahun pada BAR (data lama diisi dari tahun waktu simpan).
try {
    $cekKol = mysqli_query($koneksi, "SHOW COLUMNS FROM rekap_pdtt_bu LIKE 'tahun'");
    if ($cekKol && mysqli_num_rows($cekKol) === 0) {
        mysqli_query($koneksi, "ALTER TABLE rekap_pdtt_bu ADD COLUMN tahun SMALLINT NOT NULL DEFAULT 0 AFTER bulan");
        mysqli_query($koneksi, "UPDATE rekap_pdtt_bu SET tahun = YEAR(waktu_simpan) WHERE tahun = 0");
    }
} catch (Throwable $ex) { error_log('Kepesertaan migrasi tahun: ' . $ex->getMessage()); }

// Tahun yang dipilih dari ?tahun= (default tahun berjalan, dibatasi 2000-2100).
function kp_tahun_pilih(): int {
    $t = (int)($_GET['tahun'] ?? date('Y'));
    return ($t < 2000 || $t > 2100) ? (int)date('Y') : $t;
}

// Daftar tahun untuk dropdown: tahun yang ada di BAR + sekitar tahun berjalan.
function kp_daftar_tahun($koneksi): array {
    $now = (int)date('Y'); $th = [];
    for ($y = $now + 1; $y >= $now - 3; $y--) $th[$y] = $y;
    try {
        $r = mysqli_query($koneksi, 'SELECT DISTINCT tahun FROM rekap_pdtt_bu WHERE tahun > 0');
        while ($r && ($w = mysqli_fetch_row($r))) $th[(int)$w[0]] = (int)$w[0];
    } catch (Throwable $ex) {}
    krsort($th);
    return array_values($th);
}

// Semua formulir POST wajib membawa token CSRF.
if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();

// Nama sesi yang dipakai kode lama modul ini.
$_SESSION['nama_lengkap'] = $_SESSION['nama'] ?? '';
$_SESSION['divisi'] = 'Kepesertaan';
$_SESSION['role'] = is_admin() ? 'admin' : 'petugas';
