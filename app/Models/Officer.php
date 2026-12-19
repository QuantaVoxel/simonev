<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Officer extends Model
{
    protected string $table = 'officers';

    protected string $primaryKey = 'id';

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT id, nama, jabatan, target, sort_order AS sortOrder, aktif '
            . 'FROM officers WHERE id = :id LIMIT 1',
            ['id' => $id]
        );

        return $row !== null ? $this->formatRow($row) : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function allActive(): array
    {
        $rows = $this->fetchAll(
            'SELECT id, nama, jabatan, target, sort_order AS sortOrder, aktif '
            . 'FROM officers WHERE aktif = 1 ORDER BY sort_order ASC, id ASC'
        );

        return array_map([$this, 'formatRow'], $rows);
    }

    public function updateTarget(int $id, string $target): bool
    {
        if ($this->findById($id) === null) {
            return false;
        }

        $this->execute(
            'UPDATE officers SET target = :target WHERE id = :id',
            [
                'target' => mb_substr(trim($target), 0, 60, 'UTF-8'),
                'id' => $id,
            ]
        );

        return true;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatRow(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'nama' => (string) ($row['nama'] ?? ''),
            'jabatan' => (string) ($row['jabatan'] ?? ''),
            'target' => (string) ($row['target'] ?? ''),
            'sortOrder' => (int) ($row['sortOrder'] ?? 0),
            'aktif' => (int) ($row['aktif'] ?? 1),
        ];
    }
}
