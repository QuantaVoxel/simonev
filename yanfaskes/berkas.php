<?php
// Endpoint unggah, lihat/unduh, dan hapus berkas lampiran per butir dokumen Yanfaskes.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/berkas_lib.php';

function berkas_json(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (empty($_SESSION['user_id'])) {
    if (($_GET['action'] ?? '') === 'lihat') redirect('login.php');
    berkas_json(['ok' => false, 'error' => 'Sesi login berakhir. Silakan masuk kembali.'], 401);
}
if (!boleh_akses('yanfaskes')) {
    if (($_GET['action'] ?? '') === 'lihat') { http_response_code(403); exit('Akses ditolak.'); }
    berkas_json(['ok' => false, 'error' => 'Akses ditolak untuk divisi Anda.'], 403);
}

$pdo = db();
rk_berkas_ensure($pdo);
$action = $_GET['action'] ?? '';

if ($action === 'lihat') {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM rk_berkas WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) { http_response_code(404); exit('Berkas tidak ditemukan.'); }

    $path = RK_BERKAS_DIR . '/' . basename((string)$row['nama_file']);
    if (!is_file($path)) { http_response_code(404); exit('File fisik tidak ditemukan di server.'); }

    $ext = strtolower(pathinfo((string)$row['nama_asli'], PATHINFO_EXTENSION));
    $inline = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true) && empty($_GET['dl']);
    $mime = $row['mime_type'] ?: (RK_BERKAS_EXT[$ext] ?? 'application/octet-stream');
    $dispName = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string)$row['nama_asli']);

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $dispName . '"');
    header('Cache-Control: private, max-age=3600');
    readfile($path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    berkas_json(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

$t = $_SESSION['csrf'] ?? '';
$kirim = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if ($t === '' || !hash_equals($t, (string)$kirim)) {
    berkas_json(['ok' => false, 'error' => 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.'], 419);
}

if ($action === 'upload') {
    $faskesId = (int)($_POST['faskes_id'] ?? 0);
    $jenis = strtoupper((string)($_POST['jenis'] ?? ''));
    $itemId = (int)($_POST['item_id'] ?? 0);

    if (!in_array($jenis, JENIS_FASKES, true) || $faskesId <= 0 || $itemId <= 0) {
        berkas_json(['ok' => false, 'error' => 'Parameter faskes atau butir dokumen tidak valid.'], 422);
    }

    $sf = $pdo->prepare('SELECT id, jenis FROM rk_faskes WHERE id=?');
    $sf->execute([$faskesId]);
    $faskes = $sf->fetch();
    if (!$faskes || ($faskes['jenis'] ?? 'FKTP') !== $jenis) {
        berkas_json(['ok' => false, 'error' => 'Faskes tidak ditemukan.'], 404);
    }

    if ($jenis === 'FKRTL') {
        $si = $pdo->prepare("SELECT id FROM rk_fkrtl_item WHERE id=? AND tipe='INPUT'");
    } else {
        $si = $pdo->prepare("SELECT id FROM rk_item WHERE id=? AND kelompok='DOKUMEN'");
    }
    $si->execute([$itemId]);
    if (!$si->fetchColumn()) {
        berkas_json(['ok' => false, 'error' => 'Butir dokumen tidak valid.'], 422);
    }

    $up = $_FILES['berkas'] ?? null;
    if (!$up || ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errCode = (int)($up['error'] ?? UPLOAD_ERR_NO_FILE);
        $msg = ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE)
            ? 'Ukuran file melebihi batas server.'
            : 'Pilih berkas terlebih dahulu.';
        berkas_json(['ok' => false, 'error' => $msg], 422);
    }

    $size = (int)$up['size'];
    if ($size <= 0 || $size > RK_BERKAS_MAX_BYTES) {
        berkas_json(['ok' => false, 'error' => 'Ukuran file harus antara 1 byte sampai 15 MB.'], 422);
    }

    $origName = trim((string)($up['name'] ?? 'berkas'));
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!isset(RK_BERKAS_EXT[$ext])) {
        berkas_json(['ok' => false, 'error' => 'Format file tidak didukung. Gunakan PDF, JPG, PNG, Word, atau Excel.'], 422);
    }

    $mime = RK_BERKAS_EXT[$ext];
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $det = (string)finfo_file($fi, $up['tmp_name']);
            finfo_close($fi);
            if ($det !== '' && $det !== 'application/octet-stream') $mime = $det;
        }
    }

    $safeOrig = mb_substr(basename($origName), 0, 200);
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = RK_BERKAS_DIR . '/' . $stored;

    if (!move_uploaded_file($up['tmp_name'], $dest)) {
        berkas_json(['ok' => false, 'error' => 'Gagal menyimpan file di server. Periksa izin folder uploads.'], 500);
    }

    $ins = $pdo->prepare('INSERT INTO rk_berkas (faskes_id, jenis, item_id, nama_asli, nama_file, mime_type, ukuran, diunggah_oleh) VALUES (?,?,?,?,?,?,?,?)');
    $ins->execute([$faskesId, $jenis, $itemId, $safeOrig, $stored, $mime, $size, (int)$_SESSION['user_id']]);
    $newId = (int)$pdo->lastInsertId();

    berkas_json([
        'ok' => true,
        'file' => [
            'id' => $newId,
            'item_id' => $itemId,
            'nama_asli' => $safeOrig,
            'ukuran' => $size,
        ],
    ]);
}

if ($action === 'hapus') {
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT id, nama_file FROM rk_berkas WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        berkas_json(['ok' => false, 'error' => 'Berkas tidak ditemukan.'], 404);
    }

    $pdo->prepare('DELETE FROM rk_berkas WHERE id=?')->execute([$id]);
    $path = RK_BERKAS_DIR . '/' . basename((string)$row['nama_file']);
    if (is_file($path)) @unlink($path);

    berkas_json(['ok' => true]);
}

berkas_json(['ok' => false, 'error' => 'Aksi tidak dikenali.'], 404);
