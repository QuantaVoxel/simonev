<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use Throwable;

final class RekapPdttBu extends Model
{
    protected string $table = 'rekap_pdtt_bu';

    protected string $primaryKey = 'id_rekap';

    /**
     * Daftar tahun untuk filter dropdown: rentang sekitar tahun berjalan + tahun yang ada di rekap_pdtt_bu.
     *
     * @return array<int, int>
     */
    public function getAvailableYears(?int $currentYear = null): array
    {
        $now = $currentYear ?? (int) date('Y');
        $years = [];
        for ($y = $now + 1; $y >= $now - 3; $y--) {
            $years[$y] = $y;
        }

        try {
            $rows = $this->fetchAll('SELECT DISTINCT tahun FROM rekap_pdtt_bu WHERE tahun > 0');
            foreach ($rows as $row) {
                $y = (int) ($row['tahun'] ?? 0);
                if ($y >= 2000 && $y <= 2100) {
                    $years[$y] = $y;
                }
            }
        } catch (Throwable) {
            // Gunakan rentang bawaan bila tabel belum terisi atau belum termigrasi
        }

        krsort($years);
        return array_values($years);
    }

    /**
     * Ringkasan KPI tahunan dari rekap_pdtt_bu (nilai uang dipertahankan sebagai string DECIMAL(16,2)).
     *
     * @return array{total_bu: int, total_selisih: string}
     */
    public function getYearlySummary(int $tahun): array
    {
        try {
            $row = $this->fetchOne(
                'SELECT COUNT(DISTINCT nama_badan_usaha) AS total_bu, '
                . 'COALESCE(SUM(selisih_kurang_lebih), 0.00) AS total_selisih '
                . 'FROM rekap_pdtt_bu WHERE tahun = :tahun',
                ['tahun' => $tahun]
            );

            return [
                'total_bu' => (int) ($row['total_bu'] ?? 0),
                'total_selisih' => (string) ($row['total_selisih'] ?? '0.00'),
            ];
        } catch (Throwable) {
            return [
                'total_bu' => 0,
                'total_selisih' => '0.00',
            ];
        }
    }

    /**
     * Tabel perbandingan seluruh tahun dari rekap_pdtt_bu.
     *
     * @return array<int, array{tahun: int, total_bu: int, total_selisih: string}>
     */
    public function getAllYearsSummary(): array
    {
        try {
            $rows = $this->fetchAll(
                'SELECT tahun, COUNT(DISTINCT nama_badan_usaha) AS total_bu, '
                . 'COALESCE(SUM(selisih_kurang_lebih), 0.00) AS total_selisih '
                . 'FROM rekap_pdtt_bu '
                . 'WHERE tahun > 0 '
                . 'GROUP BY tahun '
                . 'ORDER BY tahun DESC'
            );

            $result = [];
            foreach ($rows as $row) {
                $result[] = [
                    'tahun' => (int) ($row['tahun'] ?? 0),
                    'total_bu' => (int) ($row['total_bu'] ?? 0),
                    'total_selisih' => (string) ($row['total_selisih'] ?? '0.00'),
                ];
            }

            return $result;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Format nilai string DECIMAL(16,2) menjadi format Rupiah tanpa kehilangan presisi float.
     */
    public static function formatRupiahAbs(string $decimalValue): string
    {
        $clean = ltrim(trim($decimalValue), '+-');
        if ($clean === '' || !preg_match('/^\d+(\.\d+)?$/', $clean)) {
            return 'Rp 0';
        }

        $parts = explode('.', $clean, 2);
        $intPart = ltrim($parts[0], '0');
        if ($intPart === '') {
            $intPart = '0';
        }

        $formattedInt = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $intPart);
        return 'Rp ' . $formattedInt;
    }
}
