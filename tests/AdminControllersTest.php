<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\Setting;
use App\Models\User;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;

final class AdminControllersTest extends TestCase
{
    private string $basePath;
    private string $testDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        Database::setConnection(null);

        $this->basePath = dirname(__DIR__);
        if (is_file($this->basePath . '/.env')) {
            Dotenv::createImmutable($this->basePath)->safeLoad();
        }
        Config::reload($this->basePath . '/config');

        $this->testDbName = 'simonev_bpjs_adm_' . bin2hex(random_bytes(3));
        $this->dbConfig = [
            'host' => (string) Config::get('database.host', '127.0.0.1'),
            'port' => (int) Config::get('database.port', 3306),
            'database' => $this->testDbName,
            'username' => (string) Config::get('database.username', 'root'),
            'password' => (string) Config::get('database.password', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ];

        Config::set('database.host', $this->dbConfig['host']);
        Config::set('database.port', $this->dbConfig['port']);
        Config::set('database.database', $this->testDbName);
        Config::set('database.username', $this->dbConfig['username']);
        Config::set('database.password', $this->dbConfig['password']);

        $runner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'local',
            dbConfig: $this->dbConfig,
            cachePath: sys_get_temp_dir() . '/simonev_adm_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_adm_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $userModel = new User();
        $adminId = $userModel->create([
            'username' => 'admin_ctrl',
            'nama' => 'Admin Controller',
            'password_hash' => password_hash('AdminPass123!', PASSWORD_DEFAULT),
            'divisi' => 'admin',
            'aktif' => 1,
        ]);

        $_SESSION['user_id'] = $adminId;
        $_SESSION['username'] = 'admin_ctrl';
        $_SESSION['nama'] = 'Admin Controller';
        $_SESSION['divisi'] = 'admin';
        $_SESSION['divisi_key'] = 'admin';
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Database::setConnection(null);

        try {
            $serverPdo = Database::connectServer();
            $serverPdo->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $this->testDbName));
        } catch (\Throwable) {
        }

        parent::tearDown();
    }

    public function testSettingControllerGetSaveReloadAndReset(): void
    {
        $app = $this->makeApp();

        $getPage = $app->handle($this->makeRequest('GET', '/pengaturan'));
        self::assertSame(200, $getPage->status());
        self::assertStringContainsString('Pengaturan Aplikasi', $getPage->content());

        $token = Csrf::token();
        $saveRes = $app->handle($this->makeRequest('POST', '/pengaturan', post: [
            '_csrf' => $token,
            'aksi' => 'simpan',
            'umk' => '4.600.000',
            'batas_atas' => '13.000.000',
            'tarif' => '5,25',
            'judul_1' => 'JUDUL BARU 1',
            'judul_2' => 'JUDUL BARU 2',
            'judul_3' => 'JUDUL BARU 3',
            'kota_ttd' => 'Maros',
            'pejabat_bpjs' => 'Pejabat Baru',
            'jabatan_1' => 'KEPALA',
            'jabatan_2' => 'CABANG',
        ]));
        self::assertSame(302, $saveRes->status());

        $reloadPage = $app->handle($this->makeRequest('GET', '/pengaturan'));
        self::assertSame(200, $reloadPage->status());
        self::assertStringContainsString('4.600.000', $reloadPage->content());
        self::assertStringContainsString('5,25', $reloadPage->content());
        self::assertStringContainsString('Pejabat Baru', $reloadPage->content());

        $resetRes = $app->handle($this->makeRequest('POST', '/pengaturan', post: [
            '_csrf' => $token,
            'aksi' => 'bawaan',
        ]));
        self::assertSame(302, $resetRes->status());
        self::assertSame(Setting::DEFAULTS['umk'], (new Setting())->get('umk'));
    }

    public function testUserControllerCreateUpdateToggleResetAndDelete(): void
    {
        $app = $this->makeApp();
        $token = Csrf::token();

        $indexRes = $app->handle($this->makeRequest('GET', '/pengguna'));
        self::assertSame(200, $indexRes->status());

        // Tambah user pkp
        $createRes = $app->handle($this->makeRequest('POST', '/pengguna', post: [
            '_csrf' => $token,
            'username' => 'staf_baru',
            'nama' => 'Staf Baru',
            'divisi' => 'pkp',
            'password' => 'PassBaru123!',
        ]));
        self::assertSame(302, $createRes->status());

        $userModel = new User();
        $created = $userModel->findByUsername('staf_baru');
        self::assertNotNull($created);
        $uid = (int) $created['id'];

        // Update user ke kepesertaan
        $updRes = $app->handle($this->makeRequest('POST', "/pengguna/$uid/update", post: [
            '_csrf' => $token,
            'nama' => 'Staf Kepesertaan Baru',
            'divisi' => 'kepesertaan',
            'id_petugas' => 'PTG-99',
            'unit_kerja' => 'KC Makassar',
        ]));
        self::assertSame(302, $updRes->status());
        $afterUpd = $userModel->findById($uid);
        self::assertSame('kepesertaan', $afterUpd['divisi'] ?? null);
        self::assertSame('PTG-99', $afterUpd['id_petugas'] ?? null);

        // Toggle aktif -> 0
        $toggleRes = $app->handle($this->makeRequest('POST', "/pengguna/$uid/toggle", post: ['_csrf' => $token]));
        self::assertSame(302, $toggleRes->status());
        self::assertSame(0, (int) ($userModel->findById($uid)['aktif'] ?? -1));

        // Reset password
        $resetPwRes = $app->handle($this->makeRequest('POST', "/pengguna/$uid/reset-password", post: [
            '_csrf' => $token,
            'password' => 'ResetPass789!',
        ]));
        self::assertSame(302, $resetPwRes->status());
        self::assertTrue(password_verify('ResetPass789!', (string) ($userModel->findById($uid)['password_hash'] ?? '')));

        // Delete
        $delRes = $app->handle($this->makeRequest('POST', "/pengguna/$uid/delete", post: ['_csrf' => $token]));
        self::assertSame(302, $delRes->status());
        self::assertNull($userModel->findById($uid));
    }

    private function makeApp(): Application
    {
        $app = new Application($this->basePath);
        Config::set('database.host', $this->dbConfig['host']);
        Config::set('database.port', $this->dbConfig['port']);
        Config::set('database.database', $this->testDbName);
        Config::set('database.username', $this->dbConfig['username']);
        Config::set('database.password', $this->dbConfig['password']);
        Database::setConnection($this->pdo);

        return $app;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     */
    private function makeRequest(string $method, string $path, array $query = [], array $post = []): Request
    {
        return new Request(
            method: strtoupper($method),
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: [],
            server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit'],
            rawBody: null
        );
    }
}
