<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use finfo;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Service impor CSV data FKTP (104/105 kolom berbasis judul) & sheet FKRTL
 * dalam transaksi PDO atomik dengan deteksi delimiter dan normalisasi nilai "Ada"/"Tidak Ada".
 */
final class YanfaskesImportService
{
    public const COL_JADWAL = 28;
    public const COL_PIC = 29;
    public const TOTAL_COLS = 104;
    public const COL_CATATAN = 105;
    public const MAX_FILE_BYTES = 15 * 1024 * 1024;
    public const MAX_INVALID_REPORT = 50;

    /** @var array<int, string> */
    public const KELOMPOK_ADA = ['ALAT', 'OBAT', 'KOMITMEN'];

    /** @var array<int, string> */
    private const BLOCKED_MIMES = [
        'text/x-php',
        'application/x-php',
        'application/x-httpd-php',
        'application/x-executable',
        'application/x-sharedlib',
        'application/zip',
        'application/pdf',
    ];

    private readonly PDO $pdo;
    private readonly bool $requireUploadedFile;

    public function __construct(
        ?PDO $pdo = null,
        ?bool $requireUploadedFile = null,
    ) {
        $this->pdo = $pdo ?? Database::connection();
        $this->requireUploadedFile = $requireUploadedFile ?? (PHP_SAPI !== 'cli');
    }

    /**
     * Memvalidasi unggahan berkas CSV dan mengembalikan path sementara yang siap dibaca.
     *
     * @param array<string, mixed>|null $file
     */
    public function validateUploadedCsv(?array $file): string
    {
        if ($file === null || !array_key_exists('error', $file)) {
            throw new InvalidArgumentException('Pilih file CSV terlebih dahulu.');
        }

        if (!is_int($file['error']) && !is_numeric($file['error'])) {
            throw new InvalidArgumentException('Format unggahan file CSV tidak valid.');
        }

        $errCode = (int) $file['error'];
        if ($errCode !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException($this->uploadErrorMessage($errCode));
        }

        $tmpName = trim((string) ($file['tmp_name'] ?? ''));
        if ($tmpName === '' || !is_file($tmpName) || !is_readable($tmpName)) {
            throw new InvalidArgumentException('Berkas CSV sementara tidak ditemukan atau tidak dapat dibaca.');
        }

        if ($this->requireUploadedFile && !is_uploaded_file($tmpName)) {
            throw new InvalidArgumentException('Sumber berkas CSV unggahan tidak valid.');
        }

        $actualSize = @filesize($tmpName);
        $reportedSize = (int) ($file['size'] ?? 0);
        $size = is_int($actualSize) ? $actualSize : $reportedSize;
        if ($size <= 0) {
            throw new InvalidArgumentException('File CSV kosong (0 byte).');
        }
        if ($size > self::MAX_FILE_BYTES || $reportedSize > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('Ukuran file CSV melebihi batas maksimal 15 MB.');
        }

        $origName = basename(str_replace(["\0", '\\'], ['', '/'], (string) ($file['name'] ?? '')));
        $ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            throw new InvalidArgumentException('Format berkas tidak didukung. Unggah berkas berekstensi .csv.');
        }

        $mime = $this->detectMime($tmpName);
        if ($mime !== '' && (in_array($mime, self::BLOCKED_MIMES, true) || str_starts_with($mime, 'image/'))) {
            throw new InvalidArgumentException('Isi berkas bukan CSV teks yang valid.');
        }

        return $tmpName;
    }

    /**
     * Memetakan nomor kolom FKTP (1-indexed) ke kelompok butir pemeriksaan.
     */
    public static function kelompokForCol(int $colNo): ?string
    {
        if ($colNo >= 13 && $colNo <= 27) {
            return 'DOKUMEN';
        }
        if ($colNo === 30 || $colNo === 31) {
            return 'USG';
        }
        if ($colNo >= 32 && $colNo <= 38) {
            return 'ALAT';
        }
        if ($colNo >= 39 && $colNo <= 103) {
            return 'OBAT';
        }
        if ($colNo === 104) {
            return 'KOMITMEN';
        }

        return null;
    }

    /**
     * Merapikan variasi penulisan "Ada" / "Tidak Ada".
     *
     * @return array{0: string|null, 1: bool, 2: bool} [nilai|null, valid?, dikoreksi?]
     */
    public static function normalizeAda(string $raw): array
    {
        $collapsed = preg_replace('/\s+/', ' ', $raw);
        $v = strtolower(trim($collapsed !== null ? $collapsed : $raw));
        if ($v === '') {
            return [null, true, false];
        }
        if ($v === 'ada') {
            return ['ADA', true, false];
        }
        if ($v === 'tidak ada') {
            return ['TIDAK', true, false];
        }
        if (in_array($v, ['a', 'ad', 'da'], true)) {
            return ['ADA', true, true];
        }
        if (in_array($v, ['tidak', 'tdk ada', 'tidakada'], true)) {
            return ['TIDAK', true, true];
        }

        return [null, false, false];
    }

    /**
     * Memetakan judul kolom CSV FKTP ke tata letak baku 105 kolom aplikasi
     * agar kolom tambahan dari Excel tidak menggeser urutan data.
     *
     * @param array<int, mixed> $header
     * @return array<int, int|null>|null
     */
    public static function mapFktpHeaderColumns(array $header): ?array
    {
        $norm = static function (mixed $s): string {
            $cleaned = preg_replace('/\s+/', ' ', (string) $s);
            return strtolower(trim($cleaned !== null ? $cleaned : (string) $s));
        };

        $ignoredPrefixes = [
            'nilai rekredensialing',
            'nama input rekredensialing',
            'komitmen perpanjangan',
        ];

        $iJad = null;
        $iPic = null;
        $iCat = null;
        $contentCols = [];

        foreach ($header as $i => $h) {
            $n = $norm($h);
            if ($n === '') {
                continue;
            }
            if (str_starts_with($n, 'jadwal rekredensial')) {
                $iJad = (int) $i;
                continue;
            }
            if ($n === 'pic') {
                $iPic = (int) $i;
                continue;
            }
            if (str_starts_with($n, 'catatan')) {
                $iCat = (int) $i;
                continue;
            }

            $skip = false;
            foreach ($ignoredPrefixes as $prefix) {
                if (str_starts_with($n, $prefix)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }

            $contentCols[] = (int) $i;
        }

        if (count($contentCols) !== self::TOTAL_COLS - 2) {
            return null;
        }

        $map = array_fill(0, self::COL_CATATAN, null);
        foreach ($contentCols as $j => $si) {
            $pos = ($j + 1 <= 27) ? ($j + 1) : ($j + 3);
            $map[$pos - 1] = $si;
        }
        $map[self::COL_JADWAL - 1] = $iJad;
        $map[self::COL_PIC - 1] = $iPic;
        $map[self::COL_CATATAN - 1] = $iCat;

        return $map;
    }

    /**
     * Menyusun ulang baris CSV berdasarkan peta kolom hasil mapFktpHeaderColumns().
     *
     * @param array<int, mixed> $row
     * @param array<int, int|null> $map
     * @return array<int, mixed>
     */
    public static function reorderRow(array $row, array $map): array
    {
        $out = [];
        foreach ($map as $k => $si) {
            $out[$k] = $si === null ? '' : ($row[$si] ?? '');
        }

        return $out;
    }

    /**
     * Mendeteksi delimiter CSV (';' atau ',') dari baris pertama.
     */
    public static function detectDelimiter(string $firstLine): string
    {
        $clean = CsvSecurityService::stripUtf8Bom($firstLine);
        return substr_count($clean, ';') > substr_count($clean, ',') ? ';' : ',';
    }

    /**
     * Mengimpor berkas CSV (deteksi otomatis sheet FKRTL vs FKTP).
     *
     * @return array{
     *     mode: string,
     *     jenis: string,
     *     tahun: int,
     *     delimiter: string,
     *     baru: int,
     *     update: int,
     *     dilewati: int,
     *     dikoreksi: int,
     *     beda_jenis: int,
     *     kode_diganti: int,
     *     invalid: array<int, array{0: string, 1: string, 2: string}>
     * }
     */
    public function importFile(string $path, string $jenis = 'FKTP', ?int $tahun = null): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('Berkas CSV tidak ditemukan atau tidak dapat dibaca.');
        }

        $jenisNorm = strtoupper(trim($jenis)) === 'FKRTL' ? 'FKRTL' : 'FKTP';
        $targetTahun = ($tahun !== null && $tahun >= YanfaskesService::MIN_YEAR && $tahun <= YanfaskesService::MAX_YEAR)
            ? $tahun
            : YanfaskesService::DEFAULT_YEAR;

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Gagal membuka berkas CSV.');
        }

        try {
            $firstLine = fgets($fh);
            if ($firstLine === false || trim(CsvSecurityService::stripUtf8Bom($firstLine)) === '') {
                throw new InvalidArgumentException('File kosong.');
            }

            $hasBom = str_starts_with($firstLine, CsvSecurityService::UTF8_BOM);
            $delim = self::detectDelimiter($firstLine);
            fseek($fh, $hasBom ? 3 : 0);

            $header = fgetcsv($fh, 0, $delim, '"', '');
            if ($header === false || $header === []) {
                throw new InvalidArgumentException('File kosong.');
            }

            $header[0] = CsvSecurityService::stripUtf8Bom((string) ($header[0] ?? ''));

            foreach ($header as $h) {
                if (strtolower(trim((string) $h)) === 'kode fkrtl') {
                    return $this->importFkrtl($fh, $delim, $header, $targetTahun);
                }
            }

            return $this->importFktp($fh, $delim, $header, $jenisNorm, $targetTahun);
        } finally {
            fclose($fh);
        }
    }

    /**
     * Impor sheet FKRTL (daftar rumah sakit) dalam transaksi PDO atomik.
     *
     * @param resource $fh
     * @param array<int, mixed> $header
     * @return array<string, mixed>
     */
    private function importFkrtl($fh, string $delim, array $header, int $tahun): array
    {
        $normHeaders = array_map(static function (mixed $s): string {
            $cleaned = preg_replace('/\s+/', ' ', (string) $s);
            return strtolower(trim($cleaned !== null ? $cleaned : (string) $s));
        }, $header);

        $findCol = static function (array $names, bool $prefix = true) use ($normHeaders): ?int {
            foreach ($normHeaders as $i => $h) {
                foreach ($names as $n) {
                    if ($prefix ? str_starts_with($h, $n) : $h === $n) {
                        return (int) $i;
                    }
                }
            }
            return null;
        };

        $iKode = $findCol(['kode fkrtl', 'kode faskes']);
        $iNama = $findCol(['nama faskes']);
        $iKab = $findCol(['nama kab']);
        $iBerkas = $findCol(['berkas'], false);
        $iTgl = $findCol(['tanggal'], false);
        $iWkt = $findCol(['waktu'], false);

        if ($iKode === null || $iNama === null) {
            throw new InvalidArgumentException('Kolom "Kode FKRTL" dan "Nama Faskes" tidak ditemukan pada baris judul.');
        }

        $rep = [
            'mode' => 'FKRTL',
            'jenis' => 'FKRTL',
            'tahun' => $tahun,
            'delimiter' => $delim,
            'baru' => 0,
            'update' => 0,
            'dilewati' => 0,
            'dikoreksi' => 0,
            'beda_jenis' => 0,
            'kode_diganti' => 0,
            'invalid' => [],
        ];

        $getCell = static fn (array $r, ?int $i, int $max = 255): string => $i === null
            ? ''
            : mb_substr(trim((string) ($r[$i] ?? '')), 0, $max);
        $nullIfEmpty = static fn (string $s): ?string => $s === '' ? null : $s;

        $this->runInTransaction(function (PDO $pdo) use (
            $fh,
            $delim,
            $tahun,
            $iKode,
            $iNama,
            $iKab,
            $iBerkas,
            $iTgl,
            $iWkt,
            $getCell,
            $nullIfEmpty,
            &$rep
        ): void {
            $selK = $pdo->prepare('SELECT id, jenis FROM rk_faskes WHERE kode = ? AND tahun = ?');
            $selN = $pdo->prepare(
                "SELECT id FROM rk_faskes "
                . "WHERE jenis = 'FKRTL' AND tahun = ? AND UPPER(TRIM(nama)) = UPPER(?) "
                . "ORDER BY (kode LIKE 'FKRTL-%') DESC, id ASC LIMIT 1"
            );
            $updK = $pdo->prepare(
                'UPDATE rk_faskes SET '
                . 'kab_kota = COALESCE(?, kab_kota), '
                . 'pengiriman = COALESCE(?, pengiriman), '
                . 'jadwal = COALESCE(?, jadwal) '
                . 'WHERE id = ?'
            );
            $updN = $pdo->prepare(
                'UPDATE rk_faskes SET '
                . 'kode = ?, '
                . 'kab_kota = COALESCE(?, kab_kota), '
                . 'pengiriman = COALESCE(?, pengiriman), '
                . 'jadwal = COALESCE(?, jadwal) '
                . 'WHERE id = ?'
            );
            $insF = $pdo->prepare(
                "INSERT INTO rk_faskes (kode, nama, kab_kota, pengiriman, jadwal, jenis, tahun) "
                . "VALUES (?, ?, ?, ?, ?, 'FKRTL', ?)"
            );

            while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
                $kode = $getCell($r, $iKode, 20);
                $nama = $getCell($r, $iNama, 150);
                if ($kode === '' || $nama === '') {
                    if (array_filter($r, static fn (mixed $x): bool => trim((string) $x) !== '') !== []) {
                        $rep['dilewati']++;
                    }
                    continue;
                }

                $tgl = $getCell($r, $iTgl, 30);
                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $tgl, $m) === 1) {
                    $tgl = $m[3] . '/' . $m[2] . '/' . $m[1];
                }
                $jadwal = $nullIfEmpty(mb_substr(trim($tgl . ' ' . $getCell($r, $iWkt, 30)), 0, 60));
                $kab = $nullIfEmpty($getCell($r, $iKab, 60));
                $brk = $nullIfEmpty($getCell($r, $iBerkas, 60));

                $selK->execute([$kode, $tahun]);
                $ada = $selK->fetch(PDO::FETCH_ASSOC);
                if ($ada) {
                    if ((string) $ada['jenis'] !== 'FKRTL') {
                        $rep['beda_jenis']++;
                        continue;
                    }
                    $updK->execute([$kab, $brk, $jadwal, (int) $ada['id']]);
                    $rep['update']++;
                    continue;
                }

                $selN->execute([$tahun, $nama]);
                $mirip = $selN->fetch(PDO::FETCH_ASSOC);
                if ($mirip) {
                    $updN->execute([$kode, $kab, $brk, $jadwal, (int) $mirip['id']]);
                    $rep['update']++;
                    $rep['kode_diganti']++;
                    continue;
                }

                $insF->execute([$kode, $nama, $kab, $brk, $jadwal, $tahun]);
                $rep['baru']++;
            }
        });

        return $rep;
    }

    /**
     * Impor sheet FKTP (104/105 kolom) dalam transaksi PDO atomik.
     *
     * @param resource $fh
     * @param array<int, mixed> $header
     * @return array<string, mixed>
     */
    private function importFktp($fh, string $delim, array $header, string $jenis, int $tahun): array
    {
        $peta = self::mapFktpHeaderColumns($header);
        if ($peta !== null) {
            $header = self::reorderRow($header, $peta);
        } elseif (count($header) < self::TOTAL_COLS) {
            throw new InvalidArgumentException(
                'Kolom kurang: ditemukan ' . count($header) . ', seharusnya minimal ' . self::TOTAL_COLS
                . '. Pastikan file diekspor dari sheet FKTP apa adanya.'
            );
        }

        $adaCatatan = count($header) >= self::COL_CATATAN
            && stripos((string) ($header[self::COL_CATATAN - 1] ?? ''), 'catatan') !== false;

        $rep = [
            'mode' => 'FKTP',
            'jenis' => $jenis,
            'tahun' => $tahun,
            'delimiter' => $delim,
            'baru' => 0,
            'update' => 0,
            'dilewati' => 0,
            'dikoreksi' => 0,
            'beda_jenis' => 0,
            'kode_diganti' => 0,
            'invalid' => [],
        ];

        $getCol = static fn (array $r, int $n, int $max = 255): string => mb_substr(
            trim((string) ($r[$n - 1] ?? '')),
            0,
            $max
        );
        $nullIfEmpty = static fn (string $s): ?string => $s === '' ? null : $s;

        $this->runInTransaction(function (PDO $pdo) use (
            $fh,
            $delim,
            $header,
            $peta,
            $adaCatatan,
            $jenis,
            $tahun,
            $getCol,
            $nullIfEmpty,
            &$rep
        ): void {
            // 1) Sinkronkan master butir rk_item dari baris judul
            $upItem = $pdo->prepare(
                'INSERT INTO rk_item (kolom_no, kelompok, nama, header_asli) VALUES (?, ?, ?, ?) '
                . 'ON DUPLICATE KEY UPDATE kelompok = VALUES(kelompok), nama = VALUES(nama), header_asli = VALUES(header_asli)'
            );

            for ($n = 1; $n <= self::TOTAL_COLS; $n++) {
                $kelompok = self::kelompokForCol($n);
                if ($kelompok === null) {
                    continue;
                }
                $h = YanfaskesKelengkapanService::cleanLabel((string) ($header[$n - 1] ?? ''));
                $collapsed = preg_replace('/\s+/', ' ', $h);
                $namaItem = mb_substr(trim($collapsed !== null ? $collapsed : $h), 0, 255);
                $upItem->execute([$n, $kelompok, $namaItem, $h]);
            }

            $items = [];
            $itemRows = $pdo->query('SELECT id, kolom_no, kelompok, nama FROM rk_item ORDER BY kolom_no ASC');
            if ($itemRows !== false) {
                foreach ($itemRows->fetchAll(PDO::FETCH_ASSOC) as $ir) {
                    $items[(int) $ir['kolom_no']] = [
                        'id' => (int) $ir['id'],
                        'kelompok' => (string) $ir['kelompok'],
                        'nama' => (string) $ir['nama'],
                    ];
                }
            }

            // 2) Upsert data faskes dan seluruh nilai butirnya
            $selF = $pdo->prepare('SELECT id, jenis FROM rk_faskes WHERE kode = ? AND tahun = ?');
            $insF = $pdo->prepare(
                'INSERT INTO rk_faskes '
                . '(kode, nama, kab_kota, kecamatan, kelurahan, alamat, tipe, jumlah_peserta, status_berkas, pengiriman, jadwal, pic, catatan_rekred, jenis, tahun) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $updF = $pdo->prepare(
                'UPDATE rk_faskes SET '
                . 'nama = ?, kab_kota = ?, kecamatan = ?, kelurahan = ?, alamat = ?, tipe = ?, '
                . 'jumlah_peserta = ?, status_berkas = ?, pengiriman = ?, jadwal = ?, pic = ?, '
                . 'catatan_rekred = CASE WHEN ? = 1 THEN ? ELSE catatan_rekred END '
                . 'WHERE id = ?'
            );
            $delI = $pdo->prepare('DELETE FROM rk_faskes_item WHERE faskes_id = ?');
            $insI = $pdo->prepare('INSERT INTO rk_faskes_item (faskes_id, item_id, nilai) VALUES (?, ?, ?)');

            while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
                if ($peta !== null) {
                    $r = self::reorderRow($r, $peta);
                }

                $kode = $getCol($r, 3, 20);
                $nama = $getCol($r, 4, 150);
                if ($kode === '' || $nama === '') {
                    if (array_filter($r, static fn (mixed $x): bool => trim((string) $x) !== '') !== []) {
                        $rep['dilewati']++;
                    }
                    continue;
                }

                $pesertaRaw = preg_replace('/\D/', '', $getCol($r, 5)) ?? '';
                $peserta = $pesertaRaw === '' ? null : (int) $pesertaRaw;
                $status = $getCol($r, 10) === '1'
                    ? 'LENGKAP'
                    : ($getCol($r, 11) === '1' ? 'TIDAK LENGKAP' : 'BELUM');

                $baseValues = [
                    $nama,
                    $nullIfEmpty($getCol($r, 2, 60)),
                    $nullIfEmpty($getCol($r, 7, 60)),
                    $nullIfEmpty($getCol($r, 8, 60)),
                    $nullIfEmpty($getCol($r, 6, 255)),
                    $nullIfEmpty($getCol($r, 9, 40)),
                    $peserta,
                    $status,
                    $nullIfEmpty($getCol($r, 12, 60)),
                    $nullIfEmpty($getCol($r, self::COL_JADWAL, 60)),
                    $nullIfEmpty($getCol($r, self::COL_PIC, 100)),
                ];

                $selF->execute([$kode, $tahun]);
                $ada = $selF->fetch(PDO::FETCH_ASSOC);
                $id = $ada ? (int) $ada['id'] : null;

                if ($ada && (string) $ada['jenis'] !== $jenis) {
                    $rep['beda_jenis']++;
                    continue;
                }

                $catatan = $nullIfEmpty($getCol($r, self::COL_CATATAN, 2000));
                if ($id !== null) {
                    $updF->execute([...$baseValues, $adaCatatan ? 1 : 0, $catatan, $id]);
                    $rep['update']++;
                } else {
                    $insF->execute([$kode, ...$baseValues, $catatan, $jenis, $tahun]);
                    $id = (int) $pdo->lastInsertId();
                    $rep['baru']++;
                }

                $delI->execute([$id]);
                foreach ($items as $colNo => $it) {
                    $raw = (string) ($r[$colNo - 1] ?? '');
                    if (in_array($it['kelompok'], self::KELOMPOK_ADA, true)) {
                        [$val, $valid, $fixed] = self::normalizeAda($raw);
                        if ($fixed) {
                            $rep['dikoreksi']++;
                        }
                        if (!$valid && count($rep['invalid']) < self::MAX_INVALID_REPORT) {
                            $rep['invalid'][] = [$kode, $it['nama'], trim($raw)];
                        }
                    } else {
                        $trimmed = trim($raw);
                        $val = $trimmed === '' ? null : mb_substr($trimmed, 0, 255);
                    }

                    if ($val !== null) {
                        $insI->execute([$id, $it['id'], $val]);
                    }
                }
            }
        });

        return $rep;
    }

    /**
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    private function runInTransaction(callable $callback): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $callback($this->pdo);
        }

        $this->pdo->beginTransaction();
        try {
            $result = $callback($this->pdo);
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function detectMime(string $tmpName): string
    {
        if (!class_exists(finfo::class)) {
            return '';
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpName);
        return is_string($mime) ? strtolower(trim($mime)) : '';
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file CSV melebihi batas unggahan server.',
            UPLOAD_ERR_PARTIAL => 'Unggahan CSV terpotong dan belum selesai.',
            UPLOAD_ERR_NO_FILE => 'Pilih file CSV terlebih dahulu.',
            default => 'Terjadi kesalahan saat mengunggah file CSV.',
        };
    }
}
