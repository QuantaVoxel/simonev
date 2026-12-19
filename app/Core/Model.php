<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

abstract class Model
{
    protected string $table = '';

    protected string $primaryKey = 'id';

    protected function db(): PDO
    {
        return Database::connection();
    }

    /** @return array<string, mixed>|null */
    public function find(int|string $id): ?array
    {
        $sql = sprintf('SELECT * FROM `%s` WHERE `%s` = :id LIMIT 1', $this->table, $this->primaryKey);
        return $this->fetchOne($sql, ['id' => $id]);
    }

    /** @return array<int, array<string, mixed>> */
    public function all(string $orderBy = ''): array
    {
        $sql = sprintf('SELECT * FROM `%s`', $this->table);
        if ($orderBy !== '') {
            $sql .= ' ORDER BY ' . $orderBy;
        }

        return $this->fetchAll($sql);
    }

    /** @param array<int|string, mixed> $params */
    protected function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    protected function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    protected function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    /** @param array<int|string, mixed> $params */
    protected function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    protected function lastInsertId(): string
    {
        return $this->db()->lastInsertId();
    }
}
