<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\Faskes;
use App\Models\Penunjang;
use App\Models\User;
use App\Services\CsvSecurityService;
use App\Services\YanfaskesExportService;
use App\Services\YanfaskesImportService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Verifikasi QA End-to-End, Keamanan Berkas (SEC-04), dan Anti CSV Formula Injection (SEC-03)
 * untuk seluruh Modul Yanfaskes (AC-YAN-01 s.d. AC-YAN-07).
 */
final class YanfaskesQaVerificationTest extends TestCase
{
    private string $basePath;
    private string $testDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private PDO $pdo;
    private string $tmpRoot;
    private string $berkasDir;
    private string $penunjangDir;

    /** @var array<int, string> */
    private array $tempFiles = [];

    private int $adminUserId;
    private int $yanfaskesUserId;
    private int $pkpUserId;
    private int $kepesertaanUserId;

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

        $this->tmpRoot = sys_get_temp_dir() . '/simonev_yan_qa_' . bin2hex(random_bytes(4));
        $this->berkasDir = $this->tmpRoot . '/berkas';
        $this->penunjangDir = $this->tmpRoot . '/penunjang';
        mkdir($this->berkasDir, 0755, true);
        mkdir($this->penunjangDir, 0755, true);

        $this->testDbName = 'simonev_bpjs_yqa_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_yqa_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_yqa_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $userModel = new User();
        $this->adminUserId = $userModel->create([
            'username' => 'qa_admin_yan',
            'nama' => 'Admin QA Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'divisi' => 'admin',
            'aktif' => 1,
        ]);
        $this->yanfaskesUserId = $userModel->create([
            'username' => 'qa_petugas_yan',
            'nama' => 'Petugas QA Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);
        $this->pkpUserId = $userModel->create([
            'username' => 'qa_petugas_pkp',
            'nama' => 'Petugas QA PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $this->kepesertaanUserId = $userModel->create([
            'username' => 'qa_petugas_kep',
            'nama' => 'Petugas QA Kepesertaan',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);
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

        $this->removeDirectory($this->tmpRoot);

        try {
            $serverPdo = Database::connectServer();
            $serverPdo->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $this->testDbName));
        } catch (\Throwable) {
        }

        parent::tearDown();
    }

    public function testAcYan01To02YearRangeBoundariesSwitcherAndOfflineChartJs(): void
    {
        $app = $this->makeApp();
        $this->loginAs($app, 'qa_petugas_yan', 'Secret123!', 'yanfaskes');

        // Rentang tahun valid: batas bawah 2020 dan batas atas 2100
        $res2020 = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['tahun' => '2020']));
        self::assertSame(200, $res2020->status());
        self::assertSame(2020, $_SESSION['rk_tahun']);
        self::assertStringContainsString('Dashboard FKTP (2020)', $res2020->content());

        $res2100 = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['tahun' => '2100']));
        self::assertSame(200, $res2100->status());
        self::assertSame(2100, $_SESSION['rk_tahun']);
        self::assertStringContainsString('Dashboard FKTP (2100)', $res2100->content());

        // Tahun di luar rentang (2019, 2101) ditolak tanpa menimpa sesi valid (2100)
        $res2019 = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['tahun' => '2019']));
        self::assertSame(200, $res2019->status());
        self::assertSame(2100, $_SESSION['rk_tahun']);

        $res2101 = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['tahun' => '2101']));
        self::assertSame(200, $res2101->status());
        self::assertSame(2100, $_SESSION['rk_tahun']);

        // Kembali ke 2026 & verifikasi Chart.js lokal offline + zero CDN + switcher topbar
        $dash2026 = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['tahun' => '2026', 'jenis' => 'FKTP']));
        self::assertSame(200, $dash2026->status());
        $html = $dash2026->content();
        self::assertStringContainsString('assets/vendor/chartjs/chart.umd.min.js', $html);
        self::assertStringContainsString('?jenis=FKTP', $html);
        self::assertStringContainsString('?jenis=FKRTL', $html);
        self::assertStringContainsString('?tab=penunjang', $html);
        self::assertStringNotContainsString('https://cdn.', $html);
        self::assertStringNotContainsString('http://cdn.', $html);
        self::assertFileExists($this->basePath . '/public/assets/vendor/chartjs/chart.umd.min.js');
    }

    public function testSec04UploadValidation15MbAndFakePhpAcrossFktpFkrtlAndPenunjang(): void
    {
        $this->pdo->exec(
            "INSERT INTO rk_faskes (kode, nama, kab_kota, tipe, jenis, tahun, status_berkas) VALUES "
            . "('QA-FKTP-1', 'Klinik QA 1', 'Kota Makassar', 'Klinik Pratama', 'FKTP', 2026, 'BELUM'),"
            . "('QA-FKRTL-1', 'RS QA 1', 'Kota Makassar', 'RS Tipe B', 'FKRTL', 2026, 'BELUM')"
        );
        $fktpId = (int) $this->pdo->query("SELECT id FROM rk_faskes WHERE kode = 'QA-FKTP-1'")->fetchColumn();
        $fkrtlId = (int) $this->pdo->query("SELECT id FROM rk_faskes WHERE kode = 'QA-FKRTL-1'")->fetchColumn();
        $fktpItemId = (int) $this->pdo->query("SELECT id FROM rk_item WHERE kelompok = 'DOKUMEN' ORDER BY kolom_no LIMIT 1")->fetchColumn();
        $fkrtlItemId = (int) $this->pdo->query("SELECT id FROM rk_fkrtl_item WHERE tipe = 'INPUT' ORDER BY urut LIMIT 1")->fetchColumn();

        $this->pdo->exec(
            "INSERT INTO rk_penunjang (jenis, tahun, kode_faskes, nama_faskes, kab_kota, berkas_status) VALUES "
            . "('APOTEK', 2026, 'QA-APT-1', 'Apotek QA 1', 'Kota Makassar', 'BELUM')"
        );
        $pjId = (int) $this->pdo->lastInsertId();

        $app = $this->makeApp();
        $this->loginAs($app, 'qa_petugas_yan', 'Secret123!', 'yanfaskes');
        $csrf = Csrf::token();

        $phpPayload = "<?php system(\$_GET['x']); ?>";
        $fakeJpg = $this->createTempFile($phpPayload);
        $fakePdf = $this->createTempFile($phpPayload);
        $validPdf = $this->createTempFile($this->samplePdfBytes());
        $oversizeBytes = (15 * 1024 * 1024) + 1;

        // 1. Tolak .php disamarkan .jpg & .pdf, serta > 15 MB di FKTP
        foreach ([['palsu.jpg', $fakeJpg, 30], ['palsu.pdf', $fakePdf, 30], ['raksasa.pdf', $validPdf, $oversizeBytes]] as [$name, $tmp, $sz]) {
            $res = $app->handle($this->makeRequest(
                'POST',
                '/yanfaskes/berkas/upload',
                post: ['_csrf' => $csrf, 'faskes_id' => (string) $fktpId, 'jenis' => 'FKTP', 'item_id' => (string) $fktpItemId],
                files: ['berkas' => ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => $sz]],
                server: ['HTTP_ACCEPT' => 'application/json']
            ));
            self::assertSame(422, $res->status(), "FKTP upload seharusnya menolak $name ($sz bytes)");
        }

        // 2. Tolak .php disamarkan .jpg & .pdf, serta > 15 MB di FKRTL
        foreach ([['palsu.jpg', $fakeJpg, 30], ['palsu.pdf', $fakePdf, 30], ['raksasa.pdf', $validPdf, $oversizeBytes]] as [$name, $tmp, $sz]) {
            $res = $app->handle($this->makeRequest(
                'POST',
                '/yanfaskes/berkas/upload',
                post: ['_csrf' => $csrf, 'faskes_id' => (string) $fkrtlId, 'jenis' => 'FKRTL', 'item_id' => (string) $fkrtlItemId],
                files: ['berkas' => ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => $sz]],
                server: ['HTTP_ACCEPT' => 'application/json']
            ));
            self::assertSame(422, $res->status(), "FKRTL upload seharusnya menolak $name ($sz bytes)");
        }

        // 3. Tolak .php disamarkan .jpg & .pdf, serta > 15 MB di Penunjang
        foreach ([['palsu.jpg', $fakeJpg, 30], ['palsu.pdf', $fakePdf, 30], ['raksasa.pdf', $validPdf, $oversizeBytes]] as [$name, $tmp, $sz]) {
            $res = $app->handle($this->makeRequest(
                'POST',
                '/yanfaskes/penunjang/berkas/upload',
                post: ['_csrf' => $csrf, 'penunjang_id' => (string) $pjId, 'jenis' => 'APOTEK', 'item_key' => 'k_1'],
                files: ['berkas' => ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => $sz]],
                server: ['HTTP_ACCEPT' => 'application/json']
            ));
            self::assertSame(422, $res->status(), "Penunjang upload seharusnya menolak $name ($sz bytes)");
        }

        // 4. Unggah PDF valid pada FKTP, FKRTL, & Penunjang -> diunggah_oleh & uploaded_by terisi user aktif
        $upFktp = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/berkas/upload',
            post: ['_csrf' => $csrf, 'faskes_id' => (string) $fktpId, 'jenis' => 'FKTP', 'item_id' => (string) $fktpItemId],
            files: ['berkas' => ['name' => 'valid_fktp.pdf', 'tmp_name' => $this->createTempFile($this->samplePdfBytes()), 'error' => UPLOAD_ERR_OK, 'size' => strlen($this->samplePdfBytes())]],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $upFktp->status());
        $fktpBerkasId = (int) (json_decode($upFktp->content(), true)['file']['id'] ?? 0);

        $upFkrtl = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/berkas/upload',
            post: ['_csrf' => $csrf, 'faskes_id' => (string) $fkrtlId, 'jenis' => 'FKRTL', 'item_id' => (string) $fkrtlItemId],
            files: ['berkas' => ['name' => 'valid_fkrtl.pdf', 'tmp_name' => $this->createTempFile($this->samplePdfBytes()), 'error' => UPLOAD_ERR_OK, 'size' => strlen($this->samplePdfBytes())]],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $upFkrtl->status());
        $fkrtlBerkasId = (int) (json_decode($upFkrtl->content(), true)['file']['id'] ?? 0);

        $upPj = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/penunjang/berkas/upload',
            post: ['_csrf' => $csrf, 'penunjang_id' => (string) $pjId, 'jenis' => 'APOTEK', 'item_key' => 'k_1'],
            files: ['berkas' => ['name' => 'valid_pj.pdf', 'tmp_name' => $this->createTempFile($this->samplePdfBytes()), 'error' => UPLOAD_ERR_OK, 'size' => strlen($this->samplePdfBytes())]],
            server: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $upPj->status());
        $pjBerkasId = (int) (json_decode($upPj->content(), true)['file']['id'] ?? 0);

        $rowFktp = $this->pdo->query("SELECT diunggah_oleh, nama_file FROM rk_berkas WHERE id = $fktpBerkasId")->fetch(PDO::FETCH_ASSOC);
        $rowFkrtl = $this->pdo->query("SELECT diunggah_oleh, nama_file FROM rk_berkas WHERE id = $fkrtlBerkasId")->fetch(PDO::FETCH_ASSOC);
        $rowPj = $this->pdo->query("SELECT uploaded_by, nama_simpan FROM rk_penunjang_berkas WHERE id = $pjBerkasId")->fetch(PDO::FETCH_ASSOC);

        self::assertSame($this->yanfaskesUserId, (int) ($rowFktp['diunggah_oleh'] ?? 0));
        self::assertSame($this->yanfaskesUserId, (int) ($rowFkrtl['diunggah_oleh'] ?? 0));
        self::assertSame($this->yanfaskesUserId, (int) ($rowPj['uploaded_by'] ?? 0));

        // 5. Header nosniff pada endpoint berkas & akses langsung storage/uploads/ diblokir
        $showBerkas = $app->handle($this->makeRequest('GET', '/yanfaskes/berkas/' . $fktpBerkasId));
        self::assertSame(200, $showBerkas->status());
        self::assertSame('nosniff', $showBerkas->headers()['X-Content-Type-Options'] ?? null);

        $showPjBerkas = $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang/berkas/' . $pjBerkasId));
        self::assertSame(200, $showPjBerkas->status());
        self::assertSame('nosniff', $showPjBerkas->headers()['X-Content-Type-Options'] ?? null);

        $directStorage = $app->handle($this->makeRequest('GET', '/storage/uploads/berkas/' . ($rowFktp['nama_file'] ?? 'x.pdf')));
        self::assertSame(404, $directStorage->status());

        $rootHtaccess = file_get_contents($this->basePath . '/.htaccess');
        $storageHtaccess = file_get_contents($this->basePath . '/storage/.htaccess');
        self::assertIsString($rootHtaccess);
        self::assertIsString($storageHtaccess);
        self::assertStringContainsString('storage', $rootHtaccess);
        self::assertStringContainsString('Require all denied', $storageHtaccess);

        // 6. RBAC lintas divisi: PKP & Kepesertaan -> 403; Admin -> 200
        foreach ([['qa_petugas_pkp', 'pkp'], ['qa_petugas_kep', 'kepesertaan']] as [$uname, $div]) {
            $_SESSION = [];
            $this->loginAs($app, $uname, 'Secret123!', $div);
            self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes/berkas/' . $fktpBerkasId))->status());
            self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang/berkas/' . $pjBerkasId))->status());
            self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes'))->status());
        }

        $_SESSION = [];
        $this->loginAs($app, 'qa_admin_yan', 'Secret123!', 'admin');
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes'))->status());
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes/berkas/' . $fktpBerkasId))->status());
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes/penunjang/berkas/' . $pjBerkasId))->status());
    }

    public function testSec03ImportDelimitersAndExportPayloadsInCsvAndZip(): void
    {
        $importService = new YanfaskesImportService($this->pdo, false);

        // 1. Uji impor FKTP delimiter ';' dan ',' dalam transaksi PDO
        $header = [];
        for ($n = 1; $n <= YanfaskesImportService::TOTAL_COLS; $n++) {
            $header[] = YanfaskesExportService::STATIC_HEADERS[$n] ?? ('Kolom ' . $n);
        }

        $fktpRowSemi = array_fill(0, YanfaskesImportService::TOTAL_COLS, '');
        $fktpRowSemi[2] = 'QA-SEMI-01';
        $fktpRowSemi[3] = "=CMD|' /C calc'!A0";
        $fktpRowSemi[5] = '+SUM(1,1)';
        $fktpRowSemi[6] = '@SUM(1,1)';
        $fktpRowSemi[7] = '-1+1';
        $fktpRowSemi[28] = 'PIC QA';

        $csvFktpSemi = $this->tmpRoot . '/fktp_semi.csv';
        $fh1 = fopen($csvFktpSemi, 'wb');
        self::assertIsResource($fh1);
        fwrite($fh1, CsvSecurityService::UTF8_BOM);
        fputcsv($fh1, $header, ';', '"', '');
        fputcsv($fh1, $fktpRowSemi, ';', '"', '');
        fclose($fh1);

        $rep1 = $importService->importFile($csvFktpSemi, 'FKTP', 2026);
        self::assertSame('FKTP', $rep1['mode']);
        self::assertSame(';', $rep1['delimiter']);
        self::assertSame(1, $rep1['baru']);

        $fktpRowComma = array_fill(0, YanfaskesImportService::TOTAL_COLS, '');
        $fktpRowComma[2] = 'QA-COMMA-01';
        $fktpRowComma[3] = 'Klinik Koma';
        $csvFktpComma = $this->tmpRoot . '/fktp_comma.csv';
        $fh2 = fopen($csvFktpComma, 'wb');
        self::assertIsResource($fh2);
        fputcsv($fh2, $header, ',', '"', '');
        fputcsv($fh2, $fktpRowComma, ',', '"', '');
        fclose($fh2);

        $rep2 = $importService->importFile($csvFktpComma, 'FKTP', 2026);
        self::assertSame('FKTP', $rep2['mode']);
        self::assertSame(',', $rep2['delimiter']);
        self::assertSame(1, $rep2['baru']);

        // 2. Uji impor FKRTL delimiter ';' dan ','
        $csvFkrtlSemi = $this->tmpRoot . '/fkrtl_semi.csv';
        file_put_contents($csvFkrtlSemi, "\xEF\xBB\xBFKode FKRTL;Nama Faskes;Nama Kab/Kota\nRS-SEMI-1;=CMD|' /C calc'!A0;Kota Makassar\n");
        $rep3 = $importService->importFile($csvFkrtlSemi, 'FKTP', 2026);
        self::assertSame('FKRTL', $rep3['mode']);
        self::assertSame(';', $rep3['delimiter']);
        self::assertSame(1, $rep3['baru']);

        $csvFkrtlComma = $this->tmpRoot . '/fkrtl_comma.csv';
        file_put_contents($csvFkrtlComma, "Kode FKRTL,Nama Faskes,Nama Kab/Kota\nRS-COMMA-1,+SUM(1,1),Kota Makassar\n");
        $rep4 = $importService->importFile($csvFkrtlComma, 'FKTP', 2026);
        self::assertSame('FKRTL', $rep4['mode']);
        self::assertSame(',', $rep4['delimiter']);
        self::assertSame(1, $rep4['baru']);

        // 3. Tambahkan data Penunjang (APOTEK, LAB, OPTIK) dengan vektor formula injection lengkap
        $pjModel = new Penunjang();
        $pjModel->create([
            'jenis' => 'APOTEK',
            'tahun' => 2026,
            'kode_faskes' => 'APT-SEC',
            'nama_faskes' => "=CMD|' /C calc'!A0",
            'kab_kota' => 'Kota Makassar',
            'alamat' => null,
            'kecamatan' => null,
            'kelurahan' => null,
            'berkas_status' => 'BELUM',
            'self_assessment' => '+SUM(1,1)',
            'tgl_rekredensialing' => null,
            'rekred_berkas_status' => 'BELUM',
        ]);
        $pjModel->create([
            'jenis' => 'LAB',
            'tahun' => 2026,
            'kode_faskes' => 'LAB-SEC',
            'nama_faskes' => '@SUM(1,1)',
            'kab_kota' => 'Kota Makassar',
            'alamat' => '-1+1',
            'kecamatan' => null,
            'kelurahan' => null,
            'berkas_status' => 'BELUM',
            'self_assessment' => '',
            'tgl_rekredensialing' => null,
            'rekred_berkas_status' => 'BELUM',
        ]);
        $pjModel->create([
            'jenis' => 'OPTIK',
            'tahun' => 2026,
            'kode_faskes' => 'OPT-SEC',
            'nama_faskes' => '-1+1',
            'kab_kota' => 'Kota Makassar',
            'alamat' => null,
            'kecamatan' => null,
            'kelurahan' => null,
            'berkas_status' => 'BELUM',
            'self_assessment' => '',
            'tgl_rekredensialing' => null,
            'rekred_berkas_status' => 'BELUM',
        ]);

        // 4. Verifikasi seluruh payload berbahaya dinetralkan pada CSV individual dan paket ZIP
        $exportService = new YanfaskesExportService($this->pdo);
        $fktpCsv = $exportService->buildFktpCsv(2026);
        self::assertStringContainsString("'=CMD|' /C calc'!A0", $fktpCsv);
        self::assertStringContainsString("'+SUM(1,1)", $fktpCsv);
        self::assertStringContainsString("'@SUM(1,1)", $fktpCsv);
        self::assertStringContainsString("'-1+1", $fktpCsv);

        if (class_exists(ZipArchive::class)) {
            $zipRes = $exportService->buildAllExport(2026, '', true);
            $zipPath = $this->tmpRoot . '/qa_export.zip';
            file_put_contents($zipPath, $zipRes['binary']);

            $zip = new ZipArchive();
            self::assertTrue($zip->open($zipPath) === true);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string) $zip->getNameIndex($i);
                $csvData = $zip->getFromIndex($i);
                self::assertIsString($csvData);
                $clean = CsvSecurityService::stripUtf8Bom($csvData);
                $fh = fopen('php://temp', 'r+');
                self::assertIsResource($fh);
                fwrite($fh, $clean);
                rewind($fh);
                while (($row = fgetcsv($fh, 0, ';', '"', '')) !== false) {
                    foreach ($row as $cell) {
                        self::assertSame(
                            0,
                            preg_match('/^[\s]*[=+\-@\t\r]/u', (string) $cell),
                            sprintf('Sel berbahaya tidak dinetralkan di %s: %s', $entryName, (string) $cell)
                        );
                    }
                }
                fclose($fh);
            }
            $zip->close();
        }
    }

    public function testViewsAndScriptsHaveNoIframeNoNativeAlertConfirmAndHavePenunjangHooks(): void
    {
        $viewFiles = glob($this->basePath . '/app/Views/yanfaskes/*.php') ?: [];
        self::assertNotEmpty($viewFiles);

        foreach ($viewFiles as $vf) {
            $content = file_get_contents($vf);
            self::assertIsString($content);
            self::assertStringNotContainsStringIgnoringCase('<iframe', $content, 'Ditemukan <iframe> di ' . basename($vf));
            self::assertDoesNotMatchRegularExpression('/\b(alert|confirm)\s*\(/i', $content, 'Ditemukan alert/confirm di ' . basename($vf));
        }

        $yanJs = file_get_contents($this->basePath . '/public/assets/js/yanfaskes.js');
        self::assertIsString($yanJs);
        self::assertStringNotContainsString('innerHTML', $yanJs);
        self::assertDoesNotMatchRegularExpression('/\balert\s*\(/i', $yanJs);
        self::assertDoesNotMatchRegularExpression('/(?<!SMV\.)\bconfirm\s*\(/i', $yanJs);
        self::assertStringContainsString('initPenunjangDetail', $yanJs);
        self::assertStringContainsString('data-pj-upload-btn', $yanJs);
        self::assertStringContainsString('data-pj-delete-berkas', $yanJs);
        self::assertStringContainsString('formUploadBerkasPenunjang', $yanJs);
        self::assertStringContainsString('data-pj-status-select', $yanJs);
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
        $path = tempnam(sys_get_temp_dir(), 'smv_yqa_');
        self::assertIsString($path);
        file_put_contents($path, $bytes);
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
