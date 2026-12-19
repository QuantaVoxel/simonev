<?php

declare(strict_types=1);

namespace Database;

use PDO;

/**
 * Kelas dasar opsional untuk membantu penulisan migrasi yang rapi dan aman
 * bagi programmer pemula maupun lanjutan.
 */
abstract class AbstractMigration implements MigrationInterface
{
    protected function exec(PDO $pdo, string $sql): void
    {
        $pdo->exec($sql);
    }

    protected function dropTableIfExists(PDO $pdo, string $table): void
    {
        $safeTable = $this->sanitizeIdentifier($table);
        $pdo->exec(sprintf('DROP TABLE IF EXISTS `%s`', $safeTable));
    }

    protected function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
        );
        $stmt->execute(['table' => $table]);

        return (int) $stmt->fetchColumn() > 0;
    }

    protected function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
        );
        $stmt->execute([
            'table' => $table,
            'column' => $column,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    protected function indexExists(PDO $pdo, string $table, string $indexName): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :indexName'
        );
        $stmt->execute([
            'table' => $table,
            'indexName' => $indexName,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    protected function sanitizeIdentifier(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
            throw new \InvalidArgumentException(sprintf('Nama identifier SQL tidak valid: %s', $identifier));
        }

        return $identifier;
    }
}
