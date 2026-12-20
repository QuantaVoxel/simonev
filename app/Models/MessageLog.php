<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Enums\PkpModule;
use PDO;

final class MessageLog extends Model
{
    protected string $table = 'message_log';

    protected string $primaryKey = 'id';

    public function record(
        int $participantId,
        PkpModule $module,
        string $channel,
        ?int $officerId = null,
        ?int $sentBy = null
    ): int {
        $safeOfficerId = ($officerId !== null && $officerId > 0) ? $officerId : null;
        $safeSentBy = ($sentBy !== null && $sentBy > 0) ? $sentBy : null;

        $stmt = $this->db()->prepare(
            'INSERT INTO message_log (participant_id, module_key, channel, officer_id, sent_by) '
            . 'VALUES (:participant_id, :module_key, :channel, :officer_id, :sent_by)'
        );
        $stmt->bindValue(':participant_id', $participantId, PDO::PARAM_INT);
        $stmt->bindValue(':module_key', $module->value, PDO::PARAM_STR);
        $stmt->bindValue(':channel', $channel, PDO::PARAM_STR);

        if ($safeOfficerId === null) {
            $stmt->bindValue(':officer_id', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':officer_id', $safeOfficerId, PDO::PARAM_INT);
        }

        if ($safeSentBy === null) {
            $stmt->bindValue(':sent_by', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':sent_by', $safeSentBy, PDO::PARAM_INT);
        }

        $stmt->execute();

        return (int) $this->lastInsertId();
    }

    /** @return array<int, array<string, mixed>> */
    public function findByParticipant(int $participantId): array
    {
        return $this->fetchAll(
            'SELECT l.id, l.participant_id AS participantId, l.module_key AS moduleKey, '
            . 'l.channel, l.officer_id AS officerId, l.sent_by AS sentBy, l.created_at AS createdAt, '
            . 'o.nama AS officerNama '
            . 'FROM message_log l '
            . 'LEFT JOIN officers o ON o.id = l.officer_id '
            . 'WHERE l.participant_id = :participant_id '
            . 'ORDER BY l.id DESC',
            ['participant_id' => $participantId]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function recentByModule(PkpModule $module, int $limit = 50): array
    {
        $safeLimit = max(1, min(200, $limit));
        $stmt = $this->db()->prepare(
            'SELECT l.id, l.participant_id AS participantId, l.module_key AS moduleKey, '
            . 'l.channel, l.officer_id AS officerId, l.sent_by AS sentBy, l.created_at AS createdAt, '
            . 'p.nama_peserta AS namaPeserta, o.nama AS officerNama '
            . 'FROM message_log l '
            . 'INNER JOIN participants p ON p.id = l.participant_id '
            . 'LEFT JOIN officers o ON o.id = l.officer_id '
            . 'WHERE l.module_key = :module_key '
            . 'ORDER BY l.id DESC LIMIT :limit'
        );
        $stmt->bindValue(':module_key', $module->value, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Menghitung jumlah pengiriman email dalam rentang detik terakhir untuk pembatasan laju (rate limit).
     */
    public function countRecentEmailsSent(int $windowSeconds = 60): int
    {
        $safeWindow = max(1, min(3600, $windowSeconds));
        $stmt = $this->db()->prepare(
            'SELECT COUNT(*) FROM message_log '
            . "WHERE channel = 'email' AND created_at >= DATE_SUB(NOW(), INTERVAL :window SECOND)"
        );
        $stmt->bindValue(':window', $safeWindow, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }
}
