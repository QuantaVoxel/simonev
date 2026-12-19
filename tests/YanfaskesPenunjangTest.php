<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\User;
use App\Services\YanfaskesKelengkapanService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;

final class YanfaskesPenunjangTest extends TestCase
{
    private string $basePath;
    private string $testDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private PDO $pdo;
    private string $tmpUploadRoot;
    private string $berkasDir;
    private string $penunjangDir;

    /** @var array<int, string> */
    private array $tempFiles = [];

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

        $this->tmpUploadRoot = sys_get_temp_dir() . '/simonev_pj_test_' . bin2hex(random_bytes(4));
        $this->berkasDir = $this->tmpUploadRoot . '/berkas';
        $this->penunjangDir = $this->tmpUploadRoot . '/penunjang';
        mkdir($this->berkasDir, 0755, true);
        mkdir($this->penunjangDir, 0755, true);

        $this->testDbName = 'simonev_bpjs_pj_' . bin2hex(random_bytes(3));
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
        Config::set('upload.paths.berkas', $this->berkasDir);
        Config::set('upload.paths.penunjang', $this->penunjangDir);

        $runner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'local',
            dbConfig: $this->dbConfig,
            cachePath: sys_get_temp_dir() . '/simonev_pj_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_pj_bak_' . $this->testDbName,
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

        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        $this->removeDirectory($this->tmpUploadRoot);

        try {
            $serverPdo = Database::connectServer();
            $serverPdo->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $this->testDbName));
        } catch (\Throwable) {
        }

        parent::tearDown();
    }

    public function testNoLegacySeedNoRuntimeDdlNoIframeNoNativeDialogs(): void
    {
        $files = [
            $this->basePath . '/app/Models/Penunjang.php',
            $this->basePath . '/app/Services/PenunjangService.php',
            $this->basePath . '/app/Controllers/Yanfaskes/PenunjangController.php',
            $this->basePath . '/app/Views/yanfaskes/penunjang.php',
        ];

        foreach ($files as $path) {
            $content = file_get_contents($path);
            self::assertIsString($content);
            self::assertStringNotContainsStringIgnoringCase('rk_penunjang_seed', $content);
            self::assertStringNotContainsStringIgnoringCase('SHOW COLUMNS', $content);
            self::assertStringNotContainsStringIgnoringCase('CREATE TABLE', $content);
            self::assertStringNotContainsStringIgnoringCase('<iframe', $content);
            self::assertDoesNotMatchRegularExpression('/\b(alert|confirm)\s*\(/i', $content);
        }

        // Pastikan tabel rk_penunjang tidak di-auto-seed
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM rk_penunjang')->fetchColumn());
    }

    public function testAuthRoleAndCsrfProtectionOnPenunjangRoutes(): void
    {
        $userModel = new User();
        $userModel->create([
            'username' => 'pkp_pj',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $userModel->create([
            'username' => 'yan_pj',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);

        $app = $this->makeApp();

        // Guest ditolak
        $guestHtml = $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang'));
        self::assertSame(302, $guestHtml->status());
        $guestJson = $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang', server: ['HTTP_ACCEPT' => 'application/json']));
        self::assertSame(401, $guestJson->status());

        // Divisi lain (PKP) ditolak 403
        $this->loginAs($app, 'pkp_pj', 'Secret123!', 'pkp');
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang'))->status());

        // Yanfaskes diizinkan, POST tanpa CSRF ditolak 419 JSON
        $_SESSION = [];
        $this->loginAs($app, 'yan_pj', 'Secret123!', 'yanfaskes');

        $okGet = $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang'));
        self::assertSame(200, $okGet->status());

        $noCsrf = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/penunjang',
            post: ['jenis' => 'APOTEK', 'kode_faskes' => 'APT99', 'nama_faskes' => 'Apotek Uji'],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(419, $noCsrf->status());
    }

    public function testCrudChecklistAndSchemaV2StatusesForApotekLabOptik(): void
    {
        $userModel = new User();
        $userModel->create([
            'username' => 'yan_crud',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);

        $app = $this->makeApp();
        $this->loginAs($app, 'yan_crud', 'Secret123!', 'yanfaskes');
        $csrf = Csrf::token();

        // 1. Tambah APOTEK (default berkas_status = BELUM, after = detail -> redirect ke /yanfaskes/penunjang/{id})
        $resAddApt = $app->handle($this->makeRequest('POST', '/yanfaskes/penunjang', post: [
            '_csrf' => $csrf,
            'jenis' => 'APOTEK',
            'tahun' => '2026',
            'kode_faskes' => 'APT001',
            'nama_faskes' => 'Apotek Sehat Sentosa',
            'kab_kota' => 'Kota Makassar',
            'berkas_status' => '',
            'self_assessment' => '92',
            'tgl_rekredensialing' => '2026-04-15',
            'rekred_berkas_status' => 'LENGKAP',
            'after' => 'detail',
        ]));
        self::assertSame(302, $resAddApt->status());

        $aptRow = $this->pdo->query("SELECT * FROM rk_penunjang WHERE kode_faskes = 'APT001'")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($aptRow);
        self::assertSame('APOTEK', $aptRow['jenis']);
        self::assertSame('BELUM', $aptRow['berkas_status']);
        self::assertSame('92', $aptRow['self_assessment']);
        self::assertSame('2026-04-15', $aptRow['tgl_rekredensialing']);
        self::assertSame('LENGKAP', $aptRow['rekred_berkas_status']);
        self::assertNull($aptRow['alamat']);
        $aptId = (int) $aptRow['id'];
        self::assertStringContainsString('/yanfaskes/penunjang/' . $aptId, $resAddApt->headers()['Location'] ?? '');

        // Duplikat kode di jenis & tahun sama ditolak (422 JSON)
        $dupRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/penunjang',
            post: [
                '_csrf' => $csrf,
                'jenis' => 'APOTEK',
                'tahun' => '2026',
                'kode_faskes' => 'APT001',
                'nama_faskes' => 'Apotek Duplikat',
            ],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(422, $dupRes->status());

        // 2. Update detail & checklist APOTEK (9 butir k_1..k_9)
        // k_1 = ADA, k_2 = '' + tanggal terisi -> otomatis ADA, k_3 = TIDAK_ADA, k_4..k_9 = '' -> NULL di DB
        $resUpdApt = $app->handle($this->makeRequest('POST', '/yanfaskes/penunjang/' . $aptId, post: [
            '_csrf' => $csrf,
            'jenis' => 'APOTEK',
            'kode_faskes' => 'APT001',
            'nama_faskes' => 'Apotek Sehat Sentosa Baru',
            'kab_kota' => 'Kota Makassar',
            'berkas_status' => 'TIDAK_LENGKAP',
            'self_assessment' => '95',
            'tgl_rekredensialing' => '2026-05-01',
            'rekred_berkas_status' => 'BELUM',
            'item_status' => [
                'k_1' => 'ADA',
                'k_2' => '',
                'k_3' => 'TIDAK_ADA',
                'k_4' => '',
            ],
            'item_tanggal' => [
                'k_2' => '2026-05-02',
            ],
            'item_catatan' => [
                'k_3' => 'SIP dalam proses perpanjangan',
            ],
        ]));
        self::assertSame(302, $resUpdApt->status());

        $nilaiStmt = $this->pdo->prepare('SELECT item_key, status, tanggal, catatan FROM rk_penunjang_nilai WHERE penunjang_id = ?');
        $nilaiStmt->execute([$aptId]);
        $nilaiMap = [];
        foreach ($nilaiStmt->fetchAll(PDO::FETCH_ASSOC) as $nr) {
            $nilaiMap[(string) $nr['item_key']] = $nr;
        }
        self::assertCount(9, $nilaiMap);
        self::assertSame('ADA', $nilaiMap['k_1']['status']);
        self::assertSame('ADA', $nilaiMap['k_2']['status']);
        self::assertSame('2026-05-02', $nilaiMap['k_2']['tanggal']);
        self::assertSame('TIDAK_ADA', $nilaiMap['k_3']['status']);
        self::assertSame('SIP dalam proses perpanjangan', $nilaiMap['k_3']['catatan']);
        self::assertNull($nilaiMap['k_4']['status']);

        // Kelengkapan: 3 terisi dari 9 -> Sedang dalam Proses
        $klSvc = new YanfaskesKelengkapanService($this->pdo);
        $klApt = $klSvc->calculatePenunjangRow('APOTEK', $nilaiMap);
        self::assertSame(YanfaskesKelengkapanService::STATUS_PROSES, $klApt['status']);
        self::assertSame(9, $klApt['total']);
        self::assertSame(3, $klApt['terisi']);
        self::assertSame(2, $klApt['terpenuhi']);

        // Halaman detail penuh menampilkan 9 butir, tanpa iframe, dan ada modal confirm
        $detailPage = $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang/' . $aptId));
        self::assertSame(200, $detailPage->status());
        self::assertStringContainsString('Apotek Sehat Sentosa Baru', $detailPage->content());
        self::assertStringContainsString('item_status[k_9]', $detailPage->content());
        self::assertStringNotContainsString('<iframe', $detailPage->content());

        // Fallback ?detail={id} (kompatibel dengan defaultBack PenunjangBerkasController)
        $detailViaQuery = $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang', query: ['jenis' => 'APOTEK', 'detail' => (string) $aptId]));
        self::assertSame(200, $detailViaQuery->status());
        self::assertStringContainsString('Apotek Sehat Sentosa Baru', $detailViaQuery->content());

        // 3. Tambah LAB (6 butir + alamat, kecamatan, kelurahan) & simpan semua 6 ADA -> LENGKAP
        $resAddLab = $app->handle($this->makeRequest('POST', '/yanfaskes/penunjang', post: [
            '_csrf' => $csrf,
            'jenis' => 'LAB',
            'tahun' => '2026',
            'kode_faskes' => 'LAB001',
            'nama_faskes' => 'Lab Klinik Prodia',
            'kab_kota' => 'Kota Makassar',
            'alamat' => 'Jl. Jend. Sudirman No. 1',
            'kecamatan' => 'Ujung Pandang',
            'kelurahan' => 'Pisang Utara',
            'berkas_status' => 'LENGKAP',
            'after' => 'list',
        ]));
        self::assertSame(302, $resAddLab->status());
        self::assertStringContainsString('/yanfaskes/penunjang?jenis=LAB', $resAddLab->headers()['Location'] ?? '');

        $labRow = $this->pdo->query("SELECT * FROM rk_penunjang WHERE kode_faskes = 'LAB001'")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($labRow);
        self::assertSame('Jl. Jend. Sudirman No. 1', $labRow['alamat']);
        self::assertSame('Ujung Pandang', $labRow['kecamatan']);
        self::assertSame('Pisang Utara', $labRow['kelurahan']);
        $labId = (int) $labRow['id'];

        $app->handle($this->makeRequest('POST', '/yanfaskes/penunjang/' . $labId, post: [
            '_csrf' => $csrf,
            'jenis' => 'LAB',
            'kode_faskes' => 'LAB001',
            'nama_faskes' => 'Lab Klinik Prodia',
            'kab_kota' => 'Kota Makassar',
            'alamat' => 'Jl. Jend. Sudirman No. 1',
            'kecamatan' => 'Ujung Pandang',
            'kelurahan' => 'Pisang Utara',
            'berkas_status' => 'LENGKAP',
            'item_status' => [
                'k_1' => 'ADA',
                'k_2' => 'ADA',
                'k_3' => 'ADA',
                'k_4' => 'ADA',
                'k_5' => 'ADA',
                'k_6' => 'ADA',
            ],
        ]));
        $labNilaiCount = (int) $this->pdo->query("SELECT COUNT(*) FROM rk_penunjang_nilai WHERE penunjang_id = $labId")->fetchColumn();
        self::assertSame(6, $labNilaiCount);

        // 4. Tambah OPTIK (9 butir)
        $resAddOpt = $app->handle($this->makeRequest('POST', '/yanfaskes/penunjang', post: [
            '_csrf' => $csrf,
            'jenis' => 'OPTIK',
            'tahun' => '2026',
            'kode_faskes' => 'OPT001',
            'nama_faskes' => 'Optik Melawai',
            'kab_kota' => 'Kab. Gowa',
            'berkas_status' => 'BELUM',
            'after' => 'detail',
        ]));
        self::assertSame(302, $resAddOpt->status());
        $optId = (int) $this->pdo->query("SELECT id FROM rk_penunjang WHERE kode_faskes = 'OPT001'")->fetchColumn();
        $optPage = $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang/' . $optId));
        self::assertSame(200, $optPage->status());
        self::assertStringContainsString('item_status[k_9]', $optPage->content());
        self::assertStringContainsString('Surat Izin Refraksionis Optisien (SIRO)', $optPage->content());
    }

    public function testMultiFilterPagination25RowsCopyYearAndCascadeDeleteWithFiles(): void
    {
        $userModel = new User();
        $yanUserId = $userModel->create([
            'username' => 'yan_full',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);

        // Seed 30 OPTIK pada tahun 2026 untuk uji paginasi 25 baris & filter
        $ins = $this->pdo->prepare(
            "INSERT INTO rk_penunjang (jenis, tahun, kode_faskes, nama_faskes, kab_kota, berkas_status) "
            . "VALUES ('OPTIK', 2026, ?, ?, ?, ?)"
        );
        $insNilai = $this->pdo->prepare(
            'INSERT INTO rk_penunjang_nilai (penunjang_id, item_key, status) VALUES (?, ?, ?)'
        );

        for ($i = 1; $i <= 30; $i++) {
            $kode = sprintf('OPT%03d', $i);
            $kab = $i <= 20 ? 'Kota Makassar' : 'Kab. Maros';
            $status = $i === 1 ? 'LENGKAP' : ($i === 2 ? 'TIDAK_LENGKAP' : 'BELUM');
            $ins->execute([$kode, 'Optik Mitra ' . $i, $kab, $status]);
            $pid = (int) $this->pdo->lastInsertId();

            // OPT001 dibuat lengkap seluruh 9 butir; OPT002 dibuat TIDAK_ADA semua 9 butir
            if ($i === 1) {
                for ($k = 1; $k <= 9; $k++) {
                    $insNilai->execute([$pid, 'k_' . $k, 'ADA']);
                }
            } elseif ($i === 2) {
                for ($k = 1; $k <= 9; $k++) {
                    $insNilai->execute([$pid, 'k_' . $k, 'TIDAK_ADA']);
                }
            }
        }

        $app = $this->makeApp();
        $this->loginAs($app, 'yan_full', 'Secret123!', 'yanfaskes');
        $csrf = Csrf::token();

        // Uji paginasi halaman 1 (25 baris) & halaman 2 (5 baris)
        $p1 = $app->handle($this->makeRequest(
            'GET',
            '/yanfaskes/penunjang',
            query: ['jenis' => 'OPTIK', 'tahun' => '2026', 'page' => '1'],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $p1->status());
        $p1Json = json_decode($p1->content(), true);
        self::assertCount(25, $p1Json['items'] ?? []);
        self::assertSame(30, $p1Json['pagination']['total'] ?? 0);
        self::assertSame(2, $p1Json['pagination']['totalPages'] ?? 0);

        $p2 = $app->handle($this->makeRequest(
            'GET',
            '/yanfaskes/penunjang',
            query: ['jenis' => 'OPTIK', 'tahun' => '2026', 'page' => '2'],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        $p2Json = json_decode($p2->content(), true);
        self::assertCount(5, $p2Json['items'] ?? []);

        // Uji filter multi-kriteria (kab + kl + status + q)
        $filtered = $app->handle($this->makeRequest(
            'GET',
            '/yanfaskes/penunjang',
            query: [
                'jenis' => 'OPTIK',
                'tahun' => '2026',
                'kab' => 'Kota Makassar',
                'kl' => YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP,
                'status' => 'TIDAK_LENGKAP',
                'q' => 'OPT002',
            ],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        $filteredJson = json_decode($filtered->content(), true);
        self::assertCount(1, $filteredJson['items'] ?? []);
        self::assertSame('OPT002', $filteredJson['items'][0]['kode_faskes'] ?? null);

        // Uji Salin dari Tahun Lain (2026 -> 2027), dengan 1 kode sudah ada di 2027 tidak tertimpa
        $this->pdo->exec(
            "INSERT INTO rk_penunjang (jenis, tahun, kode_faskes, nama_faskes, kab_kota, berkas_status) "
            . "VALUES ('OPTIK', 2027, 'OPT001', 'Optik Sudah Ada 2027', 'Kota Makassar', 'LENGKAP')"
        );

        $copyRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/penunjang/salin-tahun',
            post: [
                '_csrf' => $csrf,
                'jenis' => 'OPTIK',
                'tahun' => '2027',
                'sumber_tahun' => '2026',
            ],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $copyRes->status());
        $copyJson = json_decode($copyRes->content(), true);
        self::assertSame(29, $copyJson['copied'] ?? 0);
        self::assertSame(
            'Optik Sudah Ada 2027',
            $this->pdo->query("SELECT nama_faskes FROM rk_penunjang WHERE jenis = 'OPTIK' AND tahun = 2027 AND kode_faskes = 'OPT001'")->fetchColumn()
        );
        self::assertSame(
            'BELUM',
            $this->pdo->query("SELECT berkas_status FROM rk_penunjang WHERE jenis = 'OPTIK' AND tahun = 2027 AND kode_faskes = 'OPT002'")->fetchColumn()
        );

        // Uji unggah berkas ke OPT001 (2026) -> uploaded_by terisi -> hapus faskes via POST _method=DELETE menghapus file fisik
        $opt1Id = (int) $this->pdo->query("SELECT id FROM rk_penunjang WHERE jenis = 'OPTIK' AND tahun = 2026 AND kode_faskes = 'OPT001'")->fetchColumn();
        $pdfTmp = $this->createTempFile("%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
        $upRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/penunjang/berkas/upload',
            post: [
                '_csrf' => $csrf,
                'penunjang_id' => (string) $opt1Id,
                'jenis' => 'OPTIK',
                'item_key' => 'k_3',
            ],
            files: [
                'berkas' => [
                    'name' => 'Izin_Optik.pdf',
                    'tmp_name' => $pdfTmp,
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($pdfTmp),
                ],
            ],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $upRes->status());

        $berkasRow = $this->pdo->query("SELECT * FROM rk_penunjang_berkas WHERE penunjang_id = $opt1Id")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($berkasRow);
        self::assertSame($yanUserId, (int) $berkasRow['uploaded_by']);
        $storedPath = $this->penunjangDir . '/' . $berkasRow['nama_simpan'];
        self::assertFileExists($storedPath);

        // Uji Salin Tahun gagal jika tahun sumber kosong atau sama dengan target
        $emptyCopyRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/penunjang/salin-tahun',
            post: [
                '_csrf' => $csrf,
                'jenis' => 'OPTIK',
                'tahun' => '2027',
                'sumber_tahun' => '2025',
            ],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(422, $emptyCopyRes->status());

        // Hapus penunjang via POST _method=DELETE (seperti form dengan #smvConfirmModal)
        $delRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/penunjang/' . $opt1Id,
            post: ['_csrf' => $csrf, '_method' => 'DELETE', 'jenis' => 'OPTIK']
        ));
        self::assertSame(302, $delRes->status());
        self::assertFalse($this->pdo->query("SELECT * FROM rk_penunjang WHERE id = $opt1Id")->fetch());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM rk_penunjang_nilai WHERE penunjang_id = $opt1Id")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM rk_penunjang_berkas WHERE penunjang_id = $opt1Id")->fetchColumn());
        self::assertFileDoesNotExist($storedPath);
    }

    private function makeApp(): Application
    {
        $app = new Application($this->basePath);
        Config::set('database.host', $this->dbConfig['host']);
        Config::set('database.port', $this->dbConfig['port']);
        Config::set('database.database', $this->testDbName);
        Config::set('database.username', $this->dbConfig['username']);
        Config::set('database.password', $this->dbConfig['password']);
        Config::set('upload.paths.berkas', $this->berkasDir);
        Config::set('upload.paths.penunjang', $this->penunjangDir);
        Database::setConnection($this->pdo);

        return $app;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @param array<string, mixed> $server
     */
    private function makeRequest(
        string $method,
        string $path,
        array $query = [],
        array $post = [],
        array $files = [],
        array $server = [],
    ): Request {
        return new Request(
            method: strtoupper($method),
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: $files,
            server: array_merge(['REQUEST_METHOD' => strtoupper($method), 'REQUEST_URI' => $path], $server),
        );
    }

    private function loginAs(Application $app, string $username, string $password, string $divisi): void
    {
        $token = Csrf::token();
        $res = $app->handle($this->makeRequest('POST', '/login', post: [
            '_csrf' => $token,
            'username' => $username,
            'password' => $password,
            'divisi' => $divisi,
        ]));
        self::assertSame(302, $res->status());
    }

    private function createTempFile(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'smv_pj_');
        self::assertIsString($path);
        file_put_contents($path, $bytes);
        $this->tempFiles[] = $path;
        return $path;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($full)) {
                $this->removeDirectory($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($dir);
    }
}
