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

final class YanfaskesKelengkapanAndDashboardTest extends TestCase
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

        $this->testDbName = 'simonev_bpjs_yan_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_yan_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_yan_bak_' . $this->testDbName,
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

    public function testKelengkapanServiceDoesNotUseShowColumnsRuntime(): void
    {
        $source = file_get_contents($this->basePath . '/app/Services/YanfaskesKelengkapanService.php');
        self::assertIsString($source);
        self::assertStringNotContainsStringIgnoringCase('SHOW COLUMNS', $source);
    }

    public function testKelengkapanFktpFourStatusesExcludesUsgAndRespectsWajibFlag(): void
    {
        // Pastikan item USG ada dan tidak dihitung sebagai syarat wajib
        $usgCount = (int) $this->pdo->query("SELECT COUNT(*) FROM rk_item WHERE kelompok = 'USG'")->fetchColumn();
        self::assertGreaterThan(0, $usgCount);

        // Tambahkan 1 item non-syarat DOKUMEN dan tandai 1 item OBAT sebagai wajib=0
        $this->pdo->exec(
            "INSERT INTO rk_item (kolom_no, kelompok, nama, wajib) VALUES (200, 'DOKUMEN', 'Jumlah Dokumen Tambahan', 1)"
        );
        $this->pdo->exec("UPDATE rk_item SET wajib = 0 WHERE kolom_no = 103");

        $service = new YanfaskesKelengkapanService($this->pdo);
        $requiredIds = $service->getFktpRequiredItemIds();

        // Pastikan kolom 30, 31 (USG), 103 (wajib=0), dan 200 (Jumlah...) tidak masuk daftar wajib
        $excludedIds = $this->pdo->query('SELECT id FROM rk_item WHERE kolom_no IN (30, 31, 103, 200)')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($excludedIds as $exId) {
            self::assertNotContains((int) $exId, $requiredIds);
        }

        // Buat 4 FKTP untuk menguji 4 status kelengkapan
        $fktpIds = [];
        foreach (['F01', 'F02', 'F03', 'F04'] as $idx => $kode) {
            $stmt = $this->pdo->prepare(
                "INSERT INTO rk_faskes (kode, nama, kab_kota, tipe, jenis, tahun, status_berkas) "
                . "VALUES (?, ?, 'Kota Makassar', 'Puskesmas', 'FKTP', 2026, 'BELUM')"
            );
            $stmt->execute([$kode, 'PKM Uji ' . ($idx + 1)]);
            $fktpIds[$kode] = (int) $this->pdo->lastInsertId();
        }

        $itemMetaStmt = $this->pdo->query(
            'SELECT id, kelompok FROM rk_item WHERE id IN (' . implode(',', $requiredIds) . ')'
        );
        $itemMeta = $itemMetaStmt->fetchAll(PDO::FETCH_ASSOC);

        $insNilai = $this->pdo->prepare('INSERT INTO rk_faskes_item (faskes_id, item_id, nilai) VALUES (?, ?, ?)');

        // F01: Belum Dicek (0 terisi) -> hanya isi kolom USG & wajib=0, seharusnya tetap BELUM_DICEK!
        foreach ($excludedIds as $exId) {
            $insNilai->execute([$fktpIds['F01'], (int) $exId, 'TIDAK']);
        }

        // F02: Sedang dalam Proses (hanya isi 5 butir pertama)
        foreach (array_slice($itemMeta, 0, 5) as $item) {
            $val = $item['kelompok'] === 'DOKUMEN' ? '1' : 'ADA';
            $insNilai->execute([$fktpIds['F02'], (int) $item['id'], $val]);
        }

        // F03: Belum Lengkap (semua wajib terisi, 1 butir OBAT bernilai TIDAK)
        foreach ($itemMeta as $i => $item) {
            if ($i === count($itemMeta) - 1) {
                $val = $item['kelompok'] === 'DOKUMEN' ? '0' : 'TIDAK';
            } else {
                $val = $item['kelompok'] === 'DOKUMEN' ? '1' : 'ADA';
            }
            $insNilai->execute([$fktpIds['F03'], (int) $item['id'], $val]);
        }

        // F04: Lengkap (semua wajib terpenuhi, meski kolom wajib=0 = TIDAK)
        foreach ($itemMeta as $item) {
            $val = $item['kelompok'] === 'DOKUMEN' ? '1' : 'ADA';
            $insNilai->execute([$fktpIds['F04'], (int) $item['id'], $val]);
        }
        $insNilai->execute([$fktpIds['F04'], (int) $this->pdo->query('SELECT id FROM rk_item WHERE kolom_no = 103')->fetchColumn(), 'TIDAK']);

        $result = $service->calculateForFaskes('FKTP', array_values($fktpIds), 2026);

        self::assertSame(YanfaskesKelengkapanService::STATUS_BELUM_DICEK, $result[$fktpIds['F01']]['status']);
        self::assertSame(0, $result[$fktpIds['F01']]['persen']);

        self::assertSame(YanfaskesKelengkapanService::STATUS_PROSES, $result[$fktpIds['F02']]['status']);
        self::assertSame('Sedang dalam Proses', $result[$fktpIds['F02']]['label']);
        self::assertSame('smv-badge-warning', $result[$fktpIds['F02']]['badge_class']);
        self::assertGreaterThan(0, $result[$fktpIds['F02']]['persen']);
        self::assertLessThan(100, $result[$fktpIds['F02']]['persen']);

        self::assertSame(YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP, $result[$fktpIds['F03']]['status']);
        self::assertLessThan(100, $result[$fktpIds['F03']]['persen']);

        self::assertSame(YanfaskesKelengkapanService::STATUS_LENGKAP, $result[$fktpIds['F04']]['status']);
        self::assertSame(100, $result[$fktpIds['F04']]['persen']);
    }

    public function testKelengkapanFkrtlBagianAPlusActiveLayanan(): void
    {
        $bagianAItems = $this->pdo->query("SELECT id FROM rk_fkrtl_item WHERE tipe = 'INPUT' AND bagian = 'A' ORDER BY urut")->fetchAll(PDO::FETCH_COLUMN);
        $bagianBItems = $this->pdo->query("SELECT id FROM rk_fkrtl_item WHERE tipe = 'INPUT' AND bagian = 'B' ORDER BY urut")->fetchAll(PDO::FETCH_COLUMN);
        self::assertNotEmpty($bagianAItems);
        self::assertNotEmpty($bagianBItems);

        $rsIds = [];
        foreach (['RS01', 'RS02', 'RS03', 'RS04'] as $idx => $kode) {
            $stmt = $this->pdo->prepare(
                "INSERT INTO rk_faskes (kode, nama, kab_kota, tipe, jenis, tahun, status_berkas) "
                . "VALUES (?, ?, 'Kab. Gowa', 'RS Umum Kelas C', 'FKRTL', 2026, 'BELUM')"
            );
            $stmt->execute([$kode, 'RS Uji ' . ($idx + 1)]);
            $rsIds[$kode] = (int) $this->pdo->lastInsertId();
        }

        // RS02: tidak punya layanan B; RS03 & RS04: layanan B aktif
        $insLay = $this->pdo->prepare('INSERT INTO rk_fkrtl_layanan (faskes_id, bagian) VALUES (?, ?)');
        $insLay->execute([$rsIds['RS03'], 'B']);
        $insLay->execute([$rsIds['RS04'], 'B']);

        $insNilai = $this->pdo->prepare('INSERT INTO rk_fkrtl_nilai (faskes_id, item_id, nilai) VALUES (?, ?, ?)');

        // RS01: Belum Dicek (0 nilai)
        // RS02: Bagian A semua ADA, layanan B tidak aktif -> Lengkap (100%)
        foreach ($bagianAItems as $idA) {
            $insNilai->execute([$rsIds['RS02'], (int) $idA, 'ADA']);
        }

        // RS03: Bagian A semua ADA, layanan B aktif tapi B belum diisi -> Sedang dalam Proses
        foreach ($bagianAItems as $idA) {
            $insNilai->execute([$rsIds['RS03'], (int) $idA, 'ADA']);
        }

        // RS04: Bagian A & B semua terisi, tapi 1 item B bernilai TIDAK -> Belum Lengkap
        foreach ($bagianAItems as $idA) {
            $insNilai->execute([$rsIds['RS04'], (int) $idA, 'ADA']);
        }
        foreach ($bagianBItems as $idxB => $idB) {
            $insNilai->execute([$rsIds['RS04'], (int) $idB, $idxB === 0 ? 'TIDAK' : 'ADA']);
        }

        $service = new YanfaskesKelengkapanService($this->pdo);
        $result = $service->calculateForFaskes('FKRTL', array_values($rsIds), 2026);

        self::assertSame(YanfaskesKelengkapanService::STATUS_BELUM_DICEK, $result[$rsIds['RS01']]['status']);
        self::assertSame(YanfaskesKelengkapanService::STATUS_LENGKAP, $result[$rsIds['RS02']]['status']);
        self::assertSame(count($bagianAItems), $result[$rsIds['RS02']]['total']);

        self::assertSame(YanfaskesKelengkapanService::STATUS_PROSES, $result[$rsIds['RS03']]['status']);
        self::assertSame(count($bagianAItems) + count($bagianBItems), $result[$rsIds['RS03']]['total']);

        self::assertSame(YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP, $result[$rsIds['RS04']]['status']);
    }

    public function testKelengkapanPenunjangApotekLabOptik(): void
    {
        $insP = $this->pdo->prepare(
            "INSERT INTO rk_penunjang (jenis, tahun, kode_faskes, nama_faskes, kab_kota, berkas_status) "
            . "VALUES (?, 2026, ?, ?, 'Kota Makassar', 'BELUM')"
        );
        $insP->execute(['APOTEK', 'APT01', 'Apotek Belum Dicek']);
        $aptBelum = (int) $this->pdo->lastInsertId();

        $insP->execute(['APOTEK', 'APT02', 'Apotek Proses']);
        $aptProses = (int) $this->pdo->lastInsertId();

        $insP->execute(['LAB', 'LAB01', 'Lab Belum Lengkap']);
        $labBelumLengkap = (int) $this->pdo->lastInsertId();

        $insP->execute(['OPTIK', 'OPT01', 'Optik Lengkap']);
        $optLengkap = (int) $this->pdo->lastInsertId();

        $insN = $this->pdo->prepare(
            'INSERT INTO rk_penunjang_nilai (penunjang_id, item_key, status, tanggal) VALUES (?, ?, ?, ?)'
        );

        // Apotek Proses: 3 dari 9 terisi (k_2 hanya tanggal, tetap dihitung terpenuhi)
        $insN->execute([$aptProses, 'k_1', 'ADA', null]);
        $insN->execute([$aptProses, 'k_2', null, '2026-08-01']);
        $insN->execute([$aptProses, 'k_3', 'TIDAK_ADA', null]);

        // Lab Belum Lengkap: 6 dari 6 terisi, 1 TIDAK_ADA
        for ($i = 1; $i <= 6; $i++) {
            $insN->execute([$labBelumLengkap, 'k_' . $i, $i === 6 ? 'TIDAK_ADA' : 'ADA', null]);
        }

        // Optik Lengkap: 9 dari 9 ADA
        for ($i = 1; $i <= 9; $i++) {
            $insN->execute([$optLengkap, 'k_' . $i, 'ADA', null]);
        }

        $rows = $this->pdo->query('SELECT * FROM rk_penunjang ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
        $service = new YanfaskesKelengkapanService($this->pdo);
        $result = $service->calculatePenunjang($rows);

        self::assertSame(9, $result[$aptBelum]['total']);
        self::assertSame(YanfaskesKelengkapanService::STATUS_BELUM_DICEK, $result[$aptBelum]['status']);

        self::assertSame(9, $result[$aptProses]['total']);
        self::assertSame(3, $result[$aptProses]['terisi']);
        self::assertSame(2, $result[$aptProses]['terpenuhi']);
        self::assertSame(YanfaskesKelengkapanService::STATUS_PROSES, $result[$aptProses]['status']);

        self::assertSame(6, $result[$labBelumLengkap]['total']);
        self::assertSame(YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP, $result[$labBelumLengkap]['status']);

        self::assertSame(9, $result[$optLengkap]['total']);
        self::assertSame(YanfaskesKelengkapanService::STATUS_LENGKAP, $result[$optLengkap]['status']);
        self::assertSame(100, $result[$optLengkap]['persen']);
    }

    public function testDashboardAndRekapRoutesYearSwitcherChartsAndWcagTokens(): void
    {
        $app = $this->makeApp();

        // Guest -> redirect /login
        $guestRes = $app->handle($this->makeRequest('GET', '/yanfaskes'));
        self::assertSame(302, $guestRes->status());

        $userModel = new User();
        $pkpId = $userModel->create([
            'username' => 'pkp_blocked',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $yanId = $userModel->create([
            'username' => 'yan_tester',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);

        // Cross-divisi -> 403
        $this->loginAs($app, 'pkp_blocked', 'Secret123!', 'pkp');
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes'))->status());
        self::assertSame(403, $app->handle($this->makeRequest('GET', '/yanfaskes/rekap'))->status());

        // Login sebagai yanfaskes (database kosong -> tetap 200 dengan empty state rapi)
        $_SESSION = [];
        $this->loginAs($app, 'yan_tester', 'Secret123!', 'yanfaskes');

        $emptyDash = $app->handle($this->makeRequest('GET', '/yanfaskes'));
        self::assertSame(200, $emptyDash->status());
        self::assertStringContainsString('Belum Ada Data FKTP pada Tahun 2026', $emptyDash->content());
        self::assertStringContainsString('assets/vendor/chartjs/chart.umd.min.js', $emptyDash->content());
        self::assertStringNotContainsString('cdn.jsdelivr.net', $emptyDash->content());

        // Seed data multi-tahun (2025 dan 2026) untuk FKTP, FKRTL, Penunjang
        $this->pdo->exec(
            "INSERT INTO rk_faskes (kode, nama, kab_kota, tipe, jumlah_peserta, status_berkas, pic, jenis, tahun) VALUES "
            . "('FK25', 'PKM Tahun 2025', 'Kab. Maros', 'Puskesmas', 2100, 'LENGKAP', 'PIC 2025', 'FKTP', 2025),"
            . "('FK26', 'PKM Tahun 2026', 'Kota Makassar', 'Puskesmas', 5400, 'TIDAK LENGKAP', 'PIC 2026', 'FKTP', 2026),"
            . "('RS26', 'RS Contoh 2026', 'Kab. Gowa', 'RS Umum Kelas C', 0, 'BELUM', 'PIC RS', 'FKRTL', 2026)"
        );
        $fk26Id = (int) $this->pdo->query("SELECT id FROM rk_faskes WHERE kode = 'FK26'")->fetchColumn();
        $firstItemId = (int) $this->pdo->query("SELECT id FROM rk_item WHERE kelompok = 'ALAT' AND wajib = 1 ORDER BY kolom_no LIMIT 1")->fetchColumn();
        $this->pdo->prepare('INSERT INTO rk_faskes_item (faskes_id, item_id, nilai) VALUES (?, ?, ?)')->execute([$fk26Id, $firstItemId, 'TIDAK']);

        $this->pdo->exec(
            "INSERT INTO rk_penunjang (jenis, tahun, kode_faskes, nama_faskes, kab_kota, berkas_status) VALUES "
            . "('APOTEK', 2025, 'APT25', 'Apotek 2025', 'Kab. Maros', 'LENGKAP'),"
            . "('APOTEK', 2026, 'APT26', 'Apotek 2026', 'Kota Makassar', 'TIDAK_LENGKAP')"
        );

        // Uji tahun=0 -> tidak error dan tetap menggunakan tahun valid (2026)
        $resZero = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['tahun' => '0']));
        self::assertSame(200, $resZero->status());
        self::assertSame(2026, $_SESSION['rk_tahun']);
        self::assertStringContainsString('PKM Tahun 2026', $resZero->content());
        self::assertStringNotContainsString('PKM Tahun 2025', $resZero->content());
        self::assertStringContainsString('smv-badge-warning', $resZero->content());
        self::assertStringContainsString('Sedang dalam Proses', $resZero->content());

        // Uji pilih tahun=2025 -> tersimpan di sesi & memfilter Dashboard + Rekap
        $res2025 = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['tahun' => '2025']));
        self::assertSame(200, $res2025->status());
        self::assertSame(2025, $_SESSION['rk_tahun']);
        self::assertStringContainsString('Dashboard FKTP (2025)', $res2025->content());
        self::assertStringContainsString('Apotek', $res2025->content());

        // Rekap ikut memakai tahun 2025 dari sesi tanpa perlu kirim ?tahun=2025 lagi
        $rekap2025 = $app->handle($this->makeRequest('GET', '/yanfaskes/rekap'));
        self::assertSame(200, $rekap2025->status());
        self::assertStringContainsString('Rekap FKTP (2025)', $rekap2025->content());

        // Kembalikan ke 2026 dan switch ke FKRTL
        $fkrtlDash = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['tahun' => '2026', 'jenis' => 'FKRTL']));
        self::assertSame(200, $fkrtlDash->status());
        self::assertSame('FKRTL', $_SESSION['rk_jenis']);
        self::assertStringContainsString('Dashboard FKRTL (2026)', $fkrtlDash->content());

        // Switch ke tab Penunjang (Dashboard & Rekap)
        $pjDash = $app->handle($this->makeRequest('GET', '/yanfaskes', query: ['tab' => 'penunjang', 'pjenis' => 'APOTEK']));
        self::assertSame(200, $pjDash->status());
        self::assertStringContainsString('Dashboard Faskes Penunjang (2026) — Apotek', $pjDash->content());
        self::assertStringContainsString('Apotek 2026', $pjDash->content());
        self::assertStringNotContainsString('Apotek 2025', $pjDash->content());

        $pjRekap = $app->handle($this->makeRequest('GET', '/yanfaskes/rekap', query: ['tab' => 'penunjang']));
        self::assertSame(200, $pjRekap->status());
        self::assertStringContainsString('Rekap Faskes Penunjang (2026)', $pjRekap->content());

        // Cek token kontras WCAG AA untuk Sedang dalam Proses & @media print di CSS
        $css = file_get_contents($this->basePath . '/public/assets/css/app.css');
        self::assertIsString($css);
        self::assertStringContainsString('--status-warning-bg: #FEF3C7;', $css);
        self::assertStringContainsString('--status-warning-text: #92400E;', $css);
        self::assertStringContainsString('@media print', $css);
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
}
