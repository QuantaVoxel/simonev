<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Enums\PkpModule;
use PDO;

final class MessageTemplate extends Model
{
    protected string $table = 'message_templates';

    protected string $primaryKey = 'module_key';

    /** @return array<string, string> */
    public function allTemplates(): array
    {
        $rows = $this->fetchAll('SELECT module_key, body FROM message_templates');
        $templates = [];

        foreach ($rows as $row) {
            $key = (string) ($row['module_key'] ?? '');
            if ($key !== '') {
                $templates[$key] = (string) ($row['body'] ?? '');
            }
        }

        return $templates;
    }

    /** @return array<string, mixed>|null */
    public function findByModule(PkpModule $module): ?array
    {
        return $this->fetchOne(
            'SELECT module_key AS moduleKey, body, updated_by AS updatedBy, updated_at AS updatedAt '
            . 'FROM message_templates WHERE module_key = :module_key LIMIT 1',
            ['module_key' => $module->value]
        );
    }

    public function saveTemplate(PkpModule $module, string $body, ?int $updatedBy = null): void
    {
        $safeUid = ($updatedBy !== null && $updatedBy > 0) ? $updatedBy : null;

        $stmt = $this->db()->prepare(
            'INSERT INTO message_templates (module_key, body, updated_by) '
            . 'VALUES (:module_key, :body, :updated_by) '
            . 'ON DUPLICATE KEY UPDATE body = VALUES(body), updated_by = VALUES(updated_by)'
        );
        $stmt->bindValue(':module_key', $module->value, PDO::PARAM_STR);
        $stmt->bindValue(':body', $body, PDO::PARAM_STR);
        if ($safeUid === null) {
            $stmt->bindValue(':updated_by', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':updated_by', $safeUid, PDO::PARAM_INT);
        }
        $stmt->execute();
    }

    /** @param array<string, mixed> $defaults */
    public function seedDefaultsIfMissing(array $defaults, ?int $updatedBy = null): void
    {
        $safeUid = ($updatedBy !== null && $updatedBy > 0) ? $updatedBy : null;
        $stmt = $this->db()->prepare(
            'INSERT IGNORE INTO message_templates (module_key, body, updated_by) '
            . 'VALUES (:module_key, :body, :updated_by)'
        );

        foreach (PkpModule::cases() as $module) {
            if (!isset($defaults[$module->value]) || !is_string($defaults[$module->value])) {
                continue;
            }
            $stmt->bindValue(':module_key', $module->value, PDO::PARAM_STR);
            $stmt->bindValue(':body', $defaults[$module->value], PDO::PARAM_STR);
            if ($safeUid === null) {
                $stmt->bindValue(':updated_by', null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue(':updated_by', $safeUid, PDO::PARAM_INT);
            }
            $stmt->execute();
        }
    }
}
