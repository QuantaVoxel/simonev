<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\User;
use App\Services\YanfaskesExportService;
use App\Services\YanfaskesKelengkapanService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;

final class YanfaskesMasterItemTest extends TestCase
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

        $this->testDbName = 'simonev_bpjs_mi_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_mi_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_mi_bak_' . $this->testDbName,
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

    public function testRbacCsrfAndFilterOnMasterItemPage(): void
    {
        $app = $this->makeApp();

        // Guest -> redirect /login
        $guestRes = $app->handle($this->makeRequest('GET', '/yanfaskes/master-item'));
        self::assertSame(302, $guestRes->status());

        $userModel = new User();
        $userModel->create([
            'username' => 'pkp_user',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $userModel->create([
            'username' => 'yan_user',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);
        $userModel->create([
            'username' => 'admin_user',
            'nama' => 'Admin Sistem',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'admin',
            'aktif' => 1,
        ]);

        // Divisi lain -> 403
        $this->loginAs($app, 'pkp_user', 'Secret123!', 'pkp');
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes/master-item'))->status());

        // Admin -> 200
        $_SESSION = [];
        $this->loginAs($app, 'admin_user', 'Secret123!', 'admin');
        $adminRes = $app->handle($this->makeRequest('GET', '/yanfaskes/master-item'));
        self::assertSame(200, $adminRes->status());
        self::assertStringContainsString('Master Butir Pemeriksaan FKTP', $adminRes->content());

        // Yanfaskes -> 200 + tampil per kelompok
        $_SESSION = [];
        $this->loginAs($app, 'yan_user', 'Secret123!', 'yanfaskes');
        $yanRes = $app->handle($this->makeRequest('GET', '/yanfaskes/master-item'));
        self::assertSame(200, $yanRes->status());
        self::assertStringContainsString('data-master-group="DOKUMEN"', $yanRes->content());
        self::assertStringContainsString('data-master-group="USG"', $yanRes->content());
        self::assertStringContainsString('data-master-group="ALAT"', $yanRes->content());
        self::assertStringContainsString('data-master-group="OBAT"', $yanRes->content());
        self::assertStringContainsString('data-master-group="KOMITMEN"', $yanRes->content());

        // Filter kelompok & pencarian
        $filteredRes = $app->handle($this->makeRequest('GET', '/yanfaskes/master-item', query: [
            'kelompok' => 'OBAT',
            'q' => '103',
        ]));
        self::assertSame(200, $filteredRes->status());
        self::assertStringContainsString('data-master-group="OBAT"', $filteredRes->content());
        self::assertStringNotContainsString('data-master-group="ALAT"', $filteredRes->content());
        self::assertStringContainsString('#103', $filteredRes->content());

        // Mutasi tanpa CSRF -> 419
        $firstId = (int) $this->pdo->query('SELECT id FROM rk_item ORDER BY kolom_no ASC LIMIT 1')->fetchColumn();
        $noCsrfToggle = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/master-item/' . $firstId . '/toggle-wajib',
            post: ['wajib' => '0'],
            headers: ['Accept' => 'application/json']
        ));
        self::assertSame(419, $noCsrfToggle->status());
    }

    public function testToggleWajibImmediatelyAffectsKelengkapanOnDashboardRekapAndDaftar(): void
    {
        $app = $this->makeApp();
        $userModel = new User();
        $userModel->create([
            'username' => 'yan_wajib',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);
        $this->loginAs($app, 'yan_wajib', 'Secret123!', 'yanfaskes');

        // Buat 1 FKTP dengan semua syarat wajib terisi terpenuhi KECUALI 1 butir OBAT (#103) yang bernilai TIDAK
        $this->pdo->exec(
            "INSERT INTO rk_faskes (kode, nama, kab_kota, tipe, jumlah_peserta, status_berkas, pic, jenis, tahun) "
            . "VALUES ('FK_WAJIB', 'PKM Uji Wajib', 'Kota Makassar', 'Puskesmas', 1500, 'TIDAK LENGKAP', 'PIC', 'FKTP', 2026)"
        );
        $faskesId = (int) $this->pdo->query("SELECT id FROM rk_faskes WHERE kode = 'FK_WAJIB'")->fetchColumn();

        $kelengkapan = new YanfaskesKelengkapanService($this->pdo);
        $requiredIds = $kelengkapan->getFktpRequiredItemIds();
        $targetItem = $this->pdo->query('SELECT id, kolom_no, nama FROM rk_item WHERE kolom_no = 103 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($targetItem);
        $targetItemId = (int) $targetItem['id'];
        self::assertContains($targetItemId, $requiredIds);

        $rows = $this->pdo->query('SELECT id, kelompok FROM rk_item WHERE id IN (' . implode(',', $requiredIds) . ')')->fetchAll(PDO::FETCH_ASSOC);
        $insNilai = $this->pdo->prepare('INSERT INTO rk_faskes_item (faskes_id, item_id, nilai) VALUES (?, ?, ?)');
        foreach ($rows as $row) {
            $rid = (int) $row['id'];
            if ($rid === $targetItemId) {
                $insNilai->execute([$faskesId, $rid, 'TIDAK']);
            } elseif (in_array($row['kelompok'], ['ALAT', 'OBAT', 'KOMITMEN'], true)) {
                $insNilai->execute([$faskesId, $rid, 'ADA']);
            } else {
                $insNilai->execute([$faskesId, $rid, 'Ada']);
            }
        }

        // Sebelum toggle: FKTP berstatus BELUM_LENGKAP pada Dashboard, Rekap, dan Daftar FKTP
        $dashBefore = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['jenis' => 'FKTP', 'tahun' => '2026']));
        self::assertSame(200, $dashBefore->status());
        self::assertStringContainsString('Belum Lengkap', $dashBefore->content());

        $rekapBefore = $app->handle($this->makeRequest('GET', '/yanfaskes/rekap', query: ['jenis' => 'FKTP', 'tahun' => '2026']));
        self::assertSame(200, $rekapBefore->status());
        self::assertStringContainsString('Belum Lengkap', $rekapBefore->content());

        $daftarBefore = $app->handle($this->makeRequest('GET', '/yanfaskes/daftar', query: ['jenis' => 'FKTP', 'tahun' => '2026']));
        self::assertSame(200, $daftarBefore->status());
        self::assertStringContainsString('Belum Lengkap', $daftarBefore->content());

        // Toggle #103 menjadi wajib = 0 via endpoint JSON + CSRF
        $csrf = Csrf::token();
        $toggleOff = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/master-item/' . $targetItemId . '/toggle-wajib',
            post: ['_csrf' => $csrf, 'wajib' => '0'],
            headers: ['Accept' => 'application/json', 'X-CSRF-Token' => $csrf]
        ));
        self::assertSame(200, $toggleOff->status());
        $payloadOff = json_decode($toggleOff->content(), true);
        self::assertTrue($payloadOff['ok'] ?? false);
        self::assertSame(0, (int) ($payloadOff['item']['wajib'] ?? -1));
        self::assertSame(count($requiredIds) - 1, (int) ($payloadOff['required_count'] ?? -1));

        // Verifikasi instance baru YanfaskesKelengkapanService langsung membaca perubahan DB
        $freshKelengkapan = (new YanfaskesKelengkapanService($this->pdo))->calculateFktp([$faskesId]);
        self::assertSame(YanfaskesKelengkapanService::STATUS_LENGKAP, $freshKelengkapan[$faskesId]['status']);
        self::assertSame(100, $freshKelengkapan[$faskesId]['persen']);

        // Verifikasi Dashboard, Rekap, dan Daftar FKTP langsung menampilkan LENGKAP tanpa clear cache manual
        $dashAfter = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['jenis' => 'FKTP', 'tahun' => '2026']));
        self::assertSame(200, $dashAfter->status());
        self::assertStringNotContainsString('PKM Uji Wajib</a>', $dashAfter->content());

        $rekapAfter = $app->handle($this->makeRequest('GET', '/yanfaskes/rekap', query: ['jenis' => 'FKTP', 'tahun' => '2026']));
        self::assertSame(200, $rekapAfter->status());
        self::assertStringNotContainsString('Belum Lengkap</span>', $rekapAfter->content());

        $daftarAfter = $app->handle($this->makeRequest('GET', '/yanfaskes/daftar', query: ['jenis' => 'FKTP', 'tahun' => '2026']));
        self::assertSame(200, $daftarAfter->status());
        self::assertStringNotContainsString('Belum Lengkap</span>', $daftarAfter->content());
        self::assertStringContainsString('100%', $daftarAfter->content());

        $detailAfter = $app->handle($this->makeRequest('GET', '/yanfaskes/faskes/' . $faskesId . '/detail'));
        self::assertSame(200, $detailAfter->status());
        self::assertStringContainsString('Seluruh ' . (count($requiredIds) - 1) . ' persyaratan terpenuhi', $detailAfter->content());

        // Toggle kembali menjadi wajib = 1 -> kembali BELUM_LENGKAP
        $toggleOn = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/master-item/' . $targetItemId . '/toggle-wajib',
            post: ['_csrf' => $csrf, 'wajib' => '1'],
            headers: ['Accept' => 'application/json', 'X-CSRF-Token' => $csrf]
        ));
        self::assertSame(200, $toggleOn->status());
        $revertedKelengkapan = (new YanfaskesKelengkapanService($this->pdo))->calculateFktp([$faskesId]);
        self::assertSame(YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP, $revertedKelengkapan[$faskesId]['status']);
    }

    public function testUpdateLabelPreservesKolomNoHeaderAsliAnd105ColumnCsvExport(): void
    {
        $app = $this->makeApp();
        $userModel = new User();
        $userModel->create([
            'username' => 'yan_label',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);
        $this->loginAs($app, 'yan_label', 'Secret123!', 'yanfaskes');

        $before = $this->pdo->query('SELECT id, kolom_no, nama, header_asli FROM rk_item WHERE kolom_no = 103 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($before);
        $itemId = (int) $before['id'];
        $origKolomNo = (int) $before['kolom_no'];
        $origHeaderAsli = (string) ($before['header_asli'] ?? '');

        $csrf = Csrf::token();

        // Validasi label kosong -> 422
        $emptyRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/master-item/' . $itemId . '/label',
            post: ['_csrf' => $csrf, 'nama' => '   '],
            headers: ['Accept' => 'application/json', 'X-CSRF-Token' => $csrf]
        ));
        self::assertSame(422, $emptyRes->status());

        // Update label tampilan yang valid
        $newLabel = 'Propranolol 10 mg (Label Baru)';
        $okRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/master-item/' . $itemId . '/label',
            post: ['_csrf' => $csrf, 'nama' => $newLabel],
            headers: ['Accept' => 'application/json', 'X-CSRF-Token' => $csrf]
        ));
        self::assertSame(200, $okRes->status());

        $after = $this->pdo->query('SELECT id, kolom_no, nama, header_asli FROM rk_item WHERE id = ' . $itemId)->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($after);
        self::assertSame($newLabel, (string) $after['nama']);
        self::assertSame($origKolomNo, (int) $after['kolom_no']);
        self::assertSame($origHeaderAsli, (string) ($after['header_asli'] ?? ''));

        // Pastikan ekspor CSV 105 kolom tetap utuh dan memakai header_asli bila tersedia
        $exportService = new YanfaskesExportService($this->pdo);
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        $exportService->writeFktpCsv($stream, 2026);
        rewind($stream);
        $csvContent = (string) stream_get_contents($stream);
        fclose($stream);

        $firstLine = strtok(ltrim($csvContent, "\xEF\xBB\xBF"), "\r\n");
        self::assertIsString($firstLine);
        $headers = str_getcsv($firstLine, ';');
        self::assertCount(105, $headers);
        if ($origHeaderAsli !== '') {
            self::assertSame($origHeaderAsli, $headers[102]);
        }
    }

    public function testViewAndJsFollowDesignAndSecurityStandards(): void
    {
        $viewSrc = (string) file_get_contents($this->basePath . '/app/Views/yanfaskes/master_item.php');
        $jsSrc = (string) file_get_contents($this->basePath . '/public/assets/js/yanfaskes.js');
        $ctrlSrc = (string) file_get_contents($this->basePath . '/app/Controllers/Yanfaskes/MasterItemController.php');

        self::assertStringNotContainsString('alert(', $viewSrc);
        self::assertStringNotContainsString('confirm(', $viewSrc);
        self::assertStringNotContainsString('window.alert', $jsSrc);
        self::assertStringNotContainsString('window.confirm', $jsSrc);
        self::assertStringNotContainsString('.innerHTML', $jsSrc);
        self::assertStringNotContainsString('SHOW COLUMNS', $ctrlSrc);
    }

    private function makeApp(): Application
    {
        return new Application($this->basePath);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     */
    private function makeRequest(
        string $method,
        string $path,
        array $query = [],
        array $post = [],
        array $headers = [],
    ): Request {
        $server = ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $path, 'REMOTE_ADDR' => '127.0.0.1'];
        foreach ($headers as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }

        return new Request(
            method: $method,
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: [],
            server: $server,
        );
    }

    private function loginAs(Application $app, string $username, string $password, string $expectedDivisi): void
    {
        $app->handle($this->makeRequest('GET', '/login'));
        $csrf = Csrf::token();
        $res = $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $csrf,
            'username' => $username,
            'password' => $password,
            'divisi' => $expectedDivisi,
        ]));
        self::assertSame(302, $res->status());
        self::assertSame($expectedDivisi, $_SESSION['divisi'] ?? null);
    }
}
