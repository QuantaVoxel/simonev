<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Core\Database;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProjectMigrationsAndSeedersTest extends TestCase
{
    private string $basePath;
    private string $targetDb;
    /** @var array<string, mixed> */
    private array $dbConfig;

    /** @var array<int, string> */
    private const EXPECTED_TABLES = [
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

    protected function setUp(): void
    {
        parent::setUp();

        Database::setConnection(null);
        $this->basePath = dirname(__DIR__);
        if (is_file($this->basePath . '/.env')) {
            Dotenv::createImmutable($this->basePath)->safeLoad();
        }
        Config::reload($this->basePath . '/config');

        $envDb = (string) Config::get('database.database', 'simonev_bpjs_test');
        $this->targetDb = str_ends_with($envDb, '_test') ? $envDb : 'simonev_bpjs_test';

        $this->dbConfig = [
            'host' => (string) Config::get('database.host', '127.0.0.1'),
            'port' => (int) Config::get('database.port', 3306),
            'database' => $this->targetDb,
            'username' => (string) Config::get('database.username', 'root'),
            'password' => (string) Config::get('database.password', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ];
    }

    protected function tearDown(): void
    {
        Database::setConnection(null);
        parent::tearDown();
    }

    public function testProjectMigrationsCoreSeederDemoSeederRollbackResetFreshAgainstTestDb(): void
    {
        $runner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'local',
            dbConfig: $this->dbConfig,
            cachePath: $this->basePath . '/storage/framework/migrations.cache',
            backupDir: sys_get_temp_dir() . '/simonev_proj_bak_' . bin2hex(random_bytes(3)),
        );

        // 1. Fresh pada simonev_bpjs_test -> seluruh 23 tabel tercipta
        $freshRes = $runner->fresh();
        self::assertCount(5, $freshRes['executed']);

        $pdo = $this->connectTarget();
        $tables = $this->listTables($pdo);
        self::assertCount(23, $tables);
        foreach (self::EXPECTED_TABLES as $expected) {
            self::assertContains($expected, $tables);
        }

        // 2. CoreSeeder dijalankan 2x (idempoten) tanpa membuat user admin hardcoded
        $seederRunner = new SeederRunner($this->basePath . '/database/seeders', 'local', $pdo);
        $seederRunner->run('CoreSeeder');
        $seederRunner->run('CoreSeeder');

        self::assertSame(10, (int) $pdo->query('SELECT COUNT(*) FROM pengaturan')->fetchColumn());
        self::assertSame(114, (int) $pdo->query('SELECT COUNT(*) FROM rk_fkrtl_item')->fetchColumn());
        self::assertSame(90, (int) $pdo->query('SELECT COUNT(*) FROM rk_item')->fetchColumn());
        self::assertSame(3, (int) $pdo->query('SELECT COUNT(*) FROM message_templates')->fetchColumn());
        self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());

        // 3. DemoSeeder dijalankan 2x (idempoten)
        $seederRunner->run('DemoSeeder');
        $officerCount1 = (int) $pdo->query('SELECT COUNT(*) FROM officers')->fetchColumn();
        $buCount1 = (int) $pdo->query('SELECT COUNT(*) FROM master_badan_usaha')->fetchColumn();
        $faskesCount1 = (int) $pdo->query('SELECT COUNT(*) FROM rk_faskes')->fetchColumn();
        self::assertGreaterThan(0, $officerCount1);
        self::assertGreaterThan(0, $buCount1);
        self::assertGreaterThan(0, $faskesCount1);

        $seederRunner->run('DemoSeeder');
        self::assertSame($officerCount1, (int) $pdo->query('SELECT COUNT(*) FROM officers')->fetchColumn());
        self::assertSame($buCount1, (int) $pdo->query('SELECT COUNT(*) FROM master_badan_usaha')->fetchColumn());
        self::assertSame($faskesCount1, (int) $pdo->query('SELECT COUNT(*) FROM rk_faskes')->fetchColumn());

        // 4. Rollback --steps=1 (melalui CLI bin/console) membatalkan 1 migrasi terakhir (penunjang)
        $rbOutput = $this->runConsole(['migrate:rollback', '--steps=1', '--no-backup']);
        self::assertSame(0, $rbOutput['code'], $rbOutput['stderr']);
        self::assertStringContainsString('2026_01_01_000005_create_yanfaskes_penunjang_tables', $rbOutput['stdout']);

        $tablesAfterRb = $this->listTables($pdo);
        self::assertNotContains('rk_penunjang', $tablesAfterRb);
        self::assertNotContains('rk_penunjang_nilai', $tablesAfterRb);
        self::assertNotContains('rk_penunjang_berkas', $tablesAfterRb);
        self::assertContains('rk_faskes', $tablesAfterRb);

        // 5. Migrate ulang mengembalikan tabel penunjang
        $migRes = $runner->migrate();
        self::assertCount(1, $migRes['executed']);
        self::assertContains('rk_penunjang', $this->listTables($pdo));

        // 6. Penolakan rollback saat APP_ENV=production
        $prodRunner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'production',
            dbConfig: $this->dbConfig,
        );
        try {
            $prodRunner->rollback(1);
            self::fail('Rollback seharusnya ditolak saat APP_ENV=production.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('APP_ENV=production', $e->getMessage());
        }

        $prodCli = $this->runConsole(['migrate:rollback', '--steps=1'], ['APP_ENV' => 'production']);
        self::assertNotSame(0, $prodCli['code']);
        self::assertStringContainsString('APP_ENV=production', $prodCli['stdout'] . $prodCli['stderr']);

        // 7. Reset menghapus semua tabel aplikasi
        $resetRes = $runner->reset();
        self::assertCount(5, $resetRes['rolled_back']);
        $tablesAfterReset = $this->listTables($pdo);
        self::assertNotContains('users', $tablesAfterReset);
        self::assertNotContains('rk_faskes', $tablesAfterReset);

        // 8. Kembalikan simonev_bpjs_test ke kondisi rapi (fresh + CoreSeeder + DemoSeeder)
        $runner->fresh();
        $seederRunner->run('CoreSeeder');
        $seederRunner->run('DemoSeeder');
        self::assertCount(23, $this->listTables($pdo));
    }

    private function connectTarget(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $this->dbConfig['host'],
            $this->dbConfig['port'],
            $this->targetDb
        );

        return new PDO($dsn, $this->dbConfig['username'], $this->dbConfig['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    /** @return array<int, string> */
    private function listTables(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME'
        )->fetchAll(PDO::FETCH_COLUMN);

        return array_map(static fn (mixed $v): string => (string) $v, $rows ?: []);
    }

    /**
     * @param array<int, string> $args
     * @param array<string, string> $extraEnv
     * @return array{code: int, stdout: string, stderr: string}
     */
    private function runConsole(array $args, array $extraEnv = []): array
    {
        $env = array_merge($_ENV, [
            'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            'DB_NAME' => $this->targetDb,
        ], $extraEnv);

        $cmd = array_merge([PHP_BINARY, $this->basePath . '/bin/console'], $args);
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->basePath, $env);
        self::assertIsResource($proc);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
    }
}
