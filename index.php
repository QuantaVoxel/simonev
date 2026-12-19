<?php
require_once __DIR__ . '/inc/bootstrap.php';
redirect(empty($_SESSION['user_id']) ? 'login.php' : (is_admin() ? 'portal.php' : (DIVISI[$_SESSION['divisi_key']]['home'] ?? 'login.php')));
