<?php
/**
 * Helper modul Faskes Penunjang / Jejaring (APOTEK, LAB, OPTIK) di Yanfaskes.
 * Menyediakan skema tabel otomatis, definisi kolom per jenis, seed data awal
 * dari workbook APOTEK/LAB/OPTIK, serta helper manajemen berkas lampiran.
 */

if (!defined('PENUNJANG_JENIS')) {
    define('PENUNJANG_JENIS', ['APOTEK', 'LAB', 'OPTIK']);
}

function penunjang_jenis(?string $raw = null): string
{
    $j = strtoupper(trim((string) ($raw ?? $_GET['jenis'] ?? $_POST['jenis'] ?? 'APOTEK')));
    return in_array($j, PENUNJANG_JENIS, true) ? $j : 'APOTEK';
}

function penunjang_meta(string $jenis): array
{
    static $cfg = [
        'APOTEK' => [
            'kode' => 'APOTEK',
            'label' => 'Apotek',
            'judul' => 'Monitoring & Kelengkapan Berkas Apotek',
            'sub' => 'Rekredensialing, status kelengkapan berkas, serta 9 item dokumen Apotek mitra.',
            'has_alamat' => false,
            'has_rekred' => true,
            'items' => [
                'k_1' => [
                    'short' => 'Surat Pengajuan Kerja Sama',
                    'label' => 'Surat Pengajuan Perpanjangan Kerja Sama dengan BPJS Kesehatan',
                    'date_hint' => false,
                ],
                'k_2' => [
                    'short' => 'Izin Operasional / Sertifikat Standar',
                    'label' => 'Surat Izin Operasional Penyelenggaraan Apotek (Sertifikat Standar Apotek)',
                    'date_hint' => true,
                ],
                'k_3' => [
                    'short' => 'SIP (SIPA / SIPTTK)',
                    'label' => 'Surat Izin Praktik (SIP) tenaga kesehatan yang berpraktik *) : a. SIPA bagi Apoteker; atau b. SIPTTK bagi Tenaga Teknis Kefarmasian',
                    'date_hint' => false,
                ],
                'k_4' => [
                    'short' => 'NPWP Badan Apotek',
                    'label' => 'Nomor Pokok Wajib Pajak (NPWP) badan atas nama Apotek',
                    'date_hint' => false,
                ],
                'k_5' => [
                    'short' => 'Pernyataan Kepatuhan JKN',
                    'label' => 'Surat Pernyataan kesediaan mematuhi seluruh ketentuan program Jaminan Kesehatan',
                    'date_hint' => false,
                ],
                'k_6' => [
                    'short' => 'Surat Komitmen Pelayanan',
                    'label' => 'Surat Komitmen Pelayanan Apotek',
                    'date_hint' => false,
                ],
                'k_7' => [
                    'short' => 'Struktur Organisasi SDM',
                    'label' => 'Struktur Organisasi SDM',
                    'date_hint' => false,
                ],
                'k_8' => [
                    'short' => 'Standar Pelayanan Kefarmasian',
                    'label' => 'Standar Pelayanan/Operasional Kefarmasian',
                    'date_hint' => false,
                ],
                'k_9' => [
                    'short' => 'Sertifikat Kepesertaan JKN',
                    'label' => 'Sertifikat Kepesertaan JKN',
                    'date_hint' => true,
                ],
            ],
        ],
        'LAB' => [
            'kode' => 'LAB',
            'label' => 'Lab',
            'judul' => 'Monitoring & Kelengkapan Berkas Laboratorium',
            'sub' => 'Data identitas lokasi serta 6 item kelengkapan berkas Laboratorium mitra.',
            'has_alamat' => true,
            'has_rekred' => false,
            'items' => [
                'k_1' => [
                    'short' => 'Surat Permohonan Kerja Sama',
                    'label' => 'Surat permohonan kerja sama',
                    'date_hint' => false,
                ],
                'k_2' => [
                    'short' => 'Izin Operasional Lab',
                    'label' => 'Surat izin operasional penyelenggaraan laboratorium',
                    'date_hint' => true,
                ],
                'k_3' => [
                    'short' => 'SIP Tenaga Kesehatan',
                    'label' => 'Surat izin praktik (SIP) tenaga kesehatan yang berpraktik',
                    'date_hint' => false,
                ],
                'k_4' => [
                    'short' => 'NPWP',
                    'label' => 'Nomor Pokok Wajib Pajak (NPWP)',
                    'date_hint' => false,
                ],
                'k_5' => [
                    'short' => 'Pernyataan Kepatuhan JKN',
                    'label' => 'Surat Pernyataan Kesediaan Mematuhi Ketentuan yang Terkait dengan Jaminan Kesehatan Nasional',
                    'date_hint' => false,
                ],
                'k_6' => [
                    'short' => 'Sertifikat JKN',
                    'label' => 'Sertifikat JKN',
                    'date_hint' => true,
                ],
            ],
        ],
        'OPTIK' => [
            'kode' => 'OPTIK',
            'label' => 'Optik',
            'judul' => 'Monitoring & Kelengkapan Berkas Optik',
            'sub' => 'Status berkas serta 9 item dokumen kelengkapan Optik mitra.',
            'has_alamat' => false,
            'has_rekred' => false,
            'items' => [
                'k_1' => [
                    'short' => 'Surat Permohonan Kerja Sama',
                    'label' => 'Surat permohonan kerja sama',
                    'date_hint' => false,
                ],
                'k_2' => [
                    'short' => 'Akta Pendirian (Notaris)',
                    'label' => 'Akta pendirian perusahaan optikal yang disahkan oleh Notaris',
                    'date_hint' => false,
                ],
                'k_3' => [
                    'short' => 'Izin Penyelenggaraan / Standar Optik',
                    'label' => 'Surat Izin Penyelenggaraan Optik/ Sertifikat standar optik',
                    'date_hint' => true,
                ],
                'k_4' => [
                    'short' => 'NPWP',
                    'label' => 'Nomor Pokok Wajib Pajak (NPWP)',
                    'date_hint' => false,
                ],
                'k_5' => [
                    'short' => 'Surat Izin Refraksionis (SIRO)',
                    'label' => 'Surat Izin Refraksionis Optisien (SIRO)',
                    'date_hint' => false,
                ],
                'k_6' => [
                    'short' => 'Pernyataan Kepatuhan JKN',
                    'label' => 'Surat Pernyataan Kesediaan Mematuhi Ketentuan yang Terkait dengan Jaminan Kesehatan Nasional',
                    'date_hint' => false,
                ],
                'k_7' => [
                    'short' => 'Standar Pelayanan / SPO',
                    'label' => 'Standar pelayanan/ standar prosedur operasional',
                    'date_hint' => false,
                ],
                'k_8' => [
                    'short' => 'Izin Edar Kacamata Korektif',
                    'label' => 'Izin Edar bagi Kacamata Korektif',
                    'date_hint' => false,
                ],
                'k_9' => [
                    'short' => 'Sertifikat JKN',
                    'label' => 'Sertifikat JKN',
                    'date_hint' => true,
                ],
            ],
        ],
    ];
    return $cfg[$jenis] ?? $cfg['APOTEK'];
}

function penunjang_excel_serial_to_date($val): ?string
{
    if ($val === null || $val === '') {
        return null;
    }
    if (is_string($val)) {
        $trim = trim($val);
        if ($trim === '' || stripos($trim, '#REF') !== false) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trim)) {
            return $trim;
        }
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $trim, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }
        if (!is_numeric($trim)) {
            return null;
        }
        $num = (int) $trim;
    } else {
        $num = (int) $val;
    }
    if ($num >= 30000 && $num <= 70000) {
        $dt = (new DateTimeImmutable('1899-12-30'))->modify('+' . $num . ' days');
        return $dt->format('Y-m-d');
    }
    return null;
}

function penunjang_fmt_tgl(?string $tgl): string
{
    if (!$tgl) {
        return '—';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', substr($tgl, 0, 10));
    return $dt ? $dt->format('d/m/Y') : $tgl;
}

function penunjang_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rk_penunjang (
            id INT AUTO_INCREMENT PRIMARY KEY,
            jenis ENUM('APOTEK','LAB','OPTIK') NOT NULL,
            tahun SMALLINT UNSIGNED NOT NULL DEFAULT 2026,
            kode_faskes VARCHAR(40) NOT NULL,
            nama_faskes VARCHAR(200) NOT NULL,
            kab_kota VARCHAR(120) NOT NULL DEFAULT '',
            alamat VARCHAR(255) DEFAULT NULL,
            kecamatan VARCHAR(120) DEFAULT NULL,
            kelurahan VARCHAR(120) DEFAULT NULL,
            berkas_status ENUM('','LENGKAP','TIDAK_LENGKAP') NOT NULL DEFAULT '',
            self_assessment VARCHAR(60) NOT NULL DEFAULT '',
            tgl_rekredensialing DATE DEFAULT NULL,
            rekred_berkas_status ENUM('','LENGKAP','TIDAK_LENGKAP') NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_rk_penunjang_jkt (jenis, kode_faskes, tahun),
            KEY idx_rk_penunjang_jenis (jenis, kab_kota),
            KEY idx_rk_penunjang_tahun (tahun, jenis)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rk_penunjang_nilai (
            id INT AUTO_INCREMENT PRIMARY KEY,
            penunjang_id INT NOT NULL,
            item_key VARCHAR(40) NOT NULL,
            status ENUM('','ADA','TIDAK_ADA') NOT NULL DEFAULT '',
            tanggal DATE DEFAULT NULL,
            catatan VARCHAR(255) DEFAULT NULL,
            UNIQUE KEY uq_rpn_pi (penunjang_id, item_key),
            CONSTRAINT fk_rpn_p FOREIGN KEY (penunjang_id) REFERENCES rk_penunjang(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rk_penunjang_berkas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            penunjang_id INT NOT NULL,
            jenis ENUM('APOTEK','LAB','OPTIK') NOT NULL,
            item_key VARCHAR(40) NOT NULL,
            nama_asli VARCHAR(255) NOT NULL,
            nama_simpan VARCHAR(255) NOT NULL,
            mime_type VARCHAR(120) NOT NULL,
            ukuran BIGINT UNSIGNED NOT NULL DEFAULT 0,
            uploaded_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_rpb_p (penunjang_id, item_key),
            CONSTRAINT fk_rpb_p FOREIGN KEY (penunjang_id) REFERENCES rk_penunjang(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rk_penunjang_seed (
            jenis VARCHAR(20) PRIMARY KEY,
            seeded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function penunjang_seed_data(): array
{
    return [
        'APOTEK' => [
            ['KAB. GOWA', '0325A003', 'Apotik Medika Putra', '', '', 45961, '', []],
            ['KAB. GOWA', '0325A004', 'APOTIK KIMIA FARMA 9 GOWA', '', '', 45947, '', []],
            ['KAB. MAROS', '0327A007', 'APOTIK KIMIA FARMA MAROS 2', 'LENGKAP', '', 45945, '', []],
            ['KAB. MAROS', '0327A006', 'APOTIK KIMIA FARMA MAROS', '', '', 45936, '', []],
            ['KAB. PANGKAJENE DAN KEPULAUAN', '0328A004', 'APOTIK KIMIA FARMA PANGKEP', '', '', null, '', []],
            ['KAB. TAKALAR', '0324A002', 'Apotik CAHAYA PATTALLASSANG', '', '', null, '', []],
            ['KAB. TAKALAR', '0324A004', 'APOTEK KIMIA FARMA KAB.TAKALAR', '', '', 45937, '', []],
            ['KOTA MAKASSAR', '0342A072', 'APOTIK KIMIA FARMA ERLINA', '', '', 45945, '', []],
            ['KOTA MAKASSAR', '0342A078', 'APOTIK KIMIA FARMA SUDIANG', '', '', 45944, 'LENGKAP', [
                'k_1' => ['ADA', null],
                'k_2' => ['ADA', 44433],
                'k_3' => ['ADA', null],
                'k_4' => ['ADA', null],
                'k_5' => ['ADA', null],
                'k_6' => ['ADA', null],
                'k_7' => ['ADA', null],
                'k_8' => ['ADA', null],
                'k_9' => ['ADA', 46225],
            ]],
            ['KOTA MAKASSAR', '0342A082', 'APOTIK KIMIA FARMA URIP', 'LENGKAP', '', 45936, '', []],
            ['KOTA MAKASSAR', '0342A084', 'APOTIK KIMIA FARMA BTP', '', '', 45965, '', []],
            ['KOTA MAKASSAR', '0342A105', 'APOTIK KIMIA FARMA ANTANG', '', '', 45937, '', []],
            ['KOTA MAKASSAR', '0342A111', 'APOTEK KIMIA FARMA RATULANGI', '', '', 45947, '', []],
            ['KOTA MAKASSAR', '0342A044', 'Apotik KIMIA FARMA 33', '', '', null, '', []],
            ['KOTA MAKASSAR', '0342A071', 'APOTIK KIMIA FARMA HASANUDDIN', '', '', 45945, '', []],
            ['KOTA MAKASSAR', '0342A077', 'APOTIK KIMIA FARMA TELKOMAS', '', '', 45945, '', []],
            ['KOTA MAKASSAR', '0342A106', 'APOTIK KIMIA FARMA ALAUDDIN', '', '', 45925, '', []],
            ['KOTA MAKASSAR', '0342A107', 'APOTIK KIMIA FARMA LACASINO', '', '', null, '', []],
            ['KOTA MAKASSAR', '1801A020', 'APOTIK SANA FARMA', '', '', 45923, '', []],
        ],
        'LAB' => [
            ['KOTA MAKASSAR', '0342L009', 'PT. KIMIA FARMA DIAGNOSTIKA', 'JL. JENDRAL AHMAD YANI NO 17-1', 'PATTUNUANG', 'WAJO', '', []],
            ['KOTA MAKASSAR', '0342L010', 'LABORATORIUM PRAMITA', 'JALAN KARUNRUNG NO 9 MAKASSAR', 'SAWERIGADING', 'UJUNG PANDANG', '', []],
            ['KOTA MAKASSAR', '0342L011', 'BBLK MAKASSAR', 'JL. PERINTIS KEMERDEKAAN KM.11', 'TAMALANREA', 'TAMALANREA', '', []],
            ['KAB. GOWA', '0325L001', 'LABKESDA DINKES KAB. GOWA', 'Jl. Dr. Wahidin sudirohusodo', 'BATANGKALUKU', 'SOMBA OPU', '', []],
            ['KOTA MAKASSAR', '0342L012', 'LAB. KLINIK AZKA NADHIFAH', 'Jl. Wijaya Kusuma No.8', 'BANTA-BANTAENG', 'RAPPOCINI', '', []],
            ['KOTA MAKASSAR', '1801L003', 'LABORATORIUM PRODIA', 'Jl. Jend. Sudirman No.74-76, Mangkura, Kec. Ujung Pandang, Kota Makassar', 'MANGKURA', 'UJUNG PANDANG', '', []],
        ],
        'OPTIK' => [
            ['KAB. GOWA', '0325O002', 'Optik RIZKY ABADI', '', []],
            ['KAB. GOWA', '0325O004', 'OPTIK MARAJA', '', []],
            ['KAB. MAROS', '0327O001', 'OPTIK WIRANDA', '', []],
            ['KAB. MAROS', '0327O002', 'OPTIK INTERNASIONAL MAROS', '', []],
            ['KAB. PANGKAJENE DAN KEPULAUAN', '0328O001', 'OPTIK RIZKY ABADI II', '', []],
            ['KAB. PANGKAJENE DAN KEPULAUAN', '0328O002', 'OPTIK AGA', '', []],
            ['KAB. TAKALAR', '0324O001', 'OPTIK LENTERA TAKALAR', '', []],
            ['KOTA MAKASSAR', '0342O019', 'Optik OMEGA', 'LENGKAP', [
                'k_1' => ['ADA', null], 'k_2' => ['ADA', null], 'k_3' => ['ADA', 44629],
                'k_4' => ['ADA', null], 'k_5' => ['ADA', null], 'k_6' => ['ADA', null],
                'k_7' => ['ADA', null], 'k_8' => ['ADA', null], 'k_9' => ['ADA', 46231],
            ]],
            ['KOTA MAKASSAR', '0342O020', 'OPTIK INTERNASIONAL 12', '', []],
            ['KOTA MAKASSAR', '0342O021', 'OPTIK INTERNASIONAL 14', '', []],
            ['KOTA MAKASSAR', '0342O024', 'Optik Lentera', '', []],
            ['KOTA MAKASSAR', '0342O025', 'OPTIK CITRA LENS', '', []],
            ['KOTA MAKASSAR', '0342O017', 'OPTIK INTERNASIONAL MKSR 03', '', []],
            ['KOTA MAKASSAR', '0342O018', 'Optik HOKKY', 'LENGKAP', [
                'k_1' => ['ADA', null], 'k_2' => ['ADA', null], 'k_3' => ['ADA', 44628],
                'k_4' => ['ADA', null], 'k_5' => ['ADA', null], 'k_6' => ['ADA', null],
                'k_7' => ['ADA', null], 'k_8' => ['ADA', null], 'k_9' => ['ADA', 46231],
            ]],
            ['KOTA MAKASSAR', '0342O023', 'Optik Ariga', '', []],
            ['KOTA MAKASSAR', '1801O010', 'OPTIK SURYA', '', []],
            ['KOTA MAKASSAR', '1801O011', 'OPTIK TUNGGAL JAYA', 'TIDAK_LENGKAP', [
                'k_2' => ['ADA', null], 'k_3' => ['ADA', 45520], 'k_4' => ['ADA', null],
                'k_5' => ['ADA', null], 'k_7' => ['ADA', null], 'k_8' => ['ADA', null],
                'k_9' => ['ADA', 46388],
            ]],
            ['KOTA MAKASSAR', '1801O012', 'OPTIK ISTANA', '', [
                'k_1' => ['ADA', null], 'k_2' => ['ADA', null], 'k_3' => ['ADA', null],
                'k_4' => ['ADA', null], 'k_5' => ['ADA', null], 'k_6' => ['ADA', null],
                'k_7' => ['ADA', null], 'k_8' => ['ADA', null], 'k_9' => ['ADA', 46247],
            ]],
            ['KOTA MAKASSAR', '1801O014', 'OPTIK INTERNASIONAL MKS 02', '', []],
        ],
    ];
}

function penunjang_ensure_seeded(PDO $pdo, string $jenis): void
{
    penunjang_ensure_schema($pdo);
    rk_tahun_ensure($pdo);

    $cekSeed = $pdo->prepare('SELECT 1 FROM rk_penunjang_seed WHERE jenis = ?');
    $cekSeed->execute([$jenis]);
    if ($cekSeed->fetchColumn()) {
        return;
    }

    $cekRow = $pdo->prepare('SELECT COUNT(*) FROM rk_penunjang WHERE jenis = ?');
    $cekRow->execute([$jenis]);
    if ((int) $cekRow->fetchColumn() > 0) {
        $pdo->prepare('INSERT IGNORE INTO rk_penunjang_seed (jenis) VALUES (?)')->execute([$jenis]);
        return;
    }

    $all = penunjang_seed_data();
    $rows = $all[$jenis] ?? [];
    if (!$rows) {
        return;
    }

    $insMain = $pdo->prepare('
        INSERT IGNORE INTO rk_penunjang
        (jenis, tahun, kode_faskes, nama_faskes, kab_kota, alamat, kecamatan, kelurahan,
         berkas_status, self_assessment, tgl_rekredensialing, rekred_berkas_status)
        VALUES (?, 2026, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $insNilai = $pdo->prepare('
        INSERT IGNORE INTO rk_penunjang_nilai (penunjang_id, item_key, status, tanggal)
        VALUES (?, ?, ?, ?)
    ');

    $pdo->beginTransaction();
    try {
        foreach ($rows as $r) {
            if ($jenis === 'APOTEK') {
                [$kab, $kode, $nama, $berkas, $self, $tglSer, $rekredBerkas, $items] = $r;
                $insMain->execute([
                    'APOTEK', $kode, $nama, $kab, null, null, null,
                    $berkas, $self, penunjang_excel_serial_to_date($tglSer), $rekredBerkas,
                ]);
            } elseif ($jenis === 'LAB') {
                [$kab, $kode, $nama, $alamat, $kec, $kel, $berkas, $items] = $r;
                $insMain->execute([
                    'LAB', $kode, $nama, $kab, $alamat, $kec, $kel,
                    $berkas, '', null, '',
                ]);
            } else {
                [$kab, $kode, $nama, $berkas, $items] = $r;
                $insMain->execute([
                    'OPTIK', $kode, $nama, $kab, null, null, null,
                    $berkas, '', null, '',
                ]);
            }

            $pid = (int) $pdo->lastInsertId();
            if ($pid <= 0) {
                $q = $pdo->prepare('SELECT id FROM rk_penunjang WHERE jenis=? AND tahun=2026 AND kode_faskes=?');
                $q->execute([$jenis, $kode]);
                $pid = (int) $q->fetchColumn();
            }
            if ($pid > 0 && !empty($items)) {
                foreach ($items as $k => $v) {
                    $st = $v[0] ?? '';
                    $tgl = penunjang_excel_serial_to_date($v[1] ?? null);
                    $insNilai->execute([$pid, $k, $st, $tgl]);
                }
            }
        }
        $pdo->prepare('INSERT IGNORE INTO rk_penunjang_seed (jenis) VALUES (?)')->execute([$jenis]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function penunjang_berkas_dir(): string
{
    $dir = __DIR__ . '/uploads/penunjang';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (is_dir($dir)) {
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|phar|pl|py|cgi|sh)$\">\n    Require all denied\n</FilesMatch>\n");
        }
        $ix = $dir . '/index.php';
        if (!is_file($ix)) {
            @file_put_contents($ix, "<?php http_response_code(403); exit;\n");
        }
    }
    return $dir;
}

function penunjang_fmt_bytes(int $b): string
{
    if ($b < 1024) return $b . ' B';
    if ($b < 1048576) return number_format($b / 1024, 1) . ' KB';
    return number_format($b / 1048576, 1) . ' MB';
}

function penunjang_fetch_berkas_map(PDO $pdo, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $q = $pdo->prepare("SELECT id, penunjang_id, item_key, nama_asli, mime_type, ukuran, created_at FROM rk_penunjang_berkas WHERE penunjang_id IN ($ph) ORDER BY created_at DESC, id DESC");
    $q->execute(array_values($ids));
    $map = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $map[(int) $r['penunjang_id']][$r['item_key']][] = $r;
    }
    return $map;
}

function penunjang_simpan_upload(PDO $pdo, int $penunjangId, string $jenis, string $itemKey, array $file, ?int $userId): array
{
    $meta = penunjang_meta($jenis);
    if (!isset($meta['items'][$itemKey])) {
        return [false, 'Item berkas tidak dikenali.'];
    }
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        return [false, 'Upload gagal (kode error ' . $err . ').'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 10 * 1024 * 1024) {
        return [false, 'Ukuran file harus antara 1 byte s.d. 10 MB.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return [false, 'Berkas upload tidak valid.'];
    }
    $orig = basename((string) ($file['name'] ?? 'dokumen'));
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    $allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx'];
    if (!in_array($ext, $allowedExt, true)) {
        return [false, 'Format file tidak diizinkan (gunakan PDF, JPG, PNG, DOC/X, XLS/X).'];
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string) finfo_file($finfo, $tmp) : 'application/octet-stream';
    if ($finfo) {
        finfo_close($finfo);
    }

    $dir = penunjang_berkas_dir();
    $saved = sprintf('%s_%d_%s_%s.%s', strtolower($jenis), $penunjangId, $itemKey, bin2hex(random_bytes(8)), $ext);
    $dest = $dir . '/' . $saved;
    if (!move_uploaded_file($tmp, $dest)) {
        return [false, 'Gagal menyimpan file ke direktori unggahan.'];
    }

    $ins = $pdo->prepare('
        INSERT INTO rk_penunjang_berkas (penunjang_id, jenis, item_key, nama_asli, nama_simpan, mime_type, ukuran, uploaded_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $ins->execute([$penunjangId, $jenis, $itemKey, $orig, $saved, $mime, $size, $userId]);
    return [true, 'Berkas "' . $orig . '" berhasil diunggah.'];
}

function penunjang_badge_status(?string $st): string
{
    $norm = $st === 'LENGKAP' ? 'LENGKAP' : ($st === 'TIDAK_LENGKAP' ? 'TIDAK LENGKAP' : 'BELUM');
    if (function_exists('badge_status')) {
        return badge_status($norm);
    }
    $cls = $norm === 'LENGKAP' ? 'success' : ($norm === 'TIDAK LENGKAP' ? 'danger' : 'secondary');
    return '<span class="badge text-bg-' . $cls . '">' . e($norm === 'BELUM' ? 'BELUM DICEK' : $norm) . '</span>';
}

function penunjang_kl_row(string $jenis, array $nilaiRow): array
{
    $itemsMeta = penunjang_meta($jenis)['items'];
    $total = count($itemsMeta);
    $terisi = 0;
    $terpenuhi = 0;
    foreach (array_keys($itemsMeta) as $k) {
        $cell = $nilaiRow[$k] ?? null;
        if (!$cell) {
            continue;
        }
        $hasTgl = !empty($cell['tanggal']);
        $st = $cell['status'] ?? '';
        if ($st === 'ADA' || $hasTgl) {
            $terisi++;
            $terpenuhi++;
        } elseif ($st === 'TIDAK_ADA') {
            $terisi++;
        }
    }
    return kl_status($total, $terisi, $terpenuhi);
}

function penunjang_kl_map(PDO $pdo, array $rows): array
{
    $ids = array_column($rows, 'id');
    $nilaiByPid = [];
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $nq = $pdo->prepare("SELECT penunjang_id, item_key, status, tanggal FROM rk_penunjang_nilai WHERE penunjang_id IN ($ph)");
        $nq->execute(array_values($ids));
        foreach ($nq->fetchAll(PDO::FETCH_ASSOC) as $nr) {
            $nilaiByPid[(int) $nr['penunjang_id']][$nr['item_key']] = $nr;
        }
    }
    $out = [];
    foreach ($rows as $r) {
        $pid = (int) $r['id'];
        $out[$pid] = penunjang_kl_row($r['jenis'], $nilaiByPid[$pid] ?? []);
    }
    return $out;
}

function penunjang_write_csv(PDO $pdo, $out, string $jenis, string $kab = '', string $delim = ';', ?int $tahun = null): void
{
    penunjang_ensure_seeded($pdo, $jenis);
    $tahun = $tahun ?? tahun_aktif();
    $meta = penunjang_meta($jenis);
    $itemsMeta = $meta['items'];

    $sql = 'SELECT * FROM rk_penunjang WHERE jenis = ? AND tahun = ?';
    $params = [$jenis, $tahun];
    if ($kab !== '') {
        $sql .= ' AND kab_kota = ?';
        $params[] = $kab;
    }
    $sql .= ' ORDER BY kab_kota, nama_faskes';
    $rows = $pdo->prepare($sql);
    $rows->execute($params);
    $list = $rows->fetchAll(PDO::FETCH_ASSOC);

    $ids = array_column($list, 'id');
    $nilaiMap = [];
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $nq = $pdo->prepare("SELECT * FROM rk_penunjang_nilai WHERE penunjang_id IN ($ph)");
        $nq->execute($ids);
        foreach ($nq->fetchAll(PDO::FETCH_ASSOC) as $nr) {
            $nilaiMap[(int) $nr['penunjang_id']][$nr['item_key']] = $nr;
        }
    }

    fwrite($out, "\xEF\xBB\xBF");
    $hdr = ['NO.', 'NAMA KAB/ KOTA', 'KODE FASKES', 'NAMA FASKES'];
    if ($meta['has_alamat']) {
        array_push($hdr, 'ALAMAT', 'KECAMATAN', 'KELURAHAN');
    }
    array_push($hdr, 'BERKAS LENGKAP', 'BERKAS TIDAK LENGKAP');
    if ($meta['has_rekred']) {
        array_push($hdr, 'SELF ASSESSMENT', 'TANGGAL PELAKSANAAN REKREDENSIALING', 'REKRED BERKAS LENGKAP', 'REKRED BERKAS TIDAK LENGKAP');
    }
    array_push($hdr, 'KELENGKAPAN BUTIR (%)', 'BUTIR ADA / TOTAL');
    foreach ($itemsMeta as $it) {
        $hdr[] = $it['label'];
    }
    fputcsv($out, $hdr, $delim, '"', '');

    $no = 1;
    foreach ($list as $r) {
        $nRow = $nilaiMap[(int) $r['id']] ?? [];
        $kl = penunjang_kl_row($jenis, $nRow);
        $row = [$no++, $r['kab_kota'], $r['kode_faskes'], $r['nama_faskes']];
        if ($meta['has_alamat']) {
            array_push($row, (string) $r['alamat'], (string) $r['kecamatan'], (string) $r['kelurahan']);
        }
        array_push(
            $row,
            $r['berkas_status'] === 'LENGKAP' ? '1' : '',
            $r['berkas_status'] === 'TIDAK_LENGKAP' ? '1' : ''
        );
        if ($meta['has_rekred']) {
            array_push(
                $row,
                (string) $r['self_assessment'],
                $r['tgl_rekredensialing'] ? penunjang_fmt_tgl($r['tgl_rekredensialing']) : '',
                $r['rekred_berkas_status'] === 'LENGKAP' ? '1' : '',
                $r['rekred_berkas_status'] === 'TIDAK_LENGKAP' ? '1' : ''
            );
        }
        array_push($row, $kl['persen'] . '%', $kl['terpenuhi'] . '/' . $kl['total']);
        foreach (array_keys($itemsMeta) as $k) {
            $cell = $nRow[$k] ?? null;
            if (!$cell) {
                $row[] = '';
            } elseif (!empty($cell['tanggal'])) {
                $row[] = penunjang_fmt_tgl($cell['tanggal']);
            } elseif ($cell['status'] === 'ADA') {
                $row[] = '1';
            } elseif ($cell['status'] === 'TIDAK_ADA') {
                $row[] = 'TIDAK ADA';
            } else {
                $row[] = '';
            }
        }
        fputcsv($out, $row, $delim, '"', '');
    }
}

function penunjang_write_all_csv(PDO $pdo, $out, string $kab = '', string $delim = ';', ?int $tahun = null): void
{
    foreach (PENUNJANG_JENIS as $pjSeed) {
        penunjang_ensure_seeded($pdo, $pjSeed);
    }
    $tahun = $tahun ?? tahun_aktif();
    $sql = 'SELECT * FROM rk_penunjang WHERE tahun = ?' . ($kab !== '' ? ' AND kab_kota = ?' : '') . ' ORDER BY jenis, kab_kota, nama_faskes';
    $q = $pdo->prepare($sql);
    $q->execute($kab !== '' ? [$tahun, $kab] : [$tahun]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    $klMap = penunjang_kl_map($pdo, $rows);

    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'NO.', 'JENIS PENUNJANG', 'NAMA KAB/ KOTA', 'KODE FASKES', 'NAMA FASKES',
        'ALAMAT', 'KECAMATAN', 'KELURAHAN', 'STATUS BERKAS',
        'SELF ASSESSMENT', 'TGL REKREDENSIALING', 'BERKAS REKREDENSIALING',
        'STATUS KELENGKAPAN', 'BUTIR DIPERIKSA', 'BUTIR ADA', 'TOTAL BUTIR', 'PERSENTASE (%)'
    ], $delim, '"', '');

    $no = 1;
    foreach ($rows as $r) {
        $pid = (int) $r['id'];
        $kl = $klMap[$pid] ?? kl_status(0, 0, 0);
        $stTxt = $r['berkas_status'] === 'LENGKAP' ? 'LENGKAP' : ($r['berkas_status'] === 'TIDAK_LENGKAP' ? 'TIDAK LENGKAP' : 'BELUM DICEK');
        $rekTxt = $r['rekred_berkas_status'] === 'LENGKAP' ? 'LENGKAP' : ($r['rekred_berkas_status'] === 'TIDAK_LENGKAP' ? 'TIDAK LENGKAP' : '');
        fputcsv($out, [
            $no++,
            penunjang_meta($r['jenis'])['label'],
            $r['kab_kota'],
            $r['kode_faskes'],
            $r['nama_faskes'],
            (string) ($r['alamat'] ?? ''),
            (string) ($r['kecamatan'] ?? ''),
            (string) ($r['kelurahan'] ?? ''),
            $stTxt,
            (string) $r['self_assessment'],
            $r['tgl_rekredensialing'] ? penunjang_fmt_tgl($r['tgl_rekredensialing']) : '',
            $rekTxt,
            KL_STATUS[$kl['status']]['label'] ?? $kl['status'],
            $kl['terisi'],
            $kl['terpenuhi'],
            $kl['total'],
            $kl['persen'],
        ], $delim, '"', '');
    }
}

function penunjang_redirect(string $relPath): void
{
    $clean = ltrim(trim($relPath), '/');
    if (preg_match('#^(https?:|//)#i', $clean) || strpos($clean, '..') !== false) {
        $clean = 'penunjang.php';
    }
    if (strpos($clean, 'yanfaskes/') === 0) {
        $clean = substr($clean, strlen('yanfaskes/'));
    }
    if ($clean === '') {
        $clean = 'penunjang.php';
    }
    redirect('yanfaskes/' . $clean);
}
