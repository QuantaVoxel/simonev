<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\Admin\BackupController;
use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\BadanUsaha;
use App\Models\Setting;
use App\Models\User;
use App\Services\BackupService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Pengujian fitur Backup Database & Lampiran Web khusus Admin (Fase 2 Opsional).
 */
final class AdminBackupTest extends TestCase
{
    private string $basePath;
    private string $testDbName;
    private string $restoreDbName;
    /** @var array<string, mixed> */
    private array $dbConfig;
    private PDO $pdo;
    private string $tmpDir;
    private int $adminId;
    private int $pkpId;
    private int $kepId;
    private int $yanId;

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

        $suffix = bin2hex(random_bytes(3));
        $this->testDbName = 'simonev_bpjs_bak_' . $suffix;
        $this->restoreDbName = 'simonev_bpjs_rst_' . $suffix;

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
        Config::set('database.mysqldump_bin', '');

        $this->tmpDir = sys_get_temp_dir() . '/simonev_bak_test_' . $suffix;
        mkdir($this->tmpDir . '/uploads/berkas', 0775, true);
        mkdir($this->tmpDir . '/uploads/penunjang', 0775, true);
        mkdir($this->tmpDir . '/backups', 0775, true);
        mkdir($this->tmpDir . '/logs', 0775, true);

        $runner = new MigrationRunner(
            migrationsPath: $this->basePath . '/database/migrations',
            environment: 'local',
            dbConfig: $this->dbConfig,
            cachePath: $this->tmpDir . '/migrations.cache',
            backupDir: $this->tmpDir . '/runner_bak',
        );
        $runner->migrate();

        $this->pdo = Database::connectServer();
        $this->pdo->exec(sprintf('USE `%s`', $this->testDbName));
        Database::setConnection($this->pdo);

        (new SeederRunner($this->basePath . '/database/seeders', 'local', $this->pdo))->run('CoreSeeder');

        $userModel = new User();
        $this->adminId = $userModel->create([
            'username' => 'admin_bak',
            'nama' => 'Admin Backup',
            'password_hash' => password_hash('RahasiaAdmin99!', PASSWORD_DEFAULT),
            'divisi' => 'admin',
            'aktif' => 1,
        ]);
        $this->pkpId = $userModel->create([
            'username' => 'staf_pkp_bak',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('PkpPass123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $this->kepId = $userModel->create([
            'username' => 'staf_kep_bak',
            'nama' => 'Staf Kepesertaan',
            'password_hash' => password_hash('KepPass123!', PASSWORD_DEFAULT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);
        $this->yanId = $userModel->create([
            'username' => 'staf_yan_bak',
            'nama' => 'Staf Yanfaskes',
            'password_hash' => password_hash('YanPass123!', PASSWORD_DEFAULT),
            'divisi' => 'yanfaskes',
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
            $serverPdo->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $this->restoreDbName));
        } catch (\Throwable) {
        }

        $this->removeDirectory($this->tmpDir);

        parent::tearDown();
    }

    public function testAccessDeniedForGuestAndNonAdminRoles(): void
    {
        $app = $this->makeApp();

        // 1. Tamu diarahkan ke /login
        $guestRes = $app->handle($this->makeRequest('GET', '/admin/backup'));
        self::assertSame(302, $guestRes->status());
        self::assertStringContainsString('/login', (string) ($guestRes->headers()['Location'] ?? ''));

        // 2. Role non-admin (pkp, kepesertaan, yanfaskes) ditolak 403 pada GET dan POST
        $nonAdmins = [
            [$this->pkpId, 'pkp'],
            [$this->kepId, 'kepesertaan'],
            [$this->yanId, 'yanfaskes'],
        ];

        foreach ($nonAdmins as [$uid, $div]) {
            $this->loginAs($uid, $div);
            $getRes = $app->handle($this->makeRequest('GET', '/admin/backup'));
            self::assertSame(403, $getRes->status(), "GET /admin/backup harus 403 untuk divisi $div");

            $postRes = $app->handle($this->makeRequest('POST', '/admin/backup', post: [
                '_csrf' => Csrf::token(),
                'password' => 'apapun',
            ]));
            self::assertSame(403, $postRes->status(), "POST /admin/backup harus 403 untuk divisi $div");
        }

        // 3. Admin nonaktif langsung gugur oleh SessionValidatorMiddleware (SEC-02)
        $this->loginAs($this->adminId, 'admin');
        $this->pdo->prepare('UPDATE users SET aktif = 0 WHERE id = ?')->execute([$this->adminId]);
        $inactiveRes = $app->handle($this->makeRequest('GET', '/admin/backup'));
        self::assertSame(302, $inactiveRes->status());
        self::assertStringContainsString('/login', (string) ($inactiveRes->headers()['Location'] ?? ''));
    }

    public function testAdminPagePortalLinkCsrfAndPasswordConfirmationValidation(): void
    {
        $app = $this->makeApp();
        $this->loginAs($this->adminId, 'admin');

        // Portal Admin & Sidebar memuat tautan /admin/backup
        $portalRes = $app->handle($this->makeRequest('GET', '/admin/portal'));
        self::assertSame(200, $portalRes->status());
        self::assertStringContainsString('/admin/backup', $portalRes->content());

        $pageRes = $app->handle($this->makeRequest('GET', '/admin/backup'));
        self::assertSame(200, $pageRes->status());
        self::assertStringContainsString('Backup Database &amp; Lampiran', $pageRes->content());
        self::assertStringContainsString('Konfirmasi Password Admin', $pageRes->content());

        // POST tanpa CSRF ditolak 403
        $noCsrfRes = $app->handle($this->makeRequest('POST', '/admin/backup', post: [
            'password' => 'RahasiaAdmin99!',
        ]));
        self::assertSame(403, $noCsrfRes->status());

        // POST dengan CSRF tetapi password kosong ditolak 422
        $token = Csrf::token();
        $emptyPwRes = $app->handle($this->makeRequest('POST', '/admin/backup', post: [
            '_csrf' => $token,
            'password' => '',
        ]));
        self::assertSame(422, $emptyPwRes->status());
        self::assertStringContainsString('wajib diisi', $emptyPwRes->content());
        self::assertNotSame('application/zip', $emptyPwRes->headers()['Content-Type'] ?? '');

        // POST dengan CSRF tetapi password salah ditolak 422
        $wrongPwRes = $app->handle($this->makeRequest('POST', '/admin/backup', post: [
            '_csrf' => $token,
            'password' => 'PasswordSalah123!',
        ]));
        self::assertSame(422, $wrongPwRes->status());
        self::assertStringContainsString('tidak sesuai', $wrongPwRes->content());
        self::assertNotSame('application/zip', $wrongPwRes->headers()['Content-Type'] ?? '');
    }

    public function testBackupDownloadStreamsValidZipReimportableSqlAndCleansTempFiles(): void
    {
        // Seed data khusus termasuk karakter spesial & nominal desimal
        (new Setting())->saveMany([
            'umk' => '4500000',
            'batas_atas' => '12500000',
            'tarif_persen' => '5',
            'judul_1' => "JUDUL 'TEST' BACKUP",
            'judul_2' => 'BARIS 2',
            'judul_3' => 'BARIS 3',
            'kota_ttd' => 'Makassar',
            'pejabat_bpjs' => 'Pejabat Uji',
            'jabatan_1' => 'Jabatan 1',
            'jabatan_2' => 'Jabatan 2',
        ], $this->adminId, 'Admin Backup');

        $buModel = new BadanUsaha();
        $buId = $buModel->createWithSubUnits([
            'nama_badan_usaha' => "PT Uji 'Backup' \\ Aman & Sukses",
            'nib' => '1234567890123',
            'npwp' => '0123456789012345',
            'nama_pimpinan' => 'Direktur Uji',
            'no_hp' => '081234567890',
            'email' => 'uji@example.test',
            'alamat' => "Jl. Urip Sumoharjo\nMakassar",
        ], [
            [
                'nama_sub_unit' => 'Cabang Gowa',
                'kabupaten_kota' => 'Kab. Gowa',
                'alamat' => 'Jl. Poros Malino',
            ],
        ]);
        self::assertGreaterThan(0, $buId);

        // Siapkan lampiran uji di direktori uploads terisolasi
        $berkasContent = "%PDF-1.4\n%Simulasi berkas lampiran FKTP/FKRTL\n";
        $penunjangContent = "\x89PNG\r\n\x1a\nSIMULASI_PNG";
        file_put_contents($this->tmpDir . '/uploads/berkas/lampiran_uji.pdf', $berkasContent);
        file_put_contents($this->tmpDir . '/uploads/penunjang/foto_uji.png', $penunjangContent);

        $beforeBackups = glob($this->basePath . '/storage/backups/*') ?: [];

        $service = new BackupService(
            pdo: $this->pdo,
            uploadsDir: $this->tmpDir . '/uploads',
            backupDir: $this->tmpDir . '/backups',
            mysqldumpBin: '',
            dbConfig: $this->dbConfig,
            logDir: $this->tmpDir . '/logs',
        );

        $app = $this->makeApp();
        $this->loginAs($this->adminId, 'admin');

        $controller = new BackupController(
            new View($this->basePath . '/app/Views'),
            $app->session(),
            $service,
            new User(),
        );

        $res = $controller->download($this->makeRequest('POST', '/admin/backup', post: [
            '_csrf' => Csrf::token(),
            'password' => 'RahasiaAdmin99!',
        ]));

        // 1. Verifikasi status & header wajib
        self::assertSame(200, $res->status());
        $headers = $res->headers();
        self::assertSame('application/zip', $headers['Content-Type'] ?? null);
        self::assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        self::assertStringContainsString('no-store', (string) ($headers['Cache-Control'] ?? ''));
        self::assertStringContainsString('attachment; filename="simonev-bpjs-backup-', (string) ($headers['Content-Disposition'] ?? ''));
        self::assertStringEndsWith('.zip"', (string) ($headers['Content-Disposition'] ?? ''));

        // 2. Pastikan tidak ada file tersisa di public/, tmp/backups/, maupun storage/backups/
        self::assertSame([], glob($this->tmpDir . '/backups/*') ?: []);
        self::assertSame($beforeBackups, glob($this->basePath . '/storage/backups/*') ?: []);
        self::assertSame([], glob($this->basePath . '/public/*.{zip,sql}', GLOB_BRACE) ?: []);

        // 3. Verifikasi log aktivitas backup tercatat di direktori log
        $logFiles = glob($this->tmpDir . '/logs/*.log') ?: [];
        self::assertNotEmpty($logFiles);
        $logContent = (string) file_get_contents($logFiles[0]);
        self::assertStringContainsString('Backup database & lampiran berhasil dibuat dan diunduh', $logContent);
        self::assertStringContainsString('admin_bak', $logContent);

        // 4. Verifikasi keutuhan arsip ZIP
        $zipPath = $this->tmpDir . '/downloaded.zip';
        file_put_contents($zipPath, $res->content());

        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath) === true);

        $sqlDump = $zip->getFromName('database.sql');
        $manifestRaw = $zip->getFromName('manifest.json');
        $extractedBerkas = $zip->getFromName('uploads/berkas/lampiran_uji.pdf');
        $extractedPenunjang = $zip->getFromName('uploads/penunjang/foto_uji.png');
        $zip->close();

        self::assertIsString($sqlDump);
        self::assertNotSame('', $sqlDump);
        self::assertSame($berkasContent, $extractedBerkas);
        self::assertSame($penunjangContent, $extractedPenunjang);

        self::assertIsString($manifestRaw);
        $manifest = json_decode($manifestRaw, true);
        self::assertIsArray($manifest);
        self::assertSame('admin_bak', $manifest['generated_by_username'] ?? null);
        self::assertSame($this->testDbName, $manifest['database_name'] ?? null);
        self::assertSame(2, $manifest['uploads_files_count'] ?? null);

        // 5. Uji re-import dump SQL ke database kosong baru & verifikasi isi datanya
        $serverPdo = Database::connectServer();
        $serverPdo->exec(sprintf(
            'CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $this->restoreDbName
        ));

        $restoreDsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $this->dbConfig['host'],
            $this->dbConfig['port'],
            $this->restoreDbName
        );
        $restorePdo = new PDO(
            $restoreDsn,
            (string) $this->dbConfig['username'],
            (string) $this->dbConfig['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => true,
            ]
        );
        $restorePdo->exec($sqlDump);

        // Pastikan seluruh 23+ tabel & data kembali utuh
        $restoredBu = $restorePdo->query('SELECT * FROM master_badan_usaha LIMIT 1')->fetch();
        self::assertIsArray($restoredBu);
        self::assertSame("PT Uji 'Backup' \\ Aman & Sukses", $restoredBu['nama_badan_usaha'] ?? null);
        self::assertSame("Jl. Urip Sumoharjo\nMakassar", $restoredBu['alamat'] ?? null);

        $restoredSubCount = (int) $restorePdo->query('SELECT COUNT(*) FROM master_sub_unit')->fetchColumn();
        self::assertSame(1, $restoredSubCount);

        $restoredSetting = $restorePdo->query("SELECT nilai FROM pengaturan WHERE kunci = 'judul_1'")->fetchColumn();
        self::assertSame("JUDUL 'TEST' BACKUP", $restoredSetting);

        $restoredFkrtlItems = (int) $restorePdo->query('SELECT COUNT(*) FROM rk_fkrtl_item')->fetchColumn();
        self::assertSame(114, $restoredFkrtlItems);
    }

    public function testMysqldumpBinaryValidationRejectsShellInjection(): void
    {
        self::assertNull(BackupService::validateMysqldumpBinary(null));
        self::assertNull(BackupService::validateMysqldumpBinary(''));
        self::assertNull(BackupService::validateMysqldumpBinary('   '));
        self::assertNull(BackupService::validateMysqldumpBinary('/usr/bin/mysqldump; rm -rf /'));
        self::assertNull(BackupService::validateMysqldumpBinary('/usr/bin/mysqldump && id'));
        self::assertNull(BackupService::validateMysqldumpBinary('/usr/bin/$(whoami)'));
        self::assertNull(BackupService::validateMysqldumpBinary('/usr/bin/mysqldump | cat /etc/passwd'));
        self::assertNull(BackupService::validateMysqldumpBinary("/usr/bin/mysqldump\nid"));
        self::assertNull(BackupService::validateMysqldumpBinary($this->tmpDir . '/tidak_ada_file'));

        // File non-executable di Linux ditolak
        $nonExec = $this->tmpDir . '/dummy_bin';
        file_put_contents($nonExec, '#!/bin/sh');
        chmod($nonExec, 0644);
        if (PHP_OS_FAMILY !== 'Windows') {
            self::assertNull(BackupService::validateMysqldumpBinary($nonExec));
        }

        // Binary valid yang mengembalikan exit code 0 dipakai dengan aman tanpa password di argumen CLI
        if (PHP_OS_FAMILY !== 'Windows') {
            $okBin = $this->tmpDir . '/fake_mysqldump_ok.sh';
            file_put_contents(
                $okBin,
                "#!/bin/sh\necho \"-- FAKE_MYSQLDUMP_OK args: \$*\"\necho \"SELECT 1;\"\n"
            );
            chmod($okBin, 0755);

            self::assertSame(realpath($okBin), BackupService::validateMysqldumpBinary($okBin));

            $serviceOk = new BackupService(
                pdo: $this->pdo,
                uploadsDir: $this->tmpDir . '/uploads',
                backupDir: $this->tmpDir . '/backups',
                mysqldumpBin: $okBin,
                dbConfig: array_merge($this->dbConfig, ['password' => 'SangatRahasia!']),
                logDir: $this->tmpDir . '/logs',
            );
            $archiveOk = $serviceOk->buildBackupArchive($this->adminId, 'admin_bak', 'Admin Backup', '127.0.0.1');
            self::assertSame('mysqldump', $archiveOk['method']);

            $zipOkPath = $this->tmpDir . '/fake_ok.zip';
            file_put_contents($zipOkPath, $archiveOk['binary']);
            $zipOk = new ZipArchive();
            self::assertTrue($zipOk->open($zipOkPath) === true);
            $sqlContent = (string) $zipOk->getFromName('database.sql');
            $zipOk->close();

            self::assertStringContainsString('FAKE_MYSQLDUMP_OK', $sqlContent);
            self::assertStringContainsString('--defaults-extra-file=', $sqlContent);
            self::assertStringNotContainsString('SangatRahasia!', $sqlContent);

            // Jika binary gagal (exit != 0), fallback otomatis ke eksportir PDO murni
            $failBin = $this->tmpDir . '/fake_mysqldump_fail.sh';
            file_put_contents($failBin, "#!/bin/sh\nexit 1\n");
            chmod($failBin, 0755);

            $serviceFallback = new BackupService(
                pdo: $this->pdo,
                uploadsDir: $this->tmpDir . '/uploads',
                backupDir: $this->tmpDir . '/backups',
                mysqldumpBin: $failBin,
                dbConfig: $this->dbConfig,
                logDir: $this->tmpDir . '/logs',
            );
            $archiveFallback = $serviceFallback->buildBackupArchive($this->adminId, 'admin_bak', 'Admin Backup', '127.0.0.1');
            self::assertSame('pdo', $archiveFallback['method']);
        }
    }

    public function testFullHttpFlowViaApplicationLogsToStorageLogsAndLeavesNoTempFiles(): void
    {
        $app = $this->makeApp();
        $this->loginAs($this->adminId, 'admin');

        $beforeBackups = glob($this->basePath . '/storage/backups/*') ?: [];
        $todayLog = $this->basePath . '/storage/logs/app-' . date('Y-m-d') . '.log';
        $beforeSize = is_file($todayLog) ? (int) filesize($todayLog) : 0;

        $res = $app->handle($this->makeRequest('POST', '/admin/backup', post: [
            '_csrf' => Csrf::token(),
            'password' => 'RahasiaAdmin99!',
        ]));

        self::assertSame(200, $res->status());
        self::assertSame('application/zip', $res->headers()['Content-Type'] ?? null);
        self::assertSame('nosniff', $res->headers()['X-Content-Type-Options'] ?? null);
        self::assertSame('no-store', $res->headers()['Cache-Control'] ?? null);
        self::assertStringStartsWith('PK', $res->content());

        self::assertSame($beforeBackups, glob($this->basePath . '/storage/backups/*') ?: []);
        self::assertSame([], glob($this->basePath . '/public/*.{zip,sql}', GLOB_BRACE) ?: []);

        clearstatcache(true, $todayLog);
        self::assertFileExists($todayLog);
        $afterSize = (int) filesize($todayLog);
        self::assertGreaterThan($beforeSize, $afterSize);

        $appended = (string) file_get_contents($todayLog, false, null, $beforeSize);
        self::assertStringContainsString('Backup database & lampiran berhasil dibuat dan diunduh', $appended);
        self::assertStringContainsString('admin_bak', $appended);
    }

    private function loginAs(int $userId, string $divisi): void
    {
        $_SESSION['user_id'] = $userId;
        $_SESSION['username'] = 'user_' . $userId;
        $_SESSION['nama'] = 'Penguji Backup';
        $_SESSION['divisi'] = $divisi;
        $_SESSION['divisi_key'] = $divisi;
    }

    private function makeApp(): Application
    {
        $app = new Application($this->basePath);
        Config::set('database.host', $this->dbConfig['host']);
        Config::set('database.port', $this->dbConfig['port']);
        Config::set('database.database', $this->testDbName);
        Config::set('database.username', $this->dbConfig['username']);
        Config::set('database.password', $this->dbConfig['password']);
        Config::set('database.mysqldump_bin', '');
        Database::setConnection($this->pdo);

        return $app;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     */
    private function makeRequest(string $method, string $path, array $query = [], array $post = []): Request
    {
        return new Request(
            method: strtoupper($method),
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: [],
            server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit'],
            rawBody: null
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
