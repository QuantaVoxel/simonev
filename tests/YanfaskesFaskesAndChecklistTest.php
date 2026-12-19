<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\Berkas;
use App\Models\Faskes;
use App\Models\FkrtlProfil;
use App\Models\User;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;

final class YanfaskesFaskesAndChecklistTest extends TestCase
{
    private string $basePath;
    private string $testDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private PDO $pdo;
    private string $tmpUploadRoot;
    private string $berkasDir;
    private int $yanfaskesUserId;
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

        $this->tmpUploadRoot = sys_get_temp_dir() . '/simonev_faskes_test_' . bin2hex(random_bytes(4));
        $this->berkasDir = $this->tmpUploadRoot . '/berkas';
        mkdir($this->berkasDir, 0755, true);

        $this->testDbName = 'simonev_bpjs_fk_' . bin2hex(random_bytes(3));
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

        $runner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'local',
            dbConfig: $this->dbConfig,
            cachePath: sys_get_temp_dir() . '/simonev_fk_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_fk_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $userModel = new User();
        $this->yanfaskesUserId = $userModel->create([
            'username' => 'petugas_yan_test',
            'nama' => 'Petugas Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);
        $this->pkpUserId = $userModel->create([
            'username' => 'petugas_pkp_test',
            'nama' => 'Petugas PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Database::setConnection(null);
        $this->removeDirectory($this->tmpUploadRoot);

        try {
            $serverPdo = Database::connectServer();
            $serverPdo->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $this->testDbName));
        } catch (\Throwable) {
        }

        parent::tearDown();
    }

    public function testDaftarEnforcesAuthAndRbacAndRedirectsLegacyFkrtlRekap(): void
    {
        $app = new Application($this->basePath);

        // Belum login -> redirect login
        $guestRes = $app->handle($this->makeRequest('GET', '/yanfaskes/daftar'));
        self::assertSame(302, $guestRes->status());
        self::assertStringContainsString('/login', (string) ($guestRes->headers()['Location'] ?? ''));

        // User PKP ditolak 403
        $this->loginAs($this->pkpUserId, 'pkp');
        $pkpRes = $app->handle($this->makeRequest('GET', '/yanfaskes/daftar'));
        self::assertSame(403, $pkpRes->status());

        // User Yanfaskes diizinkan & fkrtl_rekap dialihkan ke daftar FKRTL
        $this->loginAs($this->yanfaskesUserId, 'yanfaskes');
        $rekapRes = $app->handle($this->makeRequest('GET', '/yanfaskes/fkrtl_rekap', ['kab' => 'Kota Makassar']));
        self::assertSame(302, $rekapRes->status());
        $location = (string) ($rekapRes->headers()['Location'] ?? '');
        self::assertStringContainsString('/yanfaskes/daftar?jenis=FKRTL', $location);
        self::assertStringContainsString('Kota%20Makassar', $location);
    }

    public function testDaftarPagination25RowsAndMultiCriteriaFilters(): void
    {
        $this->loginAs($this->yanfaskesUserId, 'yanfaskes');
        $app = new Application($this->basePath);
        $faskesModel = new Faskes();

        // Buat 27 FKTP di tahun 2026
        for ($i = 1; $i <= 27; $i++) {
            $faskesModel->create([
                'kode' => sprintf('FKTP%03d', $i),
                'nama' => $i === 1 ? 'Klinik Spesial Cari' : sprintf('Puskesmas Wilayah %02d', $i),
                'kab_kota' => $i <= 2 ? 'Kab. Gowa' : 'Kota Makassar',
                'kecamatan' => 'Panakkukang',
                'kelurahan' => 'Masale',
                'alamat' => 'Jl. Pengayoman',
                'tipe' => $i === 1 ? 'Klinik Pratama' : 'Puskesmas',
                'jumlah_peserta' => 1000 + $i,
                'status_berkas' => $i === 1 ? 'LENGKAP' : 'BELUM',
                'pengiriman' => null,
                'jadwal' => null,
                'pic' => 'Andi',
                'catatan_rekred' => null,
                'jenis' => 'FKTP',
                'tahun' => 2026,
            ]);
        }

        // Halaman 1 menampilkan 25 baris, link ke halaman 2 muncul
        $page1Res = $app->handle($this->makeRequest('GET', '/yanfaskes/daftar', ['jenis' => 'FKTP', 'tahun' => '2026', 'page' => '1']));
        self::assertSame(200, $page1Res->status());
        $body1 = $page1Res->content();
        self::assertStringContainsString('27</strong> FKTP ditemukan', $body1);
        self::assertStringContainsString('1–25</strong> dari <strong class="smv-num">27</strong>', $body1);
        self::assertStringNotContainsString('<iframe', strtolower($body1));

        // Halaman 2 menampilkan 2 baris sisanya
        $page2Res = $app->handle($this->makeRequest('GET', '/yanfaskes/daftar', ['jenis' => 'FKTP', 'tahun' => '2026', 'page' => '2']));
        self::assertSame(200, $page2Res->status());
        self::assertStringContainsString('26–27</strong> dari <strong class="smv-num">27</strong>', $page2Res->content());

        // Filter multi-kriteria (q, kab, tipe, status, kl)
        $filtered = $app->handle($this->makeRequest('GET', '/yanfaskes/daftar', [
            'jenis' => 'FKTP',
            'tahun' => '2026',
            'q' => 'Spesial',
            'kab' => 'Kab. Gowa',
            'tipe' => 'Klinik Pratama',
            'status' => 'LENGKAP',
            'kl' => 'BELUM_DICEK',
        ]));
        self::assertSame(200, $filtered->status());
        self::assertStringContainsString('1</strong> FKTP ditemukan', $filtered->content());
        self::assertStringContainsString('Klinik Spesial Cari', $filtered->content());
    }

    public function testCopyFromYearCopiesWithoutOverwritingExistingKode(): void
    {
        $this->loginAs($this->yanfaskesUserId, 'yanfaskes');
        $app = new Application($this->basePath);
        $faskesModel = new Faskes();

        // Sumber 2025: 2 faskes
        $faskesModel->create([
            'kode' => 'RS001',
            'nama' => 'RS Sumber Lama',
            'kab_kota' => 'Kota Makassar',
            'kecamatan' => null,
            'kelurahan' => null,
            'alamat' => 'Jl. Veteran',
            'tipe' => 'RS Tipe B',
            'jumlah_peserta' => 5000,
            'status_berkas' => 'LENGKAP',
            'pengiriman' => 'Sudah',
            'jadwal' => null,
            'pic' => 'Budi',
            'catatan_rekred' => null,
            'jenis' => 'FKRTL',
            'tahun' => 2025,
        ]);
        $faskesModel->create([
            'kode' => 'RS002',
            'nama' => 'RS Baru Disalin',
            'kab_kota' => 'Kab. Maros',
            'kecamatan' => null,
            'kelurahan' => null,
            'alamat' => 'Jl. Poros',
            'tipe' => 'RS Tipe C',
            'jumlah_peserta' => 2000,
            'status_berkas' => 'TIDAK LENGKAP',
            'pengiriman' => null,
            'jadwal' => null,
            'pic' => 'Siti',
            'catatan_rekred' => null,
            'jenis' => 'FKRTL',
            'tahun' => 2025,
        ]);

        // Target 2026: RS001 sudah ada dengan nama & status berbeda -> tidak boleh tertimpa
        $faskesModel->create([
            'kode' => 'RS001',
            'nama' => 'RS Eksisting 2026',
            'kab_kota' => 'Kota Makassar',
            'kecamatan' => null,
            'kelurahan' => null,
            'alamat' => 'Jl. Baru 2026',
            'tipe' => 'RS Tipe A',
            'jumlah_peserta' => 6000,
            'status_berkas' => 'LENGKAP',
            'pengiriman' => null,
            'jadwal' => null,
            'pic' => 'Dewi',
            'catatan_rekred' => null,
            'jenis' => 'FKRTL',
            'tahun' => 2026,
        ]);

        $csrf = Csrf::token();
        $res = $app->handle($this->makeRequest('POST', '/yanfaskes/faskes/salin-tahun', [], [
            '_csrf' => $csrf,
            'jenis' => 'FKRTL',
            'target_tahun' => '2026',
            'sumber_tahun' => '2025',
        ]));

        self::assertSame(302, $res->status());
        self::assertStringContainsString('1 data master FKRTL berhasil disalin', (string) ($_SESSION['_flash']['flash_ok'] ?? ''));

        $rs1 = $this->pdo->query("SELECT nama, status_berkas FROM rk_faskes WHERE kode = 'RS001' AND tahun = 2026")->fetch();
        self::assertSame('RS Eksisting 2026', $rs1['nama']);
        self::assertSame('LENGKAP', $rs1['status_berkas']);

        $rs2 = $this->pdo->query("SELECT nama, status_berkas, pic FROM rk_faskes WHERE kode = 'RS002' AND tahun = 2026")->fetch();
        self::assertSame('RS Baru Disalin', $rs2['nama']);
        self::assertSame('BELUM', $rs2['status_berkas']);
        self::assertSame('Siti', $rs2['pic']);
    }

    public function testCreateAndUpdateFkrtlSavesAndReadsProfilAndValidatesUniqueKode(): void
    {
        $this->loginAs($this->yanfaskesUserId, 'yanfaskes');
        $app = new Application($this->basePath);
        $csrf = Csrf::token();

        // Store FKRTL baru beserta rk_fkrtl_profil
        $storeRes = $app->handle($this->makeRequest('POST', '/yanfaskes/faskes', [], [
            '_csrf' => $csrf,
            'jenis' => 'FKRTL',
            'tahun' => '2026',
            'kode' => 'RS-MKS-01',
            'nama' => 'RSU Makassar Sehat',
            'kab_kota' => 'Kota Makassar',
            'tipe' => 'RS Tipe B',
            'jumlah_peserta' => '12500',
            'status_berkas' => 'LENGKAP',
            'skor_kepatuhan' => '91,5',
            'tgl_jadwal' => '2026-10-20',
            'waktu_jadwal' => '09.00 - 12.00 WITA',
            'tim_ketua' => 'dr. Rahmat',
            'tim_telp' => '08123456789',
            'tim_anggota' => 'Ani, Budi',
            'catatan_rekred' => 'Siap kontrak 2026',
        ]));

        self::assertSame(302, $storeRes->status());
        $faskesRow = $this->pdo->query("SELECT * FROM rk_faskes WHERE kode = 'RS-MKS-01' AND tahun = 2026")->fetch();
        self::assertIsArray($faskesRow);
        $fid = (int) $faskesRow['id'];
        self::assertStringContainsString('/yanfaskes/faskes/' . $fid . '/checklist', (string) ($storeRes->headers()['Location'] ?? ''));

        $profil = (new FkrtlProfil())->findByFaskesId($fid);
        self::assertIsArray($profil);
        self::assertSame('91.5', (string) $profil['skor_kepatuhan']);
        self::assertSame('2026-10-20', (string) $profil['tgl_jadwal']);
        self::assertSame('dr. Rahmat', (string) $profil['tim_ketua']);
        self::assertSame('Ani, Budi', (string) $profil['tim_anggota']);

        // Edit page menampilkan profil
        $editRes = $app->handle($this->makeRequest('GET', '/yanfaskes/faskes/' . $fid . '/edit'));
        self::assertSame(200, $editRes->status());
        self::assertStringContainsString('dr. Rahmat', $editRes->content());
        self::assertStringContainsString('91.5', $editRes->content());

        // Duplikat kode pada tahun yang sama ditolak 422
        $dupRes = $app->handle($this->makeRequest('POST', '/yanfaskes/faskes', [], [
            '_csrf' => $csrf,
            'jenis' => 'FKRTL',
            'tahun' => '2026',
            'kode' => 'RS-MKS-01',
            'nama' => 'RS Duplikat',
        ]));
        self::assertSame(422, $dupRes->status());
        self::assertStringContainsString('sudah dipakai', $dupRes->content());

        // Update FKRTL
        $updRes = $app->handle($this->makeRequest('POST', '/yanfaskes/faskes/' . $fid, [], [
            '_csrf' => $csrf,
            'kode' => 'RS-MKS-01',
            'nama' => 'RSU Makassar Sehat Diperbarui',
            'kab_kota' => 'Kota Makassar',
            'skor_kepatuhan' => '95',
            'tim_ketua' => 'dr. Lestari',
        ]));
        self::assertSame(302, $updRes->status());
        $profilUpd = (new FkrtlProfil())->findByFaskesId($fid);
        self::assertSame('95.0', (string) ($profilUpd['skor_kepatuhan'] ?? ''));
        self::assertSame('dr. Lestari', (string) ($profilUpd['tim_ketua'] ?? ''));
    }

    public function testDetailFktpFullPageSavesItemsRespectsWajibAndIntegratesBerkas(): void
    {
        $this->loginAs($this->yanfaskesUserId, 'yanfaskes');
        $app = new Application($this->basePath);
        $csrf = Csrf::token();

        $fid = (new Faskes())->create([
            'kode' => 'FKTP-DET-01',
            'nama' => 'Klinik Uji Detail',
            'kab_kota' => 'Kota Makassar',
            'kecamatan' => 'Rappocini',
            'kelurahan' => 'Banta-Bantaeng',
            'alamat' => 'Jl. Sultan Alauddin',
            'tipe' => 'Klinik Pratama',
            'jumlah_peserta' => 2500,
            'status_berkas' => 'BELUM',
            'pengiriman' => null,
            'jadwal' => null,
            'pic' => 'Rina',
            'catatan_rekred' => null,
            'jenis' => 'FKTP',
            'tahun' => 2026,
        ]);

        // Tandai 1 item OBAT sebagai non-wajib (wajib = 0)
        $nonWajibItemId = (int) $this->pdo->query("SELECT id FROM rk_item WHERE kolom_no = 103")->fetchColumn();
        $this->pdo->exec("UPDATE rk_item SET wajib = 0 WHERE id = $nonWajibItemId");

        // Lampirkan 1 berkas pada item DOKUMEN pertama
        $dokItemId = (int) $this->pdo->query("SELECT id FROM rk_item WHERE kelompok = 'DOKUMEN' ORDER BY kolom_no ASC LIMIT 1")->fetchColumn();
        (new Berkas())->create([
            'faskes_id' => $fid,
            'jenis' => 'FKTP',
            'item_id' => $dokItemId,
            'nama_asli' => 'surat_izin_klinik.pdf',
            'nama_file' => 'abcd1234.pdf',
            'mime_type' => 'application/pdf',
            'ukuran' => 2048,
            'diunggah_oleh' => $this->yanfaskesUserId,
        ]);

        // GET Detail FKTP
        $getRes = $app->handle($this->makeRequest('GET', '/yanfaskes/faskes/' . $fid . '/detail'));
        self::assertSame(200, $getRes->status());
        $html = $getRes->content();
        self::assertStringContainsString('Dokumen &amp; Persyaratan', $html);
        self::assertStringContainsString('Peralatan', $html);
        self::assertStringContainsString('Obat &amp; Bahan Habis Pakai', $html);
        self::assertStringContainsString('Komitmen', $html);
        self::assertStringContainsString('surat_izin_klinik.pdf', $html);
        self::assertStringContainsString('Opsional', $html);
        self::assertStringNotContainsString('<iframe', strtolower($html));

        // Isi semua butir wajib sebagai ADA / 1, kecuali item nonWajibItemId diisi TIDAK -> skor wajib tetap 100% LENGKAP!
        $allItems = $this->pdo->query('SELECT id, kelompok, nama, wajib FROM rk_item')->fetchAll();
        $postItems = [];
        $postLain = [];
        foreach ($allItems as $it) {
            $iid = (int) $it['id'];
            if ($iid === $nonWajibItemId) {
                $postItems[$iid] = 'TIDAK';
                continue;
            }
            if (in_array($it['kelompok'], ['ALAT', 'OBAT', 'KOMITMEN'], true)) {
                $postItems[$iid] = 'ADA';
            } elseif ($it['kelompok'] === 'DOKUMEN') {
                if (preg_match('/^(tim|layanan tambahan|belum diisi)\b|^jumlah|tanggal|masa berlaku|jadwal/iu', trim((string) $it['nama'])) === 1) {
                    $postItems[$iid] = 'Tersedia 2026';
                } else {
                    $postItems[$iid] = '__lain';
                    $postLain[$iid] = 'Berlaku s.d. 2028';
                }
            }
        }

        $postRes = $app->handle($this->makeRequest('POST', '/yanfaskes/faskes/' . $fid . '/detail', [], [
            '_csrf' => $csrf,
            'status_berkas' => 'LENGKAP',
            'pengiriman' => 'Sudah Mengirim',
            'jadwal' => '15/10/2026',
            'pic' => 'Rina Update',
            'jumlah_peserta' => '2600',
            'alamat' => 'Jl. Alauddin No 10',
            'catatan_rekred' => 'Semua dokumen wajib lengkap',
            'item' => $postItems,
            'item_lain' => $postLain,
        ]));

        self::assertSame(302, $postRes->status());

        // Cek GET lagi: status kelengkapan harus Lengkap (100%) karena item TIDAK hanya yang wajib=0
        $afterRes = $app->handle($this->makeRequest('GET', '/yanfaskes/faskes/' . $fid . '/detail'));
        self::assertSame(200, $afterRes->status());
        self::assertStringContainsString('100%', $afterRes->content());
        self::assertStringContainsString('Lengkap', $afterRes->content());
    }

    public function testChecklistFkrtlFullPageSavesServicesValuesAndProfil(): void
    {
        $this->loginAs($this->yanfaskesUserId, 'yanfaskes');
        $app = new Application($this->basePath);
        $csrf = Csrf::token();

        $fid = (new Faskes())->create([
            'kode' => 'FKRTL-CL-01',
            'nama' => 'RSUP Uji Checklist',
            'kab_kota' => 'Kota Makassar',
            'kecamatan' => null,
            'kelurahan' => null,
            'alamat' => 'Jl. Perintis Kemerdekaan',
            'tipe' => 'RS Tipe A',
            'jumlah_peserta' => 25000,
            'status_berkas' => 'BELUM',
            'pengiriman' => null,
            'jadwal' => null,
            'pic' => 'Hendra',
            'catatan_rekred' => null,
            'jenis' => 'FKRTL',
            'tahun' => 2026,
        ]);

        // GET Checklist FKRTL
        $getRes = $app->handle($this->makeRequest('GET', '/yanfaskes/faskes/' . $fid . '/checklist'));
        self::assertSame(200, $getRes->status());
        $html = $getRes->content();
        self::assertStringContainsString('DOKUMEN PERSYARATAN UTAMA', $html);
        self::assertStringContainsString('HEMODIALISA', $html);
        self::assertStringContainsString('RADIOTERAPI', $html);
        self::assertStringNotContainsString('<iframe', strtolower($html));

        // Ambil seluruh item INPUT Bagian A dan Bagian B (aktifkan layanan B saja)
        $aIds = $this->pdo->query("SELECT id FROM rk_fkrtl_item WHERE bagian = 'A' AND tipe = 'INPUT'")->fetchAll(PDO::FETCH_COLUMN);
        $bIds = $this->pdo->query("SELECT id FROM rk_fkrtl_item WHERE bagian = 'B' AND tipe = 'INPUT'")->fetchAll(PDO::FETCH_COLUMN);

        $itemValues = [];
        foreach ($aIds as $aid) {
            $itemValues[(int) $aid] = 'ADA';
        }
        foreach ($bIds as $idx => $bid) {
            $itemValues[(int) $bid] = $idx === 0 ? 'TIDAK' : 'ADA';
        }

        $postRes = $app->handle($this->makeRequest('POST', '/yanfaskes/faskes/' . $fid . '/checklist', [], [
            '_csrf' => $csrf,
            'layanan' => ['B'],
            'item' => $itemValues,
            'catatan_rekred' => '1 item HD belum ada',
            'skor_kepatuhan' => '87,4',
            'tim_ketua' => 'dr. Arman',
            'tim_telp' => '0811112222',
            'tim_anggota' => 'Sari, Tono',
        ]));

        self::assertSame(302, $postRes->status());

        // Cek daftar FKRTL menampilkan skor kepatuhan, capaian B, dan Top 10 Tidak Ada
        $listRes = $app->handle($this->makeRequest('GET', '/yanfaskes/daftar', ['jenis' => 'FKRTL', 'tahun' => '2026']));
        self::assertSame(200, $listRes->status());
        $listHtml = $listRes->content();
        self::assertStringContainsString('RSUP Uji Checklist', $listHtml);
        self::assertStringContainsString('87,4', $listHtml);
        self::assertStringContainsString('1 tidak', $listHtml);
        self::assertStringContainsString('Belum Lengkap', $listHtml);
    }

    public function testDestroyFaskesDeletesPhysicalBerkasAfterCommit(): void
    {
        $this->loginAs($this->yanfaskesUserId, 'yanfaskes');
        $app = new Application($this->basePath);
        $csrf = Csrf::token();

        $fid = (new Faskes())->create([
            'kode' => 'FKTP-DEL-01',
            'nama' => 'Klinik Akan Dihapus',
            'kab_kota' => 'Kota Makassar',
            'kecamatan' => null,
            'kelurahan' => null,
            'alamat' => null,
            'tipe' => 'Klinik Pratama',
            'jumlah_peserta' => null,
            'status_berkas' => 'BELUM',
            'pengiriman' => null,
            'jadwal' => null,
            'pic' => null,
            'catatan_rekred' => null,
            'jenis' => 'FKTP',
            'tahun' => 2026,
        ]);

        $dokItemId = (int) $this->pdo->query("SELECT id FROM rk_item WHERE kelompok = 'DOKUMEN' LIMIT 1")->fetchColumn();
        $storedName = 'faskes_del_' . bin2hex(random_bytes(4)) . '.pdf';
        $physicalPath = $this->berkasDir . '/' . $storedName;
        file_put_contents($physicalPath, "%PDF-1.4\n%test\n");
        self::assertFileExists($physicalPath);

        (new Berkas())->create([
            'faskes_id' => $fid,
            'jenis' => 'FKTP',
            'item_id' => $dokItemId,
            'nama_asli' => 'lampiran_hapus.pdf',
            'nama_file' => $storedName,
            'mime_type' => 'application/pdf',
            'ukuran' => 12,
            'diunggah_oleh' => $this->yanfaskesUserId,
        ]);

        // Tanpa CSRF -> ditolak (403 web / 419 JSON) dan file fisik tetap ada
        $noCsrfRes = $app->handle($this->makeRequest('DELETE', '/yanfaskes/faskes/' . $fid, [], ['_method' => 'DELETE']));
        self::assertSame(403, $noCsrfRes->status());
        self::assertFileExists($physicalPath);

        // Dengan CSRF -> 302 dan row DB + file fisik terhapus
        $delRes = $app->handle($this->makeRequest('DELETE', '/yanfaskes/faskes/' . $fid, [], [
            '_method' => 'DELETE',
            '_csrf' => $csrf,
        ]));
        self::assertSame(302, $delRes->status());
        self::assertFileDoesNotExist($physicalPath);
        self::assertNull((new Faskes())->findById($fid));
        self::assertSame([], (new Berkas())->listByFaskesId($fid));
    }

    public function testYanfaskesFrontendAndMvcCodeQualityChecks(): void
    {
        $js = file_get_contents($this->basePath . '/public/assets/js/yanfaskes.js');
        self::assertIsString($js);
        self::assertSame(0, preg_match('/\balert\s*\(/', $js));
        self::assertSame(0, preg_match('/(?<!SMV\.)\bconfirm\s*\(/', $js));
        self::assertStringNotContainsString('innerHTML', $js);

        $controller = file_get_contents($this->basePath . '/app/Controllers/Yanfaskes/FaskesController.php');
        self::assertIsString($controller);
        self::assertStringNotContainsString('mysqli', $controller);
        self::assertStringNotContainsStringIgnoringCase('SHOW COLUMNS', $controller);
    }

    private function loginAs(int $userId, string $divisi): void
    {
        $_SESSION['user_id'] = $userId;
        $_SESSION['username'] = 'user_' . $userId;
        $_SESSION['nama'] = 'Penguji';
        $_SESSION['divisi'] = $divisi;
        $_SESSION['divisi_key'] = $divisi;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     */
    private function makeRequest(string $method, string $path, array $query = [], array $post = []): Request
    {
        return new Request(
            method: $method,
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: [],
            server: ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $path],
        );
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $entries = scandir($dir);
        if (!is_array($entries)) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
