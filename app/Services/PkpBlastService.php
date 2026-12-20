<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Enums\PkpModule;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Models\Officer;
use App\Models\Participant;
use App\Models\PkpRekapBu;
use InvalidArgumentException;
use PDO;
use RuntimeException;

final class PkpBlastService
{
    private readonly Participant $participants;
    private readonly Officer $officers;
    private readonly PkpRekapBu $rekapBu;
    private readonly MessageLog $logs;
    private readonly MessageTemplate $templates;
    private readonly PkpMailService $mailService;

    public function __construct(
        ?Participant $participants = null,
        ?Officer $officers = null,
        ?PkpRekapBu $rekapBu = null,
        ?MessageLog $logs = null,
        ?MessageTemplate $templates = null,
        ?PkpMailService $mailService = null,
    ) {
        $this->participants = $participants ?? new Participant();
        $this->officers = $officers ?? new Officer();
        $this->rekapBu = $rekapBu ?? new PkpRekapBu();
        $this->logs = $logs ?? new MessageLog();
        $this->templates = $templates ?? new MessageTemplate();
        $this->mailService = $mailService ?? new PkpMailService(null, $this->logs);
    }

    /**
     * Menandai peserta sebagai Terkirim, mencatat message_log, dan menginkremen m1 pada pkp_rekap_bu
     * untuk periode (tahun, bulan) aktif dalam satu transaksi PDO atomik.
     *
     * @return array{
     *     id: int,
     *     module: string,
     *     channel: string,
     *     statusPesan: string,
     *     logId: int,
     *     officerId: int|null,
     *     tahun: int,
     *     bulan: int
     * }
     */
    public function markSent(
        PkpModule $module,
        int $participantId,
        string $channel,
        ?int $officerId,
        ?int $sentBy,
        int $tahun,
        int $bulan
    ): array {
        if ($participantId <= 0) {
            throw new InvalidArgumentException('ID peserta tidak valid.');
        }

        $normalizedChannel = strtolower(trim($channel));
        if (!in_array($normalizedChannel, ['whatsapp', 'email'], true)) {
            throw new InvalidArgumentException('Kanal pengiriman harus whatsapp atau email.');
        }

        if ($tahun < 2020 || $tahun > 2100 || $bulan < 1 || $bulan > 12) {
            throw new InvalidArgumentException('Periode tahun atau bulan tidak valid.');
        }

        $resolvedOfficerId = ($officerId !== null && $officerId > 0) ? $officerId : null;
        $resolvedSentBy = ($sentBy !== null && $sentBy > 0) ? $sentBy : null;

        return Database::transaction(function (PDO $_pdo) use (
            $module,
            $participantId,
            $normalizedChannel,
            $resolvedOfficerId,
            $resolvedSentBy,
            $tahun,
            $bulan
        ): array {
            $marked = $this->participants->markSent($participantId, $module);
            if (!$marked) {
                throw new RuntimeException('Data peserta tidak ditemukan.', 404);
            }

            if ($resolvedOfficerId !== null) {
                $officer = $this->officers->findById($resolvedOfficerId);
                if ($officer === null) {
                    throw new InvalidArgumentException('Petugas tidak ditemukan.');
                }
            }

            $logId = $this->logs->record(
                $participantId,
                $module,
                $normalizedChannel,
                $resolvedOfficerId,
                $resolvedSentBy
            );

            if ($resolvedOfficerId !== null) {
                $this->rekapBu->incrementM1($resolvedOfficerId, $tahun, $bulan);
            }

            return [
                'id' => $participantId,
                'module' => $module->value,
                'channel' => $normalizedChannel,
                'statusPesan' => 'Terkirim',
                'logId' => $logId,
                'officerId' => $resolvedOfficerId,
                'tahun' => $tahun,
                'bulan' => $bulan,
            ];
        });
    }

    /**
     * Mengirim email pengingat langsung via SMTP lalu menandai peserta Terkirim secara atomik.
     *
     * @return array{
     *     id: int,
     *     module: string,
     *     channel: string,
     *     statusPesan: string,
     *     logId: int,
     *     officerId: int|null,
     *     tahun: int,
     *     bulan: int,
     *     recipientEmail: string,
     *     subject: string
     * }
     */
    public function sendEmail(
        PkpModule $module,
        int $participantId,
        ?int $officerId,
        ?int $sentBy,
        int $tahun,
        int $bulan,
        ?string $templateOverride = null
    ): array {
        if ($participantId <= 0) {
            throw new InvalidArgumentException('ID peserta tidak valid.');
        }

        if ($tahun < 2020 || $tahun > 2100 || $bulan < 1 || $bulan > 12) {
            throw new InvalidArgumentException('Periode tahun atau bulan tidak valid.');
        }

        $participant = $this->participants->findByIdAndModule($participantId, $module);
        if ($participant === null) {
            throw new RuntimeException('Data peserta tidak ditemukan.', 404);
        }

        $templateBody = ($templateOverride !== null && trim($templateOverride) !== '')
            ? $templateOverride
            : (string) (($this->templates->findByModule($module)['body'] ?? ''));

        if (trim($templateBody) === '') {
            throw new InvalidArgumentException('Template pesan email untuk modul ini belum tersedia.');
        }

        $mailResult = $this->mailService->sendParticipantEmail($module, $participant, $templateBody);
        $markResult = $this->markSent($module, $participantId, 'email', $officerId, $sentBy, $tahun, $bulan);

        return $markResult + [
            'recipientEmail' => $mailResult['recipient'],
            'subject' => $mailResult['subject'],
        ];
    }
}
