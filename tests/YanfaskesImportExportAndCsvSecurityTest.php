<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\Faskes;
use App\Models\FkrtlItem;
use App\Models\FkrtlProfil;
use App\Models\Penunjang;
use App\Models\User;
use App\Services\CsvSecurityService;
use App\Services\YanfaskesExportService;
use App\Services\YanfaskesImportService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class YanfaskesImportExportAndCsvSecurityTest extends TestCase
{
    private string $basePath;
    private string $testDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private PDO $pdo;
    private string $tmpDir;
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

        $this->tmpDir = sys_get_temp_dir() . '/simonev_ie_test_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0755, true);

        $this->testDbName = 'simonev_bpjs_ie_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_ie_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_ie_bak_' . $this->testDbName,
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $userModel = new User();
        $this->yanfaskesUserId = $userModel->create([
            'username' => 'petugas_ie_yan',
            'nama' => 'Petugas Yanfaskes IE',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'divisi' => 'yanfaskes',
            'aktif' => 1,
        ]);
        $this->pkpUserId = $userModel->create([
            'username' => 'petugas_ie_pkp',
            'nama' => 'Petugas PKP IE',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Database::setConnection(null);
        $this->removeDirectory($this->tmpDir);

        try {
            $serverPdo = Database::connectServer();
            $serverPdo->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $this->testDbName));
        } catch (\Throwable) {
        }

        parent::tearDown();
    }

    public function testCsvSecurityServiceSanitizesFormulaInjectionVectors(): void
    {
        self::assertSame('', CsvSecurityService::sanitizeCell(null));
        self::assertSame('', CsvSecurityService::sanitizeCell(''));
        self::assertSame('0', CsvSecurityService::sanitizeCell(0));
        self::assertSame('12345', CsvSecurityService::sanitizeCell(12345));
        self::assertSame('Klinik Sehat Makassar', CsvSecurityService::sanitizeCell('Klinik Sehat Makassar'));

        $vectors = [
            "=CMD|' /C calc'!A0" => "'=CMD|' /C calc'!A0",
            '+1+1' => "'+1+1",
            '-1+1' => "'-1+1",
            '@SUM(1+1)*cmd' => "'@SUM(1+1)*cmd",
            "\t=2+2" => "'\t=2+2",
            "\r=3+3" => "'\r=3+3",
            "\tNormalDenganTab" => "'\tNormalDenganTab",
            "\rNormalDenganCR" => "'\rNormalDenganCR",
            '  =HYPERLINK("http://evil")' => "'  =HYPERLINK(\"http://evil\")",
            " \n +cmd|'/C calc'!A0" => "' \n +cmd|'/C calc'!A0",
            "\u{00A0}-2+3" => "'\u{00A0}-2+3",
        ];

        foreach ($vectors as $input => $expected) {
            self::assertSame($expected, CsvSecurityService::sanitizeCell($input), 'Gagal menetralkan vektor: ' . $input);
        }

        $row = CsvSecurityService::sanitizeRow(['Klinik Aman', '=1+1', ' +2+2', null, 99]);
        self::assertSame(['Klinik Aman', "'=1+1", "' +2+2", '', '99'], $row);

        self::assertSame('NO;NAMA', CsvSecurityService::stripUtf8Bom("\xEF\xBB\xBFNO;NAMA"));
        self::assertSame('NO;NAMA', CsvSecurityService::stripUtf8Bom('NO;NAMA'));
    }

    public function testImportServiceNormalizationAndDelimiterAndHeaderMapping(): void
    {
        self::assertSame(['ADA', true, false], YanfaskesImportService::normalizeAda('Ada'));
        self::assertSame(['TIDAK', true, false], YanfaskesImportService::normalizeAda('  TIDAK   ADA '));
        self::assertSame(['ADA', true, true], YanfaskesImportService::normalizeAda('A'));
        self::assertSame(['ADA', true, true], YanfaskesImportService::normalizeAda('Ad'));
        self::assertSame(['ADA', true, true], YanfaskesImportService::normalizeAda('da'));
        self::assertSame(['TIDAK', true, true], YanfaskesImportService::normalizeAda('tdk ada'));
        self::assertSame(['TIDAK', true, true], YanfaskesImportService::normalizeAda('tidakada'));
        self::assertSame(['TIDAK', true, true], YanfaskesImportService::normalizeAda('tidak'));
        self::assertSame([null, true, false], YanfaskesImportService::normalizeAda('   '));
        self::assertSame([null, false, false], YanfaskesImportService::normalizeAda('Ragu-ragu'));

        self::assertSame(';', YanfaskesImportService::detectDelimiter("\xEF\xBB\xBFNO;KODE FASKES;NAMA FASKES\n"));
        self::assertSame(',', YanfaskesImportService::detectDelimiter("NO,KODE FASKES,NAMA FASKES\n"));
    }

    public function testImportFktpWithExtraExcelColumnsBomNormalizationAnd50InvalidCap(): void
    {
        $service = new YanfaskesImportService($this->pdo, false);

        // Buat faskes dengan kode sama namun jenis FKRTL -> harus terhitung beda_jenis
        (new Faskes())->create([
            'kode' => 'KODE-RS-01',
            'nama' => 'RS Bentrok Jenis',
            'kab_kota' => 'Kota Makassar',
            'kecamatan' => null,
            'kelurahan' => null,
            'alamat' => null,
            'tipe' => 'RS Tipe C',
            'jumlah_peserta' => null,
            'status_berkas' => 'BELUM',
            'pengiriman' => null,
            'jadwal' => null,
            'pic' => null,
            'catatan_rekred' => null,
            'jenis' => 'FKRTL',
            'tahun' => 2026,
        ]);

        // Susun header 105 kolom + 3 kolom tambahan Excel yang harus diabaikan tanpa menggeser isi
        $itemNames = [];
        foreach ($this->pdo->query('SELECT kolom_no, nama FROM rk_item ORDER BY kolom_no ASC')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $itemNames[(int) $r['kolom_no']] = (string) $r['nama'];
        }

        $header = [];
        for ($n = 1; $n <= 27; $n++) {
            $header[] = YanfaskesExportService::STATIC_HEADERS[$n] ?? $itemNames[$n] ?? ('Kolom ' . $n);
        }
        $header[] = 'Nilai Rekredensialing'; // kolom tambahan 1 (diabaikan)
        for ($n = 30; $n <= 104; $n++) {
            $header[] = $itemNames[$n] ?? ('Kolom ' . $n);
        }
        $header[] = 'Nama Input Rekredensialing'; // kolom tambahan 2 (diabaikan)
        $header[] = 'Jadwal rekredensialing'; // bergeser ke belakang
        $header[] = 'PIC';
        $header[] = 'komitmen perpanjangan'; // kolom tambahan 3 (diabaikan)
        $header[] = 'Catatan Hasil Rekredensialing';

        $buildDataRow = static function (string $kode, string $nama, string $obatVal, string $komitmenVal = 'Ada') use ($header): array {
            $row = array_fill(0, count($header), '');
            $row[0] = '1';
            $row[1] = 'Kota Makassar';
            $row[2] = $kode;
            $row[3] = $nama;
            $row[4] = '1.250';
            $row[5] = 'Jl. Perintis';
            $row[6] = 'Tamalanrea';
            $row[7] = 'Tamalanrea Indah';
            $row[8] = 'Klinik Pratama';
            $row[9] = '1'; // LENGKAP
            $row[11] = 'Sudah';
            // Posisi kolom 13..27 -> index 12..26
            $row[12] = 'Ada';
            // index 27 adalah 'Nilai Rekredensialing' (diabaikan)
            // Kolom 30..104 -> bergeser +1 sebelum PIC/Jadwal -> index 28..102
            // Kolom 32 (ALAT pertama) -> index 30
            $row[30] = 'A'; // dikoreksi -> ADA
            // Kolom 39..103 (OBAT, 65 item) -> index 37..101
            for ($idx = 37; $idx <= 101; $idx++) {
                $row[$idx] = $obatVal;
            }
            // Kolom 104 (KOMITMEN) -> index 102
            $row[102] = $komitmenVal;
            $row[103] = 'Ignored Nama Input';
            $row[104] = '20/11/2026'; // Jadwal
            $row[105] = 'PIC Uji'; // PIC
            $row[106] = 'Ignored komitmen';
            $row[107] = 'Catatan terpetakan';
            return $row;
        };

        $csvPath = $this->tmpDir . '/fktp_import.csv';
        $fh = fopen($csvPath, 'wb');
        self::assertIsResource($fh);
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $header, ';', '"', '');
        // Baris 1: FKTP baru dengan 65 nilai invalid pada OBAT (menguji cap 50 invalid)
        fputcsv($fh, $buildDataRow('FKTP-IMP-01', 'Klinik Import 1', 'TIDAK_DIKENAL', 'da'), ';', '"', '');
        // Baris 2: Baris invalid kosong kode (dilewati)
        $skipRow = array_fill(0, count($header), '');
        $skipRow[3] = 'Nama Tanpa Kode';
        fputcsv($fh, $skipRow, ';', '"', '');
        // Baris 3: Bentrok jenis FKRTL -> beda_jenis
        fputcsv($fh, $buildDataRow('KODE-RS-01', 'Bentrok Jenis', 'Ada'), ';', '"', '');
        fclose($fh);

        $rep1 = $service->importFile($csvPath, 'FKTP', 2026);
        self::assertSame('FKTP', $rep1['mode']);
        self::assertSame(';', $rep1['delimiter']);
        self::assertSame(1, $rep1['baru']);
        self::assertSame(0, $rep1['update']);
        self::assertSame(1, $rep1['dilewati']);
        self::assertSame(1, $rep1['beda_jenis']);
        self::assertSame(2, $rep1['dikoreksi']); // 'A' pada ALAT + 'da' pada KOMITMEN
        self::assertCount(50, $rep1['invalid']); // dibatasi maks 50

        $saved = $this->pdo->query("SELECT * FROM rk_faskes WHERE kode = 'FKTP-IMP-01' AND tahun = 2026")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($saved);
        self::assertSame('Klinik Import 1', $saved['nama']);
        self::assertSame(1250, (int) $saved['jumlah_peserta']);
        self::assertSame('LENGKAP', $saved['status_berkas']);
        self::assertSame('20/11/2026', $saved['jadwal']);
        self::assertSame('PIC Uji', $saved['pic']);
        self::assertSame('Catatan terpetakan', $saved['catatan_rekred']);

        // Import ulang file sama dengan nilai OBAT 'tdk ada' -> terhitung update
        $csvPath2 = $this->tmpDir . '/fktp_import_update.csv';
        $fh2 = fopen($csvPath2, 'wb');
        self::assertIsResource($fh2);
        fputcsv($fh2, $header, ',', '"', '');
        fputcsv($fh2, $buildDataRow('FKTP-IMP-01', 'Klinik Import 1 Update', 'tdk ada', 'Ada'), ',', '"', '');
        fclose($fh2);

        $rep2 = $service->importFile($csvPath2, 'FKTP', 2026);
        self::assertSame(',', $rep2['delimiter']);
        self::assertSame(0, $rep2['baru']);
        self::assertSame(1, $rep2['update']);
        self::assertSame(66, $rep2['dikoreksi']); // 1 'A' + 65 'tdk ada'
        self::assertSame([], $rep2['invalid']);
    }

    public function testImportFkrtlDetectsSheetAndReplacesTemporaryCode(): void
    {
        $service = new YanfaskesImportService($this->pdo, false);
        $faskesModel = new Faskes();

        // Seed RS sementara (FKRTL-001) dengan nama sama + 1 FKTP untuk uji beda_jenis
        $tempRsId = $faskesModel->create([
            'kode' => 'FKRTL-001',
            'nama' => 'RSUD Kota Makassar',
            'kab_kota' => 'Kota Makassar',
            'kecamatan' => null,
            'kelurahan' => null,
            'alamat' => null,
            'tipe' => 'RS Tipe B',
            'jumlah_peserta' => null,
            'status_berkas' => 'BELUM',
            'pengiriman' => null,
            'jadwal' => null,
            'pic' => null,
            'catatan_rekred' => null,
            'jenis' => 'FKRTL',
            'tahun' => 2026,
        ]);
        $faskesModel->create([
            'kode' => 'FKTP-CONFLICT',
            'nama' => 'Klinik Bentrok',
            'kab_kota' => 'Kab. Gowa',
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

        $csvPath = $this->tmpDir . '/fkrtl_sheet.csv';
        $fh = fopen($csvPath, 'wb');
        self::assertIsResource($fh);
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['Kode FKRTL', 'Nama Faskes', 'Nama Kab/Kota', 'Berkas', 'Tanggal', 'Waktu'], ',', '"', '');
        // Baris 1: Mengganti kode sementara FKRTL-001 -> 0171R001 berdasarkan kecocokan nama
        fputcsv($fh, ['0171R001', 'RSUD Kota Makassar', 'Kota Makassar', 'Lengkap', '2026-11-25', '09:00 WITA'], ',', '"', '');
        // Baris 2: RS baru
        fputcsv($fh, ['0171R002', 'RS Baru Maros', 'Kab. Maros', 'Belum', '2026-11-26', '10:00'], ',', '"', '');
        // Baris 3: Kode bentrok dengan FKTP
        fputcsv($fh, ['FKTP-CONFLICT', 'RS Bentrok', 'Kab. Gowa', 'Belum', '', ''], ',', '"', '');
        fclose($fh);

        // Meskipun parameter default jenis adalah 'FKTP', header 'Kode FKRTL' harus otomatis memproses sebagai FKRTL
        $rep = $service->importFile($csvPath, 'FKTP', 2026);
        self::assertSame('FKRTL', $rep['mode']);
        self::assertSame(1, $rep['baru']);
        self::assertSame(1, $rep['update']);
        self::assertSame(1, $rep['kode_diganti']);
        self::assertSame(1, $rep['beda_jenis']);

        $updatedRs = $faskesModel->findById($tempRsId);
        self::assertIsArray($updatedRs);
        self::assertSame('0171R001', $updatedRs['kode']);
        self::assertSame('25/11/2026 09:00 WITA', $updatedRs['jadwal']);
    }

    public function testImportRejectsShortHeaderAndIsAtomicOnFailure(): void
    {
        $service = new YanfaskesImportService($this->pdo, false);

        $badCsv = $this->tmpDir . '/bad.csv';
        file_put_contents($badCsv, "NO;KODE;NAMA\n1;A01;Klinik\n");

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Kolom kurang');
        $service->importFile($badCsv, 'FKTP', 2026);
    }

    public function testImportRollsBackTransactionOnMidImportFailure(): void
    {
        $service = new YanfaskesImportService($this->pdo, false);

        $header = [];
        for ($n = 1; $n <= YanfaskesImportService::TOTAL_COLS; $n++) {
            $header[] = YanfaskesExportService::STATIC_HEADERS[$n] ?? ('Butir ' . $n);
        }

        $row1 = array_fill(0, YanfaskesImportService::TOTAL_COLS, '');
        $row1[2] = 'FKTP-ATOMIC-1';
        $row1[3] = 'Klinik Atomic 1';
        $row1[4] = '500';

        // Baris 2 melampaui batas INT UNSIGNED (4294967295) agar memicu kegagalan PDO di tengah transaksi
        $row2 = array_fill(0, YanfaskesImportService::TOTAL_COLS, '');
        $row2[2] = 'FKTP-ATOMIC-2';
        $row2[3] = 'Klinik Atomic 2';
        $row2[4] = '999999999999';

        $csvPath = $this->tmpDir . '/atomic_fail.csv';
        $fh = fopen($csvPath, 'wb');
        self::assertIsResource($fh);
        fputcsv($fh, $header, ';', '"', '');
        fputcsv($fh, $row1, ';', '"', '');
        fputcsv($fh, $row2, ';', '"', '');
        fclose($fh);

        $threw = false;
        try {
            $service->importFile($csvPath, 'FKTP', 2026);
        } catch (\Throwable) {
            $threw = true;
        }

        self::assertTrue($threw, 'Impor seharusnya gagal saat baris ke-2 melanggar tipe kolom DB.');
        $cnt = (int) $this->pdo->query("SELECT COUNT(*) FROM rk_faskes WHERE kode = 'FKTP-ATOMIC-1'")->fetchColumn();
        self::assertSame(0, $cnt, 'Baris pertama harus ikut ter-rollback saat transaksi atomik gagal.');
    }

    public function testExportServiceAndControllerEnforceSec03AcrossAllCategoriesAndZip(): void
    {
        $faskesModel = new Faskes();
        $penunjangModel = new Penunjang();
        $fkrtlItemModel = new FkrtlItem();
        $fkrtlProfilModel = new FkrtlProfil();

        // 1. Seed FKTP dengan payload formula injection pada beberapa kolom + 2 kab berbeda
        $fktpId = $faskesModel->create([
            'kode' => '=CMD|calc',
            'nama' => '  =HYPERLINK("http://evil.example","Klinik Bahaya")',
            'kab_kota' => 'Kota Makassar',
            'kecamatan' => '+Kecamatan',
            'kelurahan' => '-Kelurahan',
            'alamat' => '@SUM(1,2)',
            'tipe' => 'Klinik Pratama',
            'jumlah_peserta' => 1500,
            'status_berkas' => 'LENGKAP',
            'pengiriman' => "\tSudah",
            'jadwal' => "\rBesok",
            'pic' => '=1+1',
            'catatan_rekred' => ' -Catatan',
            'jenis' => 'FKTP',
            'tahun' => 2026,
        ]);
        $faskesModel->create([
            'kode' => 'FKTP-GOWA-1',
            'nama' => 'Puskesmas Gowa',
            'kab_kota' => 'Kab. Gowa',
            'kecamatan' => null,
            'kelurahan' => null,
            'alamat' => 'Jl. Malino',
            'tipe' => 'Puskesmas',
            'jumlah_peserta' => 2000,
            'status_berkas' => 'BELUM',
            'pengiriman' => null,
            'jadwal' => null,
            'pic' => 'Budi',
            'catatan_rekred' => null,
            'jenis' => 'FKTP',
            'tahun' => 2026,
        ]);

        // 2. Seed FKRTL dengan checklist & profil mengandung formula injection
        $fkrtlId = $faskesModel->create([
            'kode' => 'RS-SEC-01',
            'nama' => '=IMPORTXML("http://evil")',
            'kab_kota' => 'Kota Makassar',
            'kecamatan' => null,
            'kelurahan' => null,
            'alamat' => 'Jl. Urip',
            'tipe' => 'RS Tipe B',
            'jumlah_peserta' => 10000,
            'status_berkas' => 'TIDAK LENGKAP',
            'pengiriman' => 'Proses',
            'jadwal' => '10/11/2026',
            'pic' => 'Siti',
            'catatan_rekred' => '+CatatanRS',
            'jenis' => 'FKRTL',
            'tahun' => 2026,
        ]);
        $firstItemId = (int) $this->pdo->query("SELECT id FROM rk_fkrtl_item WHERE bagian = 'A' AND tipe = 'INPUT' ORDER BY urut ASC LIMIT 1")->fetchColumn();
        $fkrtlItemModel->syncChecklist($fkrtlId, ['B'], [$firstItemId => 'ADA']);
        $fkrtlProfilModel->upsert($fkrtlId, [
            'skor_kepatuhan' => 80.0,
            'tim_anggota' => '@TimEvil, Anggota 2',
        ]);

        // 3. Seed Penunjang (APOTEK, LAB, OPTIK) dengan payload formula injection
        $apotekId = $penunjangModel->create([
            'jenis' => 'APOTEK',
            'tahun' => 2026,
            'kode_faskes' => 'APT-01',
            'nama_faskes' => '=ApotekFormula',
            'kab_kota' => 'Kota Makassar',
            'alamat' => null,
            'kecamatan' => null,
            'kelurahan' => null,
            'berkas_status' => 'LENGKAP',
            'self_assessment' => '+95',
            'tgl_rekredensialing' => '2026-10-15',
            'rekred_berkas_status' => 'LENGKAP',
        ]);
        $penunjangModel->upsertNilai($apotekId, 'k_1', 'ADA', null, null);

        $penunjangModel->create([
            'jenis' => 'LAB',
            'tahun' => 2026,
            'kode_faskes' => 'LAB-01',
            'nama_faskes' => '-LabFormula',
            'kab_kota' => 'Kota Makassar',
            'alamat' => "\t=Jl.Lab",
            'kecamatan' => 'Panakkukang',
            'kelurahan' => 'Masale',
            'berkas_status' => 'TIDAK_LENGKAP',
            'self_assessment' => '',
            'tgl_rekredensialing' => null,
            'rekred_berkas_status' => 'BELUM',
        ]);
        $penunjangModel->create([
            'jenis' => 'OPTIK',
            'tahun' => 2026,
            'kode_faskes' => 'OPT-01',
            'nama_faskes' => '@OptikFormula',
            'kab_kota' => 'Kota Makassar',
            'alamat' => null,
            'kecamatan' => null,
            'kelurahan' => null,
            'berkas_status' => 'BELUM',
            'self_assessment' => '',
            'tgl_rekredensialing' => null,
            'rekred_berkas_status' => 'BELUM',
        ]);

        $exportService = new YanfaskesExportService($this->pdo);

        // A. Uji FKTP CSV (105 kolom, BOM, filter kab, SEC-03)
        $fktpCsv = $exportService->buildFktpCsv(2026, 'Kota Makassar');
        self::assertStringStartsWith(CsvSecurityService::UTF8_BOM, $fktpCsv);
        $fktpRows = $this->parseCsvString($fktpCsv);
        self::assertCount(2, $fktpRows); // 1 header + 1 baris Makassar (Gowa terfilter)
        self::assertCount(105, $fktpRows[0]);
        self::assertCount(105, $fktpRows[1]);
        self::assertSame("'=CMD|calc", $fktpRows[1][2]);
        self::assertSame("'  =HYPERLINK(\"http://evil.example\",\"Klinik Bahaya\")", $fktpRows[1][3]);
        self::assertSame("'@SUM(1,2)", $fktpRows[1][5]);
        self::assertSame("'+Kecamatan", $fktpRows[1][6]);
        self::assertSame("'-Kelurahan", $fktpRows[1][7]);
        self::assertSame("'\tSudah", $fktpRows[1][11]);
        self::assertSame("'\rBesok", $fktpRows[1][27]);
        self::assertSame("'=1+1", $fktpRows[1][28]);
        self::assertSame("' -Catatan", $fktpRows[1][104]);

        // B. Uji FKRTL CSV (1 baris per RS, Bagian A-E, profil & SEC-03)
        $fkrtlCsv = $exportService->buildFkrtlCsv(2026, 'Kota Makassar');
        self::assertStringStartsWith(CsvSecurityService::UTF8_BOM, $fkrtlCsv);
        $fkrtlRows = $this->parseCsvString($fkrtlCsv);
        self::assertCount(2, $fkrtlRows);
        self::assertSame("'=IMPORTXML(\"http://evil\")", $fkrtlRows[1][3]);
        self::assertSame('80', $fkrtlRows[1][11]);
        self::assertSame("'@TimEvil, Anggota 2", $fkrtlRows[1][12]);
        self::assertSame('Hemodialisa', $fkrtlRows[1][13]);
        self::assertSame("'+CatatanRS", end($fkrtlRows[1]));

        // C. Uji Penunjang (APOTEK, LAB, OPTIK, PENUNJANG gabungan)
        $aptRows = $this->parseCsvString($exportService->buildPenunjangCsv('APOTEK', 2026, 'Kota Makassar'));
        self::assertSame("'=ApotekFormula", $aptRows[1][3]);
        self::assertSame("'+95", $aptRows[1][6]);

        $labRows = $this->parseCsvString($exportService->buildPenunjangCsv('LAB', 2026, 'Kota Makassar'));
        self::assertSame("'-LabFormula", $labRows[1][3]);
        self::assertSame("'\t=Jl.Lab", $labRows[1][4]);

        $optRows = $this->parseCsvString($exportService->buildPenunjangCsv('OPTIK', 2026, 'Kota Makassar'));
        self::assertSame("'@OptikFormula", $optRows[1][3]);

        $gabRows = $this->parseCsvString($exportService->buildPenunjangGabunganCsv(2026, 'Kota Makassar'));
        self::assertCount(4, $gabRows); // header + 3 penunjang Makassar

        // D. Uji ZIP SEMUA (6 berkas CSV di dalam ZIP, semua tersanitasi SEC-03)
        if (class_exists(ZipArchive::class)) {
            $zipPayload = $exportService->buildAllExport(2026, 'Kota Makassar', true);
            self::assertSame('application/zip', $zipPayload['mime']);
            self::assertStringEndsWith('.zip', $zipPayload['filename']);

            $zipFile = $this->tmpDir . '/verify.zip';
            file_put_contents($zipFile, $zipPayload['binary']);

            $zip = new ZipArchive();
            self::assertTrue($zip->open($zipFile) === true);

            $expectedEntries = [
                'Rekredensialing_FKTP.csv',
                'Checklist_FKRTL.csv',
                'Penunjang_APOTEK.csv',
                'Penunjang_LAB.csv',
                'Penunjang_OPTIK.csv',
                'Penunjang_GABUNGAN.csv',
            ];
            foreach ($expectedEntries as $entryName) {
                $content = $zip->getFromName($entryName);
                self::assertIsString($content, 'Entri ZIP hilang: ' . $entryName);
                self::assertStringStartsWith(CsvSecurityService::UTF8_BOM, $content);
                $parsed = $this->parseCsvString($content);
                self::assertGreaterThanOrEqual(2, count($parsed));
                foreach ($parsed as $row) {
                    foreach ($row as $cell) {
                        self::assertSame(
                            0,
                            preg_match('/^[\s]*[=+\-@\t\r]/u', (string) $cell),
                            sprintf('Sel belum dinetralkan di %s: %s', $entryName, (string) $cell)
                        );
                    }
                }
            }
            $zip->close();
        }

        // E. Uji Fallback ketika ZipArchive tidak dipakai
        $fallback = $exportService->buildAllExport(2026, 'Kota Makassar', false);
        self::assertSame('text/csv; charset=utf-8', $fallback['mime']);
        self::assertStringEndsWith('.csv', $fallback['filename']);
        self::assertStringStartsWith(CsvSecurityService::UTF8_BOM, $fallback['binary']);

        // F. Uji HTTP Controller & RBAC (Guest, PKP, Yanfaskes)
        $app = new Application($this->basePath);

        $guestRes = $app->handle($this->makeRequest('GET', '/yanfaskes/export', ['pilih' => '1']));
        self::assertSame(302, $guestRes->status());

        $this->loginAs($this->pkpUserId, 'pkp');
        $pkpRes = $app->handle($this->makeRequest('GET', '/yanfaskes/export', ['pilih' => '1']));
        self::assertSame(403, $pkpRes->status());

        $this->loginAs($this->yanfaskesUserId, 'yanfaskes');
        $centerRes = $app->handle($this->makeRequest('GET', '/yanfaskes/export', ['pilih' => '1', 'tahun' => '2026', 'kab' => 'Kota Makassar']));
        self::assertSame(200, $centerRes->status());
        $centerHtml = $centerRes->content();
        self::assertStringContainsString('Pusat Export Data Yanfaskes', $centerHtml);
        self::assertStringContainsString('id="exportFilterKab"', $centerHtml);
        self::assertStringContainsString('Unduh Paket Lengkap (.zip)', $centerHtml);
        self::assertStringContainsString('FKTP (105 Kolom)', $centerHtml);
        self::assertStringContainsString('FKRTL (Bagian A–E)', $centerHtml);

        $dlRes = $app->handle($this->makeRequest('GET', '/yanfaskes/export', ['jenis' => 'FKTP', 'tahun' => '2026', 'kab' => 'Kota Makassar']));
        self::assertSame(200, $dlRes->status());
        self::assertSame('nosniff', $dlRes->headers()['X-Content-Type-Options'] ?? null);
        self::assertStringContainsString('text/csv', (string) ($dlRes->headers()['Content-Type'] ?? ''));
        self::assertStringStartsWith(CsvSecurityService::UTF8_BOM, $dlRes->content());

        $importPageRes = $app->handle($this->makeRequest('GET', '/yanfaskes/import', ['tahun' => '2026']));
        self::assertSame(200, $importPageRes->status());
        $importHtml = $importPageRes->content();
        self::assertStringContainsString('Import Data dari Excel (CSV)', $importHtml);
        self::assertStringContainsString('Lihat Daftar FKTP', $importHtml);
        self::assertStringContainsString('Pusat Export', $importHtml);
        self::assertStringContainsString('id="btnImportCsv"', $importHtml);

        // POST /yanfaskes/import tanpa CSRF ditolak 403
        $noCsrfImport = $app->handle($this->makeRequest('POST', '/yanfaskes/import'));
        self::assertSame(403, $noCsrfImport->status());

        // POST /yanfaskes/import dengan file non-CSV ditolak 422
        $badFile = $this->tmpDir . '/not_csv.txt';
        file_put_contents($badFile, 'hello');
        $badUploadRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/import',
            [],
            ['_csrf' => Csrf::token(), 'jenis' => 'FKTP', 'tahun' => '2026'],
            ['csv' => ['name' => 'not_csv.txt', 'type' => 'text/plain', 'tmp_name' => $badFile, 'error' => UPLOAD_ERR_OK, 'size' => 5]]
        ));
        self::assertSame(422, $badUploadRes->status());
        self::assertStringContainsString('berekstensi .csv', $badUploadRes->content());

        // POST /yanfaskes/import dengan file CSV FKRTL valid -> 200 dan tampil laporan
        $fkrtlUpload = $this->tmpDir . '/fkrtl_http.csv';
        file_put_contents($fkrtlUpload, "\xEF\xBB\xBFKode FKRTL;Nama Faskes;Nama Kab/Kota\n0171R999;RS HTTP Uji;Kota Makassar\n");
        $okUploadRes = $app->handle($this->makeRequest(
            'POST',
            '/yanfaskes/import',
            [],
            ['_csrf' => Csrf::token(), 'jenis' => 'FKTP', 'tahun' => '2026'],
            ['csv' => ['name' => 'fkrtl_http.csv', 'type' => 'text/csv', 'tmp_name' => $fkrtlUpload, 'error' => UPLOAD_ERR_OK, 'size' => filesize($fkrtlUpload)]]
        ));
        self::assertSame(200, $okUploadRes->status());
        self::assertStringContainsString('Laporan Hasil Impor', $okUploadRes->content());
        self::assertStringContainsString('FKRTL', $okUploadRes->content());
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseCsvString(string $csv, string $delimiter = ';'): array
    {
        $clean = CsvSecurityService::stripUtf8Bom($csv);
        $fh = fopen('php://temp', 'r+');
        self::assertIsResource($fh);
        fwrite($fh, $clean);
        rewind($fh);

        $rows = [];
        while (($r = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
            $rows[] = array_map(static fn (mixed $c): string => (string) $c, $r);
        }
        fclose($fh);

        return $rows;
    }

    private function loginAs(int $userId, string $divisi): void
    {
        $_SESSION['user_id'] = $userId;
        $_SESSION['username'] = 'user_' . $userId;
        $_SESSION['nama'] = 'Penguji IE';
        $_SESSION['divisi'] = $divisi;
        $_SESSION['divisi_key'] = $divisi;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     */
    private function makeRequest(
        string $method,
        string $path,
        array $query = [],
        array $post = [],
        array $files = [],
    ): Request {
        return new Request(
            method: $method,
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: $files,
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
