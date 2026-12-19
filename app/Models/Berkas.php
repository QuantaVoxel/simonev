<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Model berkas lampiran per butir dokumen FKTP & FKRTL (tabel rk_berkas).
 */
final class Berkas extends Model
{
    protected string $table = 'rk_berkas';

    protected string $primaryKey = 'id';

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM rk_berkas WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    public function faskesExistsWithJenis(int $faskesId, string $jenis): bool
    {
        $row = $this->fetchOne(
            'SELECT id FROM rk_faskes WHERE id = :id AND jenis = :jenis LIMIT 1',
            [
                'id' => $faskesId,
                'jenis' => strtoupper(trim($jenis)),
            ]
        );

        return $row !== null;
    }

    public function validItemExists(int $itemId, string $jenis): bool
    {
        $norm = strtoupper(trim($jenis));
        if ($norm === 'FKRTL') {
            $sql = "SELECT id FROM rk_fkrtl_item WHERE id = :id AND tipe = 'INPUT' LIMIT 1";
        } elseif ($norm === 'FKTP') {
            $sql = "SELECT id FROM rk_item WHERE id = :id AND kelompok = 'DOKUMEN' LIMIT 1";
        } else {
            return false;
        }

        return $this->fetchOne($sql, ['id' => $itemId]) !== null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByFaskes(int $faskesId, string $jenis): array
    {
        return $this->fetchAll(
            'SELECT id, faskes_id, jenis, item_id, nama_asli, nama_file, mime_type, ukuran, diunggah_oleh, diunggah_pada '
            . 'FROM rk_berkas WHERE faskes_id = :faskes_id AND jenis = :jenis ORDER BY id ASC',
            [
                'faskes_id' => $faskesId,
                'jenis' => strtoupper(trim($jenis)),
            ]
        );
    }

    /**
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function listGroupedByItem(int $faskesId, string $jenis): array
    {
        $grouped = [];
        foreach ($this->listByFaskes($faskesId, $jenis) as $row) {
            $grouped[(int) $row['item_id']][] = $row;
        }

        return $grouped;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByFaskesId(int $faskesId): array
    {
        return $this->fetchAll(
            'SELECT id, nama_file FROM rk_berkas WHERE faskes_id = :faskes_id ORDER BY id ASC',
            ['faskes_id' => $faskesId]
        );
    }

    /**
     * @param array{
     *     faskes_id: int,
     *     jenis: string,
     *     item_id: int,
     *     nama_asli: string,
     *     nama_file: string,
     *     mime_type: string,
     *     ukuran: int,
     *     diunggah_oleh: int|null
     * } $data
     */
    public function create(array $data): int
    {
        $this->execute(
            'INSERT INTO rk_berkas (faskes_id, jenis, item_id, nama_asli, nama_file, mime_type, ukuran, diunggah_oleh) '
            . 'VALUES (:faskes_id, :jenis, :item_id, :nama_asli, :nama_file, :mime_type, :ukuran, :diunggah_oleh)',
            [
                'faskes_id' => $data['faskes_id'],
                'jenis' => strtoupper(trim($data['jenis'])),
                'item_id' => $data['item_id'],
                'nama_asli' => $data['nama_asli'],
                'nama_file' => $data['nama_file'],
                'mime_type' => $data['mime_type'],
                'ukuran' => $data['ukuran'],
                'diunggah_oleh' => $data['diunggah_oleh'],
            ]
        );

        return (int) $this->lastInsertId();
    }

    public function deleteById(int $id): int
    {
        return $this->execute('DELETE FROM rk_berkas WHERE id = :id', ['id' => $id]);
    }
}
