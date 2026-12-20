<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\BadanUsaha;
use App\Models\SubUnit;
use App\Models\User;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class KepesertaanBadanUsahaTest extends TestCase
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

        $this->testDbName = 'simonev_bpjs_bu_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_bu_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_bu_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $userModel = new User();
        $this->kepUserId = $userModel->create([
            'username' => 'staf_kep_test',
            'nama' => 'Staf Kepesertaan',
            'id_petugas' => 'PTG-KEP-01',
            'unit_kerja' => 'KC Makassar',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_DEFAULT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);

        $this->loginAs($this->kepUserId, 'staf_kep_test', 'Staf Kepesertaan', 'kepesertaan');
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

    public function testNoMysqliUsageInMasterBuFiles(): void
    {
        $files = [
            $this->basePath . '/app/Models/BadanUsaha.php',
            $this->basePath . '/app/Models/SubUnit.php',
            $this->basePath . '/app/Controllers/Kepesertaan/BadanUsahaController.php',
        ];

        foreach ($files as $file) {
            $contents = (string) file_get_contents($file);
            self::assertStringNotContainsString('mysqli', strtolower($contents), 'Ditemukan referensi mysqli pada ' . $file);
        }
    }

    public function testAccessControlCsrfAndSessionValidation(): void
    {
        $app = $this->makeApp();

        // Guest -> redirect /login
        $_SESSION = [];
        $guestRes = $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha'));
        self::assertSame(302, $guestRes->status());
        self::assertStringContainsString('/login', (string) ($guestRes->headers()['Location'] ?? ''));

        // User PKP -> 403
        $userModel = new User();
        $pkpId = $userModel->create([
            'username' => 'staf_pkp_deny',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $this->loginAs($pkpId, 'staf_pkp_deny', 'Staf PKP', 'pkp');
        $denyRes = $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha'));
        self::assertSame(403, $denyRes->status());

        // Admin -> 403
        $adminId = $userModel->create([
            'username' => 'admin_kep_deny',
            'nama' => 'Admin Kep',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_DEFAULT),
            'divisi' => 'admin',
            'aktif' => 1,
        ]);
        $this->loginAs($adminId, 'admin_kep_deny', 'Admin Kep', 'admin');
        $adminRes = $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha'));
        self::assertSame(403, $adminRes->status());
        self::assertStringContainsString('/admin/portal', $adminRes->content());

        // Kepesertaan aktif -> 200, lalu nonaktif -> 302 login (SEC-02)
        $this->loginAs($this->kepUserId, 'staf_kep_test', 'Staf Kepesertaan', 'kepesertaan');
        self::assertSame(200, $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha'))->status());

        // POST tanpa CSRF ditolak 403
        $noCsrfRes = $app->handle($this->makeRequest('POST', '/kepesertaan/badan-usaha', post: [
            'nama_badan_usaha' => 'PT Tanpa CSRF',
        ]));
        self::assertSame(403, $noCsrfRes->status());

        // Nonaktifkan akun -> langsung tertolak
        $userModel->toggleActive($this->kepUserId);
        $inactiveRes = $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha'));
        self::assertSame(302, $inactiveRes->status());
        self::assertStringContainsString('/login', (string) ($inactiveRes->headers()['Location'] ?? ''));
    }

    public function testCreateEditUpdateAndDeleteBuWithSubUnitsAndCascade(): void
    {
        $app = $this->makeApp();
        $token = Csrf::token();

        $createPage = $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha/tambah'));
        self::assertSame(200, $createPage->status());
        self::assertStringContainsString('Tambah Master Badan Usaha', $createPage->content());

        // Simpan BU baru + NIB 13 digit + NPWP 15 digit berformat + 2 Sub Unit
        $storeRes = $app->handle($this->makeRequest('POST', '/kepesertaan/badan-usaha', post: [
            '_csrf' => $token,
            'nama_badan_usaha' => 'PT Nusantara Sejahtera',
            'nama_pimpinan' => 'H. Ahmad Budiman',
            'nib' => '1234567890123',
            'npwp' => '01.234.567.8-901.234',
            'no_hp' => '081234567890',
            'email' => 'hrd@nusantara.co.id',
            'alamat' => 'Jl. Jend. Sudirman No. 10, Makassar',
            'sub_nama' => ['Cabang Gowa', 'Cabang Maros', ''],
            'sub_kab' => ['Kab. Gowa', 'Kab. Maros', ''],
            'sub_alamat' => ['Jl. Sultan Hasanuddin', 'Jl. Poros Maros', ''],
        ]));
        self::assertSame(302, $storeRes->status());

        $buModel = new BadanUsaha();
        $subModel = new SubUnit();
        $list = $buModel->paginateFiltered('Nusantara', 1, 25);
        self::assertSame(1, $list['total']);
        $bu = $list['items'][0];
        $buId = (int) $bu['id_bu'];

        self::assertSame('1234567890123', $bu['nib']);
        self::assertSame('012345678901234', $bu['npwp']);
        self::assertSame('01.234.567.8-901.234', $bu['npwp_formatted']);
        self::assertCount(2, $bu['sub_units']);

        // Index menampilkan NPWP terformat, tombol expandable aria-expanded, dan form delete konfirmasi modal
        $indexRes = $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha'));
        self::assertSame(200, $indexRes->status());
        $html = $indexRes->content();
        self::assertStringContainsString('01.234.567.8-901.234', $html);
        self::assertStringContainsString('aria-expanded="false"', $html);
        self::assertStringContainsString('Cabang Gowa', $html);
        self::assertStringContainsString('data-confirm-message=', $html);
        self::assertStringContainsString('name="_method" value="DELETE"', $html);

        // Halaman edit
        $editPage = $app->handle($this->makeRequest('GET', "/kepesertaan/badan-usaha/{$buId}/edit"));
        self::assertSame(200, $editPage->status());
        self::assertStringContainsString('PT Nusantara Sejahtera', $editPage->content());
        self::assertStringContainsString('Cabang Maros', $editPage->content());

        // Update via PUT spoofing: ubah NPWP ke 16 digit & ganti sub unit menjadi 1 baris baru
        $updRes = $app->handle($this->makeRequest('PUT', "/kepesertaan/badan-usaha/{$buId}", post: [
            '_csrf' => $token,
            '_method' => 'PUT',
            'nama_badan_usaha' => 'PT Nusantara Sejahtera Tbk',
            'nama_pimpinan' => 'H. Ahmad Budiman',
            'nib' => '1234567890123',
            'npwp' => '1234567890123456',
            'no_hp' => '081234567899',
            'email' => 'corp@nusantara.co.id',
            'alamat' => 'Jl. Jend. Sudirman No. 12, Makassar',
            'sub_nama' => ['Cabang Parepare'],
            'sub_kab' => ['Kota Parepare'],
            'sub_alamat' => ['Jl. Bau Massepe No. 5'],
        ]));
        self::assertSame(302, $updRes->status());

        $updated = $buModel->findWithSubUnits($buId);
        self::assertNotNull($updated);
        self::assertSame('PT Nusantara Sejahtera Tbk', $updated['nama_badan_usaha']);
        self::assertSame('1234567890123456', $updated['npwp']);
        self::assertSame('1234567890123456', BadanUsaha::formatNpwp((string) $updated['npwp']));
        self::assertCount(1, $updated['sub_units']);
        self::assertSame('Cabang Parepare', $updated['sub_units'][0]['nama_sub_unit']);

        // Kaitkan baris rekap_pdtt_bu untuk memastikan FK ON DELETE SET NULL bekerja saat BU dihapus
        $insBar = $this->pdo->prepare(
            'INSERT INTO rekap_pdtt_bu (id_bu, nama_badan_usaha, bulan, tahun) VALUES (:id_bu, :nama, :bulan, :tahun)'
        );
        $insBar->execute([
            'id_bu' => $buId,
            'nama' => 'PT Nusantara Sejahtera Tbk',
            'bulan' => 'Januari',
            'tahun' => 2026,
        ]);
        $rekapId = (int) $this->pdo->lastInsertId();

        // Hapus via DELETE (_method=DELETE)
        $delRes = $app->handle($this->makeRequest('DELETE', "/kepesertaan/badan-usaha/{$buId}", post: [
            '_csrf' => $token,
            '_method' => 'DELETE',
        ]));
        self::assertSame(302, $delRes->status());

        self::assertNull($buModel->findById($buId));
        self::assertSame(0, $subModel->countByBuId($buId));

        // Pastikan baris BAR tetap ada dengan id_bu = NULL
        $checkBar = $this->pdo->prepare('SELECT id_bu FROM rekap_pdtt_bu WHERE id_rekap = :id');
        $checkBar->execute(['id' => $rekapId]);
        self::assertNull($checkBar->fetchColumn());
    }

    public function testValidationErrorsAndFiftySubUnitBoundary(): void
    {
        $app = $this->makeApp();
        $token = Csrf::token();
        $buModel = new BadanUsaha();

        // NIB 11 digit -> 422
        $badNib = $app->handle($this->makeRequest('POST', '/kepesertaan/badan-usaha', post: [
            '_csrf' => $token,
            'nama_badan_usaha' => 'PT NIB Salah',
            'nama_pimpinan' => 'Budi',
            'nib' => '12345678901',
            'npwp' => '',
            'no_hp' => '0811111111',
            'email' => 'budi@test.id',
            'alamat' => 'Makassar',
        ]));
        self::assertSame(422, $badNib->status());
        self::assertStringContainsString('13 digit angka', $badNib->content());
        self::assertSame(0, $buModel->countAll());

        // NPWP 14 digit -> 422
        $badNpwp = $app->handle($this->makeRequest('POST', '/kepesertaan/badan-usaha', post: [
            '_csrf' => $token,
            'nama_badan_usaha' => 'PT NPWP Salah',
            'nama_pimpinan' => 'Budi',
            'nib' => '',
            'npwp' => '12345678901234',
            'no_hp' => '0811111111',
            'email' => 'budi@test.id',
            'alamat' => 'Makassar',
        ]));
        self::assertSame(422, $badNpwp->status());
        self::assertStringContainsString('15 atau 16 digit', $badNpwp->content());
        self::assertSame(0, $buModel->countAll());

        // Sub unit 51 baris -> 422
        $subNama51 = [];
        $subKab51 = [];
        $subAlamat51 = [];
        for ($i = 1; $i <= 51; $i++) {
            $subNama51[] = 'Unit ' . $i;
            $subKab51[] = 'Makassar';
            $subAlamat51[] = 'Alamat ' . $i;
        }
        $tooManySubs = $app->handle($this->makeRequest('POST', '/kepesertaan/badan-usaha', post: [
            '_csrf' => $token,
            'nama_badan_usaha' => 'PT Terlalu Banyak Sub',
            'nama_pimpinan' => 'Budi',
            'no_hp' => '0811111111',
            'email' => 'budi@test.id',
            'alamat' => 'Makassar',
            'sub_nama' => $subNama51,
            'sub_kab' => $subKab51,
            'sub_alamat' => $subAlamat51,
        ]));
        self::assertSame(422, $tooManySubs->status());
        self::assertStringContainsString('maksimal 50', $tooManySubs->content());
        self::assertSame(0, $buModel->countAll());

        // Tepat 50 sub unit & NIB/NPWP kosong -> sukses
        $ok50 = $app->handle($this->makeRequest('POST', '/kepesertaan/badan-usaha', post: [
            '_csrf' => $token,
            'nama_badan_usaha' => 'PT Lima Puluh Unit',
            'nama_pimpinan' => 'Siti Aminah',
            'nib' => '',
            'npwp' => '',
            'no_hp' => '081299988877',
            'email' => 'hr@limapuluh.co.id',
            'alamat' => 'Jl. Pettarani No. 50',
            'sub_nama' => array_slice($subNama51, 0, 50),
            'sub_kab' => array_slice($subKab51, 0, 50),
            'sub_alamat' => array_slice($subAlamat51, 0, 50),
        ]));
        self::assertSame(302, $ok50->status());
        self::assertSame(1, $buModel->countAll());

        $saved = $buModel->paginateFiltered('Lima Puluh', 1, 25)['items'][0];
        self::assertNull($saved['nib']);
        self::assertNull($saved['npwp']);
        self::assertCount(50, $saved['sub_units']);
    }

    public function testAtomicTransactionRollbackOnSubUnitFailure(): void
    {
        $buModel = new BadanUsaha();

        $thrown = false;
        try {
            $buModel->createWithSubUnits(
                [
                    'nama_badan_usaha' => 'PT Harus Rollback',
                    'nib' => '',
                    'npwp' => '',
                    'nama_pimpinan' => 'Andi',
                    'no_hp' => '08123456',
                    'email' => 'andi@rollback.id',
                    'alamat' => 'Makassar',
                ],
                [
                    ['nama_sub_unit' => 'Sub Unit Valid', 'kabupaten_kota' => 'Gowa', 'alamat' => 'Jl. A'],
                    ['nama_sub_unit' => '', 'kabupaten_kota' => 'Maros', 'alamat' => 'Jl. B'],
                ]
            );
        } catch (InvalidArgumentException) {
            $thrown = true;
        }

        self::assertTrue($thrown);
        self::assertSame(0, $buModel->countAll(), 'Master BU harus di-rollback jika insert sub unit gagal.');
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM master_sub_unit')->fetchColumn());
    }

    public function testSearchAcrossColumnsSubUnitsPaginationAndSqlInjectionSafety(): void
    {
        $buModel = new BadanUsaha();

        // Buat 29 BU standar
        for ($i = 1; $i <= 29; $i++) {
            $buModel->createWithSubUnits([
                'nama_badan_usaha' => sprintf('PT Contoh %02d', $i),
                'nib' => '',
                'npwp' => '',
                'nama_pimpinan' => 'Pimpinan ' . $i,
                'no_hp' => '08120000' . sprintf('%02d', $i),
                'email' => "hr{$i}@contoh.id",
                'alamat' => 'Jl. Perintis Kemerdekaan KM ' . $i,
            ]);
        }

        // Buat 1 BU khusus dengan NIB, NPWP 15 digit, dan Sub Unit di Parepare
        $buModel->createWithSubUnits(
            [
                'nama_badan_usaha' => 'PT Khusus Maritim',
                'nib' => '9876543210987',
                'npwp' => '098765432109876',
                'nama_pimpinan' => 'Direktur Bahari',
                'no_hp' => '085299887766',
                'email' => 'maritim@bahari.co.id',
                'alamat' => 'Jl. Nusantara Baru No. 88',
            ],
            [
                [
                    'nama_sub_unit' => 'Unit Pelabuhan Nusantara',
                    'kabupaten_kota' => 'Kota Parepare',
                    'alamat' => 'Jl. Dermaga Barat',
                ],
            ]
        );

        $app = $this->makeApp();

        // Halaman 1: 25 baris dari total 30
        $p1 = $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha', query: ['page' => '1']));
        self::assertSame(200, $p1->status());
        self::assertStringContainsString('30 data', $p1->content());
        self::assertStringContainsString('1–25', $p1->content());

        // Halaman 2: 5 baris
        $p2 = $app->handle($this->makeRequest('GET', '/kepesertaan/badan-usaha', query: ['page' => '2']));
        self::assertSame(200, $p2->status());
        self::assertStringContainsString('26–30', $p2->content());

        // Live search JSON berdasarkan kota sub unit
        $subSearch = $app->handle($this->makeRequest(
            'GET',
            '/kepesertaan/badan-usaha',
            query: ['q' => 'Parepare'],
            serverExtra: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $subSearch->status());
        $subJson = json_decode($subSearch->content(), true);
        self::assertTrue((bool) ($subJson['ok'] ?? false));
        self::assertSame(1, (int) ($subJson['pagination']['total'] ?? -1));
        self::assertSame('PT Khusus Maritim', $subJson['items'][0]['nama_badan_usaha'] ?? null);

        // Search berdasarkan NPWP berformat titik-strip
        $npwpSearch = $app->handle($this->makeRequest(
            'GET',
            '/kepesertaan/badan-usaha',
            query: ['q' => '09.876.543'],
            serverExtra: ['HTTP_ACCEPT' => 'application/json']
        ));
        $npwpJson = json_decode($npwpSearch->content(), true);
        self::assertSame(1, (int) ($npwpJson['pagination']['total'] ?? -1));

        // Uji SQL Injection di parameter pencarian (SEC-06)
        $sqliSearch = $app->handle($this->makeRequest(
            'GET',
            '/kepesertaan/badan-usaha',
            query: ['q' => "' OR '1'='1' -- "],
            serverExtra: ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(200, $sqliSearch->status());
        $sqliJson = json_decode($sqliSearch->content(), true);
        self::assertSame(0, (int) ($sqliJson['pagination']['total'] ?? -1));
    }

    private function loginAs(int $id, string $username, string $nama, string $divisi): void
    {
        $_SESSION['user_id'] = $id;
        $_SESSION['username'] = $username;
        $_SESSION['nama'] = $nama;
        $_SESSION['divisi'] = $divisi;
        $_SESSION['divisi_key'] = $divisi;
        $_SESSION['user'] = [
            'id' => $id,
            'username' => $username,
            'nama' => $nama,
            'divisi' => $divisi,
        ];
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
        return new Request(
            method: strtoupper($method),
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: [],
            server: array_merge(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit'], $serverExtra),
            rawBody: null
        );
    }
}
