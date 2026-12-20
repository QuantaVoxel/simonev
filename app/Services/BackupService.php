<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger as MonologLogger;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * Service pembuatan paket arsip backup database MySQL/MariaDB dan direktori storage/uploads/
 * untuk administrator (Fase 2 Opsional).
 */
final class BackupService
{
    /** @var array<string, mixed> */
    private readonly array $dbConfig;

    private readonly string $uploadsDir;

    private readonly string $backupDir;

    private readonly ?string $mysqldumpBin;

    private readonly ?string $logDir;

    /**
     * @param array<string, mixed>|null $dbConfig
     */
    public function __construct(
        private readonly ?PDO $pdo = null,
        ?string $uploadsDir = null,
        ?string $backupDir = null,
        ?string $mysqldumpBin = null,
        ?array $dbConfig = null,
        ?string $logDir = null,
    ) {
        $rootDir = dirname(__DIR__, 2);

        $this->uploadsDir = rtrim($uploadsDir ?? ($rootDir . '/storage/uploads'), '/\\');
        $this->backupDir = rtrim($backupDir ?? ($rootDir . '/storage/backups'), '/\\');
        $this->logDir = $logDir !== null ? rtrim($logDir, '/\\') : null;

        $this->dbConfig = $dbConfig ?? [
            'host' => (string) Config::get('database.host', '127.0.0.1'),
            'port' => (int) Config::get('database.port', 3306),
            'database' => (string) Config::get('database.database', 'simonev_bpjs'),
            'username' => (string) Config::get('database.username', 'root'),
            'password' => (string) Config::get('database.password', ''),
            'charset' => (string) Config::get('database.charset', 'utf8mb4'),
        ];

        $rawBin = $mysqldumpBin ?? (string) Config::get('database.mysqldump_bin', $_ENV['MYSQLDUMP_BIN'] ?? '');
        $this->mysqldumpBin = self::validateMysqldumpBinary($rawBin);
    }

    /**
     * Memvalidasi path binary mysqldump dari .env agar bebas shell injection.
     * Mengembalikan path absolut yang valid atau null bila tidak diatur/tidak valid.
     */
    public static function validateMysqldumpBinary(?string $rawPath): ?string
    {
        if ($rawPath === null) {
            return null;
        }

        $trimmed = trim($rawPath);
        if ($trimmed === '') {
            return null;
        }

        // Hapus tanda kutip pembungkus tunggal/ganda bila disalin dari Windows Explorer
        if (
            (str_starts_with($trimmed, '"') && str_ends_with($trimmed, '"'))
            || (str_starts_with($trimmed, "'") && str_ends_with($trimmed, "'"))
        ) {
            $trimmed = trim(substr($trimmed, 1, -1));
        }

        if ($trimmed === '') {
            return null;
        }

        // Tolak byte nol, newline, atau metakarakter shell berbahaya
        if (preg_match('/[\x00\r\n;|&$`<>(){}!*?\[\]]/', $trimmed) === 1) {
            return null;
        }

        if (!is_file($trimmed)) {
            return null;
        }

        if (PHP_OS_FAMILY !== 'Windows' && !is_executable($trimmed)) {
            return null;
        }

        $resolved = realpath($trimmed);
        return $resolved !== false ? $resolved : $trimmed;
    }

    /**
     * Mengumpulkan ringkasan kondisi database, lampiran storage/uploads, dan kesiapan fitur backup.
     *
     * @return array{
     *     database_name: string,
     *     table_count: int,
     *     total_rows: int,
     *     uploads_count: int,
     *     uploads_bytes: int,
     *     uploads_size_human: string,
     *     zip_available: bool,
     *     export_method: string,
     *     export_method_label: string,
     *     backup_dir_writable: bool
     * }
     */
    public function getSummary(): array
    {
        $pdo = $this->resolvePdo();
        $dbName = $this->resolveDatabaseName($pdo);

        $tableCount = 0;
        $totalRows = 0;

        try {
            $tables = $this->listTablesAndViews($pdo);
            $tableCount = count($tables);

            $stmt = $pdo->query(
                'SELECT COALESCE(SUM(TABLE_ROWS), 0) AS total_rows '
                . 'FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
            );
            if ($stmt !== false) {
                $totalRows = max(0, (int) $stmt->fetchColumn());
            }
        } catch (Throwable) {
            $tableCount = 0;
            $totalRows = 0;
        }

        $uploadsStats = $this->scanUploadsDirectory();

        $backupDirReady = is_dir($this->backupDir)
            ? is_writable($this->backupDir)
            : is_writable(dirname($this->backupDir));

        $usesBinary = $this->mysqldumpBin !== null;

        return [
            'database_name' => $dbName,
            'table_count' => $tableCount,
            'total_rows' => $totalRows,
            'uploads_count' => $uploadsStats['count'],
            'uploads_bytes' => $uploadsStats['bytes'],
            'uploads_size_human' => self::formatBytes($uploadsStats['bytes']),
            'zip_available' => class_exists(ZipArchive::class),
            'export_method' => $usesBinary ? 'mysqldump' : 'pdo',
            'export_method_label' => $usesBinary
                ? 'Binary mysqldump (.env MYSQLDUMP_BIN)'
                : 'Eksportir PDO Streaming PHP Murni',
            'backup_dir_writable' => $backupDirReady,
        ];
    }

    /**
     * Membangun paket arsip backup ZIP di direktori sementara storage/backups/,
     * membaca muatan biner, lalu segera menghapus berkas sementara agar tidak tersisa di server.
     *
     * @return array{
     *     binary: string,
     *     filename: string,
     *     mime: string,
     *     size: int,
     *     method: string,
     *     tables_count: int,
     *     uploads_count: int
     * }
     */
    public function buildBackupArchive(
        int $adminUserId,
        string $adminUsername,
        string $adminNama = '',
        string $ipAddress = '',
    ): array {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ext-zip (ZipArchive) belum aktif di server.');
        }

        $this->ensureBackupDirectory();

        $pdo = $this->resolvePdo();
        $dbName = $this->resolveDatabaseName($pdo);
        $stamp = date('Ymd_His');
        $suffix = bin2hex(random_bytes(4));

        $tmpSqlPath = $this->backupDir . '/tmp-sql-' . $stamp . '-' . $suffix . '.sql';
        $tmpZipPath = $this->backupDir . '/tmp-backup-' . $stamp . '-' . $suffix . '.zip';
        $downloadFilename = sprintf('simonev-bpjs-backup-%s.zip', $stamp);

        try {
            $dumpMeta = $this->dumpDatabaseToFile($pdo, $dbName, $tmpSqlPath);

            $zip = new ZipArchive();
            $openResult = $zip->open($tmpZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            if ($openResult !== true) {
                throw new RuntimeException('Gagal membuat berkas arsip ZIP sementara (kode: ' . $openResult . ').');
            }

            try {
                if (!$zip->addFile($tmpSqlPath, 'database.sql')) {
                    throw new RuntimeException('Gagal menambahkan dump SQL ke dalam arsip ZIP.');
                }

                $uploadsCount = $this->addUploadsToZip($zip);

                $manifest = json_encode([
                    'application' => (string) Config::get('app.name', 'SIMONEV BPJS'),
                    'generated_at' => date(DATE_ATOM),
                    'generated_by_id' => $adminUserId,
                    'generated_by_username' => $adminUsername,
                    'generated_by_nama' => $adminNama,
                    'database_name' => $dbName,
                    'export_method' => $dumpMeta['method'],
                    'tables_count' => $dumpMeta['tables_count'],
                    'uploads_files_count' => $uploadsCount,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                if ($manifest !== false) {
                    $zip->addFromString('manifest.json', $manifest . "\n");
                }
            } finally {
                $zip->close();
            }

            if (!is_file($tmpZipPath) || !is_readable($tmpZipPath)) {
                throw new RuntimeException('Berkas arsip ZIP tidak tersedia setelah proses pengemasan.');
            }

            $binary = file_get_contents($tmpZipPath);
            if (!is_string($binary) || $binary === '') {
                throw new RuntimeException('Gagal membaca isi berkas arsip ZIP.');
            }

            $size = strlen($binary);

            $this->logInfo('Backup database & lampiran berhasil dibuat dan diunduh', [
                'user_id' => $adminUserId,
                'username' => $adminUsername,
                'nama' => $adminNama,
                'timestamp' => date(DATE_ATOM),
                'ip' => $ipAddress,
                'database' => $dbName,
                'method' => $dumpMeta['method'],
                'tables_count' => $dumpMeta['tables_count'],
                'uploads_count' => $uploadsCount,
                'zip_bytes' => $size,
                'filename' => $downloadFilename,
            ]);

            return [
                'binary' => $binary,
                'filename' => $downloadFilename,
                'mime' => 'application/zip',
                'size' => $size,
                'method' => $dumpMeta['method'],
                'tables_count' => $dumpMeta['tables_count'],
                'uploads_count' => $uploadsCount,
            ];
        } finally {
            if (is_file($tmpSqlPath)) {
                @unlink($tmpSqlPath);
            }
            if (is_file($tmpZipPath)) {
                @unlink($tmpZipPath);
            }
        }
    }

    /**
     * Mengekspor database menjadi file .sql memakai binary mysqldump (jika dikonfigurasi)
     * atau eksportir PDO streaming PHP murni.
     *
     * @return array{method: string, tables_count: int}
     */
    public function dumpDatabaseToFile(PDO $pdo, string $dbName, string $outputSqlPath): array
    {
        $objects = $this->listTablesAndViews($pdo);
        $tablesCount = count($objects);

        if ($this->mysqldumpBin !== null && $dbName !== '' && function_exists('proc_open')) {
            $ok = $this->tryExportWithMysqldump($this->mysqldumpBin, $dbName, $outputSqlPath);
            if ($ok) {
                return [
                    'method' => 'mysqldump',
                    'tables_count' => $tablesCount,
                ];
            }

            $this->logWarning('Eksekusi MYSQLDUMP_BIN gagal; beralih ke eksportir PDO murni.', [
                'database' => $dbName,
            ]);
        }

        $this->exportDatabaseWithPdo($pdo, $dbName, $outputSqlPath, $objects);

        return [
            'method' => 'pdo',
            'tables_count' => $tablesCount,
        ];
    }

    /**
     * Eksportir SQL murni berbasis PDO streaming yang menghasilkan dump kompatibel MySQL/MariaDB
     * dan dapat diimpor ulang secara utuh.
     *
     * @param array<int, array{name: string, type: string}>|null $objects
     */
    public function exportDatabaseWithPdo(
        PDO $pdo,
        string $dbName,
        string $outputSqlPath,
        ?array $objects = null,
    ): void {
        $objects ??= $this->listTablesAndViews($pdo);

        $fh = fopen($outputSqlPath, 'wb');
        if ($fh === false) {
            throw new RuntimeException('Gagal membuat berkas dump SQL sementara.');
        }

        try {
            $header = sprintf(
                "-- SIMONEV BPJS Database Backup\n"
                . "-- Waktu Backup: %s\n"
                . "-- Database: %s\n"
                . "-- Metode: PDO Streaming PHP Murni\n\n"
                . "SET NAMES utf8mb4;\n"
                . "SET FOREIGN_KEY_CHECKS = 0;\n"
                . "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n",
                date(DATE_ATOM),
                str_replace(["\r", "\n"], '', $dbName)
            );
            $this->writeStream($fh, $header);

            $baseTables = [];
            $views = [];
            foreach ($objects as $obj) {
                if (strtoupper($obj['type']) === 'VIEW') {
                    $views[] = $obj['name'];
                } else {
                    $baseTables[] = $obj['name'];
                }
            }

            foreach ($views as $viewName) {
                $quotedView = $this->quoteIdentifier($viewName);
                $this->writeStream($fh, sprintf("DROP VIEW IF EXISTS %s;\n", $quotedView));
            }
            if ($views !== []) {
                $this->writeStream($fh, "\n");
            }

            foreach ($baseTables as $tableName) {
                $this->exportTableToStream($pdo, $tableName, $fh);
            }

            foreach ($views as $viewName) {
                $this->exportViewToStream($pdo, $viewName, $fh);
            }

            $this->writeStream($fh, "SET FOREIGN_KEY_CHECKS = 1;\n");
        } finally {
            fclose($fh);
        }
    }

    /**
     * @param resource $fh
     */
    private function exportTableToStream(PDO $pdo, string $tableName, $fh): void
    {
        $quotedTable = $this->quoteIdentifier($tableName);

        $createStmt = $pdo->query('SHOW CREATE TABLE ' . $quotedTable);
        $createRow = $createStmt !== false ? $createStmt->fetch(PDO::FETCH_ASSOC) : false;
        if (!is_array($createRow) || !isset($createRow['Create Table'])) {
            throw new RuntimeException('Gagal membaca struktur tabel: ' . $tableName);
        }

        $createSql = (string) $createRow['Create Table'];
        $this->writeStream(
            $fh,
            sprintf("-- --------------------------------------------------------\n-- Struktur & Data Tabel %s\n-- --------------------------------------------------------\n\n", $quotedTable)
            . sprintf("DROP TABLE IF EXISTS %s;\n%s;\n\n", $quotedTable, $createSql)
        );

        $stmt = $pdo->query('SELECT * FROM ' . $quotedTable);
        if ($stmt === false) {
            return;
        }

        try {
            $firstRow = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($firstRow)) {
                return;
            }

            $columns = array_keys($firstRow);
            $quotedCols = implode(', ', array_map(
                fn (string $col): string => $this->quoteIdentifier($col),
                $columns
            ));
            $insertPrefix = sprintf("INSERT INTO %s (%s) VALUES\n", $quotedTable, $quotedCols);

            $batchValues = [];
            $batchBytes = 0;

            $row = $firstRow;
            while (is_array($row)) {
                $encodedCols = [];
                foreach ($columns as $col) {
                    $encodedCols[] = $this->formatSqlValue($pdo, $row[$col] ?? null);
                }
                $tuple = '(' . implode(', ', $encodedCols) . ')';
                $batchValues[] = $tuple;
                $batchBytes += strlen($tuple);

                if (count($batchValues) >= 200 || $batchBytes >= 524288) {
                    $this->writeStream($fh, $insertPrefix . implode(",\n", $batchValues) . ";\n");
                    $batchValues = [];
                    $batchBytes = 0;
                }

                $row = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            if ($batchValues !== []) {
                $this->writeStream($fh, $insertPrefix . implode(",\n", $batchValues) . ";\n");
            }

            $this->writeStream($fh, "\n");
        } finally {
            $stmt->closeCursor();
        }
    }

    /**
     * @param resource $fh
     */
    private function exportViewToStream(PDO $pdo, string $viewName, $fh): void
    {
        $quotedView = $this->quoteIdentifier($viewName);
        $stmt = $pdo->query('SHOW CREATE VIEW ' . $quotedView);
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if (!is_array($row) || !isset($row['Create View'])) {
            return;
        }

        $createViewSql = (string) $row['Create View'];
        $createViewSql = preg_replace(
            '/\s+DEFINER=`[^`]+`@`[^`]+`/i',
            '',
            $createViewSql
        ) ?? $createViewSql;
        $createViewSql = preg_replace(
            '/\s+SQL\s+SECURITY\s+DEFINER/i',
            '',
            $createViewSql
        ) ?? $createViewSql;

        $this->writeStream(
            $fh,
            sprintf("DROP VIEW IF EXISTS %s;\n%s;\n\n", $quotedView, $createViewSql)
        );
    }

    private function formatSqlValue(PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $quoted = $pdo->quote((string) $value);
        if ($quoted === false) {
            $escaped = str_replace(
                ['\\', "\0", "\n", "\r", "'", '"', "\x1a"],
                ['\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z'],
                (string) $value
            );
            return "'" . $escaped . "'";
        }

        return $quoted;
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    /**
     * @return array<int, array{name: string, type: string}>
     */
    private function listTablesAndViews(PDO $pdo): array
    {
        $stmt = $pdo->query('SHOW FULL TABLES');
        if ($stmt === false) {
            return [];
        }

        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        $objects = [];
        foreach ($rows as $row) {
            $name = (string) ($row[0] ?? '');
            $type = (string) ($row[1] ?? 'BASE TABLE');
            if ($name !== '') {
                $objects[] = ['name' => $name, 'type' => $type];
            }
        }

        usort($objects, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $objects;
    }

    /**
     * Menjalankan binary mysqldump dengan konfigurasi .env yang disanitasi via escapeshellarg()
     * dan berkas kredensial sementara (tanpa membocorkan password di command line).
     */
    private function tryExportWithMysqldump(string $bin, string $dbName, string $outputSqlPath): bool
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $dbName) !== 1) {
            return false;
        }

        $tmpCnf = tempnam(sys_get_temp_dir(), 'simonev_bk_cnf_');
        if ($tmpCnf === false) {
            return false;
        }

        try {
            $cnfContent = sprintf(
                "[client]\nhost=%s\nport=%d\nuser=%s\npassword=%s\n",
                str_replace(["\r", "\n"], '', (string) ($this->dbConfig['host'] ?? '127.0.0.1')),
                (int) ($this->dbConfig['port'] ?? 3306),
                str_replace(["\r", "\n"], '', (string) ($this->dbConfig['username'] ?? 'root')),
                str_replace(["\r", "\n"], '', (string) ($this->dbConfig['password'] ?? ''))
            );
            file_put_contents($tmpCnf, $cnfContent);
            @chmod($tmpCnf, 0600);

            $cmd = implode(' ', [
                escapeshellarg($bin),
                escapeshellarg('--defaults-extra-file=' . $tmpCnf),
                '--single-transaction',
                '--routines',
                '--triggers',
                '--default-character-set=utf8mb4',
                escapeshellarg($dbName),
            ]);

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['file', $outputSqlPath, 'w'],
                2 => ['pipe', 'w'],
            ];

            $process = @proc_open($cmd, $descriptors, $pipes);
            if (!is_resource($process)) {
                return false;
            }

            fclose($pipes[0]);
            stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);

            if ($exitCode !== 0 || !is_file($outputSqlPath) || filesize($outputSqlPath) === 0) {
                @unlink($outputSqlPath);
                return false;
            }

            return true;
        } finally {
            @unlink($tmpCnf);
        }
    }

    private function addUploadsToZip(ZipArchive $zip): int
    {
        $zip->addEmptyDir('uploads');

        if (!is_dir($this->uploadsDir)) {
            return 0;
        }

        $baseLen = strlen($this->uploadsDir);
        $count = 0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->uploadsDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $fullPath = $item->getPathname();
            $relPath = ltrim(str_replace('\\', '/', substr($fullPath, $baseLen)), '/');
            if ($relPath === '') {
                continue;
            }

            if ($item->isDir()) {
                $zip->addEmptyDir('uploads/' . $relPath);
                continue;
            }

            if (!$item->isFile() || !$item->isReadable()) {
                continue;
            }

            if ($item->getFilename() === '.gitkeep') {
                continue;
            }

            if ($zip->addFile($fullPath, 'uploads/' . $relPath)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return array{count: int, bytes: int}
     */
    private function scanUploadsDirectory(): array
    {
        if (!is_dir($this->uploadsDir)) {
            return ['count' => 0, 'bytes' => 0];
        }

        $count = 0;
        $bytes = 0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->uploadsDir, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            if (!$item->isFile() || $item->getFilename() === '.gitkeep') {
                continue;
            }
            $count++;
            $size = $item->getSize();
            if ($size !== false) {
                $bytes += $size;
            }
        }

        return ['count' => $count, 'bytes' => $bytes];
    }

    private function ensureBackupDirectory(): void
    {
        if (!is_dir($this->backupDir) && !mkdir($this->backupDir, 0775, true) && !is_dir($this->backupDir)) {
            throw new RuntimeException('Gagal menyiapkan direktori sementara backup.');
        }
    }

    private function resolvePdo(): PDO
    {
        return $this->pdo ?? Database::connection();
    }

    private function resolveDatabaseName(PDO $pdo): string
    {
        try {
            $col = $pdo->query('SELECT DATABASE()')->fetchColumn();
            if (is_string($col) && $col !== '') {
                return $col;
            }
        } catch (Throwable) {
        }

        return (string) ($this->dbConfig['database'] ?? 'simonev_bpjs');
    }

    /**
     * @param resource $fh
     */
    private function writeStream($fh, string $chunk): void
    {
        if ($chunk === '') {
            return;
        }

        $written = fwrite($fh, $chunk);
        if ($written === false) {
            throw new RuntimeException('Gagal menulis isi dump SQL ke berkas sementara.');
        }
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }
        if ($bytes < 1073741824) {
            return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
        }

        return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
    }

    /** @param array<string, mixed> $context */
    private function logInfo(string $message, array $context = []): void
    {
        try {
            if ($this->logDir !== null) {
                $this->customLogger()->info($message, $context);
                return;
            }
            Logger::info($message, $context);
        } catch (Throwable) {
        }
    }

    /** @param array<string, mixed> $context */
    private function logWarning(string $message, array $context = []): void
    {
        try {
            if ($this->logDir !== null) {
                $this->customLogger()->warning($message, $context);
                return;
            }
            Logger::warning($message, $context);
        } catch (Throwable) {
        }
    }

    private function customLogger(): MonologLogger
    {
        $dir = $this->logDir ?? (dirname(__DIR__, 2) . '/storage/logs');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $logger = new MonologLogger('simonev');
        $logger->pushHandler(new RotatingFileHandler($dir . '/app.log', 30, Level::Debug));
        return $logger;
    }
}
