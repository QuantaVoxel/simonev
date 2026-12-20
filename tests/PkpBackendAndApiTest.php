<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Enums\PkpModule;
use App\Models\MessageLog;
use App\Models\Officer;
use App\Models\Participant;
use App\Models\User;
use App\Services\PkpBlastService;
use App\Services\PkpImportService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class PkpBackendAndApiTest extends TestCase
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

        $this->testDbName = 'simonev_bpjs_pkp_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_pkp_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_pkp_bak_' . $this->testDbName,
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

    public function testSecurityBoundariesUnauthenticated401CrossDivision403AndMissingCsrf419(): void
    {
        $app = $this->makeApp();

        // 1. Tanpa sesi -> JSON 401 (baik GET maupun POST, bahkan tanpa header Accept)
        $unauthLoad = $app->handle($this->makeRequest('GET', '/pkp/api/load'));
        self::assertSame(401, $unauthLoad->status());
        $unauthLoadData = $this->decodeJson($unauthLoad->content());
        self::assertFalse($unauthLoadData['ok'] ?? true);

        $unauthImport = $app->handle($this->makeRequest('POST', '/pkp/api/import'));
        self::assertSame(401, $unauthImport->status());

        $unauthLegacyPath = $app->handle($this->makeRequest('GET', '/pkp/api', query: ['action' => 'load']));
        self::assertSame(401, $unauthLegacyPath->status());

        // Buat user kepesertaan, pkp, dan admin
        $userModel = new User();
        $kepId = $userModel->create([
            'username' => 'staf_kep_pkp_test',
            'nama' => 'Staf Kepesertaan',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'kepesertaan',
            'aktif' => 1,
        ]);
        $pkpId = $userModel->create([
            'username' => 'staf_pkp_test',
            'nama' => 'Staf PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $adminId = $userModel->create([
            'username' => 'admin_pkp_test',
            'nama' => 'Admin PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'admin',
            'aktif' => 1,
        ]);

        // 2. Lintas divisi non-admin (kepesertaan) -> JSON 403
        $this->loginSession($kepId, 'staf_kep_pkp_test', 'Staf Kepesertaan', 'kepesertaan');
        $forbiddenGet = $app->handle($this->makeRequest('GET', '/pkp/api/load'));
        self::assertSame(403, $forbiddenGet->status());
        $forbiddenPost = $app->handle($this->makeRequest('POST', '/pkp/api/import'));
        self::assertSame(403, $forbiddenPost->status());

        // 3. Login sebagai divisi pkp, mutasi tanpa X-CSRF-Token -> JSON 419
        $this->loginSession($pkpId, 'staf_pkp_test', 'Staf PKP', 'pkp');
        $csrfToken = Csrf::token();

        $mutatingActions = ['import', 'payment', 'mark_sent', 'officer_update', 'pn_update', 'template_save', 'reset'];
        foreach ($mutatingActions as $act) {
            $missingCsrf = $app->handle($this->makeRequest('POST', '/pkp/api/' . $act, rawBody: '{}'));
            self::assertSame(419, $missingCsrf->status(), 'Action ' . $act . ' harus 419 tanpa token CSRF.');

            $invalidCsrf = $app->handle($this->makeRequest(
                'POST',
                '/pkp/api/' . $act,
                server: ['HTTP_X_CSRF_TOKEN' => 'token-palsu'],
                rawBody: '{}'
            ));
            self::assertSame(419, $invalidCsrf->status(), 'Action ' . $act . ' harus 419 jika token CSRF salah.');

            $wrongMethod = $app->handle($this->makeRequest('GET', '/pkp/api/' . $act));
            self::assertSame(405, $wrongMethod->status(), 'Action ' . $act . ' harus 405 pada GET.');
        }

        // 4. Akun dinonaktifkan -> JSON 401 (SEC-02)
        $this->pdo->prepare('UPDATE users SET aktif = 0 WHERE id = :id')->execute(['id' => $pkpId]);
        $kicked = $app->handle($this->makeRequest(
            'POST',
            '/pkp/api/template_save',
            server: ['HTTP_X_CSRF_TOKEN' => $csrfToken],
            rawBody: json_encode(['module' => 'siblast', 'body' => 'Tes'], JSON_THROW_ON_ERROR)
        ));
        self::assertSame(401, $kicked->status());
        self::assertSame([], $_SESSION);

        // 5. Admin ditolak mengakses endpoint API PKP (JSON 403)
        $this->loginSession($adminId, 'admin_pkp_test', 'Admin PKP', 'admin');
        $adminLoad = $app->handle($this->makeRequest('GET', '/pkp/api/load', query: ['module' => 'siblast']));
        self::assertSame(403, $adminLoad->status());
        $adminData = $this->decodeJson($adminLoad->content());
        self::assertFalse($adminData['ok'] ?? true);
    }

    public function testImportServiceDeduplicationLimitAndNominalParsing(): void
    {
        self::assertSame('150000.00', PkpImportService::parseNominal(150000));
        self::assertSame('1250000.75', PkpImportService::parseNominal('Rp 1.250.000,75'));
        self::assertSame('250000.50', PkpImportService::parseNominal('250,000.50'));
        self::assertSame('0.00', PkpImportService::parseNominal('-5000'));

        $userId = (new User())->create([
            'username' => 'import_pkp',
            'nama' => 'Import PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);

        $service = new PkpImportService();

        // Impor awal 2 baris + 1 baris kosong (dilewati)
        $res1 = $service->import(PkpModule::Siblast, [
            [
                'namaBU' => 'PT Awal Satu',
                'noka' => '0001000000001',
                'namaPeserta' => 'Budi Santoso',
                'kodeVA' => '88801',
                'nohp' => '08111111111',
                'email' => 'budi@contoh.test',
                'nilaiTagihan' => '150.000,50',
            ],
            [
                'namaBU' => 'PT Awal Dua',
                'noka' => '0001000000002',
                'namaPeserta' => 'Siti Aminah',
                'kodeVA' => '88802',
                'nohp' => '08222222222',
                'email' => 'siti@contoh.test',
                'nilaiTagihan' => 200000,
            ],
            [
                'namaBU' => 'Tanpa Nama',
                'namaPeserta' => '   ',
            ],
        ], $userId);

        self::assertSame(2, $res1['count']);
        self::assertSame(1, $res1['skipped']);

        // Impor ulang peserta pertama dengan huruf besar/kecil berbeda pada key -> upsert tanpa duplikasi
        $res2 = $service->import(PkpModule::Siblast, [
            [
                'namaBU' => 'PT Awal Satu (Revisi)',
                'noka' => '0001000000001',
                'namaPeserta' => 'budi santoso',
                'kodeVA' => '88801',
                'nohp' => '08111111111',
                'email' => 'budi.baru@contoh.test',
                'nilaiTagihan' => '300.000,00',
            ],
        ], $userId);
        self::assertSame(1, $res2['count']);

        $list = (new Participant())->listByModule(PkpModule::Siblast);
        self::assertCount(2, $list);
        self::assertSame('PT Awal Satu (Revisi)', $list[0]['namaBU']);
        self::assertSame('budi.baru@contoh.test', $list[0]['email']);
        self::assertSame('300000.00', $list[0]['nilaiTagihan']);
        self::assertSame($userId, $list[0]['createdBy']);

        // Batch 1.200 baris sekaligus dalam satu transaksi atomik
        $bulkRows = [];
        for ($i = 1; $i <= 1200; $i++) {
            $bulkRows[] = [
                'namaBU' => 'PT Bulk ' . $i,
                'noka' => sprintf('00099%08d', $i),
                'namaPeserta' => 'Peserta Bulk ' . $i,
                'kodeVA' => sprintf('99%08d', $i),
                'nohp' => sprintf('0819%08d', $i),
                'email' => '',
                'nilaiTagihan' => 100000,
            ];
        }
        $bulkRes = $service->import(PkpModule::Autodebit, $bulkRows, $userId);
        self::assertSame(1200, $bulkRes['count']);
        self::assertCount(1200, (new Participant())->listByModule(PkpModule::Autodebit));

        // Lebih dari 10.000 baris wajib ditolak
        $tooMany = array_fill(0, 10001, ['namaPeserta' => 'X']);
        $this->expectException(InvalidArgumentException::class);
        $service->import(PkpModule::Rehab, $tooMany, $userId);
    }

    public function testBlastServiceMarkSentLogAndMonthlyIncrementRollbackSafety(): void
    {
        $userId = (new User())->create([
            'username' => 'blast_pkp',
            'nama' => 'Blast PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);

        $this->pdo->exec(
            "INSERT INTO officers (nama, jabatan, target, sort_order, aktif) "
            . "VALUES ('PIC Uji Blast', 'Staf Penagihan', 'Target: 40/Hr', 1, 1)"
        );
        $officerId = (int) $this->pdo->lastInsertId();

        (new PkpImportService())->import(PkpModule::Siblast, [[
            'namaBU' => 'PT Blast',
            'noka' => '0002000000001',
            'namaPeserta' => 'Peserta Blast',
            'kodeVA' => '77701',
            'nohp' => '08555555555',
            'email' => 'blast@contoh.test',
            'nilaiTagihan' => 450000,
        ]], $userId);

        $participant = (new Participant())->listByModule(PkpModule::Siblast)[0];
        $participantId = (int) $participant['id'];

        $blastService = new PkpBlastService();

        // Uji rollback atomik: officerId tidak valid -> status_pesan peserta tetap 'Belum Dikirim' & log 0
        try {
            $blastService->markSent(PkpModule::Siblast, $participantId, 'whatsapp', 999999, $userId, 2026, 12);
            self::fail('Seharusnya melempar InvalidArgumentException untuk officer tidak ditemukan.');
        } catch (InvalidArgumentException) {
            // diharapkan
        }
        $afterFailed = (new Participant())->findByIdAndModule($participantId, PkpModule::Siblast);
        self::assertSame('Belum Dikirim', $afterFailed['statusPesan'] ?? '');
        self::assertCount(0, (new MessageLog())->findByParticipant($participantId));

        // Kirim WhatsApp valid pada periode (2026, 12)
        $sent1 = $blastService->markSent(PkpModule::Siblast, $participantId, 'whatsapp', $officerId, $userId, 2026, 12);
        self::assertSame('Terkirim', $sent1['statusPesan']);

        // Kirim Email valid pada periode yang sama -> m1 menjadi 2
        $blastService->markSent(PkpModule::Siblast, $participantId, 'email', $officerId, $userId, 2026, 12);

        $afterSuccess = (new Participant())->findByIdAndModule($participantId, PkpModule::Siblast);
        self::assertSame('Terkirim', $afterSuccess['statusPesan'] ?? '');

        $logs = (new MessageLog())->findByParticipant($participantId);
        self::assertCount(2, $logs);
        self::assertSame('email', $logs[0]['channel']);
        self::assertSame($userId, (int) $logs[0]['sentBy']);
        self::assertSame($officerId, (int) $logs[0]['officerId']);

        // Verifikasi m1 terinkremen tepat untuk (2026, 12) dan bukan periode lain
        $stmt = $this->pdo->prepare(
            'SELECT m1 FROM pkp_rekap_bu WHERE officer_id = :oid AND tahun = 2026 AND bulan = 12'
        );
        $stmt->execute(['oid' => $officerId]);
        self::assertSame(2, (int) $stmt->fetchColumn());
    }

    public function testApiEndpointsPeriodIsolationLunasCrossModuleAndMutations(): void
    {
        $userId = (new User())->create([
            'username' => 'api_pkp_user',
            'nama' => 'API PKP',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT),
            'divisi' => 'pkp',
            'aktif' => 1,
        ]);
        $this->loginSession($userId, 'api_pkp_user', 'API PKP', 'pkp');
        $csrf = Csrf::token();
        $app = $this->makeApp();

        $this->pdo->exec(
            "INSERT INTO officers (nama, jabatan, target, sort_order, aktif) "
            . "VALUES ('Petugas Satu', 'Staf A', 'Target: 30/Hr', 1, 1)"
        );
        $officerId = (int) $this->pdo->lastInsertId();

        // 1. Import peserta pada 3 modul berbeda via POST /pkp/api/import
        $modulesData = [
            'siblast' => [
                ['namaBU' => 'PT A', 'noka' => '001', 'namaPeserta' => 'Ali', 'kodeVA' => 'VA1', 'nohp' => '0811', 'email' => 'ali@test.id', 'nilaiTagihan' => '150000.25'],
                ['namaBU' => 'PT B', 'noka' => '002', 'namaPeserta' => 'Budi', 'kodeVA' => 'VA2', 'nohp' => '0812', 'email' => '', 'nilaiTagihan' => '250000.00'],
            ],
            'autodebit' => [
                ['namaBU' => 'PT C', 'noka' => '003', 'namaPeserta' => 'Cici', 'kodeVA' => 'VA3', 'nohp' => '0813', 'email' => '', 'nilaiTagihan' => '325000.50'],
            ],
            'rehab' => [
                ['namaBU' => 'PT D', 'noka' => '004', 'namaPeserta' => 'Dedi', 'kodeVA' => 'VA4', 'nohp' => '0814', 'email' => '', 'nilaiTagihan' => '100000.25'],
            ],
        ];

        foreach ($modulesData as $mod => $rows) {
            $res = $app->handle($this->makeJsonPost('/pkp/api/import', $csrf, [
                'module' => $mod,
                'rows' => $rows,
            ]));
            self::assertSame(200, $res->status());
            $body = $this->decodeJson($res->content());
            self::assertTrue($body['ok'] ?? false);
            self::assertSame(count($rows), $body['count'] ?? -1);
        }

        // 2. Toggle payment menjadi Lunas untuk 1 peserta di tiap modul
        $pModel = new Participant();
        $aliId = (int) $pModel->listByModule(PkpModule::Siblast)[0]['id'];
        $ciciId = (int) $pModel->listByModule(PkpModule::Autodebit)[0]['id'];
        $dediId = (int) $pModel->listByModule(PkpModule::Rehab)[0]['id'];

        foreach ([['siblast', $aliId], ['autodebit', $ciciId], ['rehab', $dediId]] as [$mod, $pid]) {
            $payRes = $app->handle($this->makeJsonPost('/pkp/api/payment', $csrf, [
                'module' => $mod,
                'id' => $pid,
            ]));
            self::assertSame(200, $payRes->status());
            $payBody = $this->decodeJson($payRes->content());
            self::assertSame('Lunas', $payBody['statusPembayaran'] ?? '');
        }

        // 3. Endpoint lunas lintas 3 modul + total DECIMAL(16,2) eksak (150000.25 + 325000.50 + 100000.25 = 575001.00)
        $lunasRes = $app->handle($this->makeRequest('GET', '/pkp/api/lunas'));
        self::assertSame(200, $lunasRes->status());
        $lunasData = $this->decodeJson($lunasRes->content());
        self::assertTrue($lunasData['ok'] ?? false);
        self::assertSame(3, $lunasData['count'] ?? 0);
        self::assertSame('575001.00', $lunasData['totalNominal'] ?? '');
        self::assertSame('150000.25', $lunasData['summaryByModule']['siblast']['totalNominal'] ?? '');
        self::assertSame('325000.50', $lunasData['summaryByModule']['autodebit']['totalNominal'] ?? '');
        self::assertSame('100000.25', $lunasData['summaryByModule']['rehab']['totalNominal'] ?? '');

        // Filter lunas berdasarkan modul & pencarian
        $lunasFiltered = $app->handle($this->makeRequest('GET', '/pkp/api/lunas', query: ['module' => 'autodebit', 'q' => 'Cici']));
        self::assertSame(200, $lunasFiltered->status());
        $lunasFilteredData = $this->decodeJson($lunasFiltered->content());
        self::assertSame(1, $lunasFilteredData['count'] ?? 0);
        self::assertSame('325000.50', $lunasFilteredData['totalNominal'] ?? '');

        // 4. officer_update & pn_update terisolasi berdasarkan pasangan (tahun, bulan)
        $app->handle($this->makeJsonPost('/pkp/api/officer_update', $csrf, [
            'id' => $officerId,
            'tahun' => 2026,
            'bulan' => 11,
            'field' => 'iuranBu',
            'value' => '12500000.75',
        ]));
        $app->handle($this->makeJsonPost('/pkp/api/officer_update', $csrf, [
            'id' => $officerId,
            'tahun' => 2026,
            'bulan' => 11,
            'field' => 'm2',
            'value' => 14,
        ]));
        $app->handle($this->makeJsonPost('/pkp/api/officer_update', $csrf, [
            'id' => $officerId,
            'tahun' => 2026,
            'bulan' => 12,
            'field' => 'iuranBu',
            'value' => '9000000.00',
        ]));

        $app->handle($this->makeJsonPost('/pkp/api/pn_update', $csrf, [
            'tahun' => 2026,
            'bulan' => 11,
            'field' => 'penerimaanLalu',
            'value' => '50000000.50',
        ]));
        $app->handle($this->makeJsonPost('/pkp/api/pn_update', $csrf, [
            'tahun' => 2026,
            'bulan' => 12,
            'field' => 'penerimaanIni',
            'value' => '18500000.00',
        ]));

        $loadNov = $this->decodeJson($app->handle($this->makeRequest('GET', '/pkp/api/load', query: ['module' => 'siblast', 'tahun' => '2026', 'bulan' => '11']))->content());
        self::assertSame('12500000.75', $loadNov['officers'][0]['iuranBu'] ?? '');
        self::assertSame(14, $loadNov['officers'][0]['m2'] ?? -1);
        self::assertSame('50000000.50', $loadNov['pn']['penerimaanLalu'] ?? '');
        self::assertSame('0.00', $loadNov['pn']['penerimaanIni'] ?? '');

        $loadDes = $this->decodeJson($app->handle($this->makeRequest('GET', '/pkp/api/load', query: ['module' => 'siblast', 'tahun' => '2026', 'bulan' => '12']))->content());
        self::assertSame('9000000.00', $loadDes['officers'][0]['iuranBu'] ?? '');
        self::assertSame(0, $loadDes['officers'][0]['m2'] ?? -1);
        self::assertSame('0.00', $loadDes['pn']['penerimaanLalu'] ?? '');
        self::assertSame('18500000.00', $loadDes['pn']['penerimaanIni'] ?? '');

        // 5. mark_sent melalui API
        $sentRes = $app->handle($this->makeJsonPost('/pkp/api/mark_sent', $csrf, [
            'module' => 'siblast',
            'id' => $aliId,
            'channel' => 'whatsapp',
            'officerId' => $officerId,
            'tahun' => 2026,
            'bulan' => 12,
        ]));
        self::assertSame(200, $sentRes->status());
        $loadDesAfterSent = $this->decodeJson($app->handle($this->makeRequest('GET', '/pkp/api/load', query: ['module' => 'siblast', 'tahun' => '2026', 'bulan' => '12']))->content());
        self::assertSame(1, $loadDesAfterSent['officers'][0]['m1'] ?? 0);

        // 6. template_save
        $tplRes = $app->handle($this->makeJsonPost('/pkp/api/template_save', $csrf, [
            'module' => 'rehab',
            'body' => 'Halo *[nama peserta]*, tagihan [jumlah tagihan].',
        ]));
        self::assertSame(200, $tplRes->status());
        $loadRehab = $this->decodeJson($app->handle($this->makeRequest('GET', '/pkp/api/load', query: ['module' => 'rehab']))->content());
        self::assertSame('Halo *[nama peserta]*, tagihan [jumlah tagihan].', $loadRehab['templates']['rehab'] ?? '');

        // 7. officer_update target + error handling 404/422 + verifikasi native PDO prepared statement
        self::assertFalse((bool) Database::connection()->getAttribute(PDO::ATTR_EMULATE_PREPARES));

        $targetRes = $app->handle($this->makeJsonPost('/pkp/api/officer_update', $csrf, [
            'id' => $officerId,
            'field' => 'target',
            'value' => 'Target: 55/Hr',
        ]));
        self::assertSame(200, $targetRes->status());
        self::assertSame('Target: 55/Hr', (new Officer())->findById($officerId)['target'] ?? '');

        self::assertSame(404, $app->handle($this->makeRequest('GET', '/pkp/api/tidak_ada'))->status());
        self::assertSame(404, $app->handle($this->makeJsonPost('/pkp/api/payment', $csrf, [
            'module' => 'siblast',
            'id' => 999999,
        ]))->status());
        self::assertSame(422, $app->handle($this->makeJsonPost('/pkp/api/officer_update', $csrf, [
            'id' => $officerId,
            'field' => 'kolom_ilegal',
            'value' => 10,
        ]))->status());

        // 8. reset hanya menghapus modul yang diminta
        $resetRes = $app->handle($this->makeJsonPost('/pkp/api/reset', $csrf, [
            'module' => 'siblast',
        ]));
        self::assertSame(200, $resetRes->status());
        $resetData = $this->decodeJson($resetRes->content());
        self::assertSame(2, $resetData['deleted'] ?? 0);
        self::assertCount(0, $pModel->listByModule(PkpModule::Siblast));
        self::assertCount(1, $pModel->listByModule(PkpModule::Autodebit));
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

    private function loginSession(int $id, string $username, string $nama, string $divisi): void
    {
        $_SESSION = [
            'user_id' => $id,
            'username' => $username,
            'nama' => $nama,
            'divisi' => $divisi,
            'divisi_key' => $divisi,
        ];
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     */
    private function makeRequest(
        string $method,
        string $path,
        array $query = [],
        array $post = [],
        array $server = [],
        ?string $rawBody = null,
    ): Request {
        return new Request(
            method: strtoupper($method),
            path: $path,
            basePath: '',
            query: $query,
            post: $post,
            files: [],
            server: array_merge(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit'], $server),
            rawBody: $rawBody
        );
    }

    /** @param array<string, mixed> $payload */
    private function makeJsonPost(string $path, string $csrf, array $payload): Request
    {
        return $this->makeRequest(
            method: 'POST',
            path: $path,
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_CSRF_TOKEN' => $csrf,
            ],
            rawBody: json_encode($payload, JSON_THROW_ON_ERROR)
        );
    }

    /** @return array<string, mixed> */
    private function decodeJson(string $raw): array
    {
        $decoded = json_decode($raw, true);
        self::assertIsArray($decoded, 'Respons bukan JSON valid: ' . $raw);
        return $decoded;
    }
}
