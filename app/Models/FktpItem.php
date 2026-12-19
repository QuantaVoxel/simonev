<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use App\Services\YanfaskesKelengkapanService;
use PDO;

/**
 * Model master butir FKTP (rk_item) dan isian per faskes (rk_faskes_item).
 */
final class FktpItem extends Model
{
    /** @var array<int, string> */
    public const KELOMPOK_ADA = ['ALAT', 'OBAT', 'KOMITMEN'];

    protected string $table = 'rk_item';

    protected string $primaryKey = 'id';

    /**
     * Mengembalikan seluruh butir FKTP beserta nilai yang sudah diisi untuk faskes tertentu,
     * dikelompokkan berdasarkan kelompok (DOKUMEN, USG, ALAT, OBAT, KOMITMEN).
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function listGroupedForFaskes(int $faskesId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT i.id, i.kolom_no, i.kelompok, i.nama, i.wajib, fi.nilai '
            . 'FROM rk_item i '
            . 'LEFT JOIN rk_faskes_item fi ON fi.item_id = i.id AND fi.faskes_id = :faskes_id '
            . 'ORDER BY i.kolom_no ASC'
        );
        $stmt->execute(['faskes_id' => $faskesId]);

        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $kelompok = (string) $row['kelompok'];
            $row['id'] = (int) $row['id'];
            $row['kolom_no'] = (int) $row['kolom_no'];
            $row['wajib'] = (int) ($row['wajib'] ?? 1);
            $row['nama_bersih'] = YanfaskesKelengkapanService::cleanLabel((string) ($row['nama'] ?? ''));
            $row['input_type'] = $this->resolveInputType($row);
            $row['nilai'] = (string) ($row['nilai'] ?? '');
            $grouped[$kelompok][] = $row;
        }

        return $grouped;
    }

    /**
     * Menentukan tipe kontrol input butir FKTP ('ada', 'pilih', atau 'teks').
     *
     * @param array<string, mixed> $item
     */
    public function resolveInputType(array $item): string
    {
        $kelompok = (string) ($item['kelompok'] ?? '');
        if (in_array($kelompok, self::KELOMPOK_ADA, true)) {
            return 'ada';
        }

        $nama = trim((string) ($item['nama'] ?? ''));
        if (
            in_array($kelompok, ['DOKUMEN', 'USG'], true)
            && preg_match('/^(tim|layanan tambahan|belum diisi)\b|^jumlah|tanggal|masa berlaku|jadwal/iu', $nama) !== 1
        ) {
            return 'pilih';
        }

        return 'teks';
    }

    /**
     * @return array<int, string> Map [item_id => kelompok]
     */
    public function validItemGroups(): array
    {
        $rows = $this->fetchAll('SELECT id, kelompok FROM rk_item');
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['id']] = (string) $row['kelompok'];
        }

        return $map;
    }

    /**
     * Menyimpan seluruh isian butir FKTP dalam satu transaksi atomik.
     *
     * @param array<int|string, mixed> $submittedItems
     * @param array<int|string, mixed> $submittedLain
     */
    public function syncForFaskes(int $faskesId, array $submittedItems, array $submittedLain = []): void
    {
        $validGroups = $this->validItemGroups();

        Database::transaction(static function (PDO $pdo) use ($faskesId, $validGroups, $submittedItems, $submittedLain): void {
            $del = $pdo->prepare('DELETE FROM rk_faskes_item WHERE faskes_id = :faskes_id AND item_id = :item_id');
            $ups = $pdo->prepare(
                'INSERT INTO rk_faskes_item (faskes_id, item_id, nilai) '
                . 'VALUES (:faskes_id, :item_id, :nilai) '
                . 'ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
            );

            foreach ($submittedItems as $rawId => $rawVal) {
                $itemId = (int) $rawId;
                if (!isset($validGroups[$itemId])) {
                    continue;
                }

                $val = trim(mb_substr((string) $rawVal, 0, 255));
                if ($val === '__lain') {
                    $val = trim(mb_substr((string) ($submittedLain[$rawId] ?? $submittedLain[$itemId] ?? ''), 0, 255));
                }

                if (in_array($validGroups[$itemId], self::KELOMPOK_ADA, true)) {
                    $upper = strtoupper($val);
                    $val = in_array($upper, ['ADA', 'TIDAK'], true) ? $upper : '';
                }

                if ($val === '') {
                    $del->execute([
                        'faskes_id' => $faskesId,
                        'item_id' => $itemId,
                    ]);
                } else {
                    $ups->execute([
                        'faskes_id' => $faskesId,
                        'item_id' => $itemId,
                        'nilai' => $val,
                    ]);
                }
            }
        });
    }
}
