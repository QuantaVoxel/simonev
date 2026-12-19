<?php
require_once __DIR__ . '/config.php';
require_login_modul();
require_once __DIR__ . '/penunjang_lib.php';

$pdo = db();
penunjang_ensure_schema($pdo);

// View atau download berkas lampiran penunjang (GET)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['id'])) {
    $id = (int) $_GET['id'];
    $q = $pdo->prepare('SELECT * FROM rk_penunjang_berkas WHERE id = ?');
    $q->execute([$id]);
    $b = $q->fetch(PDO::FETCH_ASSOC);
    if (!$b) {
        http_response_code(404);
        exit('Berkas tidak ditemukan.');
    }
    $path = penunjang_berkas_dir() . '/' . basename($b['nama_simpan']);
    if (!is_file($path)) {
        http_response_code(404);
        exit('File fisik tidak ditemukan.');
    }
    $inline = isset($_GET['view']) && in_array($b['mime_type'], ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $b['mime_type']);
    header('Content-Length: ' . filesize($path));
    $disp = $inline ? 'inline' : 'attachment';
    $safeName = str_replace(['"', "\r", "\n"], '', $b['nama_asli']);
    header("Content-Disposition: $disp; filename=\"$safeName\"");
    readfile($path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    penunjang_redirect('penunjang.php');
}

csrf_check();

$aksi = $_POST['aksi'] ?? '';
$jenis = penunjang_jenis($_POST['jenis'] ?? 'APOTEK');
$penunjangId = (int) ($_POST['penunjang_id'] ?? 0);
$back = $_POST['back'] ?? ('penunjang.php?jenis=' . urlencode($jenis) . ($penunjangId > 0 ? '&detail=' . $penunjangId : ''));

if ($aksi === 'upload') {
    $itemKey = trim((string) ($_POST['item_key'] ?? ''));
    $cek = $pdo->prepare('SELECT id, jenis FROM rk_penunjang WHERE id = ?');
    $cek->execute([$penunjangId]);
    $row = $cek->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $_SESSION['flash_err'] = 'Data faskes tidak ditemukan.';
        penunjang_redirect($back);
    }
    $jenis = $row['jenis'];
    $uid = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
    [$ok, $msg] = penunjang_simpan_upload($pdo, $penunjangId, $jenis, $itemKey, $_FILES['berkas'] ?? [], $uid);
    if ($ok) {
        $_SESSION['flash_ok'] = $msg;
    } else {
        $_SESSION['flash_err'] = $msg;
    }
    penunjang_redirect($back);
}

if ($aksi === 'hapus') {
    $berkasId = (int) ($_POST['berkas_id'] ?? 0);
    $q = $pdo->prepare('SELECT * FROM rk_penunjang_berkas WHERE id = ?');
    $q->execute([$berkasId]);
    $b = $q->fetch(PDO::FETCH_ASSOC);
    if ($b) {
        $path = penunjang_berkas_dir() . '/' . basename($b['nama_simpan']);
        if (is_file($path)) {
            @unlink($path);
        }
        $pdo->prepare('DELETE FROM rk_penunjang_berkas WHERE id = ?')->execute([$berkasId]);
        $_SESSION['flash_ok'] = 'Lampiran "' . $b['nama_asli'] . '" telah dihapus.';
    }
    penunjang_redirect($back);
}

penunjang_redirect($back);
