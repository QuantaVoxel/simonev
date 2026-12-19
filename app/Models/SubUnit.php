<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use InvalidArgumentException;
use PDO;

/**
 * Model pengelola tabel master_sub_unit (100% PDO prepared statement).
 */
final class SubUnit extends Model
{
    public const MAX_PER_BU = 50;

    protected string $table = 'master_sub_unit';

    protected string $primaryKey = 'id_sub';

    /**
     * Mengambil daftar sub unit milik satu Badan Usaha terurut berdasarkan id_sub.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByBuId(int $idBu): array
    {
        if ($idBu <= 0) {
            return [];
        }

        return $this->fetchAll(
            'SELECT id_sub, id_bu, nama_sub_unit, kabupaten_kota, alamat, created_at, updated_at '
            . 'FROM master_sub_unit WHERE id_bu = :id_bu ORDER BY id_sub ASC',
            ['id_bu' => $idBu]
        );
    }

    /**
     * Mengambil daftar sub unit untuk sekumpulan id_bu sekaligus untuk mencegah kueri N+1.
     *
     * @param array<int, int> $buIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function findGroupedByBuIds(array $buIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $buIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($cleanIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
        $sql = 'SELECT id_sub, id_bu, nama_sub_unit, kabupaten_kota, alamat '
            . 'FROM master_sub_unit '
            . 'WHERE id_bu IN (' . $placeholders . ') '
            . 'ORDER BY nama_sub_unit ASC, id_sub ASC';

        $stmt = $this->db()->prepare($sql);
        foreach ($cleanIds as $idx => $id) {
            $stmt->bindValue($idx + 1, $id, PDO::PARAM_INT);
        }
        $stmt->execute();

        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $buId = (int) ($row['id_bu'] ?? 0);
            if ($buId > 0) {
                $grouped[$buId][] = $row;
            }
        }

        return $grouped;
    }

    public function countByBuId(int $idBu): int
    {
        if ($idBu <= 0) {
            return 0;
        }

        $stmt = $this->db()->prepare('SELECT COUNT(*) FROM master_sub_unit WHERE id_bu = :id_bu');
        $stmt->bindValue(':id_bu', $idBu, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Mengganti seluruh sub unit milik satu Badan Usaha dalam transaksi atomik.
     *
     * @param array<int, array{nama_sub_unit: string, kabupaten_kota?: ?string, alamat?: ?string}> $subUnits
     */
    public function replaceForBu(int $idBu, array $subUnits): void
    {
        Database::transaction(function (PDO $pdo) use ($idBu, $subUnits): void {
            $this->replaceForBuWithPdo($pdo, $idBu, $subUnits);
        });
    }

    /**
     * Mengganti seluruh sub unit milik satu Badan Usaha memakai koneksi PDO transaksi aktif.
     *
     * @param array<int, array{nama_sub_unit: string, kabupaten_kota?: ?string, alamat?: ?string}> $subUnits
     */
    public function replaceForBuWithPdo(PDO $pdo, int $idBu, array $subUnits): void
    {
        if ($idBu <= 0) {
            throw new InvalidArgumentException('ID Badan Usaha tidak valid.');
        }

        if (count($subUnits) > self::MAX_PER_BU) {
            throw new InvalidArgumentException('Sub unit maksimal ' . self::MAX_PER_BU . ' baris per Badan Usaha.');
        }

        $del = $pdo->prepare('DELETE FROM master_sub_unit WHERE id_bu = :id_bu');
        $del->bindValue(':id_bu', $idBu, PDO::PARAM_INT);
        $del->execute();

        if ($subUnits === []) {
            return;
        }

        $ins = $pdo->prepare(
            'INSERT INTO master_sub_unit (id_bu, nama_sub_unit, kabupaten_kota, alamat) '
            . 'VALUES (:id_bu, :nama_sub_unit, NULLIF(:kabupaten_kota, \'\'), NULLIF(:alamat, \'\'))'
        );

        foreach ($subUnits as $index => $row) {
            $nama = trim((string) ($row['nama_sub_unit'] ?? ''));
            $kab = trim((string) ($row['kabupaten_kota'] ?? ''));
            $alamat = trim((string) ($row['alamat'] ?? ''));

            if ($nama === '') {
                throw new InvalidArgumentException('Sub unit baris ' . ($index + 1) . ': nama sub unit wajib diisi.');
            }

            $ins->bindValue(':id_bu', $idBu, PDO::PARAM_INT);
            $ins->bindValue(':nama_sub_unit', mb_substr($nama, 0, 150), PDO::PARAM_STR);
            $ins->bindValue(':kabupaten_kota', mb_substr($kab, 0, 100), PDO::PARAM_STR);
            $ins->bindValue(':alamat', $alamat, PDO::PARAM_STR);
            $ins->execute();
        }
    }
}
