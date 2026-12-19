<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Core\Database;
use Database\Etl\LegacyMigrator;
use Database\Etl\LegacySchemaHelper;
use Database\Etl\LegacyVerifier;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LegacyEtlTest extends TestCase
{
    private string $basePath;
    private string $sourceDb;
    private string $targetDb;
    private string $tempUploadsDir;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private ?PDO $serverPdo = null;

    protected function setUp(): void
    {
        parent::setUp();

        Database::setConnection(null);
        $this->basePath = dirname(__DIR__);
        if (is_file($this->basePath . '/.env')) {
            Dotenv::createImmutable($this->basePath)->safeLoad();
        }
        Config::reload($this->basePath . '/config');

        $suffix = bin2hex(random_bytes(3));
        $this->sourceDb = 'simonev_etl_src_' . $suffix;
        $this->targetDb = 'simonev_etl_v2_' . $suffix;
        $this->tempUploadsDir = sys_get_temp_dir() . '/simonev_etl_uploads_' . $suffix;

        $this->dbConfig = [
            'host' => (string) Config::get('database.host', '127.0.0.1'),
            'port' => (int) Config::get('database.port', 3306),
            'username' => (string) Config::get('database.username', 'root'),
            'password' => (string) Config::get('database.password', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ];

        $this->serverPdo = $this->connectServer();
        $this->serverPdo->exec("CREATE DATABASE `{$this->sourceDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->serverPdo->exec("CREATE DATABASE `{$this->targetDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        mkdir($this->tempUploadsDir . '/berkas', 0775, true);
        mkdir($this->tempUploadsDir . '/penunjang', 0775, true);
    }

    protected function tearDown(): void
    {
        Database::setConnection(null);

        if ($this->serverPdo instanceof PDO) {
            $this->serverPdo->exec("DROP DATABASE IF EXISTS `{$this->sourceDb}`");
            $this->serverPdo->exec("DROP DATABASE IF EXISTS `{$this->targetDb}`");
        }

        $this->removeDirectory($this->tempUploadsDir);
        parent::tearDown();
    }

    public function testOnlyCliAllowedGuard(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('hanya boleh dijalankan dari CLI');
        LegacySchemaHelper::assertCli('fpm-fcgi');
    }

    public function testFullSideBySideEtlDryRunLiveAndVerificationWithEdgeCases(): void
    {
        $srcPdo = LegacySchemaHelper::connectDatabase($this->dbConfig, $this->sourceDb, false);
        $this->seedLegacyDatabaseSchemaAndEdgeCases($srcPdo, includeFkrtlProfil: false);

        // Siapkan DB target v2 bersih (23 tabel)
        $targetConfig = array_merge($this->dbConfig, ['database' => $this->targetDb]);
        $runner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'local',
            dbConfig: $targetConfig,
            cachePath: sys_get_temp_dir() . '/simonev_etl_cache_' . bin2hex(random_bytes(3)) . '.cache',
        );
        $migResult = $runner->migrate();
        self::assertCount(5, $migResult['executed']);

        $tgtPdo = LegacySchemaHelper::connectDatabase($this->dbConfig, $this->targetDb, false);

        // Snapshot DB sumber sebelum ETL untuk membuktikan sumber tidak termodifikasi sama sekali
        $sourceSnapshotBefore = $this->captureSourceSnapshot($srcPdo);

        // 1. Uji --dry-run terlebih dahulu (tidak menulis ke DB target)
        $dryMigrator = new LegacyMigrator(
            basePath: $this->basePath,
            sourceDb: $this->sourceDb,
            targetDb: $this->targetDb,
            cutoverYear: 2026,
            cutoverMonth: 11,
            dryRun: true,
            truncateTarget: false,
            uploadsDir: $this->tempUploadsDir,
            dbConfig: $this->dbConfig,
        );
        $dryReport = $dryMigrator->migrate();
        self::assertTrue($dryReport['dry_run']);
        self::assertTrue($dryReport['dry_run_files']['ok']);
        self::assertSame(0, LegacySchemaHelper::countTableRows($tgtPdo, 'users'));
        self::assertSame(0, LegacySchemaHelper::countTableRows($tgtPdo, 'participants'));
        self::assertSame(0, LegacySchemaHelper::countTableRows($tgtPdo, 'rekap_pdtt_bu'));
        self::assertSame(0, LegacySchemaHelper::countTableRows($tgtPdo, 'rk_penunjang'));

        // 2. Uji eksekusi ETL penuh via CLI bin/console
        $cliMigrate = $this->runConsole([
            'db:migrate-legacy',
            '--source=' . $this->sourceDb,
            '--target=' . $this->targetDb,
            '--year=2026',
            '--month=11',
            '--uploads-dir=' . $this->tempUploadsDir,
        ]);
        self::assertSame(0, $cliMigrate['code'], $cliMigrate['stdout'] . "\n" . $cliMigrate['stderr']);
        self::assertStringContainsString('AUDIT VERIFIKASI PASCA-ETL LULUS 100%', $cliMigrate['stdout']);

        // 3. Pastikan database sumber 100% tidak termodifikasi
        $sourceSnapshotAfter = $this->captureSourceSnapshot($srcPdo);
        self::assertSame($sourceSnapshotBefore, $sourceSnapshotAfter);

        // 4. Verifikasi seluruh aturan transformasi di DB target
        // 4a. users: id_petugas/unit_kerja NULL, gagal=-5 -> 0
        $u2 = $tgtPdo->query('SELECT * FROM users WHERE id = 2')->fetch();
        self::assertIsArray($u2);
        self::assertNull($u2['id_petugas']);
        self::assertNull($u2['unit_kerja']);
        self::assertSame(0, (int) $u2['gagal']);

        // 4b. pengaturan: kunci lama dipetakan, rk_tahun_migrated_2026 dibuang, kunci aktif menang
        $peng = $tgtPdo->query('SELECT kunci, nilai FROM pengaturan')->fetchAll(PDO::FETCH_KEY_PAIR);
        self::assertArrayNotHasKey('rk_tahun_migrated_2026', $peng);
        self::assertArrayNotHasKey('batas_bawah_umk', $peng);
        self::assertArrayNotHasKey('bar_judul_1', $peng);
        self::assertSame('4500000', $peng['umk']);
        self::assertSame('13000000', $peng['batas_atas']);
        self::assertSame('JUDUL BARU', $peng['judul_1']);

        // 4c. officers -> officers + pkp_rekap_bu (tahun=2026, bulan=11) & rekap_pn
        self::assertSame(2, LegacySchemaHelper::countTableRows($tgtPdo, 'officers'));
        $rekapBu = $tgtPdo->query('SELECT * FROM pkp_rekap_bu ORDER BY officer_id ASC')->fetchAll();
        self::assertCount(2, $rekapBu);
        self::assertSame(2026, (int) $rekapBu[0]['tahun']);
        self::assertSame(11, (int) $rekapBu[0]['bulan']);
        self::assertSame('47376623.50', $rekapBu[0]['iuran_bu']);
        self::assertSame(12, (int) $rekapBu[0]['m1']);

        $rekapPn = $tgtPdo->query('SELECT * FROM rekap_pn WHERE id = 1')->fetch();
        self::assertSame(2026, (int) $rekapPn['tahun']);
        self::assertSame(11, (int) $rekapPn['bulan']);

        // 4d. message_log: orphan participant_id disaring, invalid officer_id -> NULL
        $logs = $tgtPdo->query('SELECT * FROM message_log ORDER BY id ASC')->fetchAll();
        self::assertCount(2, $logs);
        self::assertSame(1, (int) $logs[0]['officer_id']);
        self::assertNull($logs[1]['officer_id']);

        // 4e. master_badan_usaha & master_sub_unit: nib/npwp digit bersih, orphan id_bu dibuang
        $bu1 = $tgtPdo->query('SELECT nib, npwp FROM master_badan_usaha WHERE id_bu = 1')->fetch();
        self::assertSame('1234567890123', $bu1['nib']);
        self::assertSame('123456789012345', $bu1['npwp']);
        $bu2 = $tgtPdo->query('SELECT nib, npwp FROM master_badan_usaha WHERE id_bu = 2')->fetch();
        self::assertNull($bu2['nib']);
        self::assertNull($bu2['npwp']);
        self::assertSame(1, LegacySchemaHelper::countTableRows($tgtPdo, 'master_sub_unit'));

        // 4f. rekap_pdtt_bu: DOUBLE->DECIMAL(16,2), tahun=0->YEAR(waktu_simpan), dedup MAX(id_rekap), tautan id_bu unik
        $pdttRows = $tgtPdo->query('SELECT * FROM rekap_pdtt_bu ORDER BY id_rekap ASC')->fetchAll();
        self::assertCount(2, $pdttRows);
        // Row id_rekap=2 adalah pemenang dedup dari (1, 2) untuk PT Sejahtera Utama Januari 2025 (tahun=0 -> 2025)
        self::assertSame(2, (int) $pdttRows[0]['id_rekap']);
        self::assertSame(1, (int) $pdttRows[0]['id_bu']);
        self::assertSame(2025, (int) $pdttRows[0]['tahun']);
        self::assertSame('12345.68', $pdttRows[0]['selisih_kurang_lebih']);
        // Row id_rekap=3 untuk PT Kembar (muncul 2x di master_badan_usaha -> tidak unik -> id_bu NULL)
        self::assertSame(3, (int) $pdttRows[1]['id_rekap']);
        self::assertNull($pdttRows[1]['id_bu']);
        self::assertSame('-500.25', $pdttRows[1]['selisih_kurang_lebih']);

        // 4g. rk_faskes (tahun=0 -> 2026) & rk_item (bersihkan [A01], default wajib=1)
        $faskes1 = $tgtPdo->query('SELECT tahun FROM rk_faskes WHERE id = 1')->fetch();
        self::assertSame(2026, (int) $faskes1['tahun']);
        $item1 = $tgtPdo->query('SELECT nama, wajib FROM rk_item WHERE id = 1')->fetch();
        self::assertSame('Surat Izin Operasional', $item1['nama']);
        self::assertSame(1, (int) $item1['wajib']);

        // 4h. rk_berkas, rk_penunjang ('' -> 'BELUM'), rk_penunjang_nilai ('' -> NULL), rk_penunjang_berkas (uploaded_by)
        $berkasRows = $tgtPdo->query('SELECT id, diunggah_oleh FROM rk_berkas ORDER BY id ASC')->fetchAll();
        self::assertCount(2, $berkasRows);
        self::assertSame(1, (int) $berkasRows[0]['diunggah_oleh']);
        self::assertNull($berkasRows[1]['diunggah_oleh']);

        $pen1 = $tgtPdo->query('SELECT berkas_status, rekred_berkas_status FROM rk_penunjang WHERE id = 1')->fetch();
        self::assertSame('BELUM', $pen1['berkas_status']);
        self::assertSame('BELUM', $pen1['rekred_berkas_status']);

        $pn1 = $tgtPdo->query('SELECT status FROM rk_penunjang_nilai WHERE id = 1')->fetch();
        self::assertNull($pn1['status']);
        $pn2 = $tgtPdo->query('SELECT status FROM rk_penunjang_nilai WHERE id = 2')->fetch();
        self::assertSame('ADA', $pn2['status']);

        $pbRows = $tgtPdo->query('SELECT id, uploaded_by FROM rk_penunjang_berkas ORDER BY id ASC')->fetchAll();
        self::assertCount(2, $pbRows);
        self::assertSame(1, (int) $pbRows[0]['uploaded_by']);
        self::assertNull($pbRows[1]['uploaded_by']);

        // 5. Verifikasi CLI standalone db:verify-legacy lulus 100%
        $cliVerify = $this->runConsole([
            'db:verify-legacy',
            '--source=' . $this->sourceDb,
            '--target=' . $this->targetDb,
            '--year=2026',
            '--month=11',
            '--uploads-dir=' . $this->tempUploadsDir,
        ]);
        self::assertSame(0, $cliVerify['code'], $cliVerify['stdout']);
        self::assertStringContainsString('AUDIT VERIFIKASI PASCA-ETL LULUS 100%', $cliVerify['stdout']);

        // 6. Penolakan saat target sudah terisi tanpa --truncate-target
        $cliBlocked = $this->runConsole([
            'db:migrate-legacy',
            '--source=' . $this->sourceDb,
            '--target=' . $this->targetDb,
            '--year=2026',
            '--month=11',
            '--uploads-dir=' . $this->tempUploadsDir,
        ]);
        self::assertNotSame(0, $cliBlocked['code']);
        self::assertStringContainsString('--truncate-target', $cliBlocked['stdout'] . $cliBlocked['stderr']);

        // 7. Uji --truncate-target + rk_fkrtl_profil ada di sumber
        $srcPdo->exec(<<<'SQL'
            CREATE TABLE rk_fkrtl_profil (
                faskes_id INT NOT NULL PRIMARY KEY,
                skor_kepatuhan DECIMAL(4,1) NULL,
                tgl_jadwal DATE NULL,
                waktu_jadwal VARCHAR(40) NULL,
                tim_ketua VARCHAR(60) NULL,
                tim_telp VARCHAR(30) NULL,
                tim_anggota VARCHAR(200) NULL,
                diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB
        SQL);
        $srcPdo->exec("INSERT INTO rk_fkrtl_profil (faskes_id, skor_kepatuhan, tgl_jadwal, tim_ketua) VALUES (2, 88.5, '2026-11-20', 'Ketua Tim'), (999, 50.0, '0000-00-00', 'Orphan')");

        $cliTruncate = $this->runConsole([
            'db:migrate-legacy',
            '--source=' . $this->sourceDb,
            '--target=' . $this->targetDb,
            '--year=2026',
            '--month=11',
            '--truncate-target',
            '--uploads-dir=' . $this->tempUploadsDir,
        ]);
        self::assertSame(0, $cliTruncate['code'], $cliTruncate['stdout'] . $cliTruncate['stderr']);
        self::assertSame(1, LegacySchemaHelper::countTableRows($tgtPdo, 'rk_fkrtl_profil'));

        // 8. Uji deteksi berkas fisik hilang oleh LegacyVerifier
        unlink($this->tempUploadsDir . '/berkas/file_valid_1.pdf');
        $verifier = new LegacyVerifier(
            basePath: $this->basePath,
            sourceDb: $this->sourceDb,
            targetDb: $this->targetDb,
            cutoverYear: 2026,
            cutoverMonth: 11,
            uploadsDir: $this->tempUploadsDir,
            dbConfig: $this->dbConfig,
        );
        $failedCheck = $verifier->verify();
        self::assertFalse($failedCheck['ok']);
        self::assertSame(1, $failedCheck['files']['berkas']['missing_count']);
        self::assertSame('file_valid_1.pdf', $failedCheck['files']['berkas']['missing'][0]['file']);
    }

    public function testRealLegacyDatabaseSqlDumpMigration(): void
    {
        $proc = proc_open(
            ['git', 'show', 'legacy-baseline:database.sql'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->basePath
        );
        self::assertIsResource($proc);
        $sqlDump = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $gitCode = proc_close($proc);
        self::assertSame(0, $gitCode);
        self::assertNotSame('', trim($sqlDump));

        // Ganti nama DB pada dump agar terisolasi di DB uji sementara (tidak menyentuh simonev_bpjs)
        $isolatedSql = preg_replace(
            '/CREATE DATABASE IF NOT EXISTS simonev_bpjs[^;]*;\s*USE simonev_bpjs;/i',
            "USE `{$this->sourceDb}`;",
            $sqlDump
        );
        self::assertIsString($isolatedSql);
        self::assertStringNotContainsString('simonev_bpjs;', $isolatedSql);

        $srcPdo = LegacySchemaHelper::connectDatabase($this->dbConfig, $this->sourceDb, false);
        $srcPdo->exec($isolatedSql);

        // Siapkan DB target v2 + CoreSeeder terlebih dahulu (skenario composer setup -> ETL)
        $targetConfig = array_merge($this->dbConfig, ['database' => $this->targetDb]);
        $runner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'local',
            dbConfig: $targetConfig,
            cachePath: sys_get_temp_dir() . '/simonev_etl_dump_cache_' . bin2hex(random_bytes(3)) . '.cache',
        );
        $runner->migrate();

        $tgtPdo = LegacySchemaHelper::connectDatabase($this->dbConfig, $this->targetDb, false);
        (new SeederRunner($this->basePath . '/database/seeders', 'local', $tgtPdo))->run('CoreSeeder');

        $beforeSnapshot = $this->captureSourceSnapshot($srcPdo);

        $cliRes = $this->runConsole([
            'db:migrate-legacy',
            '--source=' . $this->sourceDb,
            '--target=' . $this->targetDb,
            '--year=2026',
            '--month=12',
            '--uploads-dir=' . $this->tempUploadsDir,
        ]);
        self::assertSame(0, $cliRes['code'], $cliRes['stdout'] . "\n" . $cliRes['stderr']);
        self::assertStringContainsString('AUDIT VERIFIKASI PASCA-ETL LULUS 100%', $cliRes['stdout']);

        // Pastikan dump sumber tidak termodifikasi sama sekali
        self::assertSame($beforeSnapshot, $this->captureSourceSnapshot($srcPdo));

        // Pastikan data bawaan dump lama termigrasi & tertransformasi
        self::assertSame(5, LegacySchemaHelper::countTableRows($tgtPdo, 'officers'));
        self::assertSame(5, LegacySchemaHelper::countTableRows($tgtPdo, 'pkp_rekap_bu'));
        self::assertSame(1, LegacySchemaHelper::countTableRows($tgtPdo, 'rekap_pn'));
        self::assertSame(2, LegacySchemaHelper::countTableRows($tgtPdo, 'master_badan_usaha'));
        self::assertSame(114, LegacySchemaHelper::countTableRows($tgtPdo, 'rk_fkrtl_item'));
    }

    private function seedLegacyDatabaseSchemaAndEdgeCases(PDO $srcPdo, bool $includeFkrtlProfil): void
    {
        // Skema lama mirip database.sql + variasi runtime (tanpa id_petugas, unit_kerja, rk_item.wajib)
        $srcPdo->exec(<<<'SQL'
            CREATE TABLE users (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(40) NOT NULL UNIQUE,
                nama VARCHAR(100) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                divisi ENUM('admin','pkp','kepesertaan','yanfaskes') NOT NULL,
                aktif TINYINT(1) NOT NULL DEFAULT 1,
                gagal INT NOT NULL DEFAULT 0,
                terkunci_sampai DATETIME NULL,
                login_terakhir DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE pengaturan (
                kunci VARCHAR(60) NOT NULL PRIMARY KEY,
                nilai TEXT NOT NULL,
                diubah_oleh VARCHAR(100) NULL,
                diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE officers (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nama VARCHAR(120) NOT NULL UNIQUE,
                jabatan VARCHAR(120) NOT NULL DEFAULT '',
                target VARCHAR(60) NOT NULL DEFAULT '',
                iuran_bu DECIMAL(16,2) NOT NULL DEFAULT 0,
                m1 INT UNSIGNED NOT NULL DEFAULT 0,
                m2 INT UNSIGNED NOT NULL DEFAULT 0,
                m3 INT UNSIGNED NOT NULL DEFAULT 0,
                m4 INT UNSIGNED NOT NULL DEFAULT 0,
                m5 INT UNSIGNED NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rekap_pn (
                id TINYINT UNSIGNED PRIMARY KEY,
                penerimaan_lalu DECIMAL(16,2) NOT NULL DEFAULT 0,
                data_peserta INT UNSIGNED NOT NULL DEFAULT 0,
                m1 INT UNSIGNED NOT NULL DEFAULT 0,
                m2 INT UNSIGNED NOT NULL DEFAULT 0,
                m3 INT UNSIGNED NOT NULL DEFAULT 0,
                m4 INT UNSIGNED NOT NULL DEFAULT 0,
                m5 INT UNSIGNED NOT NULL DEFAULT 0,
                penerimaan_ini DECIMAL(16,2) NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE participants (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                module_key ENUM('siblast','autodebit','rehab') NOT NULL,
                import_key CHAR(64) NOT NULL,
                nama_bu VARCHAR(190) NOT NULL DEFAULT '',
                noka VARCHAR(50) NOT NULL DEFAULT '',
                nama_peserta VARCHAR(190) NOT NULL DEFAULT '',
                kode_va VARCHAR(80) NOT NULL DEFAULT '',
                nohp VARCHAR(40) NOT NULL DEFAULT '',
                email VARCHAR(190) NOT NULL DEFAULT '',
                nilai_tagihan DECIMAL(16,2) NOT NULL DEFAULT 0,
                status_pesan ENUM('Belum Dikirim','Terkirim') NOT NULL DEFAULT 'Belum Dikirim',
                status_pembayaran ENUM('Belum Lunas','Lunas') NOT NULL DEFAULT 'Belum Lunas',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_module_import (module_key, import_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE message_templates (
                module_key ENUM('siblast','autodebit','rehab') PRIMARY KEY,
                body MEDIUMTEXT NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE message_log (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                participant_id BIGINT UNSIGNED NOT NULL,
                module_key ENUM('siblast','autodebit','rehab') NOT NULL,
                channel ENUM('whatsapp','email') NOT NULL,
                officer_id INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE master_badan_usaha (
                id_bu INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                nama_badan_usaha VARCHAR(150) NOT NULL,
                nib VARCHAR(30) NULL,
                npwp VARCHAR(30) NULL,
                alamat TEXT NOT NULL,
                nama_pimpinan VARCHAR(100) NOT NULL,
                email VARCHAR(100) NOT NULL,
                no_hp VARCHAR(20) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE master_sub_unit (
                id_sub INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                id_bu INT NOT NULL,
                nama_sub_unit VARCHAR(150) NOT NULL,
                kabupaten_kota VARCHAR(100) NULL,
                alamat TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rekap_pdtt_bu (
                id_rekap INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                nama_badan_usaha VARCHAR(150) NOT NULL,
                bulan VARCHAR(20) NOT NULL,
                tahun SMALLINT NOT NULL DEFAULT 0,
                jml_pekerja_bpjs INT NOT NULL DEFAULT 0,
                tagihan_iuran_bpjs DOUBLE NOT NULL DEFAULT 0,
                iuran_dibayar_bpjs DOUBLE NOT NULL DEFAULT 0,
                jml_pekerja_bu INT NOT NULL DEFAULT 0,
                tagihan_iuran_bu DOUBLE NOT NULL DEFAULT 0,
                iuran_dibayar_bu DOUBLE NOT NULL DEFAULT 0,
                jml_pekerja_rekonsiliasi INT NOT NULL DEFAULT 0,
                tagihan_iuran_rekonsiliasi DOUBLE NOT NULL DEFAULT 0,
                koreksi_tagihan DOUBLE NOT NULL DEFAULT 0,
                selisih_kurang_lebih DOUBLE NOT NULL DEFAULT 0,
                waktu_simpan TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_faskes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kode VARCHAR(20) NOT NULL,
                nama VARCHAR(150) NOT NULL,
                kab_kota VARCHAR(60) NULL,
                kecamatan VARCHAR(60) NULL,
                kelurahan VARCHAR(60) NULL,
                alamat VARCHAR(255) NULL,
                tipe VARCHAR(40) NULL,
                jumlah_peserta INT NULL,
                status_berkas ENUM('LENGKAP','TIDAK LENGKAP','BELUM') NOT NULL DEFAULT 'BELUM',
                pengiriman VARCHAR(60) NULL,
                jadwal VARCHAR(60) NULL,
                pic VARCHAR(100) NULL,
                jenis ENUM('FKTP','FKRTL') NOT NULL DEFAULT 'FKTP',
                tahun SMALLINT UNSIGNED NOT NULL DEFAULT 2026,
                catatan_rekred TEXT NULL,
                diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_item (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kolom_no SMALLINT NOT NULL UNIQUE,
                kelompok ENUM('DOKUMEN','USG','ALAT','OBAT','KOMITMEN') NOT NULL,
                nama VARCHAR(255) NOT NULL,
                header_asli TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_faskes_item (
                faskes_id INT NOT NULL,
                item_id INT NOT NULL,
                nilai VARCHAR(255) NOT NULL,
                PRIMARY KEY (faskes_id, item_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_fkrtl_item (
                id INT AUTO_INCREMENT PRIMARY KEY,
                urut SMALLINT NOT NULL UNIQUE,
                bagian CHAR(1) NOT NULL,
                sub VARCHAR(4) NOT NULL DEFAULT '',
                grup VARCHAR(80) NOT NULL DEFAULT '',
                nomor VARCHAR(10) NOT NULL DEFAULT '',
                level TINYINT NOT NULL DEFAULT 1,
                tipe ENUM('INPUT','JUDUL','CATATAN') NOT NULL,
                teks TEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_fkrtl_nilai (
                faskes_id INT NOT NULL,
                item_id INT NOT NULL,
                nilai ENUM('ADA','TIDAK') NOT NULL,
                PRIMARY KEY (faskes_id, item_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_fkrtl_layanan (
                faskes_id INT NOT NULL,
                bagian ENUM('B','C','D','E') NOT NULL,
                PRIMARY KEY (faskes_id, bagian)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_berkas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                faskes_id INT NOT NULL,
                jenis ENUM('FKTP','FKRTL') NOT NULL,
                item_id INT NOT NULL,
                nama_asli VARCHAR(255) NOT NULL,
                nama_file VARCHAR(255) NOT NULL,
                mime_type VARCHAR(100) NOT NULL,
                ukuran INT UNSIGNED NOT NULL DEFAULT 0,
                diunggah_oleh INT UNSIGNED NULL,
                diunggah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_penunjang (
                id INT AUTO_INCREMENT PRIMARY KEY,
                jenis ENUM('APOTEK','LAB','OPTIK') NOT NULL,
                tahun SMALLINT UNSIGNED NOT NULL DEFAULT 2026,
                kode_faskes VARCHAR(40) NOT NULL,
                nama_faskes VARCHAR(200) NOT NULL,
                kab_kota VARCHAR(120) NOT NULL DEFAULT '',
                alamat VARCHAR(255) DEFAULT NULL,
                kecamatan VARCHAR(120) DEFAULT NULL,
                kelurahan VARCHAR(120) DEFAULT NULL,
                berkas_status ENUM('','LENGKAP','TIDAK_LENGKAP') NOT NULL DEFAULT '',
                self_assessment VARCHAR(60) NOT NULL DEFAULT '',
                tgl_rekredensialing DATE DEFAULT NULL,
                rekred_berkas_status ENUM('','LENGKAP','TIDAK_LENGKAP') NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_penunjang_nilai (
                id INT AUTO_INCREMENT PRIMARY KEY,
                penunjang_id INT NOT NULL,
                item_key VARCHAR(40) NOT NULL,
                status ENUM('','ADA','TIDAK_ADA') NOT NULL DEFAULT '',
                tanggal DATE DEFAULT NULL,
                catatan VARCHAR(255) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_penunjang_berkas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                penunjang_id INT NOT NULL,
                jenis ENUM('APOTEK','LAB','OPTIK') NOT NULL,
                item_key VARCHAR(40) NOT NULL,
                nama_asli VARCHAR(255) NOT NULL,
                nama_simpan VARCHAR(255) NOT NULL,
                mime_type VARCHAR(120) NOT NULL,
                ukuran BIGINT UNSIGNED NOT NULL DEFAULT 0,
                uploaded_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE rk_penunjang_seed (
                jenis VARCHAR(20) PRIMARY KEY,
                seeded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        SQL);

        if ($includeFkrtlProfil) {
            $srcPdo->exec(
                'CREATE TABLE rk_fkrtl_profil (faskes_id INT NOT NULL PRIMARY KEY, skor_kepatuhan DECIMAL(4,1) NULL, '
                . 'tgl_jadwal DATE NULL, waktu_jadwal VARCHAR(40) NULL, tim_ketua VARCHAR(60) NULL, '
                . 'tim_telp VARCHAR(30) NULL, tim_anggota VARCHAR(200) NULL, diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
            );
        }

        // Isi data uji beserta seluruh kasus tepi
        $hash = password_hash('RahasiaUji123!', PASSWORD_DEFAULT);
        $srcPdo->exec("INSERT INTO users (id, username, nama, password_hash, divisi, aktif, gagal) VALUES
            (1, 'admin_lama', 'Admin Lama', '{$hash}', 'admin', 1, 0),
            (2, 'staf_pkp', 'Staf PKP', '{$hash}', 'pkp', 1, -5)");

        $srcPdo->exec("INSERT INTO pengaturan (kunci, nilai, diubah_oleh) VALUES
            ('batas_bawah_umk', '4000000', 'Sistem Lama'),
            ('umk', '4500000', 'Admin Lama'),
            ('batas_atas_upah', '13000000', 'Sistem Lama'),
            ('bar_judul_1', 'JUDUL BARU', 'Admin Lama'),
            ('rk_tahun_migrated_2026', '1', 'Migrasi')");

        $srcPdo->exec("INSERT INTO officers (id, nama, jabatan, target, iuran_bu, m1, m2, m3, m4, m5, sort_order) VALUES
            (1, 'Petugas Satu', 'Kabag PKP', '50/Hr', 47376623.50, 12, 3, 0, 0, 0, 1),
            (2, 'Petugas Dua', 'Staf', '30/Hr', 1500000.00, 4, 2, 1, 0, 0, 2)");

        $srcPdo->exec("INSERT INTO rekap_pn (id, penerimaan_lalu, data_peserta, m1, m2, m3, m4, m5, penerimaan_ini) VALUES
            (1, 99161878.00, 2646, 1961, 685, 0, 0, 0, 16204149.25)");

        $key1 = hash('sha256', '0001|va1|budi|0811');
        $key2 = hash('sha256', '0002|va2|ani|0812');
        $srcPdo->exec("INSERT INTO participants (id, module_key, import_key, nama_bu, noka, nama_peserta, kode_va, nohp, email, nilai_tagihan, status_pesan, status_pembayaran) VALUES
            (1, 'siblast', '{$key1}', 'PT Uji Satu', '0001', 'Budi', 'VA1', '0811', 'budi@contoh.test', 125000.55, 'Belum Dikirim', 'Belum Lunas'),
            (2, 'rehab', '{$key2}', 'PT Uji Dua', '0002', 'Ani', 'VA2', '0812', 'ani@contoh.test', 250000.45, 'Terkirim', 'Lunas')");

        $srcPdo->exec("INSERT INTO message_templates (module_key, body) VALUES
            ('siblast', 'Halo [nama peserta]'),
            ('autodebit', 'Autodebit [nama peserta]'),
            ('rehab', 'Rehab [nama peserta]')");

        // message_log: id=1 valid, id=2 valid participant + invalid officer_id=999 (-> NULL), id=3 orphan participant_id=999 (dibuang)
        $srcPdo->exec("INSERT INTO message_log (id, participant_id, module_key, channel, officer_id) VALUES
            (1, 1, 'siblast', 'whatsapp', 1),
            (2, 2, 'rehab', 'email', 999),
            (3, 999, 'siblast', 'whatsapp', 1)");

        // master_badan_usaha: 1 unik, 2 & 3 nama kembar ('PT Kembar') untuk menguji tautan opsional id_bu unik
        $srcPdo->exec("INSERT INTO master_badan_usaha (id_bu, nama_badan_usaha, nib, npwp, alamat, nama_pimpinan, email, no_hp) VALUES
            (1, 'PT Sejahtera Utama', '1234-5678-9012-3', '12.345.678.9-012.345', 'Jl. Sudirman', 'Pimpinan 1', 'bu1@contoh.test', '08111'),
            (2, 'PT Kembar', '---', '   ', 'Jl. Kembar A', 'Pimpinan 2', 'bu2@contoh.test', '08222'),
            (3, 'PT Kembar', '9988776655443', NULL, 'Jl. Kembar B', 'Pimpinan 3', 'bu3@contoh.test', '08333')");

        // master_sub_unit: id=1 valid, id=2 orphan id_bu=999 (dibuang)
        $srcPdo->exec("INSERT INTO master_sub_unit (id_sub, id_bu, nama_sub_unit, kabupaten_kota, alamat) VALUES
            (1, 1, 'Cabang Gowa', 'Gowa', 'Jl. Gowa'),
            (2, 999, 'Cabang Orphan', 'Maros', 'Jl. Orphan')");

        // rekap_pdtt_bu: id 1 & 2 duplikat (PT Sejahtera Utama, Januari, tahun=0 -> 2025 dari waktu_simpan); id 3 unik
        $srcPdo->exec("INSERT INTO rekap_pdtt_bu (id_rekap, nama_badan_usaha, bulan, tahun, jml_pekerja_bpjs, tagihan_iuran_bpjs, iuran_dibayar_bpjs, jml_pekerja_bu, tagihan_iuran_bu, iuran_dibayar_bu, jml_pekerja_rekonsiliasi, tagihan_iuran_rekonsiliasi, koreksi_tagihan, selisih_kurang_lebih, waktu_simpan) VALUES
            (1, 'PT Sejahtera Utama', 'Januari', 0, 10, 100000.123, 90000.00, 10, 100000.00, 90000.00, 10, 100000.00, 10000.111, 9999.991, '2025-02-10 10:00:00'),
            (2, '  pt sejahtera utama ', 'Januari', 0, 12, 120000.556, 100000.00, 12, 120000.00, 100000.00, 12, 120000.00, 12345.678, 12345.678, '2025-03-01 12:00:00'),
            (3, 'PT Kembar', 'Februari', 2026, 5, 50000.00, 50500.25, 5, 50000.00, 50500.25, 5, 50000.00, -500.254, -500.254, '2026-02-15 08:00:00')");

        $srcPdo->exec("INSERT INTO rk_faskes (id, kode, nama, kab_kota, status_berkas, jenis, tahun) VALUES
            (1, 'FKTP01', 'Puskesmas Contoh', 'Makassar', 'LENGKAP', 'FKTP', 0),
            (2, 'FKRTL01', 'RS Contoh', 'Makassar', 'BELUM', 'FKRTL', 2026)");

        $srcPdo->exec("INSERT INTO rk_item (id, kolom_no, kelompok, nama, header_asli) VALUES
            (1, 13, 'DOKUMEN', '[A01]   Surat   Izin Operasional', '[A01] Surat Izin Operasional'),
            (2, 32, 'ALAT', '[B01] Stetoskop', '[B01] Stetoskop')");

        $srcPdo->exec("INSERT INTO rk_faskes_item (faskes_id, item_id, nilai) VALUES
            (1, 1, 'ADA'),
            (999, 1, 'ADA')");

        $srcPdo->exec("INSERT INTO rk_fkrtl_item (id, urut, bagian, sub, grup, nomor, level, tipe, teks) VALUES
            (1, 1, 'A', 'I', 'Utama', '1', 1, 'INPUT', 'Surat Izin RS')");

        $srcPdo->exec("INSERT INTO rk_fkrtl_nilai (faskes_id, item_id, nilai) VALUES
            (2, 1, 'ADA'),
            (999, 1, 'TIDAK')");

        $srcPdo->exec("INSERT INTO rk_fkrtl_layanan (faskes_id, bagian) VALUES
            (2, 'B'),
            (999, 'C')");

        // rk_berkas: id=1 valid user 1, id=2 invalid user 888 (-> NULL), id=3 orphan faskes 999 (dibuang)
        $srcPdo->exec("INSERT INTO rk_berkas (id, faskes_id, jenis, item_id, nama_asli, nama_file, mime_type, ukuran, diunggah_oleh) VALUES
            (1, 1, 'FKTP', 1, 'izin.pdf', 'file_valid_1.pdf', 'application/pdf', 1024, 1),
            (2, 2, 'FKRTL', 1, 'rs.pdf', 'file_valid_2.pdf', 'application/pdf', 2048, 888),
            (3, 999, 'FKTP', 1, 'orphan.pdf', 'file_orphan.pdf', 'application/pdf', 512, 1)");

        $srcPdo->exec("INSERT INTO rk_penunjang (id, jenis, tahun, kode_faskes, nama_faskes, kab_kota, berkas_status, rekred_berkas_status) VALUES
            (1, 'APOTEK', 2026, 'APT01', 'Apotek Contoh', 'Makassar', '', '')");

        $srcPdo->exec("INSERT INTO rk_penunjang_nilai (id, penunjang_id, item_key, status, tanggal, catatan) VALUES
            (1, 1, 'k_1', '', '0000-00-00', 'Belum diperiksa'),
            (2, 1, 'k_2', 'ADA', '2026-10-01', 'Lengkap'),
            (3, 999, 'k_1', 'ADA', NULL, 'Orphan')");

        $srcPdo->exec("INSERT INTO rk_penunjang_berkas (id, penunjang_id, jenis, item_key, nama_asli, nama_simpan, mime_type, ukuran, uploaded_by) VALUES
            (1, 1, 'APOTEK', 'k_1', 'sia.pdf', 'penunjang_1.pdf', 'application/pdf', 4096, 1),
            (2, 1, 'APOTEK', 'k_2', 'sipa.pdf', 'penunjang_2.pdf', 'application/pdf', 2048, -1),
            (3, 999, 'APOTEK', 'k_1', 'orphan.pdf', 'penunjang_orphan.pdf', 'application/pdf', 512, 1)");

        $srcPdo->exec("INSERT INTO rk_penunjang_seed (jenis) VALUES ('APOTEK')");

        // Buat berkas fisik valid di folder uji
        file_put_contents($this->tempUploadsDir . '/berkas/file_valid_1.pdf', '%PDF-1.4 test 1');
        file_put_contents($this->tempUploadsDir . '/berkas/file_valid_2.pdf', '%PDF-1.4 test 2');
        file_put_contents($this->tempUploadsDir . '/penunjang/penunjang_1.pdf', '%PDF-1.4 test p1');
        file_put_contents($this->tempUploadsDir . '/penunjang/penunjang_2.pdf', '%PDF-1.4 test p2');
    }

    /** @return array<string, mixed> */
    private function captureSourceSnapshot(PDO $srcPdo): array
    {
        $tables = LegacySchemaHelper::listTables($srcPdo, $this->sourceDb);
        $snapshot = [];
        foreach (array_keys($tables) as $table) {
            $qTable = LegacySchemaHelper::quoteIdentifier($table, 'tabel');
            $snapshot[$table] = $srcPdo->query("SELECT * FROM {$qTable}")->fetchAll();
        }

        return $snapshot;
    }

    private function connectServer(): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $this->dbConfig['host'], $this->dbConfig['port']);

        return new PDO($dsn, $this->dbConfig['username'], $this->dbConfig['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    /**
     * @param array<int, string> $args
     * @return array{code: int, stdout: string, stderr: string}
     */
    private function runConsole(array $args): array
    {
        $env = array_merge($_ENV, [
            'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            'DB_HOST' => (string) $this->dbConfig['host'],
            'DB_PORT' => (string) $this->dbConfig['port'],
            'DB_USER' => (string) $this->dbConfig['username'],
            'DB_PASS' => (string) $this->dbConfig['password'],
        ]);

        $cmd = array_merge([PHP_BINARY, $this->basePath . '/bin/console'], $args);
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->basePath, $env);
        self::assertIsResource($proc);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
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
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
