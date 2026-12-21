<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\User;
use Database\MigrationRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;

final class AuthAndSecurityMiddlewareTest extends TestCase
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

        $this->testDbName = 'simonev_bpjs_auth_' . bin2hex(random_bytes(3));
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
        Config::set('app.setup_key', 'BpjsTestSetupKey2026!');

        $runner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'local',
            dbConfig: $this->dbConfig,
            cachePath: sys_get_temp_dir() . '/simonev_auth_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_auth_bak_' . $this->testDbName,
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
            // Abaikan bila server tidak tersedia saat teardown
        }

        parent::tearDown();
    }

    public function testSecurityHeadersAreAppliedOnEveryResponse(): void
    {
        $app = $this->makeApp();

        $res = $app->handle($this->makeRequest('GET', '/health'));
        self::assertSame(200, $res->status());

        $headers = $res->headers();
        self::assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        self::assertSame('SAMEORIGIN', $headers['X-Frame-Options'] ?? null);
        self::assertSame('strict-origin-when-cross-origin', $headers['Referrer-Policy'] ?? null);

        $notFound = $app->handle($this->makeRequest('GET', '/tidak-ada-rute'));
        self::assertSame(404, $notFound->status());
        $nfHeaders = $notFound->headers();
        self::assertSame('nosniff', $nfHeaders['X-Content-Type-Options'] ?? null);
        self::assertSame('SAMEORIGIN', $nfHeaders['X-Frame-Options'] ?? null);
        self::assertSame('strict-origin-when-cross-origin', $nfHeaders['Referrer-Policy'] ?? null);
    }

    public function testSetupGuardAndFirstAdminCreationFlow(): void
    {
        $app = $this->makeApp();

        // Root / mengarahkan ke /setup saat belum ada admin aktif dan SETUP_KEY valid
        $homeRes = $app->handle($this->makeRequest('GET', '/'));
        self::assertSame(302, $homeRes->status());
        self::assertStringEndsWith('/setup', (string) ($homeRes->headers()['Location'] ?? ''));

        // SetupGuard menolak jika SETUP_KEY kurang dari 8 karakter
        Config::set('app.setup_key', 'pendek');
        $shortKeyRes = $app->handle($this->makeRequest('GET', '/setup'));
        self::assertSame(403, $shortKeyRes->status());

        // Aktifkan kembali SETUP_KEY yang valid
        Config::set('app.setup_key', 'BpjsTestSetupKey2026!');
        $setupGet = $app->handle($this->makeRequest('GET', '/setup'));
        self::assertSame(200, $setupGet->status());
        self::assertStringContainsString('Buat Akun Admin Pertama', $setupGet->content());

        // CSRF Middleware menolak POST /setup tanpa token CSRF (403)
        $noCsrf = $app->handle($this->makeRequest('POST', '/setup', post: [
            'setup_key' => 'BpjsTestSetupKey2026!',
            'username' => 'admin01',
            'nama' => 'Admin Cabang',
            'password' => 'RahasiaKuat123!',
            'password_confirmation' => 'RahasiaKuat123!',
        ]));
        self::assertSame(403, $noCsrf->status());

        // Setup dengan SETUP_KEY salah ditolak (422)
        $token = Csrf::token();
        $wrongKey = $app->handle($this->makeRequest('POST', '/setup', post: [
            '_csrf' => $token,
            'setup_key' => 'salah-kunci',
            'username' => 'admin01',
            'nama' => 'Admin Cabang',
            'password' => 'RahasiaKuat123!',
            'password_confirmation' => 'RahasiaKuat123!',
        ]));
        self::assertSame(422, $wrongKey->status());
        self::assertStringContainsString('SETUP_KEY', $wrongKey->content());

        // Setup berhasil membuat admin pertama & redirect ke /login dengan pesan kosongkan SETUP_KEY
        $okSetup = $app->handle($this->makeRequest('POST', '/setup', post: [
            '_csrf' => $token,
            'setup_key' => 'BpjsTestSetupKey2026!',
            'username' => 'admin01',
            'nama' => 'Admin Cabang',
            'password' => 'RahasiaKuat123!',
            'password_confirmation' => 'RahasiaKuat123!',
        ]));
        self::assertSame(302, $okSetup->status());
        self::assertStringEndsWith('/login', (string) ($okSetup->headers()['Location'] ?? ''));

        $flashMsg = (string) ($_SESSION['_flash']['flash_ok'] ?? '');
        self::assertStringContainsString('SETUP_KEY', $flashMsg);

        // Setelah ada admin aktif, /setup langsung terkunci (403)
        $lockedSetup = $app->handle($this->makeRequest('GET', '/setup'));
        self::assertSame(403, $lockedSetup->status());

        // Root / sekarang mengarahkan ke /login
        $rootNow = $app->handle($this->makeRequest('GET', '/'));
        self::assertSame(302, $rootNow->status());
        self::assertStringEndsWith('/login', (string) ($rootNow->headers()['Location'] ?? ''));
    }

    public function testLoginLockoutAfterFiveFailedAttemptsAndSuccessRedirect(): void
    {
        $userModel = new User();
        $userModel->create([
            'username' => 'staf_pkp',
            'nama' => 'Staf PKP Satu',
            'password_hash' => password_hash('PasswordPkp123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);

        $app = $this->makeApp();
        $token = Csrf::token();

        // 4 kali gagal masih mengembalikan 422 "Username atau password salah."
        for ($i = 1; $i <= 4; $i++) {
            $res = $app->handle($this->makeRequest('POST', '/login', post: [
                '_csrf' => $token,
                'username' => 'staf_pkp',
                'password' => 'SalahPassword',
                'divisi' => 'pkp',
            ]));
            self::assertSame(422, $res->status());
            self::assertStringContainsString('Username atau password salah', $res->content());
        }

        // Kegagalan ke-5 memicu lockout 10 menit (HTTP 429)
        $fifth = $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $token,
            'username' => 'staf_pkp',
            'password' => 'SalahPassword',
            'divisi' => 'pkp',
        ]));
        self::assertSame(429, $fifth->status());
        self::assertStringContainsString('terkunci', strtolower($fifth->content()));

        // Percobaan dengan password benar saat masih terkunci tetap ditolak (429) dengan sisa waktu
        $whileLocked = $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $token,
            'username' => 'staf_pkp',
            'password' => 'PasswordPkp123!',
            'divisi' => 'pkp',
        ]));
        self::assertSame(429, $whileLocked->status());
        self::assertStringContainsString('menit', $whileLocked->content());

        // Simulasikan waktu kunci berakhir
        $this->pdo->exec("UPDATE users SET terkunci_sampai = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE username = 'staf_pkp'");

        // Form login memuat pilihan level akses (divisi)
        $loginPage = $app->handle($this->makeRequest('GET', '/login'));
        self::assertSame(200, $loginPage->status());
        self::assertStringContainsString('name="divisi"', $loginPage->content());
        self::assertStringContainsString('Level Akses', $loginPage->content());
        self::assertStringContainsString('smvLoginLiveLabel', $loginPage->content());
        self::assertStringContainsString('name="username"', $loginPage->content());
        self::assertStringContainsString('name="password"', $loginPage->content());

        // Coba masuk ke divisi lain ditolak
        $wrongDiv = $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $token,
            'username' => 'staf_pkp',
            'password' => 'PasswordPkp123!',
            'divisi' => 'yanfaskes',
        ]));
        self::assertSame(422, $wrongDiv->status());
        self::assertStringContainsString('tidak terdaftar pada divisi', $wrongDiv->content());

        // Login valid ke divisi pkp berhasil & redirect ke /pkp
        $ok = $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $token,
            'username' => 'staf_pkp',
            'password' => 'PasswordPkp123!',
            'divisi' => 'pkp',
        ]));
        self::assertSame(302, $ok->status());
        self::assertStringEndsWith('/pkp', (string) ($ok->headers()['Location'] ?? ''));
        self::assertGreaterThan(0, (int) ($_SESSION['user_id'] ?? 0));
        self::assertSame('pkp', $_SESSION['divisi'] ?? null);
    }

    public function testSessionValidatorImmediatelyKicksDeactivatedOrDeletedUser(): void
    {
        $userModel = new User();
        $pkpId = $userModel->create([
            'username' => 'pkp_aktif',
            'nama' => 'PKP Aktif',
            'password_hash' => password_hash('PasswordPkp123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);

        $app = $this->makeApp();
        $token = Csrf::token();

        $loginRes = $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $token,
            'username' => 'pkp_aktif',
            'password' => 'PasswordPkp123!',
            'divisi' => 'pkp',
        ]));
        self::assertSame(302, $loginRes->status());

        // Akses /pkp berhasil saat akun masih aktif
        $pkpPage = $app->handle($this->makeRequest('GET', '/pkp'));
        self::assertSame(200, $pkpPage->status());

        // Admin menonaktifkan akun di database (SEC-02)
        $stmt = $this->pdo->prepare('UPDATE users SET aktif = 0 WHERE id = :id');
        $stmt->execute(['id' => $pkpId]);

        // Request berikutnya (HTML) langsung ditolak dan sesi dihancurkan
        $kickedHtml = $app->handle($this->makeRequest('GET', '/pkp'));
        self::assertSame(302, $kickedHtml->status());
        self::assertStringContainsString('/login?reason=inactive', (string) ($kickedHtml->headers()['Location'] ?? ''));
        self::assertSame([], $_SESSION);

        // Aktifkan kembali, login lagi, lalu uji hapus permanen + request JSON (401)
        $stmt = $this->pdo->prepare('UPDATE users SET aktif = 1 WHERE id = :id');
        $stmt->execute(['id' => $pkpId]);

        $token2 = Csrf::token();
        $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $token2,
            'username' => 'pkp_aktif',
            'password' => 'PasswordPkp123!',
            'divisi' => 'pkp',
        ]));
        self::assertSame($pkpId, (int) ($_SESSION['user_id'] ?? 0));

        $del = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
        $del->execute(['id' => $pkpId]);

        $kickedJson = $app->handle($this->makeRequest(
            'GET',
            '/pkp',
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(401, $kickedJson->status());
        self::assertSame([], $_SESSION);
    }

    public function testRoleMiddlewareEnforcesDivisionBoundariesAndAdminOverride(): void
    {
        $userModel = new User();
        $userModel->create([
            'username' => 'admin_u',
            'nama' => 'Admin Utama',
            'password_hash' => password_hash('AdminPass123!', PASSWORD_DEFAULT),
            'divisi' => 'admin',
            'aktif' => 1,
        ]);
        $userModel->create([
            'username' => 'kep_u',
            'nama' => 'Staf Kepesertaan',
            'password_hash' => password_hash('KepPass123!', PASSWORD_DEFAULT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);

        $app = $this->makeApp();
        $token = Csrf::token();

        // Login sebagai kepesertaan
        $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $token,
            'username' => 'kep_u',
            'password' => 'KepPass123!',
            'divisi' => 'kepesertaan',
        ]));

        self::assertSame(200, $app->handle($this->makeRequest('GET', '/kepesertaan'))->status());

        $forbiddenPkp = $app->handle($this->makeRequest('GET', '/pkp'));
        self::assertSame(403, $forbiddenPkp->status());
        self::assertStringContainsString('Akses Ditolak', $forbiddenPkp->content());

        $forbiddenPortal = $app->handle($this->makeRequest('GET', '/portal'));
        self::assertSame(403, $forbiddenPortal->status());

        // Logout lalu login sebagai admin
        $logoutToken = Csrf::token();
        $logoutRes = $app->handle($this->makeRequest('POST', '/logout', post: ['_csrf' => $logoutToken]));
        self::assertSame(302, $logoutRes->status());
        self::assertArrayNotHasKey('user_id', $_SESSION);

        // Login sebagai admin dengan memilih divisi lain ditolak
        $wrongAdminDiv = $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => Csrf::token(),
            'username' => 'admin_u',
            'password' => 'AdminPass123!',
            'divisi' => 'pkp',
        ]));
        self::assertSame(422, $wrongAdminDiv->status());
        self::assertStringContainsString('tidak terdaftar pada divisi', $wrongAdminDiv->content());

        $loginAdminToken = Csrf::token();
        $adminLogin = $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $loginAdminToken,
            'username' => 'admin_u',
            'password' => 'AdminPass123!',
            'divisi' => 'admin',
        ]));
        self::assertSame(302, $adminLogin->status());
        self::assertStringEndsWith('/admin/portal', (string) ($adminLogin->headers()['Location'] ?? ''));

        // Admin tetap dapat membuka portal, area admin, dan akun pribadi
        $portalRes = $app->handle($this->makeRequest('GET', '/portal'));
        self::assertSame(200, $portalRes->status());
        $adminPortalRes = $app->handle($this->makeRequest('GET', '/admin/portal'));
        self::assertSame(200, $adminPortalRes->status());
        self::assertSame(200, $app->handle($this->makeRequest('GET', '/pengguna'))->status());
        self::assertSame(200, $app->handle($this->makeRequest('GET', '/pengaturan'))->status());
        self::assertSame(200, $app->handle($this->makeRequest('GET', '/admin/backup'))->status());
        self::assertSame(200, $app->handle($this->makeRequest('GET', '/akun'))->status());

        // Portal Admin & sidebar tidak memuat tautan modul divisi
        foreach ([$portalRes->content(), $adminPortalRes->content()] as $portalHtml) {
            self::assertStringNotContainsString('href="/pkp"', $portalHtml);
            self::assertStringNotContainsString('href="/kepesertaan"', $portalHtml);
            self::assertStringNotContainsString('href="/yanfaskes"', $portalHtml);
            self::assertStringNotContainsString('Modul Divisi', $portalHtml);
        }

        // Admin ditolak (403 HTML dengan link kembali ke /admin/portal) pada semua modul divisi lain
        foreach (['/pkp', '/kepesertaan', '/yanfaskes', '/yanfaskes/master-item'] as $divRoute) {
            $denied = $app->handle($this->makeRequest('GET', $divRoute));
            self::assertSame(403, $denied->status(), "Admin harus ditolak 403 pada {$divRoute}");
            self::assertStringContainsString('Akses Ditolak', $denied->content());
            self::assertStringContainsString('/admin/portal', $denied->content());
        }

        // Admin ditolak dengan JSON 403 pada API JSON divisi lain
        $deniedApi = $app->handle($this->makeRequest(
            'GET',
            '/pkp/api/load',
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(403, $deniedApi->status());
        $deniedJson = json_decode($deniedApi->content(), true);
        self::assertIsArray($deniedJson);
        self::assertFalse((bool) ($deniedJson['ok'] ?? true));
    }

    public function testAccountChangePasswordAndCsrfProtection(): void
    {
        $userModel = new User();
        $userId = $userModel->create([
            'username' => 'yan_u',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('LamaPass123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);

        $app = $this->makeApp();
        $token = Csrf::token();

        $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $token,
            'username' => 'yan_u',
            'password' => 'LamaPass123!',
            'divisi' => 'yanfaskes',
        ]));

        // GET /akun
        $accountPage = $app->handle($this->makeRequest('GET', '/akun'));
        self::assertSame(200, $accountPage->status());
        self::assertStringContainsString('Ubah Password', $accountPage->content());

        // POST /akun tanpa CSRF ditolak 403
        $noCsrf = $app->handle($this->makeRequest('POST', '/akun', post: [
            'current_password' => 'LamaPass123!',
            'new_password' => 'BaruPass123!',
            'new_password_confirmation' => 'BaruPass123!',
        ]));
        self::assertSame(403, $noCsrf->status());

        // Password lama salah ditolak 422
        $csrfNow = Csrf::token();
        $wrongOld = $app->handle($this->makeRequest('POST', '/akun', post: [
            '_csrf' => $csrfNow,
            'current_password' => 'SalahPass!',
            'new_password' => 'BaruPass123!',
            'new_password_confirmation' => 'BaruPass123!',
        ]));
        self::assertSame(422, $wrongOld->status());
        self::assertStringContainsString('Password lama tidak sesuai', $wrongOld->content());

        // Ganti password valid berhasil
        $okChange = $app->handle($this->makeRequest('POST', '/akun', post: [
            '_csrf' => $csrfNow,
            'current_password' => 'LamaPass123!',
            'new_password' => 'BaruPass123!',
            'new_password_confirmation' => 'BaruPass123!',
        ]));
        self::assertSame(302, $okChange->status());
        self::assertStringEndsWith('/akun', (string) ($okChange->headers()['Location'] ?? ''));

        $updatedUser = $userModel->findById($userId);
        self::assertNotNull($updatedUser);
        self::assertTrue(password_verify('BaruPass123!', (string) $updatedUser['password_hash']));
    }

    private function makeApp(): Application
    {
        $app = new Application($this->basePath);
        Config::set('database.host', $this->dbConfig['host']);
        Config::set('database.port', $this->dbConfig['port']);
        Config::set('database.database', $this->testDbName);
        Config::set('database.username', $this->dbConfig['username']);
        Config::set('database.password', $this->dbConfig['password']);
        Config::set('app.setup_key', 'BpjsTestSetupKey2026!');
        Database::setConnection($this->pdo);

        return $app;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     */
    private function makeRequest(
        string $method,
        string $path,
        array $query = [],
        array $post = [],
        array $server = [],
    ): Request {
        return new Request(
            method: strtoupper($method),
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: [],
            server: array_merge(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit'], $server),
            rawBody: null
        );
    }
}
