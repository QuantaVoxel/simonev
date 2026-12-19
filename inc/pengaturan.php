<?php
// Pengaturan aplikasi yang disimpan di database (tabel `pengaturan`) dan diubah admin lewat pengaturan.php.
// Dipakai oleh modul Kepesertaan: aturan hitung iuran (UMK, batas atas, tarif) dan isi judul Excel BAR.
// Nilai di bawah ini hanya NILAI BAWAAN: dipakai saat belum ada yang disimpan dan saat tombol "Kembalikan ke bawaan" ditekan.
require_once __DIR__ . '/bootstrap.php';

const PENGATURAN_BAWAAN = [
    'umk'          => '4148179',    // batas bawah upah (Rp)
    'batas_atas'   => '12000000',   // batas atas upah (Rp)
    'tarif_persen' => '5',          // tarif iuran dalam persen
    'judul_1'      => 'BERITA ACARA REKONSILIASI JUMLAH PEKERJA DAN BESARAN IURAN JAMINAN KESEHATAN NASIONAL',
    'judul_2'      => 'ANTARA BPJS KESEHATAN KANTOR CABANG MAKASSAR',
    'judul_3'      => 'DENGAN BADAN USAHA :',   // nama perusahaan ditambahkan otomatis di belakangnya
    'kota_ttd'     => 'Makassar',
    'jabatan_1'    => 'KEPALA BPJS KESEHATAN',      // jabatan penandatangan, baris 1
    'jabatan_2'    => 'KANTOR CABANG MAKASSAR',     // jabatan penandatangan, baris 2
    'pejabat_bpjs' => 'dr. Prabowo, M.Kes, AAK',   // nama penandatangan Pihak Pertama
];

/** Membuat tabel bila belum ada (aman dipanggil berulang; sekali per permintaan). */
function pengaturan_pastikan_tabel(): void {
    static $sudah = false;
    if ($sudah) return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS pengaturan (
        kunci VARCHAR(60) NOT NULL PRIMARY KEY,
        nilai TEXT NOT NULL,
        diubah_oleh VARCHAR(100) NULL,
        diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Tabel yang dibuat versi lama (kolom updated_at saja): lengkapi kolom yang dipakai sekarang.
    $kol = [];
    foreach ($pdo->query('SHOW COLUMNS FROM pengaturan') as $r) $kol[$r['Field']] = true;
    if (!isset($kol['diubah_oleh'])) $pdo->exec('ALTER TABLE pengaturan ADD COLUMN diubah_oleh VARCHAR(100) NULL');
    if (!isset($kol['diubah_pada'])) $pdo->exec('ALTER TABLE pengaturan ADD COLUMN diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    // Nilai yang pernah disimpan dengan nama kunci versi lama dipindahkan ke nama kunci sekarang (sekali jalan).
    $pindah = ['batas_bawah_umk' => 'umk', 'batas_atas_upah' => 'batas_atas', 'tarif_iuran' => 'tarif_persen',
               'bar_judul_1' => 'judul_1', 'bar_judul_2' => 'judul_2', 'bar_judul_3' => 'judul_3', 'bar_penandatangan_1' => 'pejabat_bpjs'];
    $in = implode(',', array_fill(0, count($pindah), '?'));
    $st = $pdo->prepare("SELECT kunci FROM pengaturan WHERE kunci IN ($in)");
    $st->execute(array_keys($pindah));
    if ($st->fetchAll()) {
        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare('INSERT IGNORE INTO pengaturan (kunci, nilai, diubah_oleh) SELECT ?, nilai, ? FROM pengaturan WHERE kunci = ?');
            $del = $pdo->prepare('DELETE FROM pengaturan WHERE kunci = ?');
            foreach ($pindah as $lama => $baru) { $ins->execute([$baru, 'dipindahkan dari versi lama', $lama]); $del->execute([$lama]); }
            $pdo->commit();
        } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
    }
    $sudah = true;
}

/** Kompatibilitas: nama fungsi lama yang dipakai modul Yanfaskes untuk memastikan tabel ada. */
function pengaturan_ensure(PDO $pdo): void { pengaturan_pastikan_tabel(); }

/** Nilai yang tersimpan di database saja (tanpa nilai bawaan). Gagal baca = kosong, aplikasi tetap jalan. */
function pengaturan_tersimpan(): array {
    try {
        pengaturan_pastikan_tabel();
        $out = [];
        foreach (db()->query('SELECT kunci, nilai FROM pengaturan') as $r) $out[$r['kunci']] = (string)$r['nilai'];
        return $out;
    } catch (Throwable $ex) {
        error_log('Pengaturan: gagal membaca tabel pengaturan: ' . $ex->getMessage());
        return [];
    }
}

/** Semua pengaturan (nilai tersimpan, atau bawaan bila belum ada / tidak valid). */
function pengaturan_semua(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $nilai = PENGATURAN_BAWAAN;
    foreach (pengaturan_tersimpan() as $k => $v) {
        if (array_key_exists($k, $nilai) && trim($v) !== '') $nilai[$k] = $v;
    }
    // Angka yang rusak (diubah langsung di database) jangan sampai merusak perhitungan.
    $umk = (int)$nilai['umk']; $maks = (int)$nilai['batas_atas']; $tarif = (float)$nilai['tarif_persen'];
    if ($umk < 1 || $maks < $umk || $tarif <= 0 || $tarif > 100) {
        foreach (['umk', 'batas_atas', 'tarif_persen'] as $k) $nilai[$k] = PENGATURAN_BAWAAN[$k];
    }
    return $cache = $nilai;
}

/** Aturan hitung iuran siap pakai: umk & batas_atas (Rp), tarif sebagai pecahan (5% = 0.05), tarif_persen untuk tampilan. */
function pengaturan_aturan_iuran(): array {
    $p = pengaturan_semua();
    $persen = (float)$p['tarif_persen'];
    return ['umk' => (int)$p['umk'], 'batas_atas' => (int)$p['batas_atas'], 'tarif' => $persen / 100, 'tarif_persen' => $persen];
}

/** Tulis nilai ke JavaScript dengan aman (dipakai di dalam <script>). */
function pengaturan_js($nilai): string {
    return json_encode($nilai, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/** Pecahan tarif sebagai teks angka untuk JavaScript, mis. 0.05 (tanpa derau desimal). */
function pengaturan_tarif_js(): string {
    return rtrim(rtrim(number_format(pengaturan_aturan_iuran()['tarif'], 6, '.', ''), '0'), '.');
}

/** Simpan banyak pengaturan sekaligus (semua berhasil atau tidak sama sekali). */
function pengaturan_simpan(array $nilai, string $oleh): void {
    pengaturan_pastikan_tabel();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('REPLACE INTO pengaturan (kunci, nilai, diubah_oleh) VALUES (?, ?, ?)');
        foreach ($nilai as $k => $v) {
            if (array_key_exists($k, PENGATURAN_BAWAAN)) $st->execute([$k, (string)$v, mb_substr($oleh, 0, 100)]);
        }
        $pdo->commit();
    } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
}

/** Hapus semua nilai tersimpan, sehingga kembali ke nilai bawaan. */
function pengaturan_kembalikan_bawaan(): void {
    pengaturan_pastikan_tabel();
    $kunci = array_keys(PENGATURAN_BAWAAN);
    $st = db()->prepare('DELETE FROM pengaturan WHERE kunci IN (' . implode(',', array_fill(0, count($kunci), '?')) . ')');
    $st->execute($kunci);
}

/** Siapa dan kapan terakhir mengubah (null bila belum pernah diubah). */
function pengaturan_riwayat_terakhir(): ?array {
    try {
        pengaturan_pastikan_tabel();
        $kunci = array_keys(PENGATURAN_BAWAAN);
        $st = db()->prepare('SELECT diubah_oleh, diubah_pada FROM pengaturan WHERE kunci IN (' . implode(',', array_fill(0, count($kunci), '?')) . ') ORDER BY diubah_pada DESC LIMIT 1');
        $st->execute($kunci);
        return $st->fetch() ?: null;
    } catch (Throwable $ex) { return null; }
}