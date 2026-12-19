<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use PDO;
use Throwable;

/**
 * Pemeriksaan kesiapan lingkungan (PHP, ekstensi, .env, izin folder storage,
 * serta koneksi server MySQL/MariaDB) untuk CLI preflight dan halaman /setup.
 */
final class PreflightService
{
    private const MIN_PHP_VERSION = '8.1.0';

    /** @var array<int, string> */
    private const REQUIRED_EXTENSIONS = [
        'pdo',
        'pdo_mysql',
        'mbstring',
        'fileinfo',
        'zip',
        'json',
    ];

    /** @var array<int, string> */
    private const WRITABLE_DIRS = [
        'storage/logs',
        'storage/uploads',
        'storage/uploads/berkas',
        'storage/uploads/penunjang',
        'storage/framework',
        'storage/backups',
    ];

    public function __construct(
        private readonly string $basePath,
    ) {
    }

    /**
     * @return array{
     *     ok: bool,
     *     checks: array<int, array{key: string, label: string, status: string, detail: string}>
     * }
     */
    public function run(): array
    {
        $checks = [];
        $hasFailure = false;

        // 1. Versi PHP
        $phpOk = version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '>=');
        if (!$phpOk) {
            $hasFailure = true;
        }
        $checks[] = [
            'key' => 'php_version',
            'label' => 'Versi PHP (>= ' . self::MIN_PHP_VERSION . ')',
            'status' => $phpOk ? 'ok' : 'fail',
            'detail' => 'Terpasang PHP ' . PHP_VERSION,
        ];

        // 2. Ekstensi PHP wajib
        $missingExt = [];
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            if (!extension_loaded($ext)) {
                $missingExt[] = $ext;
            }
        }
        $extOk = $missingExt === [];
        if (!$extOk) {
            $hasFailure = true;
        }
        $checks[] = [
            'key' => 'php_extensions',
            'label' => 'Ekstensi PHP Wajib (' . implode(', ', self::REQUIRED_EXTENSIONS) . ')',
            'status' => $extOk ? 'ok' : 'fail',
            'detail' => $extOk
                ? 'Semua ekstensi aktif'
                : 'Ekstensi belum aktif di php.ini: ' . implode(', ', $missingExt),
        ];

        // 3. Berkas .env
        $envFile = rtrim($this->basePath, '/') . '/.env';
        $envExists = is_file($envFile);
        $checks[] = [
            'key' => 'env_file',
            'label' => 'Berkas Konfigurasi .env',
            'status' => $envExists ? 'ok' : 'warn',
            'detail' => $envExists
                ? 'Ditemukan (.env aktif)'
                : 'Berkas .env belum ada. Salin .env.example menjadi .env lalu sesuaikan kredensial DB.',
        ];

        // 4. Kunci SETUP_KEY
        $setupKey = (string) Config::get('app.setup_key', '');
        $setupKeyValid = strlen(trim($setupKey)) >= 8;
        $checks[] = [
            'key' => 'setup_key',
            'label' => 'Kunci Setup Awal (SETUP_KEY)',
            'status' => $setupKeyValid ? 'ok' : 'warn',
            'detail' => $setupKeyValid
                ? 'Terisi (' . strlen(trim($setupKey)) . ' karakter)'
                : 'Belum diisi atau kurang dari 8 karakter (halaman /setup web akan terkunci sampai diisi).',
        ];

        // 5. Folder storage writable
        $unwritable = [];
        foreach (self::WRITABLE_DIRS as $relDir) {
            $fullDir = rtrim($this->basePath, '/') . '/' . $relDir;
            if (!is_dir($fullDir) && !@mkdir($fullDir, 0775, true)) {
                $unwritable[] = $relDir . ' (gagal dibuat)';
                continue;
            }
            if (!is_writable($fullDir)) {
                $unwritable[] = $relDir . ' (tidak writable)';
            }
        }
        $storageOk = $unwritable === [];
        if (!$storageOk) {
            $hasFailure = true;
        }
        $checks[] = [
            'key' => 'storage_writable',
            'label' => 'Izin Tulis Direktori storage/',
            'status' => $storageOk ? 'ok' : 'fail',
            'detail' => $storageOk
                ? 'Seluruh subfolder storage/ siap ditulisi'
                : 'Bermasalah pada: ' . implode(', ', $unwritable),
        ];

        // 6. Koneksi server MySQL/MariaDB & status database target
        $dbHost = (string) Config::get('database.host', '127.0.0.1');
        $dbPort = (int) Config::get('database.port', 3306);
        $dbName = (string) Config::get('database.database', 'simonev_bpjs');
        $env = strtolower((string) Config::get('app.env', 'production'));

        try {
            $serverPdo = Database::connectServer();
            $version = (string) $serverPdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            $checks[] = [
                'key' => 'mysql_server',
                'label' => sprintf('Koneksi Server MySQL/MariaDB (%s:%d)', $dbHost, $dbPort),
                'status' => 'ok',
                'detail' => 'Terhubung (versi server: ' . $version . ')',
            ];

            $stmt = $serverPdo->prepare(
                'SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :db'
            );
            $stmt->execute(['db' => $dbName]);
            $dbExists = (int) $stmt->fetchColumn() > 0;

            if ($dbExists) {
                $checks[] = [
                    'key' => 'target_database',
                    'label' => sprintf('Database Target "%s"', $dbName),
                    'status' => 'ok',
                    'detail' => 'Database sudah tersedia',
                ];
            } elseif ($env === 'local') {
                $checks[] = [
                    'key' => 'target_database',
                    'label' => sprintf('Database Target "%s"', $dbName),
                    'status' => 'warn',
                    'detail' => 'Belum ada, akan dibuat otomatis saat menjalankan "php bin/console migrate" (APP_ENV=local).',
                ];
            } else {
                $hasFailure = true;
                $checks[] = [
                    'key' => 'target_database',
                    'label' => sprintf('Database Target "%s"', $dbName),
                    'status' => 'fail',
                    'detail' => 'Database belum ada dan APP_ENV bukan "local". Buat database secara manual terlebih dahulu.',
                ];
            }
        } catch (Throwable $e) {
            $hasFailure = true;
            $checks[] = [
                'key' => 'mysql_server',
                'label' => sprintf('Koneksi Server MySQL/MariaDB (%s:%d)', $dbHost, $dbPort),
                'status' => 'fail',
                'detail' => 'Gagal terhubung: ' . $e->getMessage(),
            ];
        }

        return [
            'ok' => !$hasFailure,
            'checks' => $checks,
        ];
    }
}
