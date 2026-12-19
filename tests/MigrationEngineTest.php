<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use Database\AutoMigrator;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigrationEngineTest extends TestCase
{
    private string $basePath;
    private string $tmpDir;
    private string $testDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basePath = dirname(__DIR__);
        if (is_file($this->basePath . '/.env')) {
            Dotenv::createImmutable($this->basePath)->safeLoad();
        }
        Config::reload($this->basePath . '/config');

        $this->tmpDir = sys_get_temp_dir() . '/simonev_migrator_test_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir . '/migrations', 0775, true);
        mkdir($this->tmpDir . '/seeders', 0775, true);
        mkdir($this->tmpDir . '/framework', 0775, true);
        mkdir($this->tmpDir . '/backups', 0775, true);

        $this->testDbName = 'simonev_bpjs_unit_' . bin2hex(random_bytes(3));
        $this->dbConfig = [
            'host' => (string) Config::get('database.host', '127.0.0.1'),
            'port' => (int) Config::get('database.port', 3306),
            'database' => $this->testDbName,
            'username' => (string) Config::get('database.username', 'root'),
            'password' => (string) Config::get('database.password', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ];
    }

    protected function tearDown(): void
    {
        try {
            $serverPdo = $this->connectServer();
            $serverPdo->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $this->testDbName));
        } catch (\Throwable) {
            // Abaikan jika server tidak tersedia
        }

        $this->removeDirectory($this->tmpDir);
        parent::tearDown();
    }

    public function testProductionGuardsRejectDestructiveOperationsWithoutForce(): void
    {
        $runner = new MigrationRunner(
            migrationsPath: $this->tmpDir . '/migrations',
            environment: 'production',
            dbConfig: $this->dbConfig,
            cachePath: $this->tmpDir . '/framework/migrations.cache',
            backupDir: $this->tmpDir . '/backups',
        );

        foreach (['rollback', 'reset', 'fresh'] as $op) {
            try {
                match ($op) {
                    'rollback' => $runner->rollback(),
                    'reset' => $runner->reset(),
                    'fresh' => $runner->fresh(),
                };
                self::fail("Operasi {$op} seharusnya ditolak di production.");
            } catch (RuntimeException $e) {
                self::assertStringContainsString('APP_ENV=production', $e->getMessage());
            }
        }

        $seederRunner = new SeederRunner($this->tmpDir . '/seeders', 'production');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_ENV=production');
        $seederRunner->run('DemoSeeder');
    }

    public function testAutoMigratorIgnoresNonLocalAndDisabledFlags(): void
    {
        $prodResult = AutoMigrator::boot($this->basePath, null, 'production', true);
        self::assertFalse($prodResult['ran']);
        self::assertSame('ignored_non_local_env', $prodResult['reason']);

        $disabledResult = AutoMigrator::boot($this->basePath, null, 'local', false);
        self::assertFalse($disabledResult['ran']);
        self::assertSame('disabled', $disabledResult['reason']);
    }

    public function testFullMysqlLifecycleAutoCreateMigrateStatusChecksumRollbackResetFresh(): void
    {
        $this->writeSampleMigration(
            '2026_01_01_000001_create_alpha.php',
            'CREATE TABLE IF NOT EXISTS `alpha_items` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `name` VARCHAR(50) NOT NULL) ENGINE=InnoDB',
            'DROP TABLE IF EXISTS `alpha_items`'
        );

        $runner = new MigrationRunner(
            migrationsPath: $this->tmpDir . '/migrations',
            environment: 'local',
            dbConfig: $this->dbConfig,
            cachePath: $this->tmpDir . '/framework/migrations.cache',
            backupDir: $this->tmpDir . '/backups',
            lockName: 'simonev_test_lock_' . $this->testDbName,
            lockTimeout: 2,
        );

        // 1. Status sebelum database dibuat
        $initialStatus = $runner->status();
        self::assertFalse($initialStatus['database_exists']);
        self::assertCount(1, $initialStatus['items']);
        self::assertSame('Pending', $initialStatus['items'][0]['status']);

        // 2. Migrate pertama: auto-create DB + schema_migrations + batch #1
        $firstRun = $runner->migrate();
        self::assertTrue($firstRun['database_created']);
        self::assertSame(1, $firstRun['batch']);
        self::assertCount(1, $firstRun['executed']);
        self::assertTrue($runner->isCacheCurrent());

        // 3. Migrate ulang (idempoten): tidak ada yang dijalankan
        $secondRun = $runner->migrate();
        self::assertFalse($secondRun['database_created']);
        self::assertNull($secondRun['batch']);
        self::assertCount(0, $secondRun['executed']);

        // 4. Tambah migrasi ke-2 -> batch #2
        $this->writeSampleMigration(
            '2026_01_01_000002_create_beta.php',
            'CREATE TABLE IF NOT EXISTS `beta_items` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `code` VARCHAR(30) NOT NULL) ENGINE=InnoDB',
            'DROP TABLE IF EXISTS `beta_items`'
        );
        self::assertFalse($runner->isCacheCurrent());

        $thirdRun = $runner->migrate();
        self::assertSame(2, $thirdRun['batch']);
        self::assertCount(1, $thirdRun['executed']);

        // 5. Deteksi perubahan checksum pada berkas yang sudah jalan
        file_put_contents(
            $this->tmpDir . '/migrations/2026_01_01_000001_create_alpha.php',
            file_get_contents($this->tmpDir . '/migrations/2026_01_01_000001_create_alpha.php') . "\n// edited\n"
        );
        $statusAfterEdit = $runner->status();
        self::assertTrue($statusAfterEdit['items'][0]['checksum_mismatch']);
        self::assertFalse($statusAfterEdit['items'][1]['checksum_mismatch']);

        // 6. Rollback batch terakhir (batch #2 -> beta_items terhapus, alpha_items tetap ada)
        $rbBatch = $runner->rollback();
        self::assertCount(1, $rbBatch['rolled_back']);
        self::assertSame('2026_01_01_000002_create_beta', $rbBatch['rolled_back'][0]['version']);

        $pdo = $this->connectTarget();
        self::assertFalse($this->tableExists($pdo, 'beta_items'));
        self::assertTrue($this->tableExists($pdo, 'alpha_items'));

        // 7. Jalankan lagi & uji reset()
        $runner->migrate();
        self::assertTrue($this->tableExists($pdo, 'beta_items'));
        $resetResult = $runner->reset();
        self::assertCount(2, $resetResult['rolled_back']);
        self::assertFalse($this->tableExists($pdo, 'alpha_items'));
        self::assertFalse($this->tableExists($pdo, 'beta_items'));

        // 8. Uji fresh() dengan tabel liar tambahan
        $pdo->exec('CREATE TABLE `stray_table` (`id` INT PRIMARY KEY)');
        $freshResult = $runner->fresh();
        self::assertContains('stray_table', $freshResult['dropped_tables']);
        self::assertCount(2, $freshResult['executed']);
        self::assertFalse($this->tableExists($pdo, 'stray_table'));
        self::assertTrue($this->tableExists($pdo, 'alpha_items'));
        self::assertTrue($this->tableExists($pdo, 'beta_items'));
    }

    public function testAdvisoryLockPreventsConcurrentMigrations(): void
    {
        $serverPdo = $this->connectServer();
        $serverPdo->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $this->testDbName
        ));

        $lockName = 'simonev_lock_test_' . $this->testDbName;
        $lockerPdo = $this->connectTarget();
        $stmt = $lockerPdo->prepare('SELECT GET_LOCK(:name, 1)');
        $stmt->execute(['name' => $lockName]);
        self::assertSame(1, (int) $stmt->fetchColumn());

        try {
            $runner = new MigrationRunner(
                migrationsPath: $this->tmpDir . '/migrations',
                environment: 'local',
                dbConfig: $this->dbConfig,
                lockName: $lockName,
                lockTimeout: 0,
            );

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('advisory lock aktif');
            $runner->migrate();
        } finally {
            $rel = $lockerPdo->prepare('SELECT RELEASE_LOCK(:name)');
            $rel->execute(['name' => $lockName]);
        }
    }

    public function testSeederRunnerExecutesValidSeederIdempotently(): void
    {
        $serverPdo = $this->connectServer();
        $serverPdo->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $this->testDbName
        ));
        $pdo = $this->connectTarget();
        $pdo->exec('CREATE TABLE `sample_cfg` (`kunci` VARCHAR(50) PRIMARY KEY, `nilai` VARCHAR(50) NOT NULL) ENGINE=InnoDB');

        $seederCode = <<<'PHP'
<?php
declare(strict_types=1);
namespace Database\Seeders;

use Database\SeederInterface;
use PDO;

final class TempSampleSeeder implements SeederInterface
{
    public function run(PDO $pdo): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO `sample_cfg` (`kunci`, `nilai`) VALUES (:k, :v) '
            . 'ON DUPLICATE KEY UPDATE `nilai` = VALUES(`nilai`)'
        );
        $stmt->execute(['k' => 'umk', 'v' => '3800000']);
    }
}
PHP;
        file_put_contents($this->tmpDir . '/seeders/TempSampleSeeder.php', $seederCode);

        $seederRunner = new SeederRunner($this->tmpDir . '/seeders', 'production', $pdo);
        $res1 = $seederRunner->run('TempSampleSeeder');
        $res2 = $seederRunner->run('TempSampleSeeder');

        self::assertSame('TempSampleSeeder', $res1['short_name']);
        self::assertSame('TempSampleSeeder', $res2['short_name']);
        self::assertSame('3800000', $pdo->query("SELECT `nilai` FROM `sample_cfg` WHERE `kunci` = 'umk'")->fetchColumn());
    }

    public function testAutoMigratorCacheMissThenCacheHit(): void
    {
        mkdir($this->tmpDir . '/database/migrations', 0775, true);
        mkdir($this->tmpDir . '/database/seeders', 0775, true);
        mkdir($this->tmpDir . '/storage/framework', 0775, true);
        mkdir($this->tmpDir . '/storage/backups', 0775, true);

        $code = <<<'PHP'
<?php
declare(strict_types=1);
use Database\AbstractMigration;

return new class extends AbstractMigration {
    public function up(PDO $pdo): void
    {
        $this->exec($pdo, 'CREATE TABLE IF NOT EXISTS `auto_probe` (`id` INT PRIMARY KEY) ENGINE=InnoDB');
    }
    public function down(PDO $pdo): void
    {
        $this->exec($pdo, 'DROP TABLE IF EXISTS `auto_probe`');
    }
};
PHP;
        file_put_contents($this->tmpDir . '/database/migrations/2026_01_01_000001_auto_probe.php', $code);

        $serverPdo = $this->connectServer();
        $serverPdo->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $this->testDbName
        ));
        $pdo = $this->connectTarget();

        Config::set('database.database', $this->testDbName);

        $first = AutoMigrator::boot($this->tmpDir, $pdo, 'local', true);
        self::assertTrue($first['ran']);
        self::assertSame('migrated', $first['reason']);
        self::assertSame(1, $first['executed_count']);
        self::assertTrue($this->tableExists($pdo, 'auto_probe'));

        $second = AutoMigrator::boot($this->tmpDir, $pdo, 'local', true);
        self::assertFalse($second['ran']);
        self::assertSame('cache_hit', $second['reason']);
        self::assertSame(0, $second['executed_count']);
    }

    public function testMakeAdminCliCreatesAdminAccountAndValidatesInput(): void
    {
        $serverPdo = $this->connectServer();
        $serverPdo->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $this->testDbName
        ));
        $pdo = $this->connectTarget();
        $pdo->exec(<<<'SQL'
            CREATE TABLE `users` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `username` VARCHAR(40) NOT NULL UNIQUE,
                `nama` VARCHAR(100) NOT NULL,
                `password_hash` VARCHAR(255) NOT NULL,
                `divisi` ENUM('admin','pkp','kepesertaan','yanfaskes') NOT NULL,
                `aktif` TINYINT(1) NOT NULL DEFAULT 1
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $env = array_merge($_ENV, [
            'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            'DB_NAME' => $this->testDbName,
        ]);

        $cmd = [
            PHP_BINARY,
            $this->basePath . '/bin/console',
            'make:admin',
            '--username=admin_uji',
            '--nama=Admin Pengujian',
            '--password=PasswordAman123',
        ];

        $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->basePath, $env);
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(0, $exitCode, 'Stderr: ' . $stderr);
        self::assertIsString($stdout);
        self::assertStringContainsString('Akun admin berhasil dibuat!', $stdout);

        $row = $pdo->query("SELECT `username`, `nama`, `password_hash`, `divisi`, `aktif` FROM `users` WHERE `username` = 'admin_uji'")->fetch();
        self::assertIsArray($row);
        self::assertSame('Admin Pengujian', $row['nama']);
        self::assertSame('admin', $row['divisi']);
        self::assertSame(1, (int) $row['aktif']);
        self::assertTrue(password_verify('PasswordAman123', (string) $row['password_hash']));
    }

    private function writeSampleMigration(string $filename, string $upSql, string $downSql): void
    {
        $code = sprintf(<<<'PHP'
<?php

declare(strict_types=1);

use Database\AbstractMigration;

return new class extends AbstractMigration {
    public function up(PDO $pdo): void
    {
        $this->exec($pdo, %s);
    }

    public function down(PDO $pdo): void
    {
        $this->exec($pdo, %s);
    }
};
PHP, var_export($upSql, true), var_export($downSql, true));

        file_put_contents($this->tmpDir . '/migrations/' . $filename, $code);
    }

    private function connectServer(): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $this->dbConfig['host'], $this->dbConfig['port']);
        return new PDO($dsn, $this->dbConfig['username'], $this->dbConfig['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    private function connectTarget(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $this->dbConfig['host'],
            $this->dbConfig['port'],
            $this->testDbName
        );
        return new PDO($dsn, $this->dbConfig['username'], $this->dbConfig['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
        );
        $stmt->execute(['t' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
