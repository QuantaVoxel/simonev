<?php
// Keluar hanya lewat POST (dengan token CSRF) agar tidak bisa dipicu dari tautan di situs lain.
require_once __DIR__ . '/inc/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); logout_sesi(); }
redirect('login.php');
