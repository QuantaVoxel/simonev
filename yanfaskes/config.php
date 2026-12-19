<?php
// Modul Yanfaskes (Rekredensialing). Koneksi, sesi, login, dan CSRF memakai inti bersama (../inc/bootstrap.php).
require_once dirname(__DIR__) . '/inc/bootstrap.php';

// Halaman modul ini hanya untuk divisi Yanfaskes dan admin.
function require_login_modul(): void { require_divisi('yanfaskes'); }

// ====== Jenis faskes: FKTP atau FKRTL ======
const JENIS_FASKES = ['FKTP', 'FKRTL'];
// Jenis dipilih lewat ?jenis=FKRTL lalu diingat di sesi, supaya halaman lain ikut memakai jenis yang sama.
function jenis_aktif(): string {
    $pilih = strtoupper((string)($_GET['jenis'] ?? ''));
    if (in_array($pilih, JENIS_FASKES, true)) $_SESSION['rk_jenis'] = $pilih;
    $j = $_SESSION['rk_jenis'] ?? 'FKTP';
    return in_array($j, JENIS_FASKES, true) ? $j : 'FKTP';
}

// ====== Checklist FKRTL (dokumen persyaratan rumah sakit) ======
// Bagian A selalu berlaku; B..E hanya dihitung bila rumah sakit menyelenggarakan layanannya.
const FKRTL_BAGIAN = [
    'A' => ['Persyaratan Utama', 'Dokumen Persyaratan Utama'],
    'B' => ['Hemodialisa',       'Dokumen Persyaratan Tambahan: Pelayanan Hemodialisa'],
    'C' => ['Cathlab',           'Dokumen Persyaratan Tambahan: Laboratorium Kateterisasi / Cathlab'],
    'D' => ['Kemoterapi',        'Dokumen Persyaratan Tambahan: Pelayanan Kemoterapi'],
    'E' => ['Radioterapi',       'Dokumen Persyaratan Tambahan: Pelayanan Radioterapi'],
];

// ====== Pemetaan kolom Excel (nomor kolom mulai dari 1 = A) ======
// Asumsi pengelompokan berdasarkan isi kolom; ubah rentangnya bila salah.
const COL_JADWAL = 28;  // AB  Jadwal rekredensialing
const COL_PIC    = 29;  // AC  PIC
const TOTAL_COLS = 104; // sampai CZ (butir pemeriksaan)
const COL_CATATAN = 105; // DA  Catatan Hasil Rekredensialing (kolom paling ujung)
const EXPORT_COLS = 105;

function kelompok_for_col(int $n): ?string {
    if ($n >= 13 && $n <= 27)  return 'DOKUMEN';
    if ($n === 30 || $n === 31) return 'USG';
    if ($n >= 32 && $n <= 38)  return 'ALAT';
    if ($n >= 39 && $n <= 103) return 'OBAT';
    if ($n === 104)            return 'KOMITMEN';
    return null;
}
const KELOMPOK_ADA = ['ALAT', 'OBAT', 'KOMITMEN'];   // nilai: ADA / TIDAK
const KELOMPOK_LABEL = ['DOKUMEN'=>'Dokumen & Persyaratan','USG'=>'USG','ALAT'=>'Peralatan','OBAT'=>'Obat & Bahan Habis Pakai','KOMITMEN'=>'Komitmen'];

const STATIC_HEADERS = [1=>'NO',2=>'NAMA KAB/ KOTA',3=>'KODE FASKES',4=>'NAMA FASKES',5=>'Jumlah Peserta',6=>'ALAMAT',
    7=>'KECAMATAN',8=>'KELURAHAN',9=>'TIPE FASKES',10=>'LENGKAP',11=>'TIDAK LENGKAP',12=>'Pengiriman berkas',
    28=>'Jadwal rekredensialig',29=>'PIC',105=>'Catatan Hasil Rekredensialing'];

// Rapikan variasi penulisan "Ada"/"Tidak Ada". Kembalikan [nilai|null, valid?, dikoreksi?]
function norm_ada(string $raw): array {
    $v = strtolower(trim(preg_replace('/\s+/', ' ', $raw)));
    if ($v === '') return [null, true, false];
    if ($v === 'ada')       return ['ADA', true, false];
    if ($v === 'tidak ada') return ['TIDAK', true, false];
    if (in_array($v, ['a', 'ad', 'da'], true)) return ['ADA', true, true];
    if (in_array($v, ['tidak', 'tdk ada', 'tidakada'], true)) return ['TIDAK', true, true];
    return [null, false, false];
}
function badge_status(string $s): string {
    $c = ['LENGKAP'=>'success','TIDAK LENGKAP'=>'danger','BELUM'=>'secondary'][$s] ?? 'secondary';
    return '<span class="badge text-bg-' . $c . '">' . e($s === 'BELUM' ? 'BELUM DICEK' : $s) . '</span>';
}

// Merapikan label butir: awalan kode seperti "[A01] " (terbawa dari judul kolom Excel) dibuang dan spasi ganda dirapikan.
function rk_bersihkan_label(string $label): string {
    $s = preg_replace('/^\s*\[[A-Za-z]{1,3}\d{1,3}\]\s*/u', '', $label) ?? $label;
    return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
}

// Membersihkan awalan kode pada nama butir yang tersimpan di rk_item.nama. Dipanggil di halaman Daftar dan Detail.
// Aman dipanggil berulang (hanya mengubah baris yang masih berawalan kode); kegagalan tidak menghentikan halaman.
function rk_clean_item_prefixes(PDO $pdo): void {
    static $sudah = false; if ($sudah) return; $sudah = true;
    try {
        $rows = $pdo->query("SELECT id, nama FROM rk_item WHERE nama LIKE '[%]%'")->fetchAll();
        if (!$rows) return;
        $upd = $pdo->prepare('UPDATE rk_item SET nama=? WHERE id=?');
        foreach ($rows as $r) { $n = rk_bersihkan_label((string)$r['nama']); if ($n !== '' && $n !== $r['nama']) $upd->execute([$n, $r['id']]); }
    } catch (Throwable $e) { /* abaikan */ }
}


// ====== Periode / Tahun Rekredensialing ======
const TAHUN_DEFAULT = 2026;

function rk_tahun_ensure(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!$pdo->query("SHOW COLUMNS FROM rk_faskes LIKE 'tahun'")->fetch()) {
            $pdo->exec("ALTER TABLE rk_faskes ADD COLUMN tahun SMALLINT UNSIGNED NOT NULL DEFAULT " . TAHUN_DEFAULT . " AFTER jenis");
            foreach ($pdo->query("SHOW INDEX FROM rk_faskes WHERE Column_name = 'kode' AND Non_unique = 0")->fetchAll() as $idx) {
                $kn = $idx['Key_name'] ?? '';
                if ($kn !== '' && $kn !== 'PRIMARY') {
                    $pdo->exec("ALTER TABLE rk_faskes DROP INDEX `" . str_replace('`', '', $kn) . "`");
                }
            }
            $pdo->exec("ALTER TABLE rk_faskes ADD UNIQUE KEY uq_rk_faskes_kode_tahun (kode, tahun), ADD KEY idx_rk_faskes_tahun (tahun, jenis)");
        }
    } catch (Throwable $e) { /* abaikan jika tabel belum dibuat */ }

    try {
        if ($pdo->query("SHOW TABLES LIKE 'rk_penunjang'")->fetch() && !$pdo->query("SHOW COLUMNS FROM rk_penunjang LIKE 'tahun'")->fetch()) {
            $pdo->exec("ALTER TABLE rk_penunjang ADD COLUMN tahun SMALLINT UNSIGNED NOT NULL DEFAULT " . TAHUN_DEFAULT . " AFTER jenis");
            if ($pdo->query("SHOW INDEX FROM rk_penunjang WHERE Key_name = 'uq_rk_penunjang_jk'")->fetch()) {
                $pdo->exec("ALTER TABLE rk_penunjang DROP INDEX uq_rk_penunjang_jk");
            }
            $pdo->exec("ALTER TABLE rk_penunjang ADD UNIQUE KEY uq_rk_penunjang_jkt (jenis, kode_faskes, tahun), ADD KEY idx_rk_penunjang_tahun (tahun, jenis)");
        }
    } catch (Throwable $e) { /* abaikan jika tabel belum dibuat */ }

    // Koreksi satu kali: pindahkan data awal yang terlanjur bertahun 2027 ke 2026 bila 2026 masih kosong
    try {
        pengaturan_ensure($pdo);
        $cekMig = $pdo->prepare("SELECT nilai FROM pengaturan WHERE kunci = 'rk_tahun_migrated_2026'");
        $cekMig->execute();
        if (!$cekMig->fetchColumn()) {
            if ((int)$pdo->query("SELECT COUNT(*) FROM rk_faskes WHERE tahun = 2026")->fetchColumn() === 0
                && (int)$pdo->query("SELECT COUNT(*) FROM rk_faskes WHERE tahun = 2027")->fetchColumn() > 0) {
                $pdo->exec("UPDATE IGNORE rk_faskes SET tahun = 2026 WHERE tahun = 2027");
            }
            if ($pdo->query("SHOW TABLES LIKE 'rk_penunjang'")->fetch()
                && (int)$pdo->query("SELECT COUNT(*) FROM rk_penunjang WHERE tahun = 2026")->fetchColumn() === 0
                && (int)$pdo->query("SELECT COUNT(*) FROM rk_penunjang WHERE tahun = 2027")->fetchColumn() > 0) {
                $pdo->exec("UPDATE IGNORE rk_penunjang SET tahun = 2026 WHERE tahun = 2027");
            }
            $pdo->prepare("INSERT INTO pengaturan (kunci, nilai) VALUES ('rk_tahun_migrated_2026', '1') ON DUPLICATE KEY UPDATE nilai = '1'")->execute();
            $_SESSION['rk_tahun'] = TAHUN_DEFAULT;
        }
    } catch (Throwable $e) { /* abaikan */ }
}

function tahun_aktif(): int {
    rk_tahun_ensure(db());
    $pilih = (int)($_GET['tahun'] ?? 0);
    if ($pilih >= 2020 && $pilih <= 2100) {
        $_SESSION['rk_tahun'] = $pilih;
    }
    $t = (int)($_SESSION['rk_tahun'] ?? TAHUN_DEFAULT);
    return ($t >= 2020 && $t <= 2100) ? $t : TAHUN_DEFAULT;
}

function rk_daftar_tahun(PDO $pdo): array {
    rk_tahun_ensure($pdo);
    $akt = tahun_aktif();
    $list = range(2026, max(2029, $akt + 1));
    try {
        foreach ($pdo->query("SELECT DISTINCT tahun FROM rk_faskes")->fetchAll(PDO::FETCH_COLUMN) as $y) {
            $yi = (int)$y;
            if ($yi >= 2020 && $yi <= 2100) $list[] = $yi;
        }
    } catch (Throwable $e) {}
    try {
        foreach ($pdo->query("SELECT DISTINCT tahun FROM rk_penunjang")->fetchAll(PDO::FETCH_COLUMN) as $y) {
            $yi = (int)$y;
            if ($yi >= 2020 && $yi <= 2100) $list[] = $yi;
        }
    } catch (Throwable $e) {}
    $list = array_values(array_unique($list));
    sort($list);
    return $list;
}

require_once __DIR__ . '/kelengkapan.php';   // status kelengkapan data per faskes
