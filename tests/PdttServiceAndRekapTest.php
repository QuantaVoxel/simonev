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
use App\Models\User;
use App\Services\PdttService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class PdttServiceAndRekapTest extends TestCase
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

        $this->testDbName = 'simonev_bpjs_pdtt_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_pdtt_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_pdtt_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $userModel = new User();
        $this->kepUserId = $userModel->create([
            'username' => 'staf_pdtt_test',
            'nama' => 'Staf PDTT Uji',
            'id_petugas' => 'PDTT-01',
            'unit_kerja' => 'KC Makassar',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_DEFAULT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);

        $this->loginAs($this->kepUserId, 'staf_pdtt_test', 'Staf PDTT Uji', 'kepesertaan');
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

    public function testNoMysqliAndNoUnsafeJsDialogs(): void
    {
        $phpFiles = [
            $this->basePath . '/app/Models/RekapPdtt.php',
            $this->basePath . '/app/Services/PdttService.php',
            $this->basePath . '/app/Controllers/Kepesertaan/RekapPdttController.php',
            $this->basePath . '/app/Views/kepesertaan/rekap_pdtt.php',
        ];

        foreach ($phpFiles as $file) {
            $contents = (string) file_get_contents($file);
            self::assertStringNotContainsString('mysqli', strtolower($contents), 'Referensi mysqli ditemukan di ' . $file);
        }

        $js = (string) file_get_contents($this->basePath . '/public/assets/js/kepesertaan.js');
        self::assertDoesNotMatchRegularExpression('/(?:(?<!\.)\b|window\.)(?:alert|confirm|prompt)\s*\(/', $js);
        self::assertStringNotContainsString('innerHTML', $js);
    }

    public function testClampUpahDanKalkulasiPekerjaMengikutiPengaturanDinamis(): void
    {
        $settings = new Setting();
        $settings->saveMany([
            'umk' => '4500000',
            'batas_atas' => '15000000',
            'tarif_persen' => '4',
        ], $this->kepUserId, 'Admin Uji');

        $service = new PdttService(new RekapPdtt(), $settings);

        // Clamp batas bawah (UMK), rentang tengah (desimal), dan batas atas
        self::assertSame('4500000.00', $service->clampUpah('3200000.00'));
        self::assertSame('7500000.55', $service->clampUpah('7500000.55'));
        self::assertSame('15000000.00', $service->clampUpah('18500000.00'));

        // Pekerja dengan upah di bawah UMK dan NIK tidak lengkap
        $low = $service->hitungRekonsiliasiPekerja('180000.00', '3500000.00', '737101010190');
        self::assertSame('4500000.00', $low['upah_dilaporkan']);
        self::assertSame('4500000.00', $low['upah_validasi']);
        self::assertSame('0.00', $low['selisih_upah']);
        self::assertSame('180000.00', $low['iuran_seharusnya']);
        self::assertSame('0.00', $low['selisih_iuran']);
        self::assertContains('Dilaporkan sebesar UMK', $low['catatan']);
        self::assertContains('Sesuai', $low['catatan']);
        self::assertContains('NIK tidak lengkap', $low['catatan']);

        // Pekerja dengan upah dilaporkan lebih rendah dan upah sebenarnya melebihi batas atas
        $under = $service->hitungRekonsiliasiPekerja('320000.00', '20000000.00', '7371010101900001');
        self::assertSame('8000000.00', $under['upah_dilaporkan']);
        self::assertSame('15000000.00', $under['upah_validasi']);
        self::assertSame('7000000.00', $under['selisih_upah']);
        self::assertSame('600000.00', $under['iuran_seharusnya']);
        self::assertSame('280000.00', $under['selisih_iuran']);
        self::assertContains('Upah dilaporkan lebih rendah', $under['catatan']);
        self::assertNotContains('NIK tidak lengkap', $under['catatan']);
    }

    public function testTerapkanBatasUpahTagihanAndDecimalPrecision(): void
    {
        $settings = new Setting();
        $settings->saveMany([
            'umk' => '4148179',
            'batas_atas' => '12000000',
            'tarif_persen' => '5',
        ], $this->kepUserId, 'Admin Uji');

        $service = new PdttService(new RekapPdtt(), $settings);

        // 1 pekerja di bawah UMK -> dikembalikan menjadi 4148179 * 5% = 207408.95
        self::assertSame('207408.95', $service->terapkanBatasUpahTagihan('150000.00', 1));

        // 2 pekerja di atas batas atas -> dikembalikan menjadi 2 * 12000000 * 5% = 1200000.00
        self::assertSame('1200000.00', $service->terapkanBatasUpahTagihan('1500000.00', 2));

        // 52 pekerja tepat UMK -> 52 * 207408.95 = 10785265.40 (bebas galat float)
        self::assertSame('10785265.40', $service->terapkanBatasUpahTagihan('10785265.40', 52));
    }

    public function testSimpanBarBanyakBulanUpsertTanpaDuplikasiDanPresisiDecimal(): void
    {
        $buModel = new BadanUsaha();
        $idBu = $buModel->createWithSubUnits([
            'nama_badan_usaha' => 'PT Mitra Presisi',
            'nib' => '1234567890123',
            'npwp' => '',
            'nama_pimpinan' => 'Andi Pimpinan',
            'no_hp' => '081234567890',
            'email' => 'hrd@mitrapresisi.test',
            'alamat' => 'Jl. Pengayoman No. 1, Makassar',
        ]);

        $service = new PdttService();

        // Simpan awal 2 bulan (Januari & Februari) — Januari tag_bu sengaja di bawah UMK agar di-clamp server
        $res1 = $service->simpanBarBanyakBulan('  pt mitra presisi ', 2026, [
            [
                'bulan' => 'Januari',
                'jml' => 10,
                'tag_bpjs' => '1800000.55',
                'dib_bpjs' => '1800000.55',
                'tag_bu' => '1500000.00',
                'dib_bu' => '1800000.55',
            ],
            [
                'bulan' => 'Februari',
                'jml' => 10,
                'tag_bpjs' => '3000000.00',
                'dib_bpjs' => '3000000.00',
                'tag_bu' => '3500000.25',
                'dib_bu' => '3000000.00',
            ],
        ], $this->kepUserId);

        self::assertSame(2, $res1['inserted']);
        self::assertSame(0, $res1['updated']);
        self::assertSame($idBu, $res1['id_bu']);
        self::assertSame(2, $res1['saved_months']);

        // 10 * 4148179 * 5% = 2074089.50; selisih = 2074089.50 - 1800000.55 = 274088.95
        $rekapModel = new RekapPdtt();
        $rows = $rekapModel->findByTahun(2026);
        self::assertCount(2, $rows);
        self::assertSame('2074089.50', (string) $rows[0]['tagihan_iuran_bu']);
        self::assertSame('274088.95', (string) $rows[0]['selisih_kurang_lebih']);
        self::assertSame($idBu, (int) $rows[0]['id_bu']);
        self::assertSame($this->kepUserId, (int) $rows[0]['disimpan_oleh']);

        // Simpan ulang Januari + tambah Maret -> Januari harus UPDATE (0 duplikasi), Maret INSERT
        $res2 = $service->simpanBarBanyakBulan('PT Mitra Presisi', 2026, [
            [
                'bulan' => 'Januari',
                'jml' => 10,
                'tag_bpjs' => '2000000.00',
                'dib_bpjs' => '2000000.00',
                'tag_bu' => '2500000.75',
                'dib_bu' => '2000000.00',
            ],
            [
                'bulan' => 'Maret',
                'jml' => 5,
                'tag_bpjs' => '1500000.00',
                'dib_bpjs' => '1500000.00',
                'tag_bu' => '1500000.00',
                'dib_bu' => '1500000.00',
            ],
        ], $this->kepUserId);

        self::assertSame(1, $res2['inserted']);
        self::assertSame(1, $res2['updated']);

        $rowsAfter = $rekapModel->findByTahun(2026);
        self::assertCount(3, $rowsAfter);
        self::assertSame('2500000.75', (string) $rowsAfter[0]['tagihan_iuran_bu']);
        self::assertSame('500000.75', (string) $rowsAfter[0]['selisih_kurang_lebih']);
    }

    public function testSimpanBarValidationRejectsInvalidInput(): void
    {
        $service = new PdttService();

        $this->expectException(InvalidArgumentException::class);
        $service->simpanBarBanyakBulan('', 2026, [['bulan' => 'Januari', 'jml' => 1]]);
    }

    public function testControllerAccessControlStoreDeleteAndSqliResistance(): void
    {
        $app = $this->makeApp();

        // Guest -> redirect /login
        $_SESSION = [];
        $guestRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi'));
        self::assertSame(302, $guestRes->status());
        self::assertStringContainsString('/login', (string) ($guestRes->headers()['Location'] ?? ''));

        // User PKP -> 403
        $userModel = new User();
        $pkpId = $userModel->create([
            'username' => 'pkp_pdtt_deny',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $this->loginAs($pkpId, 'pkp_pdtt_deny', 'Staf PKP', 'pkp');
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi'))->status());

        // Kepesertaan aktif -> 200
        $this->loginAs($this->kepUserId, 'staf_pdtt_test', 'Staf PDTT Uji', 'kepesertaan');
        $token = Csrf::token();

        // POST tanpa CSRF ditolak 403
        $noCsrf = $app->handle($this->makeRequest('POST', '/kepesertaan/rekonsiliasi', post: [
            'nama_bu_banyak' => 'PT Tanpa CSRF',
            'tahun_banyak' => '2026',
            'data_bulan' => json_encode([['bulan' => 'Januari', 'jml' => 1, 'tag_bpjs' => 200000, 'dib_bpjs' => 200000, 'tag_bu' => 250000, 'dib_bu' => 200000]]),
        ]));
        self::assertSame(403, $noCsrf->status());

        // Simpan BAR via POST + CSRF (termasuk karakter kutip untuk uji anti-SQLi)
        $namaSqli = "PT ' OR 1=1 -- Uji";
        $storeRes = $app->handle($this->makeRequest('POST', '/kepesertaan/rekonsiliasi', post: [
            '_csrf' => $token,
            'nama_bu_banyak' => $namaSqli,
            'tahun_banyak' => '2026',
            'data_bulan' => json_encode([
                ['bulan' => 'April', 'jml' => 2, 'tag_bpjs' => 500000, 'dib_bpjs' => 500000, 'tag_bu' => 600000.50, 'dib_bu' => 500000],
            ]),
        ]));
        self::assertSame(302, $storeRes->status());
        self::assertStringContainsString('/kepesertaan/rekonsiliasi?tahun=2026', (string) ($storeRes->headers()['Location'] ?? ''));

        // Halaman GET menampilkan data BAR, aturan aktif, SheetJS lokal, dan modal Lihat Bulan
        $pageRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi', query: ['tahun' => '2026']));
        self::assertSame(200, $pageRes->status());
        $html = $pageRes->content();
        self::assertStringContainsString('Rekonsiliasi PDTT Badan Usaha', $html);
        self::assertStringContainsString('xlsx.full.min.js', $html);
        self::assertStringContainsString('kepesertaan.js', $html);
        self::assertStringContainsString('Lihat Bulan', $html);
        self::assertStringContainsString('modalBulanBar', $html);
        self::assertStringContainsString('PT &#039; OR 1=1 -- Uji', $html);

        // Ambil id_rekap lalu hapus via POST (_method=DELETE) + CSRF
        $rekapModel = new RekapPdtt();
        $rows = $rekapModel->findByTahun(2026);
        self::assertCount(1, $rows);
        $idRekap = (int) $rows[0]['id_rekap'];

        $delRes = $app->handle($this->makeRequest('POST', "/kepesertaan/rekonsiliasi/{$idRekap}", post: [
            '_csrf' => $token,
            '_method' => 'DELETE',
            'tahun' => '2026',
        ]));
        self::assertSame(302, $delRes->status());
        self::assertCount(0, $rekapModel->findByTahun(2026));

        // Nonaktifkan akun -> sesi langsung gugur (SEC-02)
        $userModel->toggleActive($this->kepUserId);
        $inactiveRes = $app->handle($this->makeRequest('GET', '/kepesertaan/rekonsiliasi'));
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
     * @param array<string, mixed> $post
     */
    private function makeRequest(string $method, string $path, array $query = [], array $post = []): Request
    {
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
            server: ['REQUEST_URI' => $path],
            rawBody: null,
        );
    }
}
