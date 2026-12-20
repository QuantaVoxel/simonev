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

    /** @var array<int, string> */
    public const KELOMPOK_ORDER = ['DOKUMEN', 'USG', 'ALAT', 'OBAT', 'KOMITMEN'];

    protected string $table = 'rk_item';

    protected string $primaryKey = 'id';

    /**
     * Mengembalikan daftar master butir FKTP (rk_item) dengan filter opsional,
     * terurut menurut kolom_no ASC.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listMasterItems(string $kelompok = '', string $search = '', string $wajibFilter = ''): array
    {
        $where = [];
        $params = [];

        $kelompokNorm = strtoupper(trim($kelompok));
        if (in_array($kelompokNorm, self::KELOMPOK_ORDER, true)) {
            $where[] = 'kelompok = :kelompok';
            $params['kelompok'] = $kelompokNorm;
        }

        $wajibNorm = trim($wajibFilter);
        if ($wajibNorm === '1' || $wajibNorm === '0') {
            $where[] = 'wajib = :wajib';
            $params['wajib'] = (int) $wajibNorm;
        }

        $searchNorm = trim($search);
        if ($searchNorm !== '') {
            $where[] = '(nama LIKE :q_nama OR COALESCE(header_asli, \'\') LIKE :q_header OR CAST(kolom_no AS CHAR) LIKE :q_kolom)';
            $like = '%' . $searchNorm . '%';
            $params['q_nama'] = $like;
            $params['q_header'] = $like;
            $params['q_kolom'] = $like;
        }

        $sql = 'SELECT id, kolom_no, kelompok, nama, header_asli, wajib FROM rk_item';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY kolom_no ASC';

        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);

        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $kelompokVal = (string) ($row['kelompok'] ?? '');
            $namaVal = (string) ($row['nama'] ?? '');
            $rows[] = [
                'id' => (int) $row['id'],
                'kolom_no' => (int) $row['kolom_no'],
                'kelompok' => $kelompokVal,
                'nama' => $namaVal,
                'nama_bersih' => YanfaskesKelengkapanService::cleanLabel($namaVal),
                'header_asli' => (string) ($row['header_asli'] ?? ''),
                'wajib' => (int) ($row['wajib'] ?? 1),
                'eligible_syarat' => YanfaskesKelengkapanService::isFktpRequirementEligible($kelompokVal, $namaVal),
            ];
        }

        return $rows;
    }

    /**
     * Mengambil satu baris master butir FKTP berdasarkan ID.
     *
     * @return array<string, mixed>|null
     */
    public function findMasterItem(int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT id, kolom_no, kelompok, nama, header_asli, wajib FROM rk_item WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
        if ($row === null) {
            return null;
        }

        $kelompokVal = (string) ($row['kelompok'] ?? '');
        $namaVal = (string) ($row['nama'] ?? '');

        return [
            'id' => (int) $row['id'],
            'kolom_no' => (int) $row['kolom_no'],
            'kelompok' => $kelompokVal,
            'nama' => $namaVal,
            'nama_bersih' => YanfaskesKelengkapanService::cleanLabel($namaVal),
            'header_asli' => (string) ($row['header_asli'] ?? ''),
            'wajib' => (int) ($row['wajib'] ?? 1),
            'eligible_syarat' => YanfaskesKelengkapanService::isFktpRequirementEligible($kelompokVal, $namaVal),
        ];
    }

    /**
     * Ringkasan jumlah master butir FKTP secara keseluruhan dan per kelompok.
     *
     * @return array{
     *   total: int,
     *   wajib: int,
     *   opsional: int,
     *   per_kelompok: array<string, array{total: int, wajib: int, opsional: int}>
     * }
     */
    public function masterSummaryCounts(): array
    {
        $rows = $this->fetchAll(
            'SELECT kelompok, COUNT(*) AS total, SUM(CASE WHEN wajib = 1 THEN 1 ELSE 0 END) AS wajib_cnt '
            . 'FROM rk_item GROUP BY kelompok'
        );

        $perKelompok = [];
        foreach (self::KELOMPOK_ORDER as $kel) {
            $perKelompok[$kel] = ['total' => 0, 'wajib' => 0, 'opsional' => 0];
        }

        $total = 0;
        $wajib = 0;
        foreach ($rows as $row) {
            $kel = (string) ($row['kelompok'] ?? '');
            $t = (int) ($row['total'] ?? 0);
            $w = (int) ($row['wajib_cnt'] ?? 0);
            $o = max(0, $t - $w);

            $perKelompok[$kel] = ['total' => $t, 'wajib' => $w, 'opsional' => $o];
            $total += $t;
            $wajib += $w;
        }

        return [
            'total' => $total,
            'wajib' => $wajib,
            'opsional' => max(0, $total - $wajib),
            'per_kelompok' => $perKelompok,
        ];
    }

    /**
     * Mengubah status wajib (1/0) satu butir rk_item.
     */
    public function setWajib(int $id, bool $wajib): bool
    {
        $stmt = $this->db()->prepare('UPDATE rk_item SET wajib = :wajib WHERE id = :id');
        return $stmt->execute([
            'wajib' => $wajib ? 1 : 0,
            'id' => $id,
        ]);
    }

    /**
     * Memperbarui label tampilan (nama) satu butir rk_item tanpa mengubah kolom_no atau header_asli.
     */
    public function updateLabel(int $id, string $nama): bool
    {
        $stmt = $this->db()->prepare('UPDATE rk_item SET nama = :nama WHERE id = :id');
        return $stmt->execute([
            'nama' => mb_substr(trim($nama), 0, 255),
            'id' => $id,
        ]);
    }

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
