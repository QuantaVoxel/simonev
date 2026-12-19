<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Model berkas lampiran faskes penunjang (tabel rk_penunjang_berkas).
 */
final class PenunjangBerkas extends Model
{
    protected string $table = 'rk_penunjang_berkas';

    protected string $primaryKey = 'id';

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM rk_penunjang_berkas WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findPenunjang(int $penunjangId): ?array
    {
        return $this->fetchOne(
            'SELECT id, jenis FROM rk_penunjang WHERE id = :id LIMIT 1',
            ['id' => $penunjangId]
        );
    }

    /**
     * @param array<int, int> $penunjangIds
     * @return array<int, array<string, array<int, array<string, mixed>>>>
     */
    public function listGroupedByItem(array $penunjangIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): int => (int) $v, $penunjangIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($cleanIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $rows = $this->fetchAll(
            "SELECT id, penunjang_id, jenis, item_key, nama_asli, nama_simpan, mime_type, ukuran, uploaded_by, created_at "
            . "FROM rk_penunjang_berkas WHERE penunjang_id IN ($placeholders) ORDER BY created_at DESC, id DESC",
            $cleanIds
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['penunjang_id']][(string) $row['item_key']][] = $row;
        }

        return $map;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByPenunjangId(int $penunjangId): array
    {
        return $this->fetchAll(
            'SELECT id, nama_simpan FROM rk_penunjang_berkas WHERE penunjang_id = :penunjang_id ORDER BY id ASC',
            ['penunjang_id' => $penunjangId]
        );
    }

    /**
     * @param array{
     *     penunjang_id: int,
     *     jenis: string,
     *     item_key: string,
     *     nama_asli: string,
     *     nama_simpan: string,
     *     mime_type: string,
     *     ukuran: int,
     *     uploaded_by: int|null
     * } $data
     */
    public function create(array $data): int
    {
        $this->execute(
            'INSERT INTO rk_penunjang_berkas (penunjang_id, jenis, item_key, nama_asli, nama_simpan, mime_type, ukuran, uploaded_by) '
            . 'VALUES (:penunjang_id, :jenis, :item_key, :nama_asli, :nama_simpan, :mime_type, :ukuran, :uploaded_by)',
            [
                'penunjang_id' => $data['penunjang_id'],
                'jenis' => strtoupper(trim($data['jenis'])),
                'item_key' => $data['item_key'],
                'nama_asli' => $data['nama_asli'],
                'nama_simpan' => $data['nama_simpan'],
                'mime_type' => $data['mime_type'],
                'ukuran' => $data['ukuran'],
                'uploaded_by' => $data['uploaded_by'],
            ]
        );

        return (int) $this->lastInsertId();
    }

    public function deleteById(int $id): int
    {
        return $this->execute('DELETE FROM rk_penunjang_berkas WHERE id = :id', ['id' => $id]);
    }
}
