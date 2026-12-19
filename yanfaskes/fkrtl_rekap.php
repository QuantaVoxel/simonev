<?php
// Menu Checklist FKRTL digabung ke Daftar FKRTL. Alihkan tautan lama ke Daftar FKRTL.
require_once __DIR__ . '/config.php';
require_login_modul();
$_SESSION['rk_jenis'] = 'FKRTL';
$q = trim((string)($_GET['kab'] ?? ''));
header('Location: index.php?jenis=FKRTL' . ($q !== '' ? '&kab=' . urlencode($q) : ''));
exit;
