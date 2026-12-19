<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;
use PDO;

final class RekapPn extends Model
{
    protected string $table = 'rekap_pn';

    protected string $primaryKey = 'id';

    /** @var array<string, string> */
    public const FIELD_MAP = [
        'penerimaanLalu' => 'penerimaan_lalu',
        'penerimaan_lalu' => 'penerimaan_lalu',
        'dataPeserta' => 'data_peserta',
        'data_peserta' => 'data_peserta',
        'm1' => 'm1',
        'm2' => 'm2',
        'm3' => 'm3',
        'm4' => 'm4',
        'm5' => 'm5',
        'penerimaanIni' => 'penerimaan_ini',
        'penerimaan_ini' => 'penerimaan_ini',
    ];

    /** @return array<string, mixed> */
    public function getByPeriod(int $tahun, int $bulan): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, tahun, bulan, '
            . 'penerimaan_lalu AS penerimaanLalu, '
            . 'data_peserta AS dataPeserta, '
            . 'm1, m2, m3, m4, m5, '
            . 'penerimaan_ini AS penerimaanIni, '
            . 'updated_at AS updatedAt '
            . 'FROM rekap_pn WHERE tahun = :tahun AND bulan = :bulan LIMIT 1'
        );
        $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
        $stmt->bindValue(':bulan', $bulan, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();
        if (!is_array($row)) {
            return [
                'id' => null,
                'tahun' => $tahun,
                'bulan' => $bulan,
                'penerimaanLalu' => '0.00',
                'dataPeserta' => 0,
                'm1' => 0,
                'm2' => 0,
                'm3' => 0,
                'm4' => 0,
                'm5' => 0,
                'penerimaanIni' => '0.00',
                'updatedAt' => null,
            ];
        }

        return [
            'id' => (int) $row['id'],
            'tahun' => (int) $row['tahun'],
            'bulan' => (int) $row['bulan'],
            'penerimaanLalu' => $this->formatDecimal($row['penerimaanLalu'] ?? '0.00'),
            'dataPeserta' => (int) ($row['dataPeserta'] ?? 0),
            'm1' => (int) ($row['m1'] ?? 0),
            'm2' => (int) ($row['m2'] ?? 0),
            'm3' => (int) ($row['m3'] ?? 0),
            'm4' => (int) ($row['m4'] ?? 0),
            'm5' => (int) ($row['m5'] ?? 0),
            'penerimaanIni' => $this->formatDecimal($row['penerimaanIni'] ?? '0.00'),
            'updatedAt' => isset($row['updatedAt']) ? (string) $row['updatedAt'] : null,
        ];
    }

    public function updateField(int $tahun, int $bulan, string $column, int|string $value): void
    {
        $allowedColumns = [
            'penerimaan_lalu',
            'data_peserta',
            'm1',
            'm2',
            'm3',
            'm4',
            'm5',
            'penerimaan_ini',
        ];

        if (!in_array($column, $allowedColumns, true)) {
            throw new InvalidArgumentException('Kolom rekap PPU PN tidak dikenal.');
        }

        $sql = sprintf(
            'INSERT INTO rekap_pn (tahun, bulan, `%1$s`) '
            . 'VALUES (:tahun, :bulan, :val) '
            . 'ON DUPLICATE KEY UPDATE `%1$s` = VALUES(`%1$s`)',
            $column
        );

        $stmt = $this->db()->prepare($sql);
        $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
        $stmt->bindValue(':bulan', $bulan, PDO::PARAM_INT);

        if (in_array($column, ['penerimaan_lalu', 'penerimaan_ini'], true)) {
            $stmt->bindValue(':val', (string) $value, PDO::PARAM_STR);
        } else {
            $stmt->bindValue(':val', (int) $value, PDO::PARAM_INT);
        }

        $stmt->execute();
    }

    private function formatDecimal(mixed $value): string
    {
        $str = trim((string) $value);
        if ($str === '' || !is_numeric($str)) {
            return '0.00';
        }

        if (preg_match('/^\d+(\.\d{2})$/', $str) === 1) {
            return $str;
        }

        return number_format((float) $str, 2, '.', '');
    }
}
