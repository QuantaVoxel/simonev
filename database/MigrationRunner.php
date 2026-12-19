<?php

declare(strict_types=1);

namespace Database;

use App\Core\Config;
use App\Core\Database;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Mesin eksekusi migrasi, rollback, reset, fresh, dan status database.
 * Mendukung pembuatan database otomatis pada APP_ENV=local, advisory lock
 * MySQL/MariaDB (GET_LOCK/RELEASE_LOCK), validasi checksum SHA-256,
 * dan proteksi ketat untuk APP_ENV=production.
 */
final class MigrationRunner
{
    private const DEFAULT_LOCK_NAME = 'simonev_bpjs_migrate_lock';
    private const DEFAULT_LOCK_TIMEOUT = 10;

    /** @var array<string, mixed> */
    private array $dbConfig;

    public function __construct(
        private readonly string $migrationsPath,
        private readonly string $environment = 'production',
        ?array $dbConfig = null,
        private readonly ?PDO $pdo = null,
        private readonly ?string $cachePath = null,
        private readonly ?string $backupDir = null,
        private readonly string $lockName = self::DEFAULT_LOCK_NAME,
        private readonly int $lockTimeout = self::DEFAULT_LOCK_TIMEOUT,
    ) {
        $this->dbConfig = $dbConfig ?? [
            'host' => (string) Config::get('database.host', '127.0.0.1'),
            'port' => (int) Config::get('database.port', 3306),
            'database' => (string) Config::get('database.database', 'simonev_bpjs'),
            'username' => (string) Config::get('database.username', 'root'),
            'password' => (string) Config::get('database.password', ''),
            'charset' => (string) Config::get('database.charset', 'utf8mb4'),
            'collation' => (string) Config::get('database.collation', 'utf8mb4_unicode_ci'),
        ];
    }

    public static function fromBasePath(string $basePath, ?PDO $pdo = null): self
    {
        return new self(
            migrationsPath: rtrim($basePath, '/') . '/database/migrations',
            environment: (string) Config::get('app.env', 'production'),
            dbConfig: null,
            pdo: $pdo,
            cachePath: rtrim($basePath, '/') . '/storage/framework/migrations.cache',
            backupDir: rtrim($basePath, '/') . '/storage/backups',
        );
    }

    public function isProduction(): bool
    {
        return strtolower($this->environment) === 'production';
    }

    public function isLocal(): bool
    {
        return strtolower($this->environment) === 'local';
    }

    public function databaseName(): string
    {
        return (string) ($this->dbConfig['database'] ?? '');
    }

    public function environment(): string
    {
        return $this->environment;
    }

    public function cachePath(): ?string
    {
        return $this->cachePath;
    }

    /**
     * Menghitung sidik jari deterministik seluruh berkas migrasi di disk.
     */
    public function computeMigrationsFingerprint(): string
    {
        $files = $this->discoverMigrationFiles();
        $parts = [];
        foreach ($files as $version => $filePath) {
            $hash = hash_file('sha256', $filePath);
            $parts[] = $version . ':' . ($hash !== false ? $hash : '');
        }

        return hash('sha256', implode("\n", $parts));
    }

    /**
     * Memeriksa apakah cache lokal migrasi masih sinkron dengan daftar berkas di disk.
     */
    public function isCacheCurrent(): bool
    {
        if ($this->cachePath === null || !is_file($this->cachePath)) {
            return false;
        }

        $raw = file_get_contents($this->cachePath);
        if ($raw === false || $raw === '') {
            return false;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return false;
        }

        return ($data['db'] ?? null) === $this->databaseName()
            && ($data['fingerprint'] ?? null) === $this->computeMigrationsFingerprint();
    }

    public function writeCache(): void
    {
        if ($this->cachePath === null) {
            return;
        }

        $dir = dirname($this->cachePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $payload = json_encode([
            'db' => $this->databaseName(),
            'fingerprint' => $this->computeMigrationsFingerprint(),
            'updated_at' => date(DATE_ATOM),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($payload !== false) {
            file_put_contents($this->cachePath, $payload, LOCK_EX);
        }
    }

    public function invalidateCache(): void
    {
        if ($this->cachePath !== null && is_file($this->cachePath)) {
            @unlink($this->cachePath);
        }
    }

    /**
     * Menjalankan semua migrasi yang berstatus Pending secara berurutan.
     *
     * @return array{
     *     database_created: bool,
     *     batch: ?int,
     *     executed: array<int, array{version: string, batch: int, execution_ms: int}>,
     *     skipped_count: int,
     *     warnings: array<int, string>
     * }
     */
    public function migrate(): array
    {
        $databaseCreated = false;
        $pdo = $this->resolvePdo(true, $databaseCreated);

        $result = $this->withLock($pdo, function () use ($pdo, $databaseCreated): array {
            $this->ensureMigrationsTable($pdo);

            $runResult = $this->runPendingMigrations($pdo);
            $runResult['database_created'] = $databaseCreated;

            return $runResult;
        });

        $this->writeCache();

        return $result;
    }

    /**
     * Menampilkan status seluruh berkas migrasi (Ran / Pending), batch, waktu, dan checksum.
     * Bersifat read-only dan tidak gagal meski database atau schema_migrations belum dibuat.
     *
     * @return array{
     *     database_exists: bool,
     *     migrations_table_exists: bool,
     *     items: array<int, array{
     *         version: string,
     *         status: string,
     *         batch: ?int,
     *         executed_at: ?string,
     *         execution_ms: ?int,
     *         checksum_mismatch: bool,
     *         file_missing: bool
     *     }>
     * }
     */
    public function status(): array
    {
        $files = $this->discoverMigrationFiles();
        $databaseExists = true;
        $tableExists = false;
        $ranRows = [];

        try {
            $pdo = $this->resolvePdo(false);
            $tableExists = $this->hasMigrationsTable($pdo);
            if ($tableExists) {
                $ranRows = $this->fetchRanMigrations($pdo);
            }
        } catch (PDOException $e) {
            if ($this->isUnknownDatabaseError($e)) {
                $databaseExists = false;
            } else {
                throw $e;
            }
        }

        $items = [];
        $seenVersions = [];

        foreach ($files as $version => $filePath) {
            $seenVersions[$version] = true;
            if (isset($ranRows[$version])) {
                $row = $ranRows[$version];
                $currentChecksum = hash_file('sha256', $filePath);
                $items[] = [
                    'version' => $version,
                    'status' => 'Ran',
                    'batch' => (int) $row['batch'],
                    'executed_at' => (string) $row['executed_at'],
                    'execution_ms' => (int) $row['execution_ms'],
                    'checksum_mismatch' => $currentChecksum !== false && $currentChecksum !== (string) $row['checksum'],
                    'file_missing' => false,
                ];
            } else {
                $items[] = [
                    'version' => $version,
                    'status' => 'Pending',
                    'batch' => null,
                    'executed_at' => null,
                    'execution_ms' => null,
                    'checksum_mismatch' => false,
                    'file_missing' => false,
                ];
            }
        }

        foreach ($ranRows as $version => $row) {
            if (!isset($seenVersions[$version])) {
                $items[] = [
                    'version' => $version,
                    'status' => 'Ran',
                    'batch' => (int) $row['batch'],
                    'executed_at' => (string) $row['executed_at'],
                    'execution_ms' => (int) $row['execution_ms'],
                    'checksum_mismatch' => false,
                    'file_missing' => true,
                ];
            }
        }

        return [
            'database_exists' => $databaseExists,
            'migrations_table_exists' => $tableExists,
            'items' => $items,
        ];
    }

    /**
     * Membaca daftar migrasi yang akan dibatalkan untuk pratinjau/konfirmasi.
     *
     * @return array<int, array{id: int, version: string, batch: int}>
     */
    public function previewRollback(?int $steps = null): array
    {
        if ($steps !== null && $steps < 1) {
            throw new InvalidArgumentException('Jumlah langkah rollback (--step/--steps) minimal 1.');
        }

        try {
            $pdo = $this->resolvePdo(false);
        } catch (PDOException $e) {
            if ($this->isUnknownDatabaseError($e)) {
                return [];
            }
            throw $e;
        }

        if (!$this->hasMigrationsTable($pdo)) {
            return [];
        }

        return $this->selectRollbackTargets($pdo, $steps);
    }

    /**
     * Membaca seluruh migrasi yang akan dibatalkan oleh reset().
     *
     * @return array<int, array{id: int, version: string, batch: int}>
     */
    public function previewReset(): array
    {
        try {
            $pdo = $this->resolvePdo(false);
        } catch (PDOException $e) {
            if ($this->isUnknownDatabaseError($e)) {
                return [];
            }
            throw $e;
        }

        if (!$this->hasMigrationsTable($pdo)) {
            return [];
        }

        return $this->selectAllTargetsReversed($pdo);
    }

    /**
     * Membatalkan batch migrasi terakhir, atau tepat N langkah terakhir jika $steps diisi.
     *
     * @return array{rolled_back: array<int, array{version: string, batch: int, execution_ms: int}>}
     */
    public function rollback(?int $steps = null, bool $force = false): array
    {
        $this->assertAllowedInEnvironment('rollback', $force);

        if ($steps !== null && $steps < 1) {
            throw new InvalidArgumentException('Jumlah langkah rollback (--step/--steps) minimal 1.');
        }

        $pdo = $this->resolvePdo(false);

        $rolledBack = $this->withLock($pdo, function () use ($pdo, $steps): array {
            if (!$this->hasMigrationsTable($pdo)) {
                return [];
            }

            $targets = $this->selectRollbackTargets($pdo, $steps);
            if ($targets === []) {
                return [];
            }

            return $this->executeRollbackTargets($pdo, $targets);
        });

        $this->invalidateCache();

        return ['rolled_back' => $rolledBack];
    }

    /**
     * Membatalkan seluruh migrasi yang pernah dijalankan secara urutan terbalik.
     *
     * @return array{rolled_back: array<int, array{version: string, batch: int, execution_ms: int}>}
     */
    public function reset(bool $force = false): array
    {
        $this->assertAllowedInEnvironment('reset', $force);

        $pdo = $this->resolvePdo(false);

        $rolledBack = $this->withLock($pdo, function () use ($pdo): array {
            if (!$this->hasMigrationsTable($pdo)) {
                return [];
            }

            $targets = $this->selectAllTargetsReversed($pdo);
            if ($targets === []) {
                return [];
            }

            return $this->executeRollbackTargets($pdo, $targets);
        });

        $this->invalidateCache();

        return ['rolled_back' => $rolledBack];
    }

    /**
     * Menghapus seluruh tabel/view di database lalu menjalankan migrasi ulang dari awal.
     *
     * @return array{
     *     dropped_tables: array<int, string>,
     *     batch: ?int,
     *     executed: array<int, array{version: string, batch: int, execution_ms: int}>,
     *     skipped_count: int,
     *     warnings: array<int, string>
     * }
     */
    public function fresh(bool $force = false): array
    {
        $this->assertAllowedInEnvironment('fresh', $force);

        $pdo = $this->resolvePdo(true);

        $result = $this->withLock($pdo, function () use ($pdo): array {
            $dropped = $this->dropAllTablesAndViews($pdo);
            $this->ensureMigrationsTable($pdo);

            $migrated = $this->runPendingMigrations($pdo);
            $migrated['dropped_tables'] = $dropped;

            return $migrated;
        });

        $this->writeCache();

        return $result;
    }

    /**
     * Membuat cadangan SQL ke storage/backups/ bila mysqldump tersedia di sistem.
     * Mengembalikan path berkas backup jika berhasil, atau null bila mysqldump tidak tersedia.
     */
    public function createBackup(string $prefix = 'pre-rollback'): ?string
    {
        if ($this->backupDir === null || !function_exists('proc_open')) {
            return null;
        }

        $mysqldumpBin = $this->findMysqldumpBinary();
        if ($mysqldumpBin === null) {
            return null;
        }

        $dbName = $this->databaseName();
        if ($dbName === '' || !$this->databaseExists()) {
            return null;
        }

        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0775, true);
        }

        $backupFile = sprintf(
            '%s/%s-%s.sql',
            rtrim($this->backupDir, '/'),
            preg_replace('/[^a-zA-Z0-9_-]/', '-', $prefix) ?: 'backup',
            date('Ymd-His')
        );

        $tmpCnf = tempnam(sys_get_temp_dir(), 'simonev_cnf_');
        if ($tmpCnf === false) {
            return null;
        }

        try {
            $cnfContent = sprintf(
                "[client]\nhost=%s\nport=%d\nuser=%s\npassword=%s\n",
                (string) ($this->dbConfig['host'] ?? '127.0.0.1'),
                (int) ($this->dbConfig['port'] ?? 3306),
                (string) ($this->dbConfig['username'] ?? 'root'),
                str_replace(["\r", "\n"], '', (string) ($this->dbConfig['password'] ?? ''))
            );
            file_put_contents($tmpCnf, $cnfContent);
            @chmod($tmpCnf, 0600);

            $cmd = [
                $mysqldumpBin,
                '--defaults-extra-file=' . $tmpCnf,
                '--single-transaction',
                '--routines',
                '--triggers',
                $dbName,
            ];

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['file', $backupFile, 'w'],
                2 => ['pipe', 'w'],
            ];

            $process = @proc_open($cmd, $descriptors, $pipes);
            if (!is_resource($process)) {
                return null;
            }

            fclose($pipes[0]);
            stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);

            if ($exitCode !== 0 || !is_file($backupFile) || filesize($backupFile) === 0) {
                @unlink($backupFile);
                return null;
            }

            return $backupFile;
        } finally {
            @unlink($tmpCnf);
        }
    }

    /**
     * Memastikan tabel pelacak schema_migrations ada.
     */
    public function ensureMigrationsTable(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `schema_migrations` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `version` VARCHAR(120) NOT NULL,
                `batch` INT UNSIGNED NOT NULL,
                `checksum` CHAR(64) NOT NULL,
                `execution_ms` INT UNSIGNED NOT NULL DEFAULT 0,
                `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_schema_migrations_version` (`version`),
                KEY `idx_schema_migrations_batch` (`batch`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    /**
     * @return array<string, string> Map version => absolute file path (terurut leksikografis)
     */
    public function discoverMigrationFiles(): array
    {
        if (!is_dir($this->migrationsPath)) {
            return [];
        }

        $files = glob(rtrim($this->migrationsPath, '/') . '/*.php');
        if ($files === false || $files === []) {
            return [];
        }

        sort($files, SORT_STRING);

        $map = [];
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            $version = pathinfo($file, PATHINFO_FILENAME);
            $map[$version] = $file;
        }

        return $map;
    }

    private function assertAllowedInEnvironment(string $operation, bool $force): void
    {
        if ($this->isProduction() && !$force) {
            throw new RuntimeException(sprintf(
                'Operasi "%s" DITOLAK pada lingkungan produksi (APP_ENV=production) demi keamanan data. '
                . 'Tambahkan flag --force hanya jika Anda benar-benar memahami risikonya.',
                $operation
            ));
        }
    }

    private function resolvePdo(bool $allowAutoCreate, bool &$databaseCreated = false): PDO
    {
        $databaseCreated = false;

        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $dbName = $this->sanitizeDatabaseName($this->databaseName());

        if ($allowAutoCreate && $this->isLocal()) {
            $serverPdo = $this->createServerPdo();
            $existsStmt = $serverPdo->prepare(
                'SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :db'
            );
            $existsStmt->execute(['db' => $dbName]);
            $alreadyExists = (int) $existsStmt->fetchColumn() > 0;

            if (!$alreadyExists) {
                $charset = $this->sanitizeIdentifier((string) ($this->dbConfig['charset'] ?? 'utf8mb4'));
                $collation = $this->sanitizeIdentifier((string) ($this->dbConfig['collation'] ?? 'utf8mb4_unicode_ci'));

                try {
                    $serverPdo->exec(sprintf(
                        'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET %s COLLATE %s',
                        $dbName,
                        $charset,
                        $collation
                    ));
                    $databaseCreated = true;
                } catch (PDOException $e) {
                    throw new RuntimeException(sprintf(
                        'Database "%s" belum ada dan pembuatan otomatis gagal (%s). '
                        . 'Buat database secara manual dengan collation utf8mb4_unicode_ci di phpMyAdmin/MySQL.',
                        $dbName,
                        $e->getMessage()
                    ), 0, $e);
                }
            }
        }

        return $this->createTargetPdo();
    }

    private function databaseExists(): bool
    {
        if ($this->pdo instanceof PDO) {
            return true;
        }

        try {
            $serverPdo = $this->createServerPdo();
            $stmt = $serverPdo->prepare(
                'SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :db'
            );
            $stmt->execute(['db' => $this->databaseName()]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    private function createServerPdo(): PDO
    {
        if ($this->dbConfigIsDefault()) {
            return Database::connectServer();
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;charset=%s',
            (string) ($this->dbConfig['host'] ?? '127.0.0.1'),
            (int) ($this->dbConfig['port'] ?? 3306),
            (string) ($this->dbConfig['charset'] ?? 'utf8mb4')
        );

        return new PDO(
            $dsn,
            (string) ($this->dbConfig['username'] ?? 'root'),
            (string) ($this->dbConfig['password'] ?? ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }

    private function createTargetPdo(): PDO
    {
        if ($this->dbConfigIsDefault()) {
            return Database::connection();
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            (string) ($this->dbConfig['host'] ?? '127.0.0.1'),
            (int) ($this->dbConfig['port'] ?? 3306),
            $this->databaseName(),
            (string) ($this->dbConfig['charset'] ?? 'utf8mb4')
        );

        return new PDO(
            $dsn,
            (string) ($this->dbConfig['username'] ?? 'root'),
            (string) ($this->dbConfig['password'] ?? ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }

    private function dbConfigIsDefault(): bool
    {
        return $this->databaseName() === (string) Config::get('database.database', 'simonev_bpjs')
            && (string) ($this->dbConfig['host'] ?? '') === (string) Config::get('database.host', '127.0.0.1')
            && (int) ($this->dbConfig['port'] ?? 0) === (int) Config::get('database.port', 3306)
            && (string) ($this->dbConfig['username'] ?? '') === (string) Config::get('database.username', 'root')
            && (string) ($this->dbConfig['password'] ?? '') === (string) Config::get('database.password', '');
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withLock(PDO $pdo, callable $callback): mixed
    {
        $stmt = $pdo->prepare('SELECT GET_LOCK(:lockName, :timeout)');
        $stmt->bindValue(':lockName', $this->lockName, PDO::PARAM_STR);
        $stmt->bindValue(':timeout', $this->lockTimeout, PDO::PARAM_INT);
        $stmt->execute();

        $acquired = (int) $stmt->fetchColumn();
        if ($acquired !== 1) {
            throw new RuntimeException(
                'Migrasi sedang dijalankan oleh proses lain (advisory lock aktif). Silakan tunggu sebentar dan coba lagi.'
            );
        }

        try {
            return $callback();
        } finally {
            try {
                $rel = $pdo->prepare('SELECT RELEASE_LOCK(:lockName)');
                $rel->execute(['lockName' => $this->lockName]);
            } catch (Throwable) {
                // Abaikan error saat melepaskan lock jika koneksi sudah tertutup
            }
        }
    }

    /**
     * @return array{
     *     batch: ?int,
     *     executed: array<int, array{version: string, batch: int, execution_ms: int}>,
     *     skipped_count: int,
     *     warnings: array<int, string>
     * }
     */
    private function runPendingMigrations(PDO $pdo): array
    {
        $files = $this->discoverMigrationFiles();
        $ranRows = $this->fetchRanMigrations($pdo);

        $warnings = [];
        $pending = [];

        foreach ($files as $version => $filePath) {
            if (isset($ranRows[$version])) {
                $currentChecksum = hash_file('sha256', $filePath);
                if ($currentChecksum !== false && $currentChecksum !== (string) $ranRows[$version]['checksum']) {
                    $warnings[] = sprintf(
                        'Peringatan integritas: checksum berkas "%s" berubah sejak terakhir dijalankan.',
                        $version
                    );
                }
                continue;
            }

            $pending[$version] = $filePath;
        }

        if ($pending === []) {
            return [
                'batch' => null,
                'executed' => [],
                'skipped_count' => count($files),
                'warnings' => $warnings,
            ];
        }

        $maxBatchStmt = $pdo->query('SELECT COALESCE(MAX(batch), 0) FROM `schema_migrations`');
        $nextBatch = (int) ($maxBatchStmt !== false ? $maxBatchStmt->fetchColumn() : 0) + 1;

        $insertStmt = $pdo->prepare(
            'INSERT INTO `schema_migrations` (`version`, `batch`, `checksum`, `execution_ms`) '
            . 'VALUES (:version, :batch, :checksum, :execution_ms)'
        );

        $executed = [];
        foreach ($pending as $version => $filePath) {
            $migration = $this->loadMigration($filePath);
            $checksum = hash_file('sha256', $filePath);
            if ($checksum === false) {
                throw new RuntimeException(sprintf('Gagal menghitung checksum SHA-256 untuk berkas "%s".', $filePath));
            }

            $startNs = hrtime(true);
            $migration->up($pdo);
            $executionMs = max(0, (int) round((hrtime(true) - $startNs) / 1_000_000));

            $insertStmt->execute([
                'version' => $version,
                'batch' => $nextBatch,
                'checksum' => $checksum,
                'execution_ms' => $executionMs,
            ]);

            $executed[] = [
                'version' => $version,
                'batch' => $nextBatch,
                'execution_ms' => $executionMs,
            ];
        }

        return [
            'batch' => $nextBatch,
            'executed' => $executed,
            'skipped_count' => count($files) - count($pending),
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<int, array{id: int, version: string, batch: int}> $targets
     * @return array<int, array{version: string, batch: int, execution_ms: int}>
     */
    private function executeRollbackTargets(PDO $pdo, array $targets): array
    {
        $files = $this->discoverMigrationFiles();
        $deleteStmt = $pdo->prepare('DELETE FROM `schema_migrations` WHERE `id` = :id');
        $rolledBack = [];

        foreach ($targets as $target) {
            $version = $target['version'];
            if (!isset($files[$version])) {
                throw new RuntimeException(sprintf(
                    'Berkas migrasi "%s.php" tidak ditemukan di %s sehingga rollback dihentikan.',
                    $version,
                    $this->migrationsPath
                ));
            }

            $migration = $this->loadMigration($files[$version]);

            $startNs = hrtime(true);
            $migration->down($pdo);
            $executionMs = max(0, (int) round((hrtime(true) - $startNs) / 1_000_000));

            $deleteStmt->execute(['id' => $target['id']]);

            $rolledBack[] = [
                'version' => $version,
                'batch' => $target['batch'],
                'execution_ms' => $executionMs,
            ];
        }

        return $rolledBack;
    }

    /**
     * @return array<int, array{id: int, version: string, batch: int}>
     */
    private function selectRollbackTargets(PDO $pdo, ?int $steps): array
    {
        if ($steps !== null) {
            $stmt = $pdo->prepare(
                'SELECT `id`, `version`, `batch` FROM `schema_migrations` ORDER BY `id` DESC LIMIT :limit'
            );
            $stmt->bindValue(':limit', $steps, PDO::PARAM_INT);
            $stmt->execute();
            return $this->normalizeTargetRows($stmt->fetchAll());
        }

        $maxStmt = $pdo->query('SELECT MAX(`batch`) FROM `schema_migrations`');
        $lastBatch = $maxStmt !== false ? $maxStmt->fetchColumn() : null;
        if ($lastBatch === null || $lastBatch === false) {
            return [];
        }

        $stmt = $pdo->prepare(
            'SELECT `id`, `version`, `batch` FROM `schema_migrations` WHERE `batch` = :batch ORDER BY `id` DESC'
        );
        $stmt->execute(['batch' => (int) $lastBatch]);

        return $this->normalizeTargetRows($stmt->fetchAll());
    }

    /**
     * @return array<int, array{id: int, version: string, batch: int}>
     */
    private function selectAllTargetsReversed(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT `id`, `version`, `batch` FROM `schema_migrations` ORDER BY `id` DESC');
        if ($stmt === false) {
            return [];
        }

        return $this->normalizeTargetRows($stmt->fetchAll());
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array{id: int, version: string, batch: int}>
     */
    private function normalizeTargetRows(array $rows): array
    {
        $targets = [];
        foreach ($rows as $row) {
            $targets[] = [
                'id' => (int) $row['id'],
                'version' => (string) $row['version'],
                'batch' => (int) $row['batch'],
            ];
        }

        return $targets;
    }

    /**
     * @return array<int, string>
     */
    private function dropAllTablesAndViews(PDO $pdo): array
    {
        $stmt = $pdo->query('SHOW FULL TABLES');
        if ($stmt === false) {
            return [];
        }

        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        if ($rows === []) {
            return [];
        }

        $dropped = [];
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($rows as $row) {
                $name = $this->sanitizeIdentifier((string) $row[0]);
                $type = strtoupper((string) ($row[1] ?? 'BASE TABLE'));
                if ($type === 'VIEW') {
                    $pdo->exec(sprintf('DROP VIEW IF EXISTS `%s`', $name));
                } else {
                    $pdo->exec(sprintf('DROP TABLE IF EXISTS `%s`', $name));
                }
                $dropped[] = $name;
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $dropped;
    }

    private function hasMigrationsTable(PDO $pdo): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
        );
        $stmt->execute(['table' => 'schema_migrations']);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fetchRanMigrations(PDO $pdo): array
    {
        $stmt = $pdo->query(
            'SELECT `id`, `version`, `batch`, `checksum`, `execution_ms`, `executed_at` '
            . 'FROM `schema_migrations` ORDER BY `id` ASC'
        );
        if ($stmt === false) {
            return [];
        }

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['version']] = $row;
        }

        return $map;
    }

    private function loadMigration(string $filePath): MigrationInterface
    {
        $instance = require $filePath;
        if (!$instance instanceof MigrationInterface) {
            throw new RuntimeException(sprintf(
                'Berkas migrasi "%s" harus mengembalikan instance Database\\MigrationInterface.',
                basename($filePath)
            ));
        }

        return $instance;
    }

    private function isUnknownDatabaseError(PDOException $e): bool
    {
        $message = strtolower($e->getMessage());
        $code = (string) $e->getCode();

        return $code === '1049'
            || str_contains($message, 'unknown database')
            || str_contains($message, '[1049]');
    }

    private function sanitizeDatabaseName(string $name): string
    {
        $trimmed = trim($name);
        if ($trimmed === '' || !preg_match('/^[A-Za-z0-9_]+$/', $trimmed)) {
            throw new InvalidArgumentException(sprintf(
                'Nama database "%s" tidak valid. Gunakan hanya huruf, angka, dan garis bawah (_).',
                $name
            ));
        }

        return $trimmed;
    }

    private function sanitizeIdentifier(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
            throw new InvalidArgumentException(sprintf('Identifier SQL tidak valid: %s', $identifier));
        }

        return $identifier;
    }

    private function findMysqldumpBinary(): ?string
    {
        foreach (['/usr/bin/mysqldump', '/usr/local/bin/mysqldump'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        if (function_exists('shell_exec')) {
            $which = PHP_OS_FAMILY === 'Windows' ? 'where mysqldump 2>NUL' : 'command -v mysqldump 2>/dev/null';
            $output = @shell_exec($which);
            if (is_string($output)) {
                $firstLine = trim(strtok($output, "\r\n") ?: '');
                if ($firstLine !== '' && is_file($firstLine)) {
                    return $firstLine;
                }
            }
        }

        return null;
    }
}
