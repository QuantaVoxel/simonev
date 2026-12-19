<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use App\Services\YanfaskesKelengkapanService;
use PDO;

/**
 * Model master butir checklist FKRTL (rk_fkrtl_item), nilai (rk_fkrtl_nilai),
 * dan layanan tambahan aktif B-E (rk_fkrtl_layanan).
 */
final class FkrtlItem extends Model
{
    /** @var array<int, string> */
    public const EXTRA_SERVICES = ['B', 'C', 'D', 'E'];

    protected string $table = 'rk_fkrtl_item';

    protected string $primaryKey = 'id';

    /**
     * Jumlah butir bertipe INPUT per bagian (A..E).
     *
     * @return array<string, int>
     */
    public function countInputByBagian(): array
    {
        $rows = $this->fetchAll(
            "SELECT bagian, COUNT(*) AS jml FROM rk_fkrtl_item WHERE tipe = 'INPUT' GROUP BY bagian"
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['bagian']] = (int) $row['jml'];
        }

        return $map;
    }

    /**
     * Mengembalikan seluruh baris checklist FKRTL (INPUT/JUDUL/CATATAN) dikelompokkan per bagian (A..E).
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function listGroupedForFaskes(int $faskesId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT i.id, i.urut, i.bagian, i.sub, i.grup, i.nomor, i.level, i.tipe, i.teks, n.nilai '
            . 'FROM rk_fkrtl_item i '
            . 'LEFT JOIN rk_fkrtl_nilai n ON n.item_id = i.id AND n.faskes_id = :faskes_id '
            . 'ORDER BY i.urut ASC'
        );
        $stmt->execute(['faskes_id' => $faskesId]);

        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $bagian = (string) $row['bagian'];
            $row['id'] = (int) $row['id'];
            $row['urut'] = (int) $row['urut'];
            $row['level'] = (int) $row['level'];
            $row['nilai'] = (string) ($row['nilai'] ?? '');
            $row['teks_bersih'] = YanfaskesKelengkapanService::cleanLabel((string) ($row['teks'] ?? ''));
            $row['nomor_tampil'] = $this->formatNomorBook1($row);
            $grouped[$bagian][] = $row;
        }

        return $grouped;
    }

    /**
     * Daftar bagian yang aktif untuk 1 FKRTL (Bagian A selalu aktif).
     *
     * @return array<string, bool>
     */
    public function activeServicesMap(int $faskesId): array
    {
        $rows = $this->fetchAll(
            'SELECT bagian FROM rk_fkrtl_layanan WHERE faskes_id = :faskes_id',
            ['faskes_id' => $faskesId]
        );

        $map = ['A' => true];
        foreach ($rows as $row) {
            $b = (string) $row['bagian'];
            if (in_array($b, self::EXTRA_SERVICES, true)) {
                $map[$b] = true;
            }
        }

        return $map;
    }

    /**
     * Agregasi jumlah ADA, TIDAK, dan layanan aktif B-E untuk sekumpulan ID FKRTL (dipakai di Daftar FKRTL).
     *
     * @param array<int, int> $faskesIds
     * @return array{
     *     ada: array<int, array<string, int>>,
     *     tidak: array<int, array<string, int>>,
     *     layanan: array<int, array<string, bool>>
     * }
     */
    public function statsForFaskesIds(array $faskesIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): int => (int) $v, $faskesIds),
            static fn (int $id): bool => $id > 0
        )));

        $ada = [];
        $tidak = [];
        $layanan = [];
        if ($cleanIds === []) {
            return ['ada' => $ada, 'tidak' => $tidak, 'layanan' => $layanan];
        }

        $ph = implode(',', array_fill(0, count($cleanIds), '?'));

        $nilaiStmt = $this->db()->prepare(
            "SELECT n.faskes_id, i.bagian, "
            . "SUM(CASE WHEN n.nilai = 'ADA' THEN 1 ELSE 0 END) AS a, "
            . "SUM(CASE WHEN n.nilai = 'TIDAK' THEN 1 ELSE 0 END) AS t "
            . "FROM rk_fkrtl_nilai n "
            . "INNER JOIN rk_fkrtl_item i ON i.id = n.item_id AND i.tipe = 'INPUT' "
            . "WHERE n.faskes_id IN ($ph) "
            . "GROUP BY n.faskes_id, i.bagian"
        );
        $nilaiStmt->execute($cleanIds);
        foreach ($nilaiStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $fid = (int) $r['faskes_id'];
            $b = (string) $r['bagian'];
            $ada[$fid][$b] = (int) ($r['a'] ?? 0);
            $tidak[$fid][$b] = (int) ($r['t'] ?? 0);
        }

        $layStmt = $this->db()->prepare(
            "SELECT faskes_id, bagian FROM rk_fkrtl_layanan WHERE faskes_id IN ($ph)"
        );
        $layStmt->execute($cleanIds);
        foreach ($layStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $layanan[(int) $r['faskes_id']][(string) $r['bagian']] = true;
        }

        return ['ada' => $ada, 'tidak' => $tidak, 'layanan' => $layanan];
    }

    /**
     * Top 10 butir FKRTL yang paling sering bernilai 'TIDAK' sesuai filter daftar.
     *
     * @param array{q?: string, kab?: string, tipe?: string, status?: string} $filters
     * @return array<int, array{bagian: string, nomor: string, teks: string, n: int}>
     */
    public function topMissingForList(int $tahun, array $filters = [], int $limit = 10): array
    {
        $safeLimit = max(1, min(50, $limit));
        $where = ["f.jenis = 'FKRTL'", 'f.tahun = ?', "n.nilai = 'TIDAK'", "(i.bagian = 'A' OR l.bagian IS NOT NULL)"];
        $params = [$tahun];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(f.nama LIKE ? OR f.kode LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $kab = trim((string) ($filters['kab'] ?? ''));
        if ($kab !== '') {
            $where[] = 'f.kab_kota = ?';
            $params[] = $kab;
        }

        $tipe = trim((string) ($filters['tipe'] ?? ''));
        if ($tipe !== '') {
            $where[] = 'f.tipe = ?';
            $params[] = $tipe;
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if (in_array($status, ['LENGKAP', 'TIDAK LENGKAP', 'BELUM'], true)) {
            $where[] = 'f.status_berkas = ?';
            $params[] = $status;
        }

        $sql = 'SELECT i.bagian, i.nomor, i.teks, COUNT(*) AS n '
            . 'FROM rk_fkrtl_nilai n '
            . "INNER JOIN rk_fkrtl_item i ON i.id = n.item_id AND i.tipe = 'INPUT' "
            . 'INNER JOIN rk_faskes f ON f.id = n.faskes_id '
            . 'LEFT JOIN rk_fkrtl_layanan l ON l.faskes_id = f.id AND l.bagian = i.bagian '
            . 'WHERE ' . implode(' AND ', $where) . ' '
            . "GROUP BY i.id, i.bagian, i.nomor, i.teks, i.urut ORDER BY n DESC, i.urut ASC LIMIT $safeLimit";

        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $r): array => [
            'bagian' => (string) ($r['bagian'] ?? ''),
            'nomor' => (string) ($r['nomor'] ?? ''),
            'teks' => YanfaskesKelengkapanService::cleanLabel((string) ($r['teks'] ?? '')),
            'n' => (int) ($r['n'] ?? 0),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Menyimpan pilihan layanan aktif (B-E) dan nilai checklist (ADA/TIDAK) secara atomik.
     *
     * @param array<int, mixed> $layananInput
     * @param array<int|string, mixed> $nilaiInput
     */
    public function syncChecklist(int $faskesId, array $layananInput, array $nilaiInput): void
    {
        $aktif = array_values(array_unique(array_intersect(
            self::EXTRA_SERVICES,
            array_map(static fn (mixed $v): string => strtoupper(trim((string) $v)), $layananInput)
        )));

        $validInputRows = $this->fetchAll("SELECT id FROM rk_fkrtl_item WHERE tipe = 'INPUT'");
        $validMap = [];
        foreach ($validInputRows as $row) {
            $validMap[(int) $row['id']] = true;
        }

        Database::transaction(static function (PDO $pdo) use ($faskesId, $aktif, $validMap, $nilaiInput): void {
            $pdo->prepare('DELETE FROM rk_fkrtl_layanan WHERE faskes_id = :faskes_id')
                ->execute(['faskes_id' => $faskesId]);

            $insLayanan = $pdo->prepare('INSERT INTO rk_fkrtl_layanan (faskes_id, bagian) VALUES (:faskes_id, :bagian)');
            foreach ($aktif as $bagian) {
                $insLayanan->execute([
                    'faskes_id' => $faskesId,
                    'bagian' => $bagian,
                ]);
            }

            $delNilai = $pdo->prepare('DELETE FROM rk_fkrtl_nilai WHERE faskes_id = :faskes_id AND item_id = :item_id');
            $upsNilai = $pdo->prepare(
                'INSERT INTO rk_fkrtl_nilai (faskes_id, item_id, nilai) '
                . 'VALUES (:faskes_id, :item_id, :nilai) '
                . 'ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
            );

            foreach ($nilaiInput as $rawId => $rawVal) {
                $itemId = (int) $rawId;
                if (!isset($validMap[$itemId])) {
                    continue;
                }

                $val = strtoupper(trim((string) $rawVal));
                if (in_array($val, ['ADA', 'TIDAK'], true)) {
                    $upsNilai->execute([
                        'faskes_id' => $faskesId,
                        'item_id' => $itemId,
                        'nilai' => $val,
                    ]);
                } else {
                    $delNilai->execute([
                        'faskes_id' => $faskesId,
                        'item_id' => $itemId,
                    ]);
                }
            }
        });
    }

    /**
     * Format nomor butir mengikuti pola daftar dokumen Book1.
     *
     * @param array<string, mixed> $item
     */
    private function formatNomorBook1(array $item): string
    {
        $nomor = (string) ($item['nomor'] ?? '');
        if ($nomor === '') {
            return '';
        }

        $level = (int) ($item['level'] ?? 1);
        if ($level === 2) {
            return $nomor . ').';
        }
        if ($level >= 3) {
            return $nomor . '.';
        }

        $bagian = (string) ($item['bagian'] ?? '');
        $sub = (string) ($item['sub'] ?? '');
        $grup = (string) ($item['grup'] ?? '');
        $polos = $bagian === 'E' || ($sub === 'II' && ($bagian !== 'A' || stripos($grup, 'Prosedur') !== false));

        return $polos ? $nomor : $nomor . ').';
    }
}
