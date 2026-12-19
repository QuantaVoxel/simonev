<?php
// Inti bersama: koneksi database, sesi, login, CSRF, dan hak akses per divisi.
require_once dirname(__DIR__) . '/config.php';
require_once __DIR__ . '/pengaturan.php';

const DIVISI = [
    'pkp'         => ['label' => 'PKP',         'home' => 'pkp/index.php',                        'warna' => '#008B45', 'desc' => 'SiBlast: pesan & penagihan peserta'],
    'kepesertaan' => ['label' => 'Kepesertaan', 'home' => 'kepesertaan/dashboard_kepesertaan.php', 'warna' => '#0D7A5F', 'desc' => 'Rekonsiliasi PDTT & master badan usaha'],
    'yanfaskes'   => ['label' => 'Yanfaskes',   'home' => 'yanfaskes/dashboard.php',              'warna' => '#0B5698', 'desc' => 'Rekredensialing FKTP & FKRTL'],
];

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}
if (!headers_sent()) { header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN'); header('Referrer-Policy: same-origin'); }

function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Alamat web folder aplikasi (mis. /simonev-bpjs), dihitung dari lokasi folder terhadap document root.
function app_url(string $path = ''): string {
    static $base = null;
    if ($base === null) {
        $doc = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
        $dir = realpath(dirname(__DIR__)) ?: dirname(__DIR__);
        $base = ($doc !== '' && strpos($dir, $doc) === 0) ? str_replace('\\', '/', substr($dir, strlen($doc))) : '';
    }
    return $base . '/' . ltrim($path, '/');
}
function redirect(string $path): void { header('Location: ' . app_url($path)); exit; }

// ===== CSRF =====
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void {
    $t = $_SESSION['csrf'] ?? '';
    $kirim = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($t === '' || !hash_equals($t, (string)$kirim)) { http_response_code(400); exit('Token tidak valid. Muat ulang halaman.'); }
}

// ===== Sesi & hak akses =====
function is_admin(): bool { return ($_SESSION['divisi_key'] ?? '') === 'admin'; }
function boleh_akses(string $divisi): bool { return is_admin() || ($_SESSION['divisi_key'] ?? '') === $divisi; }
function home_url(?string $divisi = null): string {
    $d = $divisi ?? ($_SESSION['divisi_key'] ?? '');
    return app_url(DIVISI[$d]['home'] ?? 'portal.php');
}
function require_login(): void { if (empty($_SESSION['user_id'])) redirect('login.php'); }
// Halaman modul: hanya divisi terkait dan admin. $json=true untuk endpoint API (balas JSON, bukan redirect).
function require_divisi(string $divisi, bool $json = false): void {
    if (empty($_SESSION['user_id'])) {
        if ($json) { http_response_code(401); header('Content-Type: application/json'); exit('{"ok":false,"error":"Sesi login berakhir. Silakan masuk kembali."}'); }
        redirect('login.php');
    }
    if (!boleh_akses($divisi)) {
        http_response_code(403);
        if ($json) { header('Content-Type: application/json'); exit('{"ok":false,"error":"Akses ditolak untuk divisi Anda."}'); }
        exit('Akses ditolak: modul ini hanya untuk divisi ' . e(DIVISI[$divisi]['label'] ?? $divisi) . ' dan admin. <a href="' . e(home_url()) . '">Kembali</a>');
    }
}
function require_admin(): void {
    require_login();
    if (!is_admin()) { http_response_code(403); exit('Hanya admin. <a href="' . e(home_url()) . '">Kembali</a>'); }
}
function logout_sesi(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) { $c = session_get_cookie_params(); setcookie(session_name(), '', time() - 42000, $c['path'], $c['domain'], $c['secure'], $c['httponly']); }
    session_destroy();
}
