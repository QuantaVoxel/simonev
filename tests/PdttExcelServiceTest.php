<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Models\RekapPdtt;
use App\Models\Setting;
use App\Models\User;
use App\Services\PdttExcelService;
use App\Services\PdttService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use InvalidArgumentException;
use PDO;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PHPUnit\Framework\TestCase;

final class PdttExcelServiceTest extends TestCase
{
    private string $basePath;
    private string $testDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private PDO $pdo;
    private int $kepUserId;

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

        $this->testDbName = 'simonev_bpjs_excel_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_excel_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_excel_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $userModel = new User();
        $this->kepUserId = $userModel->create([
            'username' => 'staf_excel_test',
            'nama' => 'Staf Excel BAR',
            'id_petugas' => 'PDTT-02',
            'unit_kerja' => 'KC Makassar',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_DEFAULT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);

        $this->loginAs($this->kepUserId, 'staf_excel_test', 'Staf Excel BAR', 'kepesertaan');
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

    public function testNoMysqliAndNoExternalCdn(): void
    {
        $files = [
            $this->basePath . '/app/Services/PdttExcelService.php',
            $this->basePath . '/app/Controllers/Kepesertaan/ExportBarController.php',
            $this->basePath . '/app/Controllers/Kepesertaan/RekapPdttController.php',
            $this->basePath . '/app/Views/kepesertaan/rekap_pdtt.php',
        ];

        foreach ($files as $file) {
            $contents = strtolower((string) file_get_contents($file));
            self::assertStringNotContainsString('mysqli', $contents, 'Referensi mysqli ditemukan di ' . $file);
            self::assertStringNotContainsString('exceljs', $contents, 'Referensi ExcelJS ditemukan di ' . $file);
            self::assertStringNotContainsString('filesaver', $contents, 'Referensi FileSaver ditemukan di ' . $file);
            self::assertStringNotContainsString('cdnjs.cloudflare', $contents, 'Referensi CDN eksternal ditemukan di ' . $file);
        }
    }

    public function testSanitizeSheetNameEnforcesExcelLimitsAndUniqueness(): void
    {
        $service = new PdttExcelService();
        $used = [];

        $s1 = $service->sanitizeSheetName('PT. Cahaya / Bintang * [Timur]: Cabang?', $used);
        self::assertSame('PT. Cahaya Bintang Timur Cabang', $s1);
        self::assertLessThanOrEqual(31, mb_strlen($s1, 'UTF-8'));
        self::assertMatchesRegularExpression('/^[^\\\\\/\?\*\[\]:]+$/', $s1);

        // Tabrakan nama melebihi 31 karakter & perbedaan huruf besar/kecil
        $s2 = $service->sanitizeSheetName('PT Pembangunan Infrastruktur Nasional Wilayah Timur', $used);
        $s3 = $service->sanitizeSheetName('pt pembangunan infrastruktur nasional wilayah barat', $used);
        $s4 = $service->sanitizeSheetName('PT Pembangunan Infrastruktur Nasional Wilayah Tengah', $used);

        self::assertLessThanOrEqual(31, mb_strlen($s2, 'UTF-8'));
        self::assertLessThanOrEqual(31, mb_strlen($s3, 'UTF-8'));
        self::assertLessThanOrEqual(31, mb_strlen($s4, 'UTF-8'));
        self::assertStringEndsWith(' (2)', $s3);
        self::assertStringEndsWith(' (3)', $s4);
        self::assertCount(4, array_unique(array_map('mb_strtolower', [$s1, $s2, $s3, $s4])));

        // Nama hanya berisi karakter ilegal -> fallback 'Tanpa Nama'
        $s5 = $service->sanitizeSheetName('///???***[]::', $used);
        $s6 = $service->sanitizeSheetName('   ', $used);
        self::assertSame('Tanpa Nama', $s5);
        self::assertSame('Tanpa Nama (2)', $s6);
    }

    public function testBuildWorkbookSyncsSettingsActiveFormulasDecimalAndKeterangan(): void
    {
        $settings = new Setting();
        $settings->saveMany([
            'umk' => '4148179',
            'batas_atas' => '12000000',
            'tarif_persen' => '5',
            'judul_1' => 'JUDUL BARIS SATU KUSTOM',
            'judul_2' => 'JUDUL BARIS DUA CABANG MAKASSAR',
            'judul_3' => 'BERSAMA PERUSAHAAN :',
            'kota_ttd' => 'Gowa',
            'jabatan_1' => 'KEPALA CABANG KUSTOM',
            'jabatan_2' => 'WILAYAH SULSELBAR',
            'pejabat_bpjs' => 'Dr. Andi Penandatangan',
        ], $this->kepUserId, 'Admin Uji');

        $pdttService = new PdttService(new RekapPdtt(), $settings);

        // Simpan 3 perusahaan: kurang, lebih, dan sesuai (termasuk nama panjang & awalan '=')
        $pdttService->simpanBarBanyakBulan('PT Alpha Nusantara Mandiri Sejahtera', 2026, [
            [
                'bulan' => 'Maret',
                'jml' => 10,
                'tag_bpjs' => '1800000.55',
                'dib_bpjs' => '1800000.55',
                'tag_bu' => '2100000.50',
                'dib_bu' => '1800000.55',
            ],
            [
                'bulan' => 'Januari',
                'jml' => 10,
                'tag_bpjs' => '2000000.00',
                'dib_bpjs' => '2000000.00',
                'tag_bu' => '2250000.25',
                'dib_bu' => '2000000.00',
            ],
        ], $this->kepUserId);

        // Perusahaan kedua dengan prefix sama (31 char) & status Rekon lebih
        $pdttService->simpanBarBanyakBulan('PT Alpha Nusantara Mandiri Sejahtera Unit 2', 2026, [
            [
                'bulan' => 'Februari',
                'jml' => 2,
                'tag_bpjs' => '500000.00',
                'dib_bpjs' => '500000.00',
                'tag_bu' => '500000.00',
                'dib_bu' => '600000.00',
            ],
        ], $this->kepUserId);

        // Perusahaan ketiga status Rekon sesuai + nama diawali '=' (uji anti formula injection)
        $pdttService->simpanBarBanyakBulan('=PT Gamma Sesuai', 2026, [
            [
                'bulan' => 'April',
                'jml' => 2,
                'tag_bpjs' => '500000.00',
                'dib_bpjs' => '500000.00',
                'tag_bu' => '500000.00',
                'dib_bu' => '500000.00',
            ],
        ], $this->kepUserId);

        $excelService = new PdttExcelService(new RekapPdtt(), $settings);
        $binary = $excelService->exportYearToBinary(2026);
        self::assertNotNull($binary);
        self::assertStringStartsWith('PK', $binary);

        $tmpFile = tempnam(sys_get_temp_dir(), 'smv_bar_test_') . '.xlsx';
        file_put_contents($tmpFile, $binary);

        try {
            $loaded = IOFactory::load($tmpFile);
            self::assertSame(3, $loaded->getSheetCount());

            $sheetNames = $loaded->getSheetNames();
            foreach ($sheetNames as $name) {
                self::assertLessThanOrEqual(31, mb_strlen($name, 'UTF-8'));
            }
            self::assertCount(3, array_unique(array_map('mb_strtolower', $sheetNames)));

            // Sheet PT Gamma Sesuai (index 0 karena '=' urut sebelum 'P' pada strnatcasecmp)
            $sheetGamma = $loaded->getSheet(0);
            self::assertSame(DataType::TYPE_STRING, $sheetGamma->getCell('A3')->getDataType());
            self::assertSame('BERSAMA PERUSAHAAN : =PT Gamma Sesuai', $sheetGamma->getCell('A3')->getValue());
            self::assertSame('Ket: Rekon sesuai, hasil PDTT', $sheetGamma->getCell('A11')->getValue());

            // Sheet PT Alpha Nusantara Mandiri Sejahtera (index 1)
            $sheetAlpha = $loaded->getSheet(1);

            // Verifikasi layout cetak Landscape Fit-to-Width & gridlines off
            self::assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheetAlpha->getPageSetup()->getOrientation());
            self::assertTrue($sheetAlpha->getPageSetup()->getFitToPage());
            self::assertSame(1, $sheetAlpha->getPageSetup()->getFitToWidth());
            self::assertSame(0, $sheetAlpha->getPageSetup()->getFitToHeight());
            self::assertFalse($sheetAlpha->getShowGridlines());

            // Verifikasi header dinamis dari pengaturan
            self::assertSame('JUDUL BARIS SATU KUSTOM', $sheetAlpha->getCell('A1')->getValue());
            self::assertSame('JUDUL BARIS DUA CABANG MAKASSAR', $sheetAlpha->getCell('A2')->getValue());
            self::assertSame('BERSAMA PERUSAHAAN : PT Alpha Nusantara Mandiri Sejahtera', $sheetAlpha->getCell('A3')->getValue());

            // Verifikasi urutan bulan (Januari di baris 8, Maret di baris 9)
            self::assertSame('Januari 2026', $sheetAlpha->getCell('B8')->getValue());
            self::assertSame('Maret 2026', $sheetAlpha->getCell('B9')->getValue());

            // Verifikasi rumus aktif pada baris 8 & 9 + hasil kalkulasi DECIMAL(16,2)
            self::assertSame('=J8-D8', $sheetAlpha->getCell('K8')->getValue());
            self::assertSame('=J8-H8', $sheetAlpha->getCell('L8')->getValue());
            self::assertEqualsWithDelta(250000.25, (float) $sheetAlpha->getCell('K8')->getCalculatedValue(), 0.001);
            self::assertEqualsWithDelta(250000.25, (float) $sheetAlpha->getCell('L8')->getCalculatedValue(), 0.001);

            self::assertSame('=J9-D9', $sheetAlpha->getCell('K9')->getValue());
            self::assertSame('=J9-H9', $sheetAlpha->getCell('L9')->getValue());
            self::assertEqualsWithDelta(299999.95, (float) $sheetAlpha->getCell('K9')->getCalculatedValue(), 0.001);
            self::assertEqualsWithDelta(299999.95, (float) $sheetAlpha->getCell('L9')->getCalculatedValue(), 0.001);

            // Verifikasi baris JUMLAH (baris 10) dengan rumus SUM aktif
            self::assertSame('JUMLAH', $sheetAlpha->getCell('A10')->getValue());
            self::assertSame('=SUM(D8:D9)', $sheetAlpha->getCell('D10')->getValue());
            self::assertSame('=SUM(J8:J9)', $sheetAlpha->getCell('J10')->getValue());
            self::assertSame('=SUM(K8:K9)', $sheetAlpha->getCell('K10')->getValue());
            self::assertSame('=SUM(L8:L9)', $sheetAlpha->getCell('L10')->getValue());
            self::assertEqualsWithDelta(4350000.75, (float) $sheetAlpha->getCell('J10')->getCalculatedValue(), 0.001);
            self::assertEqualsWithDelta(550000.20, (float) $sheetAlpha->getCell('K10')->getCalculatedValue(), 0.001);
            self::assertEqualsWithDelta(550000.20, (float) $sheetAlpha->getCell('L10')->getCalculatedValue(), 0.001);

            // Verifikasi keterangan & blok tanda tangan dinamis dari pengaturan
            self::assertSame('Ket: Rekon kurang, hasil PDTT', $sheetAlpha->getCell('A12')->getValue());
            self::assertSame('Gowa,', $sheetAlpha->getCell('G15')->getValue());
            self::assertSame('PIHAK PERTAMA', $sheetAlpha->getCell('C16')->getValue());
            self::assertSame('PIHAK KEDUA', $sheetAlpha->getCell('G16')->getValue());
            self::assertSame('KEPALA CABANG KUSTOM', $sheetAlpha->getCell('C17')->getValue());
            self::assertSame('WILAYAH SULSELBAR', $sheetAlpha->getCell('C18')->getValue());
            self::assertSame('Dr. Andi Penandatangan', $sheetAlpha->getCell('C24')->getValue());

            // Sheet PT Alpha ... Unit 2 (index 2) -> status Rekon lebih
            $sheetAlpha2 = $loaded->getSheet(2);
            self::assertSame('Ket: Rekon lebih, hasil PDTT', $sheetAlpha2->getCell('A11')->getValue());
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testBuildWorkbookRejectsEmptyRowsAndInvalidYear(): void
    {
        $service = new PdttExcelService();
        self::assertNull($service->createSpreadsheetForYear(2024));

        $this->expectException(InvalidArgumentException::class);
        $service->buildWorkbook(1999, [['nama_badan_usaha' => 'PT X']]);
    }

    public function testExportBarEndpointAuthEmptyYearAndValidXlsxDownload(): void
    {
        $app = $this->makeApp();

        // Guest -> redirect /login
        $_SESSION = [];
        $guestRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi/cetak-excel', ['tahun' => '2026']));
        self::assertSame(302, $guestRes->status());
        self::assertStringContainsString('/login', (string) ($guestRes->headers()['Location'] ?? ''));

        // User divisi PKP -> 403
        $userModel = new User();
        $pkpId = $userModel->create([
            'username' => 'pkp_export_deny',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $this->loginAs($pkpId, 'pkp_export_deny', 'Staf PKP', 'pkp');
        $denyRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi/cetak-excel', ['tahun' => '2026']));
        self::assertSame(403, $denyRes->status());

        // Kepesertaan aktif, tahun tanpa data BAR -> redirect + flash_err ramah
        $this->loginAs($this->kepUserId, 'staf_excel_test', 'Staf Excel BAR', 'kepesertaan');
        $emptyRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi/cetak-excel', ['tahun' => '2023']));
        self::assertSame(302, $emptyRes->status());
        self::assertStringContainsString('/kepesertaan/rekonsiliasi?tahun=2023', (string) ($emptyRes->headers()['Location'] ?? ''));

        // Halaman rekonsiliasi menampilkan pesan flash ramah dan tombol Cetak ke Excel
        $pageRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi', ['tahun' => '2023']));
        self::assertSame(200, $pageRes->status());
        self::assertStringContainsString('Belum ada data Berita Acara Rekonsiliasi untuk tahun 2023.', $pageRes->content());
        self::assertStringContainsString('/kepesertaan/rekonsiliasi/cetak-excel', $pageRes->content());
        self::assertStringContainsString('Cetak ke Excel', $pageRes->content());

        // Simpan data BAR lalu unduh Excel BAR via endpoint
        $pdttService = new PdttService();
        $pdttService->simpanBarBanyakBulan('PT Ekspor Endpoint', 2026, [
            [
                'bulan' => 'Januari',
                'jml' => 4,
                'tag_bpjs' => '1000000.00',
                'dib_bpjs' => '1000000.00',
                'tag_bu' => '1200000.00',
                'dib_bu' => '1000000.00',
            ],
        ], $this->kepUserId);

        $okRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi/cetak-excel', ['tahun' => '2026']));
        self::assertSame(200, $okRes->status());

        $headers = $okRes->headers();
        self::assertSame(PdttExcelService::XLSX_MIME, $headers['Content-Type'] ?? '');
        self::assertSame('attachment; filename="Berita_Acara_Rekonsiliasi_2026.xlsx"', $headers['Content-Disposition'] ?? '');
        self::assertSame('nosniff', $headers['X-Content-Type-Options'] ?? '');
        self::assertStringStartsWith('PK', $okRes->content());

        // Pastikan biner dari endpoint terbaca valid oleh PhpSpreadsheet
        $tmpDownload = tempnam(sys_get_temp_dir(), 'smv_dl_') . '.xlsx';
        file_put_contents($tmpDownload, $okRes->content());
        try {
            $wb = IOFactory::load($tmpDownload);
            self::assertSame(1, $wb->getSheetCount());
            self::assertSame('PT Ekspor Endpoint', $wb->getSheet(0)->getTitle());
            self::assertSame('=J8-D8', $wb->getSheet(0)->getCell('K8')->getValue());
        } finally {
            @unlink($tmpDownload);
        }

        // Nonaktifkan akun -> sesi langsung gugur (SEC-02)
        $userModel->toggleActive($this->kepUserId);
        $inactiveRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi/cetak-excel', ['tahun' => '2026']));
        self::assertSame(302, $inactiveRes->status());
        self::assertStringContainsString('/login', (string) ($inactiveRes->headers()['Location'] ?? ''));
    }

    private function loginAs(int $userId, string $username, string $nama, string $divisi): void
    {
        $_SESSION['user_id'] = $userId;
        $_SESSION['username'] = $username;
        $_SESSION['nama'] = $nama;
        $_SESSION['divisi'] = $divisi;
        $_SESSION['divisi_key'] = $divisi;
        $_SESSION['user'] = [
            'id' => $userId,
            'username' => $username,
            'nama' => $nama,
            'divisi' => $divisi,
        ];
    }

    private function makeApp(): Application
    {
        return new Application($this->basePath);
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
            server: ['REQUEST_URI' => $path],
            rawBody: null,
        );
    }
}
