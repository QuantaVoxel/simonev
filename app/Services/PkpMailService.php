<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;
use App\Enums\PkpModule;
use App\Models\MessageLog;
use Closure;
use InvalidArgumentException;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;
use Throwable;

final class PkpMailService
{
    /** @var array<string, mixed>|null */
    private ?array $configOverride;

    private readonly MessageLog $logs;

    /** @var (Closure(PHPMailer): bool)|null */
    private ?Closure $senderOverride;

    /**
     * @param array<string, mixed>|null $configOverride Konfigurasi mail opsional (untuk pengujian unit).
     * @param (Closure(PHPMailer): bool)|null $senderOverride Pengirim kustom opsional (untuk pengujian unit).
     */
    public function __construct(
        ?array $configOverride = null,
        ?MessageLog $logs = null,
        ?Closure $senderOverride = null,
    ) {
        $this->configOverride = $configOverride;
        $this->logs = $logs ?? new MessageLog();
        $this->senderOverride = $senderOverride;
    }

    public function isEnabled(): bool
    {
        $config = $this->resolveConfig();

        return (bool) ($config['enabled'] ?? false);
    }

    public function rateLimitPerMinute(): int
    {
        $config = $this->resolveConfig();

        return max(1, (int) ($config['rate_limit_per_minute'] ?? 30));
    }

    public static function formatRupiah(mixed $nilaiTagihan): string
    {
        $amount = is_numeric($nilaiTagihan) ? (float) $nilaiTagihan : 0.0;
        if (!is_finite($amount) || $amount < 0) {
            $amount = 0.0;
        }

        $rounded = round($amount, 2);
        $cents = (int) round(abs($rounded) * 100) % 100;

        return 'Rp ' . number_format($rounded, $cents !== 0 ? 2 : 0, ',', '.');
    }

    /**
     * Mengganti placeholder template PKP dan menghapus tanda bintang (*) format WhatsApp.
     *
     * @param array<string, mixed> $participant
     */
    public function renderBody(string $template, array $participant): string
    {
        $namaPeserta = (string) ($participant['namaPeserta'] ?? $participant['nama_peserta'] ?? '');
        $noka = (string) ($participant['noka'] ?? '');
        $formattedTagihan = self::formatRupiah($participant['nilaiTagihan'] ?? $participant['nilai_tagihan'] ?? 0);

        $rendered = str_ireplace(
            ['[nama peserta]', '[nomor kartu]', '[jumlah tagihan]', '[tagihan]'],
            [$namaPeserta, $noka, $formattedTagihan, $formattedTagihan],
            $template
        );

        return str_replace('*', '', $rendered);
    }

    /** @param array<string, mixed> $participant */
    public function buildSubject(PkpModule $module, array $participant): string
    {
        $namaPeserta = trim((string) ($participant['namaPeserta'] ?? $participant['nama_peserta'] ?? ''));

        return $module->emailSubjectPrefix() . $namaPeserta;
    }

    /**
     * Mengirim email pengingat ke satu peserta menggunakan SMTP terkonfigurasi.
     *
     * @param array<string, mixed> $participant
     * @return array{recipient: string, subject: string, body: string}
     */
    public function sendParticipantEmail(PkpModule $module, array $participant, string $template): array
    {
        if (!$this->isEnabled()) {
            throw new InvalidArgumentException('Pengiriman email langsung belum diaktifkan (MAIL_ENABLED=false).');
        }

        $recipient = trim((string) ($participant['email'] ?? ''));
        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Alamat email peserta belum tersedia atau tidak valid.');
        }

        if (trim($template) === '') {
            throw new InvalidArgumentException('Template pesan email untuk modul ini masih kosong.');
        }

        $limit = $this->rateLimitPerMinute();
        $recentCount = $this->logs->countRecentEmailsSent(60);
        if ($recentCount >= $limit) {
            throw new RuntimeException(
                sprintf(
                    'Batas pengiriman email (%d email/menit) telah tercapai. Silakan tunggu sebentar sebelum mengirim lagi.',
                    $limit
                ),
                429
            );
        }

        $config = $this->resolveConfig();
        $host = trim((string) ($config['host'] ?? ''));
        $fromAddress = trim((string) ($config['from_address'] ?? ''));
        if ($host === '' || $fromAddress === '' || filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException(
                'Konfigurasi SMTP belum lengkap (MAIL_HOST atau MAIL_FROM_ADDRESS belum valid).',
                500
            );
        }

        $subject = $this->buildSubject($module, $participant);
        $body = $this->renderBody($template, $participant);
        $recipientName = trim((string) ($participant['namaPeserta'] ?? $participant['nama_peserta'] ?? ''));

        $mailer = $this->buildMailer($config, $fromAddress, $recipient, $recipientName, $subject, $body);

        try {
            $sent = $this->senderOverride !== null
                ? ($this->senderOverride)($mailer)
                : $mailer->send();

            if ($sent !== true) {
                throw new RuntimeException('Server SMTP menolak pengiriman email.');
            }
        } catch (PHPMailerException $e) {
            $this->logSmtpError($module, $participant, $config, $e);
            throw new RuntimeException(
                'Gagal mengirim email melalui server SMTP. Silakan periksa konfigurasi atau coba lagi nanti.',
                502
            );
        } catch (Throwable $e) {
            $this->logSmtpError($module, $participant, $config, $e);
            throw new RuntimeException(
                'Gagal mengirim email melalui server SMTP. Silakan periksa konfigurasi atau coba lagi nanti.',
                502
            );
        }

        return [
            'recipient' => $recipient,
            'subject' => $subject,
            'body' => $body,
        ];
    }

    /** @param array<string, mixed> $config */
    private function buildMailer(
        array $config,
        string $fromAddress,
        string $recipient,
        string $recipientName,
        string $subject,
        string $body
    ): PHPMailer {
        $mailer = new PHPMailer(true);
        $mailer->isSMTP();
        $mailer->SMTPDebug = 0;
        $mailer->Timeout = 15;
        $mailer->CharSet = PHPMailer::CHARSET_UTF8;

        $mailer->Host = trim((string) ($config['host'] ?? ''));
        $port = (int) ($config['port'] ?? 587);
        $mailer->Port = $port > 0 ? $port : 587;

        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        if ($username !== '' || $password !== '') {
            $mailer->SMTPAuth = true;
            $mailer->Username = $username;
            $mailer->Password = $password;
        } else {
            $mailer->SMTPAuth = false;
        }

        $encryption = strtolower(trim((string) ($config['encryption'] ?? '')));
        if ($encryption === 'ssl' || $encryption === 'smtps') {
            $mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'tls' || $encryption === 'starttls') {
            $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mailer->SMTPSecure = '';
            $mailer->SMTPAutoTLS = false;
        }

        $fromName = trim((string) ($config['from_name'] ?? 'SIMONEV BPJS Kesehatan'));
        $mailer->setFrom($fromAddress, $fromName !== '' ? $fromName : 'SIMONEV BPJS Kesehatan');
        $mailer->addAddress($recipient, $recipientName);
        $mailer->isHTML(false);
        $mailer->Subject = $subject;
        $mailer->Body = $body;

        return $mailer;
    }

    /**
     * Mencatat detail kegagalan SMTP ke storage/logs/ tanpa membocorkan kredensial.
     *
     * @param array<string, mixed> $participant
     * @param array<string, mixed> $config
     */
    private function logSmtpError(
        PkpModule $module,
        array $participant,
        array $config,
        Throwable $exception
    ): void {
        $password = (string) ($config['password'] ?? '');
        $message = $exception->getMessage();
        if ($password !== '') {
            $message = str_replace($password, '[REDACTED]', $message);
        }

        try {
            Logger::error('Gagal mengirim email PKP via SMTP', [
                'module' => $module->value,
                'participant_id' => $participant['id'] ?? null,
                'smtp_host' => (string) ($config['host'] ?? ''),
                'smtp_port' => (int) ($config['port'] ?? 0),
                'error' => $message,
            ]);
        } catch (Throwable) {
            // Abaikan kegagalan penulisan log agar tidak menimpa respon error utama.
        }
    }

    /** @return array<string, mixed> */
    private function resolveConfig(): array
    {
        if ($this->configOverride !== null) {
            return $this->configOverride;
        }

        $loaded = Config::get('mail', []);

        return is_array($loaded) ? $loaded : [];
    }
}
