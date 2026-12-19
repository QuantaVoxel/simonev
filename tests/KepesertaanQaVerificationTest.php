<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\BadanUsaha;
use App\Models\RekapPdtt;
use App\Models\Setting;
use App\Models\SubUnit;
use App\Models\User;
use App\Services\PdttExcelService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

/**
 * Pengujian QA terpadu Modul Kepesertaan (PDTT):
 * RBAC (pkp & yanfaskes -> 403, admin -> 200), CSRF (419 JSON & 403 HTML),
 * Anti-SQL Injection menyeluruh (SEC-06), paritas aset offline & UI/UX,
 * validasi template resmi, dan alur end-to-end Pengaturan -> BAR -> Ekspor Excel.
 */
final class KepesertaanQaVerificationTest extends TestCase
{
    private string $basePath;
    private string $testDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private PDO $pdo;
    private int $kepUserId;
    private int $pkpUserId;
    private int $yanUserId;
    private int $adminUserId;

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

        $this->testDbName = 'simonev_bpjs_kepqa_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_kepqa_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_kepqa_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $users = new User();
        $hash = password_hash('QaSecret123!', PASSWORD_DEFAULT);

        $this->kepUserId = $users->create([
            'username' => 'qa_kep',
            'nama' => 'QA Kepesertaan',
            'id_petugas' => 'QA-KEP-01',
            'unit_kerja' => 'Bidang Kepesertaan Makassar',
            'password_hash' => $hash,
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);
        $this->pkpUserId = $users->create([
            'username' => 'qa_pkp',
            'nama' => 'QA PKP',
            'password_hash' => $hash,
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $this->yanUserId = $users->create([
            'username' => 'qa_yan',
            'nama' => 'QA Yanfaskes',
            'password_hash' => $hash,
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);
        $this->adminUserId = $users->create([
            'username' => 'qa_adm',
            'nama' => 'QA Admin',
            'password_hash' => $hash,
            'divisi' => 'admin',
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

    public function testZeroMysqliZeroExternalCdnAndUiUxComplianceAcrossKepesertaanFiles(): void
    {
        $phpFiles = glob($this->basePath . '/app/Controllers/Kepesertaan/*.php') ?: [];
        $phpFiles = array_merge($phpFiles, [
            $this->basePath . '/app/Models/BadanUsaha.php',
            $this->basePath . '/app/Models/SubUnit.php',
            $this->basePath . '/app/Models/RekapPdtt.php',
            $this->basePath . '/app/Models/RekapPdttBu.php',
            $this->basePath . '/app/Services/PdttService.php',
            $this->basePath . '/app/Services/PdttExcelService.php',
        ]);
        $phpFiles = array_merge($phpFiles, glob($this->basePath . '/app/Views/kepesertaan/*.php') ?: []);

        self::assertNotEmpty($phpFiles);
        foreach ($phpFiles as $file) {
            $src = (string) file_get_contents($file);
            self::assertStringNotContainsString('mysqli', strtolower($src), 'Ditemukan mysqli pada ' . $file);
            self::assertStringNotContainsString('http://', strtolower($src), 'Ditemukan URL eksternal pada ' . $file);
            self::assertStringNotContainsString('https://', strtolower($src), 'Ditemukan URL eksternal pada ' . $file);
        }

        $jsFiles = [
            $this->basePath . '/public/assets/js/kepesertaan.js',
            $this->basePath . '/public/assets/js/kepesertaan-bu.js',
            $this->basePath . '/public/assets/js/app.js',
        ];
        foreach ($jsFiles as $file) {
            $js = (string) file_get_contents($file);
            self::assertDoesNotMatchRegularExpression('/(?:(?<!\.)\b|window\.)(?:alert|confirm|prompt)\s*\(/', $js, 'Ditemukan dialog browser mentah di ' . $file);
            self::assertStringNotContainsString('http://', strtolower($js), 'Ditemukan URL eksternal pada ' . $file);
            self::assertStringNotContainsString('https://', strtolower($js), 'Ditemukan URL eksternal pada ' . $file);
        }

        // Pastikan seluruh aset vendor lokal Kepesertaan tersedia
        self::assertFileExists($this->basePath . '/public/assets/vendor/sheetjs/xlsx.full.min.js');
        self::assertFileExists($this->basePath . '/public/assets/vendor/bootstrap/css/bootstrap.min.css');
        self::assertFileExists($this->basePath . '/public/assets/vendor/bootstrap/js/bootstrap.bundle.min.js');
        self::assertFileExists($this->basePath . '/public/assets/vendor/fontawesome/css/all.min.css');
        self::assertFileExists($this->basePath . '/public/assets/templates/Template_Master_BPJS.xlsx');
        self::assertFileExists($this->basePath . '/public/assets/templates/Template_Data_BU.xlsx');

        // Verifikasi CSS responsif 4 breakpoint & @media print tersedia
        $css = (string) file_get_contents($this->basePath . '/public/assets/css/app.css');
        self::assertStringContainsString('@media (max-width: 1199.98px)', $css);
        self::assertStringContainsString('@media (max-width: 991.98px)', $css);
        self::assertStringContainsString('@media (max-width: 767.98px)', $css);
        self::assertStringContainsString('@media print', $css);
    }

    public function testOfficialExcelTemplatesReadableAndMatchExpectedColumns(): void
    {
        $bpjsPath = $this->basePath . '/public/assets/templates/Template_Master_BPJS.xlsx';
        $buPath = $this->basePath . '/public/assets/templates/Template_Data_BU.xlsx';

        $wbBpjs = IOFactory::load($bpjsPath);
        $bpjsHeader = $wbBpjs->getSheet(0)->rangeToArray('A1:E1')[0];
        self::assertSame(['NIK', 'Nomor Kartu', 'Nama', 'Bulan', 'Total Iuran'], $bpjsHeader);

        $wbBu = IOFactory::load($buPath);
        $buMonths = $wbBu->getSheet(0)->rangeToArray('E2:P2')[0];
        self::assertSame([
            'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI',
            'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER',
        ], $buMonths);

        $buHeader = $wbBu->getSheet(0)->rangeToArray('A3:E3')[0];
        self::assertSame('NIK', $buHeader[0]);
        self::assertSame('Nomor Kartu', $buHeader[1]);
        self::assertSame('Nama', $buHeader[2]);
        self::assertSame('Nama Badan Usaha', $buHeader[3]);
        self::assertStringContainsString('Upah Sebenarnya', (string) $buHeader[4]);
    }

    public function testRbacRejectsPkpAndYanfaskesAcrossAllKepesertaanRoutesAndAllowsAdmin(): void
    {
        $app = $this->makeApp();

        $getRoutes = [
            '/kepesertaan',
            '/kepesertaan/badan-usaha',
            '/kepesertaan/badan-usaha/tambah',
            '/kepesertaan/badan-usaha/1/edit',
            '/kepesertaan/panduan',
            '/kepesertaan/panduan/template/bpjs',
            '/kepesertaan/panduan/template/bu',
            '/kepesertaan/rekonsiliasi',
            '/kepesertaan/rekonsiliasi/cetak-excel',
        ];

        $mutatingRoutes = [
            ['POST', '/kepesertaan/badan-usaha'],
            ['POST', '/kepesertaan/badan-usaha/1'],
            ['PUT', '/kepesertaan/badan-usaha/1'],
            ['DELETE', '/kepesertaan/badan-usaha/1'],
            ['POST', '/kepesertaan/badan-usaha/1/hapus'],
            ['POST', '/kepesertaan/rekonsiliasi'],
            ['POST', '/kepesertaan/rekonsiliasi/simpan'],
            ['DELETE', '/kepesertaan/rekonsiliasi/1'],
            ['POST', '/kepesertaan/rekonsiliasi/1/hapus'],
        ];

        foreach ([$this->pkpUserId => 'pkp', $this->yanUserId => 'yanfaskes'] as $uid => $divisi) {
            $this->loginAs($uid, 'qa_' . $divisi, 'QA ' . $divisi, $divisi);
            $csrf = Csrf::token();

            foreach ($getRoutes as $route) {
                $res = $app->handle($this->makeRequest('GET', $route));
                self::assertSame(403, $res->status(), "Divisi {$divisi} harus ditolak 403 pada GET {$route}");
            }

            foreach ($mutatingRoutes as [$method, $route]) {
                $res = $app->handle($this->makeRequest(
                    $method,
                    $route,
                    post: ['_csrf' => $csrf],
                    serverExtra: ['HTTP_ACCEPT' => 'application/json']
                ));
                self::assertSame(403, $res->status(), "Divisi {$divisi} harus ditolak 403 pada {$method} {$route}");
            }
        }

        // Admin diizinkan masuk ke halaman utama Kepesertaan dan sidebar menyertakan pintasan Admin
        $this->loginAs($this->adminUserId, 'qa_adm', 'QA Admin', 'admin');
        $admDash = $app->handle($this->makeRequest('GET', '/kepesertaan'));
        self::assertSame(200, $admDash->status());
        self::assertStringContainsString('Kembali ke Portal Admin', $admDash->content());
        self::assertStringContainsString('Administrator (akses semua modul)', $admDash->content());
        self::assertSame(200, $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha'))->status());
        self::assertSame(200, $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi'))->status());
        self::assertSame(200, $app->handle($this->makeRequest('GET', '/kepesertaan/panduan'))->status());
    }

    public function testCsrfReturns419ForJsonAnd403ForHtmlOnAllMutatingKepesertaanEndpoints(): void
    {
        $app = $this->makeApp();
        $this->loginAs($this->kepUserId, 'qa_kep', 'QA Kepesertaan', 'kepesertaan');

        $endpoints = [
            ['POST', '/kepesertaan/badan-usaha'],
            ['POST', '/kepesertaan/badan-usaha/1'],
            ['PUT', '/kepesertaan/badan-usaha/1'],
            ['DELETE', '/kepesertaan/badan-usaha/1'],
            ['POST', '/kepesertaan/badan-usaha/1/hapus'],
            ['POST', '/kepesertaan/rekonsiliasi'],
            ['POST', '/kepesertaan/rekonsiliasi/simpan'],
            ['DELETE', '/kepesertaan/rekonsiliasi/1'],
            ['POST', '/kepesertaan/rekonsiliasi/1/hapus'],
        ];

        foreach ($endpoints as [$method, $path]) {
            $jsonRes = $app->handle($this->makeRequest(
                $method,
                $path,
                post: ['_csrf' => 'invalid-token'],
                serverExtra: ['HTTP_ACCEPT' => 'application/json']
            ));
            self::assertSame(419, $jsonRes->status(), "JSON tanpa CSRF valid harus 419 pada {$method} {$path}");

            $htmlRes = $app->handle($this->makeRequest(
                $method,
                $path,
                post: ['_csrf' => 'invalid-token']
            ));
            self::assertSame(403, $htmlRes->status(), "HTML tanpa CSRF valid harus 403 pada {$method} {$path}");
        }
    }

    public function testComprehensiveSqlInjectionProtectionAcrossKepesertaanEndpoints(): void
    {
        $buModel = new BadanUsaha();
        $buId = $buModel->createWithSubUnits(
            [
                'nama_badan_usaha' => 'PT Aman Sentosa',
                'nib' => '1234567890123',
                'npwp' => '012345678901234',
                'nama_pimpinan' => 'H. Mansur',
                'no_hp' => '081234567890',
                'email' => 'hr@amansentosa.test',
                'alamat' => 'Jl. Urip Sumoharjo No. 1',
            ],
            [
                ['nama_sub_unit' => 'Unit Makassar 100%', 'kabupaten_kota' => 'Kota Makassar', 'alamat' => 'Jl. Perintis'],
            ]
        );

        $rekapModel = new RekapPdtt();
        $rekapModel->upsertManyAtomic('PT Aman Sentosa', 2026, [[
            'bulan' => 'Januari',
            'jml_pekerja_bpjs' => 3,
            'tagihan_iuran_bpjs' => '750000.00',
            'iuran_dibayar_bpjs' => '750000.00',
            'jml_pekerja_bu' => 3,
            'tagihan_iuran_bu' => '900000.00',
            'iuran_dibayar_bu' => '750000.00',
            'jml_pekerja_rekonsiliasi' => 3,
            'tagihan_iuran_rekonsiliasi' => '900000.00',
            'koreksi_tagihan' => '150000.00',
            'selisih_kurang_lebih' => '150000.00',
        ]], $this->kepUserId);

        $app = $this->makeApp();
        $this->loginAs($this->kepUserId, 'qa_kep', 'QA Kepesertaan', 'kepesertaan');
        $csrf = Csrf::token();

        $sqliPayloads = [
            "' OR '1'='1' -- ",
            "'; DROP TABLE master_badan_usaha; --",
            '" UNION SELECT 1,username,password_hash,4,5,6,7,8,9,10 FROM users -- ',
            "1 OR 1=1",
            "2026' OR '1'='1",
        ];

        // 1. Pencarian BU (SEC-06) + LIKE wildcard escape ('%')
        foreach ($sqliPayloads as $payload) {
            $res = $app->handle($this->makeRequest(
                'GET',
                '/kepesertaan/badan-usaha',
                query: ['q' => $payload],
                serverExtra: ['HTTP_ACCEPT' => 'application/json']
            ));
            self::assertSame(200, $res->status());
            $json = json_decode($res->content(), true);
            self::assertTrue((bool) ($json['ok'] ?? false));
            self::assertSame(0, (int) ($json['pagination']['total'] ?? -1));
        }

        $wildcardOnly = $app->handle($this->makeRequest(
            'GET',
            '/kepesertaan/badan-usaha',
            query: ['q' => '100%'],
            serverExtra: ['HTTP_ACCEPT' => 'application/json']
        ));
        $wcJson = json_decode($wildcardOnly->content(), true);
        self::assertSame(1, (int) ($wcJson['pagination']['total'] ?? -1));

        // 2. Hapus BU dengan ID SQLi -> tidak menghapus baris sah
        foreach (["999 OR 1=1", "'; DROP TABLE master_sub_unit;--", "0' OR '1'='1"] as $badId) {
            $delRes = $app->handle($this->makeRequest(
                'DELETE',
                '/kepesertaan/badan-usaha/' . rawurlencode($badId),
                post: ['_csrf' => $csrf, '_method' => 'DELETE'],
                serverExtra: ['HTTP_ACCEPT' => 'application/json']
            ));
            self::assertSame(404, $delRes->status());
        }
        self::assertNotNull($buModel->findById($buId));
        self::assertSame(1, (new SubUnit())->countByBuId($buId));

        // 3. Filter tahun Dashboard & BAR dengan payload SQLi
        foreach ($sqliPayloads as $payload) {
            $dashRes = $app->handle($this->makeRequest('GET', '/kepesertaan', query: ['tahun' => $payload]));
            self::assertSame(200, $dashRes->status());

            $barRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi', query: ['tahun' => $payload]));
            self::assertSame(200, $barRes->status());

            $expRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi/cetak-excel', query: ['tahun' => $payload]));
            self::assertContains($expRes->status(), [200, 302]);
        }

        // 4. Hapus baris BAR dengan ID SQLi -> baris sah tetap aman
        $delBarBad = $app->handle($this->makeRequest(
            'DELETE',
            '/kepesertaan/rekonsiliasi/' . rawurlencode("999 OR 1=1"),
            post: ['_csrf' => $csrf, '_method' => 'DELETE'],
            serverExtra: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(404, $delBarBad->status());
        self::assertCount(1, $rekapModel->findByTahun(2026));

        // 5. Simpan BAR JSON dengan payload SQLi pada nama perusahaan
        $saveJsonRes = $app->handle($this->makeRequest(
            'POST',
            '/kepesertaan/rekonsiliasi/simpan',
            post: [
                '_csrf' => $csrf,
                'nama_bu_banyak' => "PT '; DROP TABLE rekap_pdtt_bu; --",
                'tahun_banyak' => '2026',
                'data_bulan' => json_encode([[
                    'bulan' => 'Februari',
                    'jml' => 1,
                    'tag_bpjs' => '250000.00',
                    'dib_bpjs' => '250000.00',
                    'tag_bu' => '300000.00',
                    'dib_bu' => '250000.00',
                ]]),
            ],
            serverExtra: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $saveJsonRes->status());
        $saveJson = json_decode($saveJsonRes->content(), true);
        self::assertTrue((bool) ($saveJson['ok'] ?? false));
        self::assertSame(1, (int) ($saveJson['inserted'] ?? 0));
        self::assertCount(2, $rekapModel->findByTahun(2026));
    }

    public function testEndToEndSettingsSyncToPanduanPdttBarAndExcelExport(): void
    {
        $app = $this->makeApp();
        $this->loginAs($this->adminUserId, 'qa_adm', 'QA Admin', 'admin');
        $adminCsrf = Csrf::token();

        // Admin mengubah pengaturan via endpoint /admin/pengaturan
        $saveSetRes = $app->handle($this->makeRequest('POST', '/admin/pengaturan', post: [
            '_csrf' => $adminCsrf,
            'umk' => '4600000',
            'batas_atas' => '14000000',
            'tarif_persen' => '4.5',
            'judul_1' => 'BARU JUDUL BAR 1',
            'judul_2' => 'BARU JUDUL BAR 2',
            'judul_3' => 'PERUSAHAAN REKON :',
            'kota_ttd' => 'Maros',
            'jabatan_1' => 'KEPALA KANTOR CABANG',
            'jabatan_2' => 'MAKASSAR BARU',
            'pejabat_bpjs' => 'H. Pejabat Pengujian',
        ]));
        self::assertSame(302, $saveSetRes->status());

        // Petugas Kepesertaan melihat sinkronisasi di /kepesertaan/panduan dan /kepesertaan/rekonsiliasi
        $this->loginAs($this->kepUserId, 'qa_kep', 'QA Kepesertaan', 'kepesertaan');
        $kepCsrf = Csrf::token();

        $panduanRes = $app->handle($this->makeRequest('GET', '/kepesertaan/panduan'));
        self::assertSame(200, $panduanRes->status());
        self::assertStringContainsString('Rp 4.600.000', $panduanRes->content());
        self::assertStringContainsString('Rp 14.000.000', $panduanRes->content());
        self::assertStringContainsString('4,5%', $panduanRes->content());

        $rekonPage = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi', query: ['tahun' => '2026']));
        self::assertSame(200, $rekonPage->status());
        self::assertStringContainsString('Rp 4.600.000', $rekonPage->content());
        self::assertStringContainsString('4,5%', $rekonPage->content());

        // Simpan BAR untuk PT <script>alert(1)</script> (uji anti-XSS & clamping server-side: 1 * 4.600.000 * 4.5% = 207.000)
        $storeRes = $app->handle($this->makeRequest(
            'POST',
            '/kepesertaan/rekonsiliasi/simpan',
            post: [
                '_csrf' => $kepCsrf,
                'nama_bu_banyak' => 'PT <script>alert(1)</script> Uji',
                'tahun_banyak' => '2026',
                'data_bulan' => json_encode([[
                    'bulan' => 'Mei',
                    'jml' => 1,
                    'tag_bpjs' => '180000.00',
                    'dib_bpjs' => '180000.00',
                    'tag_bu' => '150000.00', // di bawah 207.000 -> wajib di-clamp server menjadi 207000.00
                    'dib_bu' => '180000.00',
                ]]),
            ],
            serverExtra: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $storeRes->status());

        // Pastikan HTML halaman /kepesertaan/rekonsiliasi meng-escape nama perusahaan (tidak ada <script> mentah)
        $rekonAfter = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi', query: ['tahun' => '2026']));
        self::assertStringNotContainsString('<script>alert(1)</script>', $rekonAfter->content());
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $rekonAfter->content());

        // Ekspor Excel BAR mengikuti pengaturan terbaru & clamping 207000.00
        $exportRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi/cetak-excel', query: ['tahun' => '2026']));
        self::assertSame(200, $exportRes->status());
        self::assertSame(PdttExcelService::XLSX_MIME, $exportRes->headers()['Content-Type'] ?? '');

        $tmpFile = tempnam(sys_get_temp_dir(), 'smv_qa_bar_') . '.xlsx';
        file_put_contents($tmpFile, $exportRes->content());
        try {
            $wb = IOFactory::load($tmpFile);
            $sheet = $wb->getSheet(0);
            self::assertSame('BARU JUDUL BAR 1', $sheet->getCell('A1')->getValue());
            self::assertSame('BARU JUDUL BAR 2', $sheet->getCell('A2')->getValue());
            self::assertSame('PERUSAHAAN REKON : PT <script>alert(1)</script> Uji', $sheet->getCell('A3')->getValue());
            self::assertEqualsWithDelta(207000.00, (float) $sheet->getCell('J8')->getValue(), 0.001);
            self::assertEqualsWithDelta(27000.00, (float) $sheet->getCell('K8')->getCalculatedValue(), 0.001);
            self::assertEqualsWithDelta(27000.00, (float) $sheet->getCell('L8')->getCalculatedValue(), 0.001);
            self::assertSame('Maros,', $sheet->getCell('G14')->getValue());
            self::assertSame('H. Pejabat Pengujian', $sheet->getCell('C23')->getValue());
        } finally {
            @unlink($tmpFile);
        }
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
     * @param array<string, mixed> $post
     * @param array<string, string> $serverExtra
     */
    private function makeRequest(
        string $method,
        string $path,
        array $query = [],
        array $post = [],
        array $serverExtra = []
    ): Request {
        $effectiveMethod = strtoupper($method);
        if ($effectiveMethod === 'POST' && isset($post['_method'])) {
            $spoof = strtoupper((string) $post['_method']);
            if (in_array($spoof, ['PUT', 'PATCH', 'DELETE'], true)) {
                $effectiveMethod = $spoof;
            }
        }

        return new Request(
            method: $effectiveMethod,
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: [],
            server: array_merge(['REQUEST_URI' => $path], $serverExtra),
            rawBody: null,
        );
    }
}
