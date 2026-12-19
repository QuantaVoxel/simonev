<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;
use PDO;

final class PkpRekapBu extends Model
{
    protected string $table = 'pkp_rekap_bu';

    protected string $primaryKey = 'id';

    /** @var array<string, string> */
    public const FIELD_MAP = [
        'iuranBu' => 'iuran_bu',
        'iuran_bu' => 'iuran_bu',
        'm1' => 'm1',
        'm2' => 'm2',
        'm3' => 'm3',
        'm4' => 'm4',
        'm5' => 'm5',
    ];

    /**
     * Mengambil daftar seluruh petugas aktif beserta capaian PPU BU untuk periode (tahun, bulan).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listByPeriod(int $tahun, int $bulan): array
    {
        $stmt = $this->db()->prepare(
            'SELECT o.id, o.nama, o.jabatan, o.target, o.sort_order AS sortOrder, '
            . ':tahun AS tahun, :bulan AS bulan, '
            . 'COALESCE(r.iuran_bu, 0.00) AS iuranBu, '
            . 'COALESCE(r.m1, 0) AS m1, '
            . 'COALESCE(r.m2, 0) AS m2, '
            . 'COALESCE(r.m3, 0) AS m3, '
            . 'COALESCE(r.m4, 0) AS m4, '
            . 'COALESCE(r.m5, 0) AS m5 '
            . 'FROM officers o '
            . 'LEFT JOIN pkp_rekap_bu r '
            . 'ON r.officer_id = o.id AND r.tahun = :r_tahun AND r.bulan = :r_bulan '
            . 'WHERE o.aktif = 1 '
            . 'ORDER BY o.sort_order ASC, o.id ASC'
        );
        $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
        $stmt->bindValue(':bulan', $bulan, PDO::PARAM_INT);
        $stmt->bindValue(':r_tahun', $tahun, PDO::PARAM_INT);
        $stmt->bindValue(':r_bulan', $bulan, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();

        return array_map(static function (array $row): array {
            $rawIuran = (string) ($row['iuranBu'] ?? '0.00');
            $iuranFormatted = preg_match('/^\d+(\.\d{2})$/', $rawIuran) === 1
                ? $rawIuran
                : number_format((float) $rawIuran, 2, '.', '');

            return [
                'id' => (int) ($row['id'] ?? 0),
                'nama' => (string) ($row['nama'] ?? ''),
                'jabatan' => (string) ($row['jabatan'] ?? ''),
                'target' => (string) ($row['target'] ?? ''),
                'sortOrder' => (int) ($row['sortOrder'] ?? 0),
                'tahun' => (int) ($row['tahun'] ?? 0),
                'bulan' => (int) ($row['bulan'] ?? 0),
                'iuranBu' => $iuranFormatted,
                'm1' => (int) ($row['m1'] ?? 0),
                'm2' => (int) ($row['m2'] ?? 0),
                'm3' => (int) ($row['m3'] ?? 0),
                'm4' => (int) ($row['m4'] ?? 0),
                'm5' => (int) ($row['m5'] ?? 0),
            ];
        }, $rows);
    }

    public function updateField(
        int $officerId,
        int $tahun,
        int $bulan,
        string $column,
        int|string $value
    ): void {
        $allowedColumns = ['iuran_bu', 'm1', 'm2', 'm3', 'm4', 'm5'];
        if (!in_array($column, $allowedColumns, true)) {
            throw new InvalidArgumentException('Kolom rekap PPU BU tidak dikenal.');
        }

        $sql = sprintf(
            'INSERT INTO pkp_rekap_bu (officer_id, tahun, bulan, `%1$s`) '
            . 'VALUES (:officer_id, :tahun, :bulan, :val) '
            . 'ON DUPLICATE KEY UPDATE `%1$s` = VALUES(`%1$s`)',
            $column
        );

        $stmt = $this->db()->prepare($sql);
        $stmt->bindValue(':officer_id', $officerId, PDO::PARAM_INT);
        $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
        $stmt->bindValue(':bulan', $bulan, PDO::PARAM_INT);

        if ($column === 'iuran_bu') {
            $stmt->bindValue(':val', (string) $value, PDO::PARAM_STR);
        } else {
            $stmt->bindValue(':val', (int) $value, PDO::PARAM_INT);
        }

        $stmt->execute();
    }

    public function incrementM1(int $officerId, int $tahun, int $bulan): void
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO pkp_rekap_bu (officer_id, tahun, bulan, m1) '
            . 'VALUES (:officer_id, :tahun, :bulan, 1) '
            . 'ON DUPLICATE KEY UPDATE m1 = m1 + 1'
        );
        $stmt->bindValue(':officer_id', $officerId, PDO::PARAM_INT);
        $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
        $stmt->bindValue(':bulan', $bulan, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function resetWeeklyCounters(int $tahun, int $bulan): int
    {
        $stmt = $this->db()->prepare(
            'UPDATE pkp_rekap_bu SET m1 = 0, m2 = 0, m3 = 0, m4 = 0, m5 = 0 '
            . 'WHERE tahun = :tahun AND bulan = :bulan'
        );
        $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
        $stmt->bindValue(':bulan', $bulan, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount();
    }
}
