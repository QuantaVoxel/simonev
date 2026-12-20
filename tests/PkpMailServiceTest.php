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
use App\Models\MessageTemplate;
use App\Models\Officer;
use App\Models\Participant;
use App\Models\User;
use App\Services\PkpBlastService;
use App\Services\PkpImportService;
use App\Services\PkpMailService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Dotenv\Dotenv;
use InvalidArgumentException;
use PDO;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PkpMailServiceTest extends TestCase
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

        $this->testDbName = 'simonev_bpjs_mail_' . bin2hex(random_bytes(3));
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
            cachePath: sys_get_temp_dir() . '/simonev_mail_cache_' . $this->testDbName,
            backupDir: sys_get_temp_dir() . '/simonev_mail_bak_' . $this->testDbName,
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

    public function testTemplateSubstitutionStripsWhatsappBoldAndFormatsRupiah(): void
    {
        $service = new PkpMailService(['enabled' => false]);

        $template = "Yth. *[Nama Peserta]*,\nKartu: [nomor kartu]\nTagihan: *[JUMLAH TAGIHAN]* ([tagihan])";
        $participant = [
            'namaPeserta' => 'Budi Santoso',
            'noka' => '0001234567890',
            'nilaiTagihan' => '250000.50',
        ];

        $body = $service->renderBody($template, $participant);
        self::assertStringNotContainsString('*', $body);
        self::assertStringContainsString('Yth. Budi Santoso,', $body);
        self::assertStringContainsString('Kartu: 0001234567890', $body);
        self::assertStringContainsString('Tagihan: Rp 250.000,50 (Rp 250.000,50)', $body);

        $subject = $service->buildSubject(PkpModule::Siblast, $participant);
        self::assertSame('Pemberitahuan Tunggakan Iuran PBPU - Budi Santoso', $subject);
        self::assertSame('Rp 150.000', PkpMailService::formatRupiah(150000));
    }

    public function testDisabledMailFallsBackToMailtoFlowAndRejectsDirectSend(): void
    {
        Config::set('mail.enabled', false);
        $userId = $this->createPkpUser();
        $this->authenticateAs($userId, 'pkp');
        $participantId = $this->seedParticipant(PkpModule::Siblast, 'Siti Rahma', 'siti@contoh.test');

        $app = new Application($this->basePath);

        // /pkp/api/load melaporkan mailEnabled=false agar frontend memakai mailto:
        $loadRes = $app->handle($this->makeRequest('GET', '/pkp/api/load', ['module' => 'siblast']));
        self::assertSame(200, $loadRes->status());
        $loadPayload = json_decode($loadRes->content(), true);
        self::assertFalse($loadPayload['mailEnabled']);

        // mark_sent tetap berjalan normal untuk alur mailto:
        $markRes = $app->handle($this->makePostRequest('/pkp/api/mark_sent', [
            'module' => 'siblast',
            'id' => $participantId,
            'channel' => 'email',
            'tahun' => 2026,
            'bulan' => 4,
        ]));
        self::assertSame(200, $markRes->status());

        // send_email langsung ditolak bila MAIL_ENABLED=false
        $service = new PkpMailService(['enabled' => false]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('MAIL_ENABLED=false');
        $service->sendParticipantEmail(PkpModule::Siblast, [
            'namaPeserta' => 'Siti Rahma',
            'email' => 'siti@contoh.test',
        ], 'Halo [nama peserta]');
    }

    public function testSendEmailSuccessUpdatesStatusLogAndRekap(): void
    {
        $userId = $this->createPkpUser();
        $participantId = $this->seedParticipant(PkpModule::Autodebit, 'Ahmad Dahlan', 'ahmad@contoh.test');
        $officerId = $this->seedOfficer('Petugas Uji');
        (new MessageTemplate())->saveTemplate(
            PkpModule::Autodebit,
            'Halo *[nama peserta]*, nomor [nomor kartu], tagihan [jumlah tagihan].',
            $userId
        );

        /** @var PHPMailer|null $capturedMailer */
        $capturedMailer = null;
        $mailService = new PkpMailService([
            'enabled' => true,
            'host' => '127.0.0.1',
            'port' => 1025,
            'username' => '',
            'password' => '',
            'encryption' => '',
            'from_address' => 'noreply@simonev-bpjs.local',
            'from_name' => 'SIMONEV BPJS',
            'rate_limit_per_minute' => 10,
        ], null, static function (PHPMailer $mailer) use (&$capturedMailer): bool {
            $capturedMailer = $mailer;
            return true;
        });

        $blast = new PkpBlastService(null, null, null, null, null, $mailService);
        $result = $blast->sendEmail(PkpModule::Autodebit, $participantId, $officerId, $userId, 2026, 4);

        self::assertSame('Terkirim', $result['statusPesan']);
        self::assertSame('email', $result['channel']);
        self::assertSame('ahmad@contoh.test', $result['recipientEmail']);
        self::assertNotNull($capturedMailer);
        self::assertSame('127.0.0.1', $capturedMailer->Host);
        self::assertSame(1025, $capturedMailer->Port);
        self::assertFalse($capturedMailer->SMTPAuth);
        self::assertSame(
            'Informasi Layanan Auto Debit Iuran BPJS Kesehatan - Ahmad Dahlan',
            $capturedMailer->Subject
        );
        self::assertSame('Halo Ahmad Dahlan, nomor 0009998887776, tagihan Rp 150.000.', $capturedMailer->Body);

        $row = (new Participant())->findByIdAndModule($participantId, PkpModule::Autodebit);
        self::assertSame('Terkirim', $row['statusPesan']);

        $logs = (new MessageLog())->findByParticipant($participantId);
        self::assertCount(1, $logs);
        self::assertSame('email', $logs[0]['channel']);
    }

    public function testSmtpFailureDoesNotLeakPasswordAndLeavesParticipantPending(): void
    {
        $userId = $this->createPkpUser();
        $participantId = $this->seedParticipant(PkpModule::Rehab, 'Rina Sari', 'rina@contoh.test');
        $secretPassword = 'SuperSecretSmtpPassword!99';

        $mailService = new PkpMailService([
            'enabled' => true,
            'host' => 'smtp.contoh.local',
            'port' => 587,
            'username' => 'mailer@contoh.local',
            'password' => $secretPassword,
            'encryption' => 'tls',
            'from_address' => 'noreply@simonev-bpjs.local',
            'from_name' => 'SIMONEV BPJS',
            'rate_limit_per_minute' => 10,
        ], null, static function (PHPMailer $mailer) use ($secretPassword): bool {
            throw new PHPMailerException('SMTP Auth failed with password ' . $secretPassword);
        });

        $blast = new PkpBlastService(null, null, null, null, null, $mailService);

        try {
            $blast->sendEmail(
                PkpModule::Rehab,
                $participantId,
                null,
                $userId,
                2026,
                4,
                'Halo [nama peserta]'
            );
            self::fail('Seharusnya melempar RuntimeException saat SMTP gagal.');
        } catch (RuntimeException $e) {
            self::assertSame(502, $e->getCode());
            self::assertStringContainsString('Gagal mengirim email', $e->getMessage());
            self::assertStringNotContainsString($secretPassword, $e->getMessage());
        }

        $row = (new Participant())->findByIdAndModule($participantId, PkpModule::Rehab);
        self::assertSame('Belum Dikirim', $row['statusPesan']);
        self::assertCount(0, (new MessageLog())->findByParticipant($participantId));
    }

    public function testRateLimitBlocksExcessiveEmailsPerMinute(): void
    {
        $userId = $this->createPkpUser();
        $p1 = $this->seedParticipant(PkpModule::Siblast, 'Peserta Satu', 'satu@contoh.test', '000111');
        $p2 = $this->seedParticipant(PkpModule::Siblast, 'Peserta Dua', 'dua@contoh.test', '000222');

        $mailService = new PkpMailService([
            'enabled' => true,
            'host' => '127.0.0.1',
            'port' => 1025,
            'from_address' => 'noreply@simonev-bpjs.local',
            'rate_limit_per_minute' => 1,
        ], null, static fn (PHPMailer $mailer): bool => true);

        $blast = new PkpBlastService(null, null, null, null, null, $mailService);
        $blast->sendEmail(PkpModule::Siblast, $p1, null, $userId, 2026, 4, 'Halo [nama peserta]');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(429);
        $blast->sendEmail(PkpModule::Siblast, $p2, null, $userId, 2026, 4, 'Halo [nama peserta]');
    }

    private function createPkpUser(): int
    {
        return (new User())->create([
            'username' => 'pkp_mail_' . bin2hex(random_bytes(2)),
            'password_hash' => password_hash('Password123!', PASSWORD_BCRYPT),
            'nama' => 'Petugas PKP Mail',
            'divisi' => 'pkp',
            'role' => 'user',
            'is_active' => 1,
        ]);
    }

    private function authenticateAs(int $userId, string $divisi): void
    {
        $_SESSION['user_id'] = $userId;
        $_SESSION['divisi'] = $divisi;
        $_SESSION['role'] = 'user';
        $_SESSION['last_activity'] = time();
        Csrf::token();
    }

    private function seedParticipant(
        PkpModule $module,
        string $nama,
        string $email,
        string $noka = '0009998887776'
    ): int {
        (new PkpImportService())->import($module, [[
            'namaBU' => 'PBPU',
            'noka' => $noka,
            'namaPeserta' => $nama,
            'kodeVA' => '88888' . $noka,
            'nohp' => '08123456789',
            'email' => $email,
            'nilaiTagihan' => 150000,
        ]], null);

        $rows = (new Participant())->listByModule($module);
        return (int) $rows[0]['id'];
    }

    private function seedOfficer(string $nama): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO officers (nama, target) VALUES (:nama, :target)');
        $stmt->execute(['nama' => $nama, 'target' => '100']);

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $query */
    private function makeRequest(string $method, string $path, array $query = []): Request
    {
        return new Request(
            method: $method,
            path: $path,
            basePath: '',
            query: $query,
            post: [],
            files: [],
            server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_ACCEPT' => 'application/json'],
        );
    }

    /** @param array<string, mixed> $body */
    private function makePostRequest(string $path, array $body): Request
    {
        return new Request(
            method: 'POST',
            path: $path,
            basePath: '',
            query: [],
            post: $body,
            files: [],
            server: [
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_CSRF_TOKEN' => Csrf::token(),
            ],
        );
    }
}
