<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Middleware\SessionValidatorMiddleware;
use App\Models\User;
use App\Services\AuthService;
use Database\MigrationRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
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

        $this->testDbName = 'simonev_bpjs_authsvc_' . bin2hex(random_bytes(3));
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
        Config::set('app.setup_key', 'BpjsSetupKey2026!');

        $runner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'local',
            dbConfig: $this->dbConfig,
            cachePath: sys_get_temp_dir() . '/simonev_authsvc_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_authsvc_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);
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

    public function testAuthServicePasswordHashingLoginDivisionMismatchAndTenMinuteLockout(): void
    {
        $userModel = new User();
        $session = new Session();
        $auth = new AuthService($userModel, $session);

        // Hash password saat pendaftaran admin pertama
        $setupResult = $auth->registerFirstAdmin(
            'BpjsSetupKey2026!',
            'admin_test',
            'Admin Uji',
            'Rahasia123!',
            'Rahasia123!'
        );
        self::assertTrue($setupResult['ok']);

        $adminRow = $userModel->findByUsername('admin_test');
        self::assertNotNull($adminRow);
        self::assertNotSame('Rahasia123!', $adminRow['password_hash']);
        self::assertTrue(password_verify('Rahasia123!', (string) $adminRow['password_hash']));

        // Buat akun divisi yanfaskes
        $yanId = $userModel->create([
            'username' => 'yan_test',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('YanPass123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);

        // Divisi kosong / tidak valid ditolak
        $noDiv = $auth->attemptLogin('yan_test', 'YanPass123!', '', '127.0.0.1', 'PHPUnit');
        self::assertFalse($noDiv['ok']);
        self::assertSame('invalid_division', $noDiv['code'] ?? null);

        // Kredensial kosong ditolak tanpa menyentuh hitungan gagal
        $empty = $auth->attemptLogin('yan_test', '', 'yanfaskes', '127.0.0.1', 'PHPUnit');
        self::assertFalse($empty['ok']);
        self::assertSame('empty_credentials', $empty['code'] ?? null);

        // Username tidak dikenal -> pesan generik
        $unknown = $auth->attemptLogin('tidak_ada', 'YanPass123!', 'yanfaskes', '127.0.0.1', 'PHPUnit');
        self::assertFalse($unknown['ok']);
        self::assertSame('invalid_credentials', $unknown['code'] ?? null);
        self::assertArrayNotHasKey('user_id', $_SESSION);

        // Salah role / divisi ditolak
        $wrongRole = $auth->attemptLogin('yan_test', 'YanPass123!', 'pkp', '127.0.0.1', 'PHPUnit');
        self::assertFalse($wrongRole['ok']);
        self::assertSame('division_mismatch', $wrongRole['code'] ?? null);

        // 4 kali password salah tidak mengunci, percobaan ke-5 mengunci 10 menit (600 detik)
        for ($i = 1; $i <= 4; $i++) {
            $fail = $auth->attemptLogin('yan_test', 'SalahPass', 'yanfaskes', '127.0.0.1', 'PHPUnit');
            self::assertFalse($fail['ok']);
            self::assertSame('invalid_credentials', $fail['code'] ?? null);
            self::assertSame('Username atau password salah.', $fail['error'] ?? null);
        }

        $fifth = $auth->attemptLogin('yan_test', 'SalahPass', 'yanfaskes', '127.0.0.1', 'PHPUnit');
        self::assertFalse($fifth['ok']);
        self::assertSame('locked', $fifth['code'] ?? null);
        self::assertSame(600, $fifth['remaining_seconds'] ?? null);
        self::assertStringContainsString('10 menit', (string) ($fifth['error'] ?? ''));

        // Password benar saat masih terkunci tetap ditolak & sesi tidak dibuka
        $whileLocked = $auth->attemptLogin('yan_test', 'YanPass123!', 'yanfaskes', '127.0.0.1', 'PHPUnit');
        self::assertFalse($whileLocked['ok']);
        self::assertSame('locked', $whileLocked['code'] ?? null);
        self::assertArrayNotHasKey('user_id', $_SESSION);

        // Cek langsung di DB bahwa sisa kunci ~600 detik
        $lockedRow = $userModel->findByUsername('yan_test');
        self::assertNotNull($lockedRow);
        self::assertGreaterThanOrEqual(590, (int) ($lockedRow['sisa_kunci_detik'] ?? 0));

        // Reset kunci agar bisa login sukses
        $userModel->resetPasswordAndUnlock($yanId, password_hash('YanPass123!', PASSWORD_DEFAULT));

        $success = $auth->attemptLogin('yan_test', 'YanPass123!', 'yanfaskes', '127.0.0.1', 'PHPUnit');
        self::assertTrue($success['ok']);
        self::assertSame('/yanfaskes', $success['redirect'] ?? null);
        self::assertSame($yanId, $_SESSION['user_id'] ?? null);
        self::assertSame('yanfaskes', $_SESSION['divisi'] ?? null);

        $auth->logout('127.0.0.1');
        self::assertSame([], $_SESSION);
    }

    public function testLoginRedirectsEachRoleToItsOwnDashboardWhenDivisionMatches(): void
    {
        $userModel = new User();
        $session = new Session();
        $auth = new AuthService($userModel, $session);

        $expected = [
            'admin' => '/admin/portal',
            'pkp' => '/pkp',
            'kepesertaan' => '/kepesertaan',
            'yanfaskes' => '/yanfaskes',
        ];

        foreach ($expected as $divisi => $homeUrl) {
            $uid = $userModel->create([
                'username' => 'role_' . $divisi,
                'nama' => 'Pengguna ' . $divisi,
                'password_hash' => password_hash('RolePass123!', PASSWORD_DEFAULT),
                'divisi' => $divisi,
                'aktif' => 1,
            ]);

            $result = $auth->attemptLogin('role_' . $divisi, 'RolePass123!', $divisi, '127.0.0.1', 'PHPUnit');

            self::assertTrue($result['ok'], "Login {$divisi} harus berhasil saat divisi cocok");
            self::assertSame($homeUrl, $result['redirect'] ?? null, "Redirect {$divisi} salah");
            self::assertSame($uid, $_SESSION['user_id'] ?? null);
            self::assertSame($divisi, $_SESSION['divisi'] ?? null);
            self::assertSame($divisi, $_SESSION['divisi_key'] ?? null);
            self::assertSame($divisi, $_SESSION['user']['divisi'] ?? null);
            self::assertSame($divisi, $result['user']['divisi'] ?? null);

            $auth->logout('127.0.0.1');
            self::assertSame([], $_SESSION);
        }
    }

    public function testLoginRejectsInactiveAccountAndUnknownAccountDivision(): void
    {
        $userModel = new User();
        $session = new Session();
        $auth = new AuthService($userModel, $session);

        $userModel->create([
            'username' => 'pkp_nonaktif',
            'nama' => 'PKP Nonaktif',
            'password_hash' => password_hash('PkpPass123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 0,
        ]);

        // Akun nonaktif dengan password salah -> pesan generik (tanpa membocorkan status)
        $inactiveWrong = $auth->attemptLogin('pkp_nonaktif', 'SalahPass', 'pkp', '127.0.0.1', 'PHPUnit');
        self::assertFalse($inactiveWrong['ok']);
        self::assertSame('invalid_credentials', $inactiveWrong['code'] ?? null);

        // Akun nonaktif dengan password benar -> ditolak, sesi tidak dibuka
        $inactive = $auth->attemptLogin('pkp_nonaktif', 'PkpPass123!', 'pkp', '127.0.0.1', 'PHPUnit');
        self::assertFalse($inactive['ok']);
        self::assertSame('inactive', $inactive['code'] ?? null);
        self::assertStringContainsString('dinonaktifkan', (string) ($inactive['error'] ?? ''));
        self::assertArrayNotHasKey('user_id', $_SESSION);

        // Divisi akun tidak dikenali (nilai di luar ENUM disimpan sebagai '' bila mode strict mati)
        $badId = $userModel->create([
            'username' => 'divisi_rusak',
            'nama' => 'Divisi Rusak',
            'password_hash' => password_hash('RusakPass123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);

        $originalMode = (string) $this->pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        $this->pdo->exec("SET SESSION sql_mode = ''");
        $this->pdo->prepare('UPDATE users SET divisi = :divisi WHERE id = :id')
            ->execute(['divisi' => 'tidak_dikenal', 'id' => $badId]);
        $this->pdo->prepare('SET SESSION sql_mode = :mode')->execute(['mode' => $originalMode]);

        $badRow = $userModel->findByUsername('divisi_rusak');
        self::assertNotNull($badRow);
        self::assertSame('', (string) ($badRow['divisi'] ?? ''));

        $badDivision = $auth->attemptLogin('divisi_rusak', 'RusakPass123!', 'pkp', '127.0.0.1', 'PHPUnit');
        self::assertFalse($badDivision['ok']);
        self::assertSame('invalid_user_division', $badDivision['code'] ?? null);
        self::assertStringContainsString('Konfigurasi divisi akun tidak valid', (string) ($badDivision['error'] ?? ''));
        self::assertArrayNotHasKey('redirect', $badDivision);
        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertArrayNotHasKey('divisi', $_SESSION);
    }

    public function testSessionValidatorMiddlewareInvalidatesInactiveOrDeletedUser(): void
    {
        $userModel = new User();
        $session = new Session();
        $auth = new AuthService($userModel, $session);

        $uid = $userModel->create([
            'username' => 'kep_sess',
            'nama' => 'Staf Kepesertaan',
            'password_hash' => password_hash('KepPass123!', PASSWORD_DEFAULT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);

        $login = $auth->attemptLogin('kep_sess', 'KepPass123!', 'kepesertaan');
        self::assertTrue($login['ok']);

        $mw = new SessionValidatorMiddleware($userModel, $session);
        $passThrough = static fn (Request $req): Response => Response::html('OK', 200);

        $resActive = $mw->handle(new Request('GET', '/kepesertaan', '', [], [], [], []), $passThrough);
        self::assertSame(200, $resActive->status());

        // Nonaktifkan akun
        $this->pdo->prepare('UPDATE users SET aktif = 0 WHERE id = :id')->execute(['id' => $uid]);
        $resInactive = $mw->handle(new Request('GET', '/kepesertaan', '', [], [], [], []), $passThrough);
        self::assertSame(302, $resInactive->status());
        self::assertStringContainsString('/login?reason=inactive', (string) ($resInactive->headers()['Location'] ?? ''));
        self::assertSame([], $_SESSION);

        // Aktifkan ulang, login lagi, lalu hapus user
        $this->pdo->prepare('UPDATE users SET aktif = 1 WHERE id = :id')->execute(['id' => $uid]);
        $auth->attemptLogin('kep_sess', 'KepPass123!', 'kepesertaan');
        self::assertSame($uid, $_SESSION['user_id'] ?? null);

        $userModel->deleteById($uid);
        $resDeleted = $mw->handle(
            new Request('GET', '/kepesertaan', '', [], [], [], ['HTTP_ACCEPT' => 'application/json']),
            $passThrough
        );
        self::assertSame(401, $resDeleted->status());
        self::assertSame([], $_SESSION);
    }
}
