<?php
require dirname(__DIR__) . '/inc/bootstrap.php';
require_divisi('pkp', true); // login & hak akses diurus sistem bersama; endpoint ini hanya untuk divisi PKP dan admin
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function input_data(): array {
    $raw = file_get_contents('php://input');
    $value = json_decode($raw ?: '{}', true);
    return is_array($value) ? $value : [];
}
function require_user(): void {
    if (empty($_SESSION['user_id'])) respond(['ok'=>false,'error'=>'Sesi login berakhir. Silakan masuk kembali.'], 401);
}
function require_csrf(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) respond(['ok'=>false,'error'=>'Permintaan tidak valid. Muat ulang halaman lalu coba lagi.'], 419);
}
function valid_module($value): string {
    $allowed = ['siblast','autodebit','rehab'];
    if (!in_array($value, $allowed, true)) respond(['ok'=>false,'error'=>'Modul tidak dikenal.'], 422);
    return $value;
}
function clean_text($value, int $max = 190): string {
    $text = trim((string)($value ?? ''));
    if (function_exists('mb_substr')) return mb_substr($text, 0, $max, 'UTF-8');
    return substr($text, 0, $max);
}

$action = $_GET['action'] ?? '';
$data = input_data();
try {
    $pdo = db();
    if ($action === 'session') {
        if (empty($_SESSION['user_id'])) respond(['ok'=>true,'loggedIn'=>false]);
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        respond(['ok'=>true,'loggedIn'=>true,'user'=>['username'=>$_SESSION['username'] ?? 'admin'],'csrf'=>$_SESSION['csrf']]);
    }
    if ($action === 'logout') {
        require_user(); require_csrf();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) { $p=session_get_cookie_params(); setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']); }
        session_destroy();
        respond(['ok'=>true]);
    }
    require_user();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') require_csrf();

    if ($action === 'load') {
        $module = valid_module($data['module'] ?? $_GET['module'] ?? 'siblast');
        $defaults = $data['defaults'] ?? [];
        if (is_array($defaults)) {
            $insert = $pdo->prepare('INSERT IGNORE INTO message_templates (module_key,body) VALUES (?,?)');
            foreach (['siblast','autodebit','rehab'] as $key) if (isset($defaults[$key]) && is_string($defaults[$key])) $insert->execute([$key,$defaults[$key]]);
        }
        $stmt = $pdo->prepare('SELECT id, module_key AS moduleKey, nama_bu AS namaBU, noka, nama_peserta AS namaPeserta, kode_va AS kodeVA, nohp, email, nilai_tagihan AS nilaiTagihan, status_pesan AS statusPesan, status_pembayaran AS statusPembayaran FROM participants WHERE module_key=? ORDER BY id');
        $stmt->execute([$module]); $participants=$stmt->fetchAll();
        $officers=$pdo->query('SELECT id,nama,jabatan,target,iuran_bu AS iuranBu,m1,m2,m3,m4,m5 FROM officers ORDER BY sort_order,id')->fetchAll();
        $pn=$pdo->query('SELECT penerimaan_lalu AS penerimaanLalu,data_peserta AS dataPeserta,m1,m2,m3,m4,m5,penerimaan_ini AS penerimaanIni FROM rekap_pn WHERE id=1')->fetch() ?: [];
        $templates=[]; foreach ($pdo->query('SELECT module_key,body FROM message_templates') as $row) $templates[$row['module_key']]=$row['body'];
        respond(['ok'=>true,'participants'=>$participants,'officers'=>$officers,'pn'=>$pn,'templates'=>$templates]);
    }
    if ($action === 'import') {
        $module=valid_module($data['module'] ?? 'siblast'); $rows=$data['rows'] ?? [];
        if (!is_array($rows) || count($rows)>10000) respond(['ok'=>false,'error'=>'Berkas berisi data terlalu banyak atau tidak valid.'],422);
        $pdo->beginTransaction();
        $sql='INSERT INTO participants (module_key,import_key,nama_bu,noka,nama_peserta,kode_va,nohp,email,nilai_tagihan) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE nama_bu=VALUES(nama_bu),noka=VALUES(noka),nama_peserta=VALUES(nama_peserta),kode_va=VALUES(kode_va),nohp=VALUES(nohp),email=VALUES(email),nilai_tagihan=VALUES(nilai_tagihan)';
        $stmt=$pdo->prepare($sql); $count=0;
        foreach ($rows as $r) {
            if (!is_array($r)) continue;
            $nama=clean_text($r['namaPeserta'] ?? '',190); if ($nama==='') continue;
            $noka=clean_text($r['noka'] ?? '',50); $va=clean_text($r['kodeVA'] ?? '',80); $phone=clean_text($r['nohp'] ?? '',40);
            $key=hash('sha256', strtolower($noka.'|'.$va.'|'.$nama.'|'.$phone));
            $stmt->execute([$module,$key,clean_text($r['namaBU'] ?? '',190),$noka,$nama,$va,$phone,clean_text($r['email'] ?? '',190),max(0,(float)($r['nilaiTagihan'] ?? 0))]); $count++;
        }
        $pdo->commit(); respond(['ok'=>true,'count'=>$count]);
    }
    if ($action === 'payment') {
        $module=valid_module($data['module'] ?? 'siblast'); $id=(int)($data['id'] ?? 0);
        $stmt=$pdo->prepare("UPDATE participants SET status_pembayaran=IF(status_pembayaran='Lunas','Belum Lunas','Lunas') WHERE id=? AND module_key=?");$stmt->execute([$id,$module]);
        if (!$stmt->rowCount()) respond(['ok'=>false,'error'=>'Data peserta tidak ditemukan.'],404);
        respond(['ok'=>true]);
    }
    if ($action === 'mark_sent') {
        $module=valid_module($data['module'] ?? 'siblast'); $id=(int)($data['id'] ?? 0); $channel=($data['channel'] ?? 'whatsapp')==='email'?'email':'whatsapp';$officer=(int)($data['officerId'] ?? 0);
        $pdo->beginTransaction();
        $stmt=$pdo->prepare("UPDATE participants SET status_pesan='Terkirim' WHERE id=? AND module_key=?");$stmt->execute([$id,$module]);
        if (!$stmt->rowCount()) { $check=$pdo->prepare('SELECT id FROM participants WHERE id=? AND module_key=?');$check->execute([$id,$module]);if(!$check->fetchColumn()){ $pdo->rollBack();respond(['ok'=>false,'error'=>'Data peserta tidak ditemukan.'],404); } }
        $log=$pdo->prepare('INSERT INTO message_log (participant_id,module_key,channel,officer_id) VALUES (?,?,?,?)');$log->execute([$id,$module,$channel,$officer?:null]);
        if ($officer) { $u=$pdo->prepare('UPDATE officers SET m1=m1+1 WHERE id=?');$u->execute([$officer]); }
        $pdo->commit(); respond(['ok'=>true]);
    }
    if ($action === 'officer_update') {
        $id=(int)($data['id']??0);$field=(string)($data['field']??'');$allowed=['target'=>'target','iuranBu'=>'iuran_bu','m1'=>'m1','m2'=>'m2','m3'=>'m3','m4'=>'m4','m5'=>'m5'];
        if (!isset($allowed[$field])) respond(['ok'=>false,'error'=>'Kolom PIC tidak dapat diubah.'],422);
        $value=$data['value']??''; if($field==='target')$value=clean_text($value,60);else $value=max(0,(float)$value);
        $stmt=$pdo->prepare('UPDATE officers SET '.$allowed[$field].'=? WHERE id=?');$stmt->execute([$value,$id]);respond(['ok'=>true]);
    }
    if ($action === 'pn_update') {
        $keys=['penerimaanLalu'=>'penerimaan_lalu','dataPeserta'=>'data_peserta','m1'=>'m1','m2'=>'m2','m3'=>'m3','m4'=>'m4','m5'=>'m5','penerimaanIni'=>'penerimaan_ini'];
        if(!isset($keys[$data['field']??'']))respond(['ok'=>false,'error'=>'Kolom rekap tidak dikenal.'],422);
        $field=$keys[$data['field']];$value=max(0,(float)($data['value']??0));$stmt=$pdo->prepare('UPDATE rekap_pn SET '.$field.'=? WHERE id=1');$stmt->execute([$value]);respond(['ok'=>true]);
    }
    if ($action === 'template_save') {
        $module=valid_module($data['module']??'siblast');$body=(string)($data['body']??'');if(strlen($body)>20000)respond(['ok'=>false,'error'=>'Template terlalu panjang.'],422);
        $stmt=$pdo->prepare('INSERT INTO message_templates (module_key,body) VALUES (?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)');$stmt->execute([$module,$body]);respond(['ok'=>true]);
    }
    if ($action === 'password_change') {
        $old=(string)($data['oldPassword']??'');$new=(string)($data['newPassword']??'');if(strlen($new)<8)respond(['ok'=>false,'error'=>'Kata sandi baru minimal 8 karakter.'],422);
        $stmt=$pdo->prepare('SELECT password_hash FROM users WHERE id=?');$stmt->execute([$_SESSION['user_id']]);$hash=$stmt->fetchColumn();
        if(!$hash||!password_verify($old,$hash))respond(['ok'=>false,'error'=>'Kata sandi lama salah.'],401);
        $stmt=$pdo->prepare('UPDATE users SET password_hash=? WHERE id=?');$stmt->execute([password_hash($new,PASSWORD_DEFAULT),$_SESSION['user_id']]);respond(['ok'=>true]);
    }
    if ($action === 'reset') {
        $module=valid_module($data['module']??'siblast');$stmt=$pdo->prepare('DELETE FROM participants WHERE module_key=?');$stmt->execute([$module]);respond(['ok'=>true]);
    }
    respond(['ok'=>false,'error'=>'Aksi tidak tersedia.'],404);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('WA-Blast API: '.$e->getMessage());
    respond(['ok'=>false,'error'=>'Terjadi kendala database. Pastikan MySQL aktif dan database sudah diimpor.'],500);
}
