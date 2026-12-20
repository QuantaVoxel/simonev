<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Models\User;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;

final class PkpFrontendViewsTest extends TestCase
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

        $this->testDbName = 'simonev_bpjs_pkpui_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_pkpui_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_pkpui_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');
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

    public function testPkpAccessControlForGuestOtherDivisiPkpAndAdmin(): void
    {
        $app = $this->makeApp();

        // Guest -> redirect /login
        $guestRes = $app->handle($this->makeRequest('GET', '/pkp'));
        self::assertSame(302, $guestRes->status());
        self::assertStringContainsString('/login', (string) ($guestRes->headers()['Location'] ?? ''));

        $userModel = new User();
        $kepId = $userModel->create([
            'username' => 'kep_ui_test',
            'nama' => 'Staf Kep',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);
        $pkpId = $userModel->create([
            'username' => 'pkp_ui_test',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $adminId = $userModel->create([
            'username' => 'adm_ui_test',
            'nama' => 'Admin UI',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'admin',
            'aktif' => 1,
        ]);

        // Kepesertaan ditolak (403)
        $this->loginSession($kepId, 'kep_ui_test', 'Staf Kep', 'kepesertaan');
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/pkp'))->status());

        // PKP diizinkan
        $this->loginSession($pkpId, 'pkp_ui_test', 'Staf PKP', 'pkp');
        self::assertSame(200, $app->handle($this->makeRequest('GET', '/pkp'))->status());

        // Rute Rekap PPU BU, Rekap PPU PN & Menu LUNAS wajib mengikuti RBAC divisi PKP/Admin
        foreach (['/pkp/rekap-bu', '/pkp/rekap-pn', '/pkp/lunas'] as $route) {
            $_SESSION = [];
            $guestRouteRes = $app->handle($this->makeRequest('GET', $route));
            self::assertSame(302, $guestRouteRes->status(), $route . ' harus redirect tamu ke /login');

            $this->loginSession($kepId, 'kep_ui_test', 'Staf Kep', 'kepesertaan');
            self::assertSame(403, $app->handle($this->makeRequest('GET', $route))->status(), $route . ' harus 403 bagi non-PKP');

            $this->loginSession($pkpId, 'pkp_ui_test', 'Staf PKP', 'pkp');
            self::assertSame(200, $app->handle($this->makeRequest('GET', $route))->status(), $route . ' harus 200 bagi PKP');
        }

        // Admin ditolak (403) pada seluruh rute PKP dan diarahkan kembali ke /admin/portal
        $this->loginSession($adminId, 'adm_ui_test', 'Admin UI', 'admin');
        $adminPkp = $app->handle($this->makeRequest('GET', '/pkp'));
        self::assertSame(403, $adminPkp->status());
        self::assertStringContainsString('/admin/portal', $adminPkp->content());
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/pkp/rekap-bu'))->status());
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/pkp/rekap-pn'))->status());
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/pkp/lunas'))->status());
    }

    public function testPkpLandingAndThreeSubModuleWorkspacesRenderAppShellAndLocalAssets(): void
    {
        $pkpId = (new User())->create([
            'username' => 'pkp_shell_test',
            'nama' => 'Petugas PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $this->loginSession($pkpId, 'pkp_shell_test', 'Petugas PKP', 'pkp');
        $app = $this->makeApp();

        // 1. Beranda PKP (/pkp)
        $landing = $app->handle($this->makeRequest('GET', '/pkp'));
        self::assertSame(200, $landing->status());
        $landingHtml = $landing->content();

        self::assertStringContainsString('id="smvSidebar"', $landingHtml);
        self::assertStringContainsString('class="smv-topbar"', $landingHtml);
        self::assertStringContainsString('class="smv-breadcrumb"', $landingHtml);
        self::assertStringContainsString('/pkp?modul=siblast"', $landingHtml);
        self::assertStringContainsString('/pkp?modul=autodebit"', $landingHtml);
        self::assertStringContainsString('/pkp?modul=rehab"', $landingHtml);
        self::assertStringNotContainsString('openModule(', $landingHtml);
        self::assertStringNotContainsString('authScreen', $landingHtml);
        self::assertStringNotContainsString('handleLogin', $landingHtml);
        self::assertStringNotContainsString('cdn.tailwindcss.com', $landingHtml);

        // 2. Masing-masing 3 sub-modul (/pkp?modul=siblast|autodebit|rehab)
        $modules = [
            'siblast' => 'SiBlast-WE (Alihsegment)',
            'autodebit' => 'SiBlast-AutoDebit',
            'rehab' => 'SiBlast-REHAB',
        ];

        foreach ($modules as $modKey => $expectedTitle) {
            $res = $app->handle($this->makeRequest('GET', '/pkp', query: ['modul' => $modKey]));
            self::assertSame(200, $res->status());
            $html = $res->content();

            self::assertStringContainsString('id="pkpWorkspaceApp"', $html);
            self::assertStringContainsString('data-module="' . $modKey . '"', $html);
            self::assertStringContainsString($expectedTitle, $html);
            self::assertStringNotContainsString('id="teleOfficerSelect"', $html);
            self::assertStringContainsString('id="excelFileInput"', $html);
            self::assertStringContainsString('id="addParticipantModal"', $html);
            self::assertStringContainsString('id="templateTextarea"', $html);
            self::assertStringContainsString('id="pkpTableBody"', $html);
            self::assertStringContainsString('id="pkpPagination"', $html);
            self::assertStringContainsString('id="smvConfirmModal"', $html);
            self::assertStringContainsString('vendor/sheetjs/xlsx.full.min.js', $html);
            self::assertStringContainsString('js/pkp.js', $html);
            self::assertStringNotContainsString('authScreen', $html);
            self::assertStringNotContainsString('handleLogin', $html);
            self::assertStringNotContainsString('cdn.jsdelivr.net', $html);
        }

        // 3. Modul tidak valid -> redirect ke /pkp dengan pesan error
        $invalid = $app->handle($this->makeRequest('GET', '/pkp', query: ['modul' => 'tidak_valid']));
        self::assertSame(302, $invalid->status());
        self::assertStringEndsWith('/pkp', (string) ($invalid->headers()['Location'] ?? ''));
    }

    public function testPkpJsEnforcesDomSafetyNoBrowserDialogsAndValidNominalRegex(): void
    {
        $jsPath = $this->basePath . '/public/assets/js/pkp.js';
        self::assertFileExists($jsPath);
        $js = (string) file_get_contents($jsPath);

        self::assertStringNotContainsString('innerHTML', $js);
        self::assertStringNotContainsString('insertAdjacentHTML', $js);
        self::assertStringNotContainsString('outerHTML', $js);
        self::assertStringNotContainsString('authScreen', $js);
        self::assertStringNotContainsString('handleLogin', $js);
        self::assertSame(0, preg_match('/(?<!\.)\b(?:window\.)?(?:alert|confirm|prompt)\s*\(/', $js));

        self::assertStringContainsString('document.createElement', $js);
        self::assertStringContainsString('textContent', $js);
        self::assertStringContainsString('SMV.confirm', $js);
        self::assertStringContainsString('SMV.toast', $js);
        self::assertStringContainsString('renderRekapBuTable', $js);
        self::assertStringContainsString('renderRekapPnTable', $js);
        self::assertStringContainsString('renderLunasTable', $js);
        self::assertStringContainsString("apiUrl('officer_update')", $js);
        self::assertStringContainsString("apiUrl('pn_update')", $js);
        self::assertStringContainsString("apiUrl('lunas')", $js);
        self::assertStringContainsString('/\\.(?=\\d{3}(?:\\D|$))/g', $js);

        // Pastikan file SheetJS lokal tersedia
        self::assertFileExists($this->basePath . '/public/assets/vendor/sheetjs/xlsx.full.min.js');
    }

    public function testRekapBuPnAndLunasViewsRenderPeriodConfigControlsAndXssSafeOutput(): void
    {
        $pkpId = (new User())->create([
            'username' => 'pkp_rekap_lunas',
            'nama' => 'Petugas Rekap',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $this->loginSession($pkpId, 'pkp_rekap_lunas', 'Petugas Rekap', 'pkp');
        $app = $this->makeApp();

        // 1. Rekap PPU BU dengan periode spesifik
        $buRes = $app->handle($this->makeRequest('GET', '/pkp/rekap-bu', query: ['tahun' => '2026', 'bulan' => '11']));
        self::assertSame(200, $buRes->status());
        $buHtml = $buRes->content();

        self::assertStringContainsString('id="pkpRekapBuApp"', $buHtml);
        self::assertStringContainsString('id="pkpRekapBuConfig"', $buHtml);
        self::assertStringContainsString('"tahun":2026,"bulan":11', $buHtml);
        self::assertStringContainsString('id="rekapBuBulan"', $buHtml);
        self::assertStringContainsString('id="rekapBuTahun"', $buHtml);
        self::assertStringContainsString('id="rekapBuSaveStatus"', $buHtml);
        self::assertStringContainsString('id="rekapBuInlineError"', $buHtml);
        self::assertStringContainsString('id="btnResetRekapBu"', $buHtml);
        self::assertStringContainsString('id="rekapBuBody"', $buHtml);
        self::assertStringContainsString('id="rekapBuFoot"', $buHtml);
        self::assertStringContainsString('NOVEMBER 2026', $buHtml);
        self::assertStringContainsString('id="smvConfirmModal"', $buHtml);
        self::assertStringContainsString('js/pkp.js', $buHtml);

        // 2. Rekap PPU PN dengan periode spesifik
        $pnRes = $app->handle($this->makeRequest('GET', '/pkp/rekap-pn', query: ['tahun' => '2026', 'bulan' => '11']));
        self::assertSame(200, $pnRes->status());
        $pnHtml = $pnRes->content();

        self::assertStringContainsString('id="pkpRekapPnApp"', $pnHtml);
        self::assertStringContainsString('id="pkpRekapPnConfig"', $pnHtml);
        self::assertStringContainsString('"tahun":2026,"bulan":11', $pnHtml);
        self::assertStringContainsString('id="rekapPnBulan"', $pnHtml);
        self::assertStringContainsString('id="rekapPnTahun"', $pnHtml);
        self::assertStringContainsString('id="rekapPnSaveStatus"', $pnHtml);
        self::assertStringContainsString('id="rekapPnInlineError"', $pnHtml);
        self::assertStringContainsString('id="btnResetRekapPn"', $pnHtml);
        self::assertStringContainsString('id="rekapPnBody"', $pnHtml);
        self::assertStringContainsString('id="rekapPnFoot"', $pnHtml);
        self::assertStringContainsString('BULAN NOVEMBER 2026', $pnHtml);
        self::assertStringContainsString('id="smvConfirmModal"', $pnHtml);
        self::assertStringContainsString('js/pkp.js', $pnHtml);

        // 3. Menu LUNAS + uji sanitasi XSS pada parameter query q
        $xssPayload = '<img src=x onerror=alert(1)>';
        $lunasRes = $app->handle($this->makeRequest('GET', '/pkp/lunas', query: [
            'modul' => 'autodebit',
            'q' => $xssPayload,
        ]));
        self::assertSame(200, $lunasRes->status());
        $lunasHtml = $lunasRes->content();

        self::assertStringContainsString('id="pkpLunasApp"', $lunasHtml);
        self::assertStringContainsString('id="pkpLunasConfig"', $lunasHtml);
        self::assertStringContainsString('"selectedModule":"autodebit"', $lunasHtml);
        self::assertStringContainsString('id="lunasTotalRupiah"', $lunasHtml);
        self::assertStringContainsString('id="lunasSumSiblastNominal"', $lunasHtml);
        self::assertStringContainsString('id="lunasSumAutodebitNominal"', $lunasHtml);
        self::assertStringContainsString('id="lunasSumRehabNominal"', $lunasHtml);
        self::assertStringContainsString('id="lunasSearchInput"', $lunasHtml);
        self::assertStringContainsString('id="lunasModuleFilter"', $lunasHtml);
        self::assertStringContainsString('id="lunasTableBody"', $lunasHtml);
        self::assertStringContainsString('id="lunasPagination"', $lunasHtml);
        self::assertStringContainsString('id="smvConfirmModal"', $lunasHtml);
        self::assertStringContainsString('js/pkp.js', $lunasHtml);
        self::assertStringNotContainsString($xssPayload, $lunasHtml);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $lunasHtml);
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

    private function loginSession(int $id, string $username, string $nama, string $divisi): void
    {
        $_SESSION = [
            'user_id' => $id,
            'username' => $username,
            'nama' => $nama,
            'divisi' => $divisi,
            'divisi_key' => $divisi,
        ];
    }

    /**
     * @param array<string, mixed> $query
     */
    private function makeRequest(string $method, string $path, array $query = []): Request
    {
        return new Request(
            method: strtoupper($method),
            path: $path,
            basePath: '',
            query: $query,
            post: [],
            files: [],
            server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit'],
            rawBody: null
        );
    }
}
