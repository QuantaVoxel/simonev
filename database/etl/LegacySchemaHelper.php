<?php

declare(strict_types=1);

namespace Database\Etl;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Utilitas bersama untuk inspeksi skema database, koneksi read-only sumber,
 * dan aturan normalisasi data ETL migrasi lama ke skema v2.
 */
final class LegacySchemaHelper
{
    /** @var array<int, string> */
    public const EXPECTED_TARGET_TABLES = [
        'schema_migrations',
        'users',
        'pengaturan',
        'officers',
        'pkp_rekap_bu',
        'rekap_pn',
        'participants',
        'message_templates',
        'message_log',
        'master_badan_usaha',
        'master_sub_unit',
        'rekap_pdtt_bu',
        'rk_faskes',
        'rk_item',
        'rk_faskes_item',
        'rk_fkrtl_item',
        'rk_fkrtl_nilai',
        'rk_fkrtl_layanan',
        'rk_fkrtl_profil',
        'rk_berkas',
        'rk_penunjang',
        'rk_penunjang_nilai',
        'rk_penunjang_berkas',
    ];

    /** @var array<int, string> */
    public const OPERATIONAL_TARGET_TABLES = [
        'users',
        'officers',
        'pkp_rekap_bu',
        'rekap_pn',
        'participants',
        'message_log',
        'master_badan_usaha',
        'master_sub_unit',
        'rekap_pdtt_bu',
        'rk_faskes',
        'rk_faskes_item',
        'rk_fkrtl_nilai',
        'rk_fkrtl_layanan',
        'rk_fkrtl_profil',
        'rk_berkas',
        'rk_penunjang',
        'rk_penunjang_nilai',
        'rk_penunjang_berkas',
    ];

    /** @var array<int, string> */
    public const SEEDABLE_TARGET_TABLES = [
        'pengaturan',
        'message_templates',
        'rk_item',
        'rk_fkrtl_item',
    ];

    /** @var array<string, string> */
    public const PENGATURAN_LEGACY_KEY_MAP = [
        'batas_bawah_umk' => 'umk',
        'batas_atas_upah' => 'batas_atas',
        'tarif_iuran' => 'tarif_persen',
        'bar_judul_1' => 'judul_1',
        'bar_judul_2' => 'judul_2',
        'bar_judul_3' => 'judul_3',
        'bar_penandatangan_1' => 'pejabat_bpjs',
    ];

    /** @var array<int, string> */
    public const PENGATURAN_EXCLUDED_KEYS = [
        'rk_tahun_migrated_2026',
    ];

    /** @var array<int, string> */
    public const VALID_BULAN = [
        'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember',
    ];

    public static function assertCli(?string $sapi = null): void
    {
        $effectiveSapi = $sapi ?? PHP_SAPI;
        if ($effectiveSapi !== 'cli') {
            throw new RuntimeException('Proses ETL migrasi data lama hanya boleh dijalankan dari CLI.');
        }
    }

    public static function validateIdentifier(string $identifier, string $label = 'identifier'): string
    {
        $trimmed = trim($identifier);
        if ($trimmed === '' || preg_match('/^[a-zA-Z0-9_]+$/', $trimmed) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Nama %s "%s" tidak valid (hanya huruf, angka, dan garis bawah yang diizinkan).',
                $label,
                $identifier
            ));
        }

        return $trimmed;
    }

    public static function quoteIdentifier(string $identifier, string $label = 'identifier'): string
    {
        return '`' . self::validateIdentifier($identifier, $label) . '`';
    }

    /**
     * Membuka koneksi PDO ke database tertentu.
     * Untuk koneksi sumber, sesi diatur menjadi READ ONLY agar data lama terlindungi.
     *
     * @param array<string, mixed> $dbConfig
     */
    public static function connectDatabase(array $dbConfig, string $dbName, bool $readOnly = false): PDO
    {
        $safeDb = self::validateIdentifier($dbName, 'database');
        $host = (string) ($dbConfig['host'] ?? '127.0.0.1');
        $port = (int) ($dbConfig['port'] ?? 3306);
        $username = (string) ($dbConfig['username'] ?? 'root');
        $password = (string) ($dbConfig['password'] ?? '');
        $charset = (string) ($dbConfig['charset'] ?? 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $safeDb, $charset);
        $pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        if ($readOnly) {
            self::enforceReadOnlySession($pdo);
        }

        return $pdo;
    }

    public static function enforceReadOnlySession(PDO $pdo): void
    {
        try {
            $pdo->exec('SET SESSION TRANSACTION READ ONLY');
        } catch (Throwable) {
            // Sebagian konfigurasi proxy/server mungkin menolak statement sesi; ETL tetap hanya menjalankan SELECT.
        }
    }

    /** @return array<string, bool> */
    public static function listTables(PDO $pdo, string $dbName): array
    {
        $safeDb = self::validateIdentifier($dbName, 'database');
        $stmt = $pdo->prepare(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = :schema ORDER BY TABLE_NAME ASC'
        );
        $stmt->execute(['schema' => $safeDb]);

        $tables = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
            $tables[(string) $tableName] = true;
        }

        return $tables;
    }

    /** @return array<string, bool> */
    public static function listColumns(PDO $pdo, string $dbName, string $tableName): array
    {
        $safeDb = self::validateIdentifier($dbName, 'database');
        $safeTable = self::validateIdentifier($tableName, 'tabel');

        $stmt = $pdo->prepare(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = :table ORDER BY ORDINAL_POSITION ASC'
        );
        $stmt->execute([
            'schema' => $safeDb,
            'table' => $safeTable,
        ]);

        $columns = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $colName) {
            $columns[(string) $colName] = true;
        }

        return $columns;
    }

    public static function countTableRows(PDO $pdo, string $tableName): int
    {
        $quoted = self::quoteIdentifier($tableName, 'tabel');
        $stmt = $pdo->query("SELECT COUNT(*) FROM {$quoted}");

        return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
    }

    public static function normalizeDigitsOrNull(mixed $value, int $maxLength): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) ($value ?? '')) ?? '';
        if ($digits === '') {
            return null;
        }

        return substr($digits, 0, $maxLength);
    }

    public static function roundDecimal(mixed $value): string
    {
        $rounded = round((float) ($value ?? 0), 2);
        if ($rounded === -0.0) {
            $rounded = 0.0;
        }

        return number_format($rounded, 2, '.', '');
    }

    /**
     * Mengonversi nilai numerik/desimal menjadi satuan sen (integer) tanpa galat floating-point
     * untuk membandingkan paritas agregat moneter.
     */
    public static function decimalToCents(mixed $value): int
    {
        $normalized = self::roundDecimal($value);
        $negative = str_starts_with($normalized, '-');
        $unsigned = $negative ? substr($normalized, 1) : $normalized;

        [$whole, $frac] = explode('.', $unsigned, 2);
        $cents = ((int) $whole * 100) + (int) str_pad($frac, 2, '0');

        return $negative ? -$cents : $cents;
    }

    public static function formatCents(int $cents): string
    {
        $negative = $cents < 0;
        $abs = abs($cents);
        $whole = intdiv($abs, 100);
        $frac = $abs % 100;

        return ($negative ? '-' : '') . $whole . '.' . str_pad((string) $frac, 2, '0', STR_PAD_LEFT);
    }

    public static function clampInt(mixed $value, int $min = 0): int
    {
        return max($min, (int) ($value ?? 0));
    }

    public static function cleanItemLabel(string $label): string
    {
        $cleaned = preg_replace('/^\s*\[[A-Za-z]{1,3}\d{1,3}\]\s*/u', '', $label) ?? $label;
        $collapsed = trim(preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned);

        return $collapsed !== '' ? $collapsed : trim($label);
    }

    public static function normalizeYear(mixed $value, int $fallback): int
    {
        $year = (int) ($value ?? 0);

        return ($year >= 2000 && $year <= 2100) ? $year : $fallback;
    }

    public static function resolvePdttYear(mixed $rawYear, mixed $waktuSimpan, int $fallbackYear): int
    {
        $year = (int) ($rawYear ?? 0);
        if ($year >= 2000 && $year <= 2100) {
            return $year;
        }

        if (is_string($waktuSimpan) && preg_match('/^(\d{4})-\d{2}-\d{2}/', trim($waktuSimpan), $m) === 1) {
            $parsed = (int) $m[1];
            if ($parsed >= 2000 && $parsed <= 2100) {
                return $parsed;
            }
        }

        return $fallbackYear;
    }

    public static function normalizeBulan(mixed $rawBulan): ?string
    {
        $trimmed = trim((string) ($rawBulan ?? ''));
        if ($trimmed === '') {
            return null;
        }

        $candidate = ucfirst(strtolower($trimmed));

        return in_array($candidate, self::VALID_BULAN, true) ? $candidate : null;
    }

    public static function normalizePenunjangStatus(mixed $status): string
    {
        $upper = strtoupper(trim((string) ($status ?? '')));
        if (in_array($upper, ['LENGKAP', 'TIDAK_LENGKAP'], true)) {
            return $upper;
        }

        return 'BELUM';
    }

    public static function normalizePenunjangNilaiStatus(mixed $status): ?string
    {
        $upper = strtoupper(trim((string) ($status ?? '')));
        if (in_array($upper, ['ADA', 'TIDAK_ADA'], true)) {
            return $upper;
        }

        return null;
    }

    public static function normalizeFaskesStatus(mixed $status): string
    {
        $upper = strtoupper(trim((string) ($status ?? '')));
        if (in_array($upper, ['LENGKAP', 'TIDAK LENGKAP', 'BELUM'], true)) {
            return $upper;
        }

        return 'BELUM';
    }

    public static function normalizeDate(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || str_starts_with($trimmed, '0000-00-00')) {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $trimmed, $m) !== 1) {
            return null;
        }

        $y = (int) $m[1];
        $mo = (int) $m[2];
        $d = (int) $m[3];
        if (!checkdate($mo, $d, $y)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $y, $mo, $d);
    }

    public static function normalizeDatetime(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || str_starts_with($trimmed, '0000-00-00')) {
            return null;
        }

        $ts = strtotime($trimmed);
        if ($ts === false) {
            return null;
        }

        return date('Y-m-d H:i:s', $ts);
    }

    public static function normalizeTimestamp(mixed $value, ?string $fallback = null): string
    {
        $default = $fallback ?? date('Y-m-d H:i:s');
        $dt = self::normalizeDatetime($value);
        if ($dt === null) {
            return $default;
        }

        $ts = strtotime($dt);
        // Rentang aman TIMESTAMP MySQL/MariaDB: 1970-01-01 00:00:01 .. 2038-01-19 03:14:07
        if ($ts === false || $ts < 1 || $ts > 2147483647) {
            return $default;
        }

        return date('Y-m-d H:i:s', $ts);
    }

    public static function truncateUtf8(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }

    /**
     * Memetakan kunci pengaturan lama ke kunci v2 serta membuang kunci internal lama.
     * Kunci baru yang sudah ada di sumber diprioritaskan di atas alias kunci lama.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, bool> $validUserIds
     * @return array{
     *     rows: array<string, array{kunci: string, nilai: string, diubah_oleh_id: ?int, diubah_oleh: ?string, diubah_pada: string}>,
     *     dropped_keys: array<int, string>,
     *     mapped_keys: array<string, string>
     * }
     */
    public static function transformPengaturanRows(array $rows, array $validUserIds = []): array
    {
        $direct = [];
        $legacyMapped = [];
        $droppedKeys = [];
        $mappedKeys = [];

        foreach ($rows as $row) {
            $rawKey = trim((string) ($row['kunci'] ?? ''));
            if ($rawKey === '') {
                continue;
            }

            if (in_array($rawKey, self::PENGATURAN_EXCLUDED_KEYS, true)) {
                $droppedKeys[] = $rawKey;
                continue;
            }

            $uidRaw = $row['diubah_oleh_id'] ?? null;
            $uid = (is_numeric($uidRaw) && (int) $uidRaw > 0 && isset($validUserIds[(int) $uidRaw]))
                ? (int) $uidRaw
                : null;

            $diubahOleh = self::truncateUtf8(
                isset($row['diubah_oleh']) ? trim((string) $row['diubah_oleh']) : null,
                100
            );
            if ($diubahOleh === '') {
                $diubahOleh = null;
            }

            $ts = self::normalizeTimestamp($row['diubah_pada'] ?? ($row['updated_at'] ?? null));

            if (isset(self::PENGATURAN_LEGACY_KEY_MAP[$rawKey])) {
                $targetKey = self::PENGATURAN_LEGACY_KEY_MAP[$rawKey];
                $mappedKeys[$rawKey] = $targetKey;
                $legacyMapped[$targetKey] = [
                    'kunci' => $targetKey,
                    'nilai' => (string) ($row['nilai'] ?? ''),
                    'diubah_oleh_id' => $uid,
                    'diubah_oleh' => $diubahOleh ?? 'Migrasi kunci lama',
                    'diubah_pada' => $ts,
                ];
                continue;
            }

            $safeKey = self::truncateUtf8($rawKey, 60) ?? $rawKey;
            $direct[$safeKey] = [
                'kunci' => $safeKey,
                'nilai' => (string) ($row['nilai'] ?? ''),
                'diubah_oleh_id' => $uid,
                'diubah_oleh' => $diubahOleh,
                'diubah_pada' => $ts,
            ];
        }

        // Gabungkan: kunci aktif menimpa alias lama jika keduanya ada
        $merged = $legacyMapped;
        foreach ($direct as $k => $entry) {
            $merged[$k] = $entry;
        }

        ksort($merged);

        return [
            'rows' => $merged,
            'dropped_keys' => $droppedKeys,
            'mapped_keys' => $mappedKeys,
        ];
    }

    /**
     * Melakukan normalisasi tahun & deduplikasi rekap_pdtt_bu berdasarkan
     * (LOWER(TRIM(nama_badan_usaha)), bulan, tahun) dengan memilih MAX(id_rekap).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     dropped_duplicates: int,
     *     skipped_invalid_month: int,
     *     raw_selisih_cents: int,
     *     dedup_selisih_cents: int
     * }
     */
    public static function deduplicateRekapPdtt(
        array $rows,
        bool $hasTahunColumn,
        int $fallbackYear,
    ): array {
        $grouped = [];
        $rawCents = 0;
        $skippedInvalidMonth = 0;
        $totalAccepted = 0;

        foreach ($rows as $row) {
            $idRekap = self::clampInt($row['id_rekap'] ?? 0, 1);
            $nama = trim((string) ($row['nama_badan_usaha'] ?? ''));
            $bulan = self::normalizeBulan($row['bulan'] ?? '');

            if ($nama === '' || $bulan === null) {
                $skippedInvalidMonth++;
                continue;
            }

            $rawCents += self::decimalToCents($row['selisih_kurang_lebih'] ?? 0);
            $totalAccepted++;

            $rawYear = $hasTahunColumn ? ($row['tahun'] ?? 0) : 0;
            $tahun = self::resolvePdttYear($rawYear, $row['waktu_simpan'] ?? null, $fallbackYear);

            $dedupKey = mb_strtolower($nama, 'UTF-8') . '|' . $bulan . '|' . $tahun;

            $normalizedRow = $row;
            $normalizedRow['id_rekap'] = $idRekap;
            $normalizedRow['nama_badan_usaha'] = self::truncateUtf8($nama, 150) ?? $nama;
            $normalizedRow['bulan'] = $bulan;
            $normalizedRow['tahun'] = $tahun;
            $normalizedRow['waktu_simpan'] = self::normalizeTimestamp($row['waktu_simpan'] ?? null);

            if (!isset($grouped[$dedupKey]) || $idRekap > (int) $grouped[$dedupKey]['id_rekap']) {
                $grouped[$dedupKey] = $normalizedRow;
            }
        }

        // Urutkan deterministik berdasarkan id_rekap ASC
        $dedupRows = array_values($grouped);
        usort($dedupRows, static fn (array $a, array $b): int => (int) $a['id_rekap'] <=> (int) $b['id_rekap']);

        $dedupCents = 0;
        foreach ($dedupRows as $r) {
            $dedupCents += self::decimalToCents($r['selisih_kurang_lebih'] ?? 0);
        }

        return [
            'rows' => $dedupRows,
            'dropped_duplicates' => max(0, $totalAccepted - count($dedupRows)),
            'skipped_invalid_month' => $skippedInvalidMonth,
            'raw_selisih_cents' => $rawCents,
            'dedup_selisih_cents' => $dedupCents,
        ];
    }
}
