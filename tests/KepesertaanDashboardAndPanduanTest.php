<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Models\RekapPdttBu;
use App\Models\Setting;
use App\Models\User;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;

final class KepesertaanDashboardAndPanduanTest extends TestCase
{
    private string $basePath;
    private string $testDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private PDO $pdo;
    private int $kepUserId;
    private int $pkpUserId;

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

        $this->testDbName = 'simonev_bpjs_kep_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_kep_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_kep_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $userModel = new User();
        $this->kepUserId = $userModel->create([
            'username' => 'petugas_kep',
            'nama' => 'Siti Kepesertaan',
            'id_petugas' => 'KEP-00912',
            'unit_kerja' => 'Bidang Kepesertaan Makassar',
            'password_hash' => password_hash('KepPass123!', PASSWORD_DEFAULT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);

        $this->pkpUserId = $userModel->create([
            'username' => 'petugas_pkp',
            'nama' => 'Budi PKP',
            'password_hash' => password_hash('PkpPass123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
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

    private function loginAsKepesertaan(): void
    {
        $_SESSION['user_id'] = $this->kepUserId;
        $_SESSION['username'] = 'petugas_kep';
        $_SESSION['nama'] = 'Siti Kepesertaan';
        $_SESSION['divisi'] = 'kepesertaan';
        $_SESSION['divisi_key'] = 'kepesertaan';
    }

    private function loginAsPkp(): void
    {
        $_SESSION['user_id'] = $this->pkpUserId;
        $_SESSION['username'] = 'petugas_pkp';
        $_SESSION['nama'] = 'Budi PKP';
        $_SESSION['divisi'] = 'pkp';
        $_SESSION['divisi_key'] = 'pkp';
    }

    private function dispatch(string $method, string $path, array $query = []): \App\Core\Response
    {
        $app = new Application($this->basePath);
        $request = new Request(
            method: $method,
            path: $path,
            basePath: '',
            query: $query,
            post: [],
            files: [],
            server: ['REQUEST_URI' => $path],
            rawBody: '',
        );

        return $app->handle($request);
    }

    public function testRoutesRequireAuthenticationAndKepesertaanDivision(): void
    {
        // Tanpa login -> redirect ke /login
        foreach (['/kepesertaan', '/kepesertaan/panduan', '/kepesertaan/panduan/template/bpjs'] as $path) {
            $res = $this->dispatch('GET', $path);
            $this->assertSame(302, $res->status(), "Expected 302 for unauthenticated $path");
            $this->assertStringContainsString('/login', $res->headers()['Location'] ?? '');
        }

        // Divisi lain (PKP) -> 403 Forbidden
        $this->loginAsPkp();
        foreach (['/kepesertaan', '/kepesertaan/panduan', '/kepesertaan/panduan/template/bu'] as $path) {
            $res = $this->dispatch('GET', $path);
            $this->assertSame(403, $res->status(), "Expected 403 for PKP accessing $path");
        }
    }

    public function testDashboardDisplaysPdoKpisMultiYearTableAndOfficerProfile(): void
    {
        $this->loginAsKepesertaan();

        $stmt = $this->pdo->prepare(
            'INSERT INTO rekap_pdtt_bu (nama_badan_usaha, bulan, tahun, selisih_kurang_lebih, disimpan_oleh) '
            . 'VALUES (:bu, :bulan, :tahun, :selisih, :uid)'
        );
        $stmt->execute(['bu' => 'PT Maju Jaya', 'bulan' => 'Januari', 'tahun' => 2025, 'selisih' => '1500000.00', 'uid' => $this->kepUserId]);
        $stmt->execute(['bu' => 'PT Maju Jaya', 'bulan' => 'Februari', 'tahun' => 2025, 'selisih' => '500000.00', 'uid' => $this->kepUserId]);
        $stmt->execute(['bu' => 'CV Sejahtera', 'bulan' => 'Maret', 'tahun' => 2025, 'selisih' => '250000.00', 'uid' => $this->kepUserId]);
        $stmt->execute(['bu' => 'PT Nusantara', 'bulan' => 'Januari', 'tahun' => 2026, 'selisih' => '4000000.00', 'uid' => $this->kepUserId]);

        $res = $this->dispatch('GET', '/kepesertaan', ['tahun' => '2025']);
        $this->assertSame(200, $res->status());

        $html = $res->content();
        $this->assertStringContainsString('Dashboard Kepesertaan', $html);
        $this->assertStringContainsString('Total Badan Usaha', $html);
        $this->assertStringContainsString('REKON', $html);
        $this->assertStringContainsString('2.250.000', $html);
        $this->assertStringContainsString('Ringkasan per Tahun', $html);
        $this->assertStringContainsString('4.000.000', $html);
        $this->assertStringContainsString('KEP-00912', $html);
        $this->assertStringContainsString('Bidang Kepesertaan Makassar', $html);
        $this->assertStringContainsString('/kepesertaan/badan-usaha', $html);
        $this->assertStringContainsString('/kepesertaan/rekonsiliasi', $html);
        $this->assertStringNotContainsString('kepesertaan.css', $html);
        $this->assertStringNotContainsString('koneksi.php', $html);
    }

    public function testPanduanReflectsUpdatedSettingsFromPengaturan(): void
    {
        $this->loginAsKepesertaan();

        (new Setting())->saveMany([
            'umk' => '4500000',
            'batas_atas' => '15000000',
            'tarif_persen' => '4',
        ], $this->kepUserId, 'Admin Test');

        $res = $this->dispatch('GET', '/kepesertaan/panduan');
        $this->assertSame(200, $res->status());

        $html = $res->content();
        $this->assertStringContainsString('Dokumen &amp; Panduan PDTT', $html);
        $this->assertStringContainsString('Rp 4.500.000', $html);
        $this->assertStringContainsString('Rp 15.000.000', $html);
        $this->assertStringContainsString('4%', $html);
        $this->assertStringContainsString('/kepesertaan/panduan/template/bpjs', $html);
        $this->assertStringContainsString('/kepesertaan/panduan/template/bu', $html);
    }

    public function testOfficialExcelTemplatesExistAndDownloadCleanly(): void
    {
        $this->loginAsKepesertaan();

        $resBpjs = $this->dispatch('GET', '/kepesertaan/panduan/template/bpjs');
        $this->assertSame(200, $resBpjs->status());
        $headersBpjs = $resBpjs->headers();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $headersBpjs['Content-Type'] ?? '');
        $this->assertStringContainsString('Template_Master_BPJS.xlsx', $headersBpjs['Content-Disposition'] ?? '');
        $this->assertSame('nosniff', $headersBpjs['X-Content-Type-Options'] ?? '');

        $resBu = $this->dispatch('GET', '/kepesertaan/panduan/template/bu');
        $this->assertSame(200, $resBu->status());
        $headersBu = $resBu->headers();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $headersBu['Content-Type'] ?? '');
        $this->assertStringContainsString('Template_Data_BU.xlsx', $headersBu['Content-Disposition'] ?? '');

        $resInvalid = $this->dispatch('GET', '/kepesertaan/panduan/template/invalid');
        $this->assertSame(302, $resInvalid->status());
        $this->assertStringContainsString('/kepesertaan/panduan', $resInvalid->headers()['Location'] ?? '');
    }

    public function testFormatRupiahAbsPreservesDecimalPrecision(): void
    {
        $this->assertSame('Rp 0', RekapPdttBu::formatRupiahAbs('0.00'));
        $this->assertSame('Rp 1.234.567', RekapPdttBu::formatRupiahAbs('-1234567.89'));
        $this->assertSame('Rp 99.999.999.999', RekapPdttBu::formatRupiahAbs('99999999999.00'));
    }
}
