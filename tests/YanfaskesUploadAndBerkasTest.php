<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\User;
use App\Services\UploadService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use InvalidArgumentException;
use PDO;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

final class YanfaskesUploadAndBerkasTest extends TestCase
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

        $this->tmpUploadRoot = sys_get_temp_dir() . '/simonev_upload_test_' . bin2hex(random_bytes(4));
        $this->berkasDir = $this->tmpUploadRoot . '/berkas';
        $this->penunjangDir = $this->tmpUploadRoot . '/penunjang';
        mkdir($this->berkasDir, 0755, true);
        mkdir($this->penunjangDir, 0755, true);

        $this->testDbName = 'simonev_bpjs_upl_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_upl_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_upl_bak_' . $this->testDbName,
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

    public function testUploadConfigAndStorageHtaccessFollowSec04(): void
    {
        Config::reload($this->basePath . '/config');

        self::assertSame(15 * 1024 * 1024, Config::get('upload.max_bytes'));
        self::assertSame(['pdf', 'jpg', 'jpeg', 'png', 'webp'], Config::get('upload.inline_extensions'));

        $mimeMap = Config::get('upload.allowed_mime_map');
        self::assertIsArray($mimeMap);
        foreach (['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx'] as $ext) {
            self::assertArrayHasKey($ext, $mimeMap);
        }

        $berkasPath = str_replace('\\', '/', (string) Config::get('upload.paths.berkas'));
        $penunjangPath = str_replace('\\', '/', (string) Config::get('upload.paths.penunjang'));
        $publicPath = str_replace('\\', '/', $this->basePath . '/public');
        self::assertStringStartsNotWith($publicPath . '/', $berkasPath);
        self::assertStringStartsNotWith($publicPath . '/', $penunjangPath);

        $htaccess = file_get_contents($this->basePath . '/storage/.htaccess');
        self::assertIsString($htaccess);
        self::assertStringContainsString('Require all denied', $htaccess);
    }

    public function testUploadServiceStoresValidFilesAndDetectsMimeWithFinfo(): void
    {
        $service = $this->makeUploadService();

        $pdfTmp = $this->createTempFile($this->samplePdfBytes());
        $pdfRes = $service->store([
            'name' => "../../Dokumen \"SIP\"\r\n2026.pdf",
            'tmp_name' => $pdfTmp,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($pdfTmp),
        ], UploadService::CATEGORY_BERKAS);

        self::assertSame('Dokumen SIP2026.pdf', $pdfRes['nama_asli']);
        self::assertSame('pdf', $pdfRes['ext']);
        self::assertSame('application/pdf', $pdfRes['mime_type']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.pdf$/', $pdfRes['nama_simpan']);
        self::assertFileExists($pdfRes['abs_path']);
        self::assertTrue($service->canPreviewInline($pdfRes['nama_asli'], $pdfRes['mime_type']));

        // XLSX valid via PhpSpreadsheet
        $xlsxTmp = $this->createTempXlsxFile();
        $xlsxRes = $service->store([
            'name' => 'Rekap_Penunjang.xlsx',
            'tmp_name' => $xlsxTmp,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($xlsxTmp),
        ], UploadService::CATEGORY_PENUNJANG);

        self::assertSame('xlsx', $xlsxRes['ext']);
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $xlsxRes['mime_type']
        );
        self::assertFalse($service->canPreviewInline($xlsxRes['nama_asli'], $xlsxRes['mime_type']));

        // Path traversal pada resolvePath & delete harus ditolak
        self::assertNull($service->resolvePath(UploadService::CATEGORY_BERKAS, '../../.env'));
        self::assertFalse($service->delete(UploadService::CATEGORY_BERKAS, '../.htaccess'));
        self::assertTrue($service->delete(UploadService::CATEGORY_BERKAS, $pdfRes['nama_simpan']));
        self::assertFileDoesNotExist($pdfRes['abs_path']);
    }

    public function testUploadServiceRejectsFakePhpExtensionsOversizeAndEmptyFiles(): void
    {
        $service = $this->makeUploadService();

        // File PHP disamarkan menjadi .jpg
        $phpAsJpg = $this->createTempFile("<?php system(\$_GET['cmd']); ?>");
        try {
            $service->store([
                'name' => 'shell.jpg',
                'tmp_name' => $phpAsJpg,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($phpAsJpg),
            ], UploadService::CATEGORY_BERKAS);
            self::fail('File .php yang diubah ke .jpg seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('tidak valid', strtolower($e->getMessage()));
            self::assertStringContainsString('.jpg', $e->getMessage());
        }

        // File PHP disamarkan menjadi .pdf
        $phpAsPdf = $this->createTempFile("<?php phpinfo(); ?>");
        try {
            $service->store([
                'name' => 'exploit.pdf',
                'tmp_name' => $phpAsPdf,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($phpAsPdf),
            ], UploadService::CATEGORY_PENUNJANG);
            self::fail('File .php yang diubah ke .pdf seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('.pdf', $e->getMessage());
        }

        // Ekstensi .php ditolak langsung
        $phpReal = $this->createTempFile("<?php echo 1; ?>");
        try {
            $service->store([
                'name' => 'backdoor.php',
                'tmp_name' => $phpReal,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($phpReal),
            ], UploadService::CATEGORY_BERKAS);
            self::fail('Ekstensi .php seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('tidak didukung', strtolower($e->getMessage()));
        }

        // Ukuran melebihi 15 MB ditolak
        $oversizeTmp = $this->createTempFile($this->samplePdfBytes());
        try {
            $service->store([
                'name' => 'besar.pdf',
                'tmp_name' => $oversizeTmp,
                'error' => UPLOAD_ERR_OK,
                'size' => (15 * 1024 * 1024) + 1,
            ], UploadService::CATEGORY_BERKAS);
            self::fail('File > 15 MB seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('15 MB', $e->getMessage());
        }

        // UPLOAD_ERR_INI_SIZE ditolak
        try {
            $service->store([
                'name' => 'besar.pdf',
                'tmp_name' => '',
                'error' => UPLOAD_ERR_INI_SIZE,
                'size' => 0,
            ], UploadService::CATEGORY_BERKAS);
            self::fail('UPLOAD_ERR_INI_SIZE seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('15 MB', $e->getMessage());
        }

        // File kosong (0 byte) ditolak
        $emptyTmp = $this->createTempFile('');
        try {
            $service->store([
                'name' => 'kosong.pdf',
                'tmp_name' => $emptyTmp,
                'error' => UPLOAD_ERR_OK,
                'size' => 0,
            ], UploadService::CATEGORY_BERKAS);
            self::fail('File 0 byte seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('minimal 1 byte', strtolower($e->getMessage()));
        }
    }

    public function testBerkasAndPenunjangEndpointsEnforceAuthRoleCsrfSec04AndUserId(): void
    {
        $userModel = new User();
        $pkpUserId = $userModel->create([
            'username' => 'pkp_user',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        self::assertGreaterThan(0, $pkpUserId);

        $yanUserId = $userModel->create([
            'username' => 'yan_user',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);

        // Seed 1 FKTP, 1 FKRTL, dan 1 Penunjang Apotek
        $this->pdo->exec(
            "INSERT INTO rk_faskes (kode, nama, kab_kota, tipe, jenis, tahun, status_berkas) VALUES "
            . "('FKTP01', 'Puskesmas Tamalate', 'Kota Makassar', 'Puskesmas', 'FKTP', 2026, 'BELUM'),"
            . "('FKRTL01', 'RS Umum Daya', 'Kota Makassar', 'RS Umum Kelas B', 'FKRTL', 2026, 'BELUM')"
        );
        $fktpId = (int) $this->pdo->query("SELECT id FROM rk_faskes WHERE kode = 'FKTP01'")->fetchColumn();
        $fkrtlId = (int) $this->pdo->query("SELECT id FROM rk_faskes WHERE kode = 'FKRTL01'")->fetchColumn();

        $fktpDokumenId = (int) $this->pdo->query("SELECT id FROM rk_item WHERE kelompok = 'DOKUMEN' ORDER BY kolom_no LIMIT 1")->fetchColumn();
        $fktpUsgId = (int) $this->pdo->query("SELECT id FROM rk_item WHERE kelompok = 'USG' ORDER BY kolom_no LIMIT 1")->fetchColumn();
        $fkrtlInputId = (int) $this->pdo->query("SELECT id FROM rk_fkrtl_item WHERE tipe = 'INPUT' ORDER BY urut LIMIT 1")->fetchColumn();
        $fkrtlJudulId = (int) $this->pdo->query("SELECT id FROM rk_fkrtl_item WHERE tipe = 'JUDUL' ORDER BY urut LIMIT 1")->fetchColumn();

        $this->pdo->exec(
            "INSERT INTO rk_penunjang (jenis, tahun, kode_faskes, nama_faskes, kab_kota, berkas_status) VALUES "
            . "('APOTEK', 2026, 'APT01', 'Apotek Nusantara', 'Kota Makassar', 'BELUM')"
        );
        $penunjangId = (int) $this->pdo->lastInsertId();

        $app = $this->makeApp();

        // 1. Belum login: web -> 302 /login, JSON -> 401
        $guestView = $app->handle($this->makeRequest('GET', '/yanfaskes/berkas/1'));
        self::assertSame(302, $guestView->status());
        $guestJson = $app->handle($this->makeRequest(
            'GET',
            '/yanfaskes/penunjang/berkas/1',
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(401, $guestJson->status());

        // 2. Divisi lain (PKP) -> 403
        $this->loginAs($app, 'pkp_user', 'Secret123!', 'pkp');
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes/berkas/1'))->status());
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang/berkas/1'))->status());

        // 3. Login sebagai Yanfaskes
        $_SESSION = [];
        $this->loginAs($app, 'yan_user', 'Secret123!', 'yanfaskes');
        $csrf = Csrf::token();

        // Tanpa CSRF ditolak (419 JSON / 403 HTML)
        $noCsrf = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/berkas/upload',
            post: ['faskes_id' => (string) $fktpId, 'jenis' => 'FKTP', 'item_id' => (string) $fktpDokumenId],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(419, $noCsrf->status());

        // Validasi item_id FKTP (bukan kelompok DOKUMEN -> 422) & FKRTL (bukan tipe INPUT -> 422)
        $invalidFktpItem = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/berkas/upload',
            post: ['_csrf' => $csrf, 'faskes_id' => (string) $fktpId, 'jenis' => 'FKTP', 'item_id' => (string) $fktpUsgId],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(422, $invalidFktpItem->status());

        $invalidFkrtlItem = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/berkas/upload',
            post: ['_csrf' => $csrf, 'faskes_id' => (string) $fkrtlId, 'jenis' => 'FKRTL', 'item_id' => (string) $fkrtlJudulId],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(422, $invalidFkrtlItem->status());

        // Upload .php disamarkan jadi .jpg ditolak (422)
        $fakeJpg = $this->createTempFile("<?php echo 'hacked'; ?>");
        $fakeRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/berkas/upload',
            post: ['_csrf' => $csrf, 'faskes_id' => (string) $fktpId, 'jenis' => 'FKTP', 'item_id' => (string) $fktpDokumenId],
            files: [
                'berkas' => [
                    'name' => 'palsu.jpg',
                    'tmp_name' => $fakeJpg,
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($fakeJpg),
                ],
            ],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(422, $fakeRes->status());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM rk_berkas')->fetchColumn());

        // Upload PDF valid ke FKTP (dengan karakter " \r \n pada nama asli untuk uji sanitasi Content-Disposition)
        $validPdf = $this->createTempFile($this->samplePdfBytes());
        $fktpUp = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/berkas/upload',
            post: ['_csrf' => $csrf, 'faskes_id' => (string) $fktpId, 'jenis' => 'FKTP', 'item_id' => (string) $fktpDokumenId],
            files: [
                'berkas' => [
                    'name' => "Surat\"Izin\r\nFKTP.pdf",
                    'tmp_name' => $validPdf,
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($validPdf),
                ],
            ],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $fktpUp->status());
        $fktpJson = json_decode($fktpUp->content(), true);
        self::assertTrue($fktpJson['ok'] ?? false);
        $berkasId = (int) ($fktpJson['file']['id'] ?? 0);
        self::assertGreaterThan(0, $berkasId);

        $rowBerkas = $this->pdo->query("SELECT * FROM rk_berkas WHERE id = $berkasId")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($rowBerkas);
        self::assertSame($yanUserId, (int) $rowBerkas['diunggah_oleh']);
        self::assertFileExists($this->berkasDir . '/' . $rowBerkas['nama_file']);

        // Lihat PDF -> header nosniff + inline + Content-Disposition bebas ", \r, \n
        $viewPdf = $app->handle($this->makeRequest('GET', '/yanfaskes/berkas/' . $berkasId, query: ['view' => '1']));
        self::assertSame(200, $viewPdf->status());
        self::assertSame('nosniff', $viewPdf->headers()['X-Content-Type-Options'] ?? null);
        $disp = $viewPdf->headers()['Content-Disposition'] ?? '';
        self::assertStringStartsWith('inline; filename="', $disp);
        self::assertStringNotContainsString("\r", $disp);
        self::assertStringNotContainsString("\n", $disp);
        self::assertSame(2, substr_count($disp, '"'));

        // Unduh paksa (?dl=1) -> attachment
        $dlPdf = $app->handle($this->makeRequest('GET', '/yanfaskes/berkas/' . $berkasId, query: ['dl' => '1']));
        self::assertStringStartsWith('attachment; filename="', $dlPdf->headers()['Content-Disposition'] ?? '');

        // Upload XLSX valid ke FKRTL -> selalu attachment meskipun ?view=1
        $validXlsx = $this->createTempXlsxFile();
        $fkrtlUp = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/berkas/upload',
            post: ['_csrf' => $csrf, 'faskes_id' => (string) $fkrtlId, 'jenis' => 'FKRTL', 'item_id' => (string) $fkrtlInputId],
            files: [
                'berkas' => [
                    'name' => 'Lampiran_FKRTL.xlsx',
                    'tmp_name' => $validXlsx,
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($validXlsx),
                ],
            ],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $fkrtlUp->status());
        $fkrtlJson = json_decode($fkrtlUp->content(), true);
        $fkrtlBerkasId = (int) ($fkrtlJson['file']['id'] ?? 0);
        $viewXlsx = $app->handle($this->makeRequest('GET', '/yanfaskes/berkas/' . $fkrtlBerkasId, query: ['view' => '1']));
        self::assertSame(200, $viewXlsx->status());
        self::assertSame('nosniff', $viewXlsx->headers()['X-Content-Type-Options'] ?? null);
        self::assertStringStartsWith('attachment; filename="', $viewXlsx->headers()['Content-Disposition'] ?? '');

        // Hapus berkas FKTP -> DB dan file fisik ikut terhapus
        $delRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/berkas/' . $berkasId . '/hapus',
            post: ['_csrf' => $csrf],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $delRes->status());
        self::assertFalse($this->pdo->query("SELECT * FROM rk_berkas WHERE id = $berkasId")->fetch());
        self::assertFileDoesNotExist($this->berkasDir . '/' . $rowBerkas['nama_file']);

        // 4. Penunjang: uji bug fix uploaded_by === $_SESSION['user_id'] & keamanan berkas
        $pjPdf = $this->createTempFile($this->samplePdfBytes());
        $pjUp = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/penunjang/berkas/upload',
            post: [
                '_csrf' => $csrf,
                'penunjang_id' => (string) $penunjangId,
                'jenis' => 'APOTEK',
                'item_key' => 'k_2',
                'back' => '/yanfaskes/penunjang?jenis=APOTEK&detail=' . $penunjangId,
            ],
            files: [
                'berkas' => [
                    'name' => 'Izin_Apotek.pdf',
                    'tmp_name' => $pjPdf,
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($pjPdf),
                ],
            ]
        ));
        self::assertSame(302, $pjUp->status());

        $rowPj = $this->pdo->query('SELECT * FROM rk_penunjang_berkas ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($rowPj);
        self::assertSame($yanUserId, (int) $rowPj['uploaded_by']);
        self::assertSame('application/pdf', $rowPj['mime_type']);
        self::assertFileExists($this->penunjangDir . '/' . $rowPj['nama_simpan']);

        $pjView = $app->handle($this->makeRequest(
            'GET',
            '/yanfaskes/penunjang/berkas/' . $rowPj['id'],
            query: ['view' => '1']
        ));
        self::assertSame(200, $pjView->status());
        self::assertSame('nosniff', $pjView->headers()['X-Content-Type-Options'] ?? null);
        self::assertStringStartsWith('inline; filename="Izin_Apotek.pdf"', $pjView->headers()['Content-Disposition'] ?? '');

        // Hapus berkas penunjang
        $pjDel = $app->handle($this->makeRequest(
            'DELETE',
            '/yanfaskes/penunjang/berkas/' . $rowPj['id'],
            post: ['_csrf' => $csrf],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $pjDel->status());
        self::assertFalse($this->pdo->query('SELECT * FROM rk_penunjang_berkas WHERE id = ' . (int) $rowPj['id'])->fetch());
        self::assertFileDoesNotExist($this->penunjangDir . '/' . $rowPj['nama_simpan']);
    }

    private function makeUploadService(): UploadService
    {
        return new UploadService([
            'max_bytes' => 15 * 1024 * 1024,
            'allowed_mime_map' => Config::get('upload.allowed_mime_map'),
            'inline_extensions' => Config::get('upload.inline_extensions'),
            'paths' => [
                UploadService::CATEGORY_BERKAS => $this->berkasDir,
                UploadService::CATEGORY_PENUNJANG => $this->penunjangDir,
            ],
        ], false);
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
        $path = tempnam(sys_get_temp_dir(), 'smv_up_');
        self::assertIsString($path);
        file_put_contents($path, $bytes);
        $this->tempFiles[] = $path;
        return $path;
    }

    private function createTempXlsxFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'smv_xlsx_');
        self::assertIsString($path);
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'Uji Lampiran');
        (new Xlsx($spreadsheet))->save($path);
        $this->tempFiles[] = $path;
        return $path;
    }

    private function samplePdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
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
