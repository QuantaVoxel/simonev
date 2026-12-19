<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use PDO;
use Throwable;

/**
 * Model pengelola tabel rekap_pdtt_bu (100% PDO prepared statement, DECIMAL(16,2)).
 */
final class RekapPdtt extends Model
{
    protected string $table = 'rekap_pdtt_bu';

    protected string $primaryKey = 'id_rekap';

    /** @var array<int, string> */
    public const BULAN_SAH = [
        'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember',
    ];

    /**
     * Daftar tahun untuk dropdown filter BAR dan proses VLOOKUP.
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
            // Gunakan rentang bawaan bila tabel belum terisi
        }

        krsort($years);
        return array_values($years);
    }

    /** @return array<string, mixed>|null */
    public function findById(int $idRekap): ?array
    {
        if ($idRekap <= 0) {
            return null;
        }

        return $this->fetchOne(
            'SELECT id_rekap, id_bu, nama_badan_usaha, bulan, tahun, '
            . 'jml_pekerja_bpjs, tagihan_iuran_bpjs, iuran_dibayar_bpjs, '
            . 'jml_pekerja_bu, tagihan_iuran_bu, iuran_dibayar_bu, '
            . 'jml_pekerja_rekonsiliasi, tagihan_iuran_rekonsiliasi, '
            . 'koreksi_tagihan, selisih_kurang_lebih, disimpan_oleh, waktu_simpan '
            . 'FROM rekap_pdtt_bu WHERE id_rekap = :id LIMIT 1',
            ['id' => $idRekap]
        );
    }

    /**
     * Mengambil seluruh baris BAR pada tahun tertentu terurut Januari–Desember.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByTahun(int $tahun): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id_rekap, id_bu, nama_badan_usaha, bulan, tahun, '
            . 'jml_pekerja_bpjs, tagihan_iuran_bpjs, iuran_dibayar_bpjs, '
            . 'jml_pekerja_bu, tagihan_iuran_bu, iuran_dibayar_bu, '
            . 'jml_pekerja_rekonsiliasi, tagihan_iuran_rekonsiliasi, '
            . 'koreksi_tagihan, selisih_kurang_lebih, disimpan_oleh, waktu_simpan '
            . 'FROM rekap_pdtt_bu '
            . 'WHERE tahun = :tahun '
            . "ORDER BY FIELD(bulan, 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', "
            . "'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'), "
            . 'nama_badan_usaha ASC, id_rekap ASC'
        );
        $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Mengelompokkan data BAR per badan usaha untuk tahun terpilih dengan penjumlahan presisi DECIMAL(16,2).
     *
     * @return array{
     *     kelompok: array<string, array<string, mixed>>,
     *     detailBulan: array<string, array<int, array<string, mixed>>>,
     *     totals: array{
     *         tag_bpjs: string,
     *         dib_bpjs: string,
     *         tag_bu: string,
     *         dib_bu: string,
     *         tag_rek: string,
     *         koreksi: string,
     *         selisih: string
     *     }
     * }
     */
    public function groupByBadanUsahaForYear(int $tahun): array
    {
        $rows = $this->findByTahun($tahun);

        $kelompok = [];
        $detailBulan = [];
        $totalsCents = [
            'tag_bpjs' => 0,
            'dib_bpjs' => 0,
            'tag_bu' => 0,
            'dib_bu' => 0,
            'tag_rek' => 0,
            'koreksi' => 0,
            'selisih' => 0,
        ];

        foreach ($rows as $row) {
            $nama = trim((string) ($row['nama_badan_usaha'] ?? ''));
            $kunci = mb_strtolower($nama);

            if (!isset($kelompok[$kunci])) {
                $kelompok[$kunci] = [
                    'nama' => $nama,
                    'n' => 0,
                    'tag_bpjs_cents' => 0,
                    'dib_bpjs_cents' => 0,
                    'tag_bu_cents' => 0,
                    'dib_bu_cents' => 0,
                    'tag_rek_cents' => 0,
                    'koreksi_cents' => 0,
                    'selisih_cents' => 0,
                ];
                $detailBulan[$kunci] = [];
            }

            $tagBpjsCents = self::decimalToCents((string) ($row['tagihan_iuran_bpjs'] ?? '0.00'));
            $dibBpjsCents = self::decimalToCents((string) ($row['iuran_dibayar_bpjs'] ?? '0.00'));
            $tagBuCents = self::decimalToCents((string) ($row['tagihan_iuran_bu'] ?? '0.00'));
            $dibBuCents = self::decimalToCents((string) ($row['iuran_dibayar_bu'] ?? '0.00'));
            $tagRekCents = self::decimalToCents((string) ($row['tagihan_iuran_rekonsiliasi'] ?? '0.00'));
            $koreksiCents = self::decimalToCents((string) ($row['koreksi_tagihan'] ?? '0.00'));
            $selisihCents = self::decimalToCents((string) ($row['selisih_kurang_lebih'] ?? '0.00'));

            $kelompok[$kunci]['n']++;
            $kelompok[$kunci]['tag_bpjs_cents'] += $tagBpjsCents;
            $kelompok[$kunci]['dib_bpjs_cents'] += $dibBpjsCents;
            $kelompok[$kunci]['tag_bu_cents'] += $tagBuCents;
            $kelompok[$kunci]['dib_bu_cents'] += $dibBuCents;
            $kelompok[$kunci]['tag_rek_cents'] += $tagRekCents;
            $kelompok[$kunci]['koreksi_cents'] += $koreksiCents;
            $kelompok[$kunci]['selisih_cents'] += $selisihCents;

            $totalsCents['tag_bpjs'] += $tagBpjsCents;
            $totalsCents['dib_bpjs'] += $dibBpjsCents;
            $totalsCents['tag_bu'] += $tagBuCents;
            $totalsCents['dib_bu'] += $dibBuCents;
            $totalsCents['tag_rek'] += $tagRekCents;
            $totalsCents['koreksi'] += $koreksiCents;
            $totalsCents['selisih'] += $selisihCents;

            $detailBulan[$kunci][] = [
                'id' => (int) ($row['id_rekap'] ?? 0),
                'bulan' => (string) ($row['bulan'] ?? ''),
                'jml' => (int) ($row['jml_pekerja_rekonsiliasi'] ?? 0),
                'tag_bpjs' => self::centsToDecimal($tagBpjsCents),
                'dib_bpjs' => self::centsToDecimal($dibBpjsCents),
                'tag_bu' => self::centsToDecimal($tagBuCents),
                'dib_bu' => self::centsToDecimal($dibBuCents),
                'tag_rek' => self::centsToDecimal($tagRekCents),
                'koreksi' => self::centsToDecimal($koreksiCents),
                'selisih' => self::centsToDecimal($selisihCents),
            ];
        }

        foreach ($kelompok as $kunci => $g) {
            $kelompok[$kunci] = [
                'nama' => $g['nama'],
                'n' => $g['n'],
                'tag_bpjs' => self::centsToDecimal($g['tag_bpjs_cents']),
                'dib_bpjs' => self::centsToDecimal($g['dib_bpjs_cents']),
                'tag_bu' => self::centsToDecimal($g['tag_bu_cents']),
                'dib_bu' => self::centsToDecimal($g['dib_bu_cents']),
                'tag_rek' => self::centsToDecimal($g['tag_rek_cents']),
                'koreksi' => self::centsToDecimal($g['koreksi_cents']),
                'selisih' => self::centsToDecimal($g['selisih_cents']),
                'selisih_negative' => $g['selisih_cents'] < 0,
            ];
        }

        return [
            'kelompok' => $kelompok,
            'detailBulan' => $detailBulan,
            'totals' => [
                'tag_bpjs' => self::centsToDecimal($totalsCents['tag_bpjs']),
                'dib_bpjs' => self::centsToDecimal($totalsCents['dib_bpjs']),
                'tag_bu' => self::centsToDecimal($totalsCents['tag_bu']),
                'dib_bu' => self::centsToDecimal($totalsCents['dib_bu']),
                'tag_rek' => self::centsToDecimal($totalsCents['tag_rek']),
                'koreksi' => self::centsToDecimal($totalsCents['koreksi']),
                'selisih' => self::centsToDecimal($totalsCents['selisih']),
            ],
        ];
    }

    /**
     * Mencari id_bu dari master_badan_usaha berdasarkan nama (hanya jika unik dan cocok persis case-insensitive).
     */
    public function resolveBuIdByName(PDO $pdo, string $namaBu): ?int
    {
        $clean = trim($namaBu);
        if ($clean === '') {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT id_bu FROM master_badan_usaha '
            . 'WHERE LOWER(TRIM(nama_badan_usaha)) = LOWER(TRIM(:nama)) '
            . 'LIMIT 2'
        );
        $stmt->bindValue(':nama', $clean, PDO::PARAM_STR);
        $stmt->execute();

        $matches = $stmt->fetchAll();
        if (count($matches) === 1) {
            return (int) ($matches[0]['id_bu'] ?? 0) ?: null;
        }

        return null;
    }

    /**
     * Menyimpan banyak baris BAR per (nama_badan_usaha, bulan, tahun) secara upsert atomik dalam transaksi PDO.
     *
     * @param array<int, array{
     *     bulan: string,
     *     jml_pekerja_bpjs: int,
     *     tagihan_iuran_bpjs: string,
     *     iuran_dibayar_bpjs: string,
     *     jml_pekerja_bu: int,
     *     tagihan_iuran_bu: string,
     *     iuran_dibayar_bu: string,
     *     jml_pekerja_rekonsiliasi: int,
     *     tagihan_iuran_rekonsiliasi: string,
     *     koreksi_tagihan: string,
     *     selisih_kurang_lebih: string
     * }> $normalizedRows
     * @return array{inserted: int, updated: int, id_bu: ?int}
     */
    public function upsertManyAtomic(string $namaBu, int $tahun, array $normalizedRows, ?int $userId = null): array
    {
        $safeUid = ($userId !== null && $userId > 0) ? $userId : null;

        return Database::transaction(function (PDO $pdo) use ($namaBu, $tahun, $normalizedRows, $safeUid): array {
            $idBu = $this->resolveBuIdByName($pdo, $namaBu);

            // Pastikan user ada sebelum mengisi FK disimpan_oleh agar tidak gagal FK
            $validUid = null;
            if ($safeUid !== null) {
                $cekUser = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
                $cekUser->bindValue(':id', $safeUid, PDO::PARAM_INT);
                $cekUser->execute();
                if ($cekUser->fetchColumn() !== false) {
                    $validUid = $safeUid;
                }
            }

            $selStmt = $pdo->prepare(
                'SELECT id_rekap FROM rekap_pdtt_bu '
                . 'WHERE nama_badan_usaha = :nama AND bulan = :bulan AND tahun = :tahun '
                . 'LIMIT 1 FOR UPDATE'
            );

            $insStmt = $pdo->prepare(
                'INSERT INTO rekap_pdtt_bu ('
                . 'id_bu, nama_badan_usaha, bulan, tahun, '
                . 'jml_pekerja_bpjs, tagihan_iuran_bpjs, iuran_dibayar_bpjs, '
                . 'jml_pekerja_bu, tagihan_iuran_bu, iuran_dibayar_bu, '
                . 'jml_pekerja_rekonsiliasi, tagihan_iuran_rekonsiliasi, '
                . 'koreksi_tagihan, selisih_kurang_lebih, disimpan_oleh'
                . ') VALUES ('
                . ':id_bu, :nama, :bulan, :tahun, '
                . ':jp_bpjs, :tag_bpjs, :dib_bpjs, '
                . ':jp_bu, :tag_bu, :dib_bu, '
                . ':jp_rekon, :tag_rekon, '
                . ':koreksi, :selisih, :disimpan_oleh'
                . ')'
            );

            $updStmt = $pdo->prepare(
                'UPDATE rekap_pdtt_bu SET '
                . 'id_bu = :id_bu, '
                . 'jml_pekerja_bpjs = :jp_bpjs, '
                . 'tagihan_iuran_bpjs = :tag_bpjs, '
                . 'iuran_dibayar_bpjs = :dib_bpjs, '
                . 'jml_pekerja_bu = :jp_bu, '
                . 'tagihan_iuran_bu = :tag_bu, '
                . 'iuran_dibayar_bu = :dib_bu, '
                . 'jml_pekerja_rekonsiliasi = :jp_rekon, '
                . 'tagihan_iuran_rekonsiliasi = :tag_rekon, '
                . 'koreksi_tagihan = :koreksi, '
                . 'selisih_kurang_lebih = :selisih, '
                . 'disimpan_oleh = :disimpan_oleh, '
                . 'waktu_simpan = CURRENT_TIMESTAMP '
                . 'WHERE id_rekap = :id_rekap'
            );

            $inserted = 0;
            $updated = 0;

            foreach ($normalizedRows as $row) {
                $selStmt->bindValue(':nama', $namaBu, PDO::PARAM_STR);
                $selStmt->bindValue(':bulan', $row['bulan'], PDO::PARAM_STR);
                $selStmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
                $selStmt->execute();
                $existingId = $selStmt->fetchColumn();

                if ($existingId !== false) {
                    $this->bindNullableInt($updStmt, ':id_bu', $idBu);
                    $updStmt->bindValue(':jp_bpjs', $row['jml_pekerja_bpjs'], PDO::PARAM_INT);
                    $updStmt->bindValue(':tag_bpjs', $row['tagihan_iuran_bpjs'], PDO::PARAM_STR);
                    $updStmt->bindValue(':dib_bpjs', $row['iuran_dibayar_bpjs'], PDO::PARAM_STR);
                    $updStmt->bindValue(':jp_bu', $row['jml_pekerja_bu'], PDO::PARAM_INT);
                    $updStmt->bindValue(':tag_bu', $row['tagihan_iuran_bu'], PDO::PARAM_STR);
                    $updStmt->bindValue(':dib_bu', $row['iuran_dibayar_bu'], PDO::PARAM_STR);
                    $updStmt->bindValue(':jp_rekon', $row['jml_pekerja_rekonsiliasi'], PDO::PARAM_INT);
                    $updStmt->bindValue(':tag_rekon', $row['tagihan_iuran_rekonsiliasi'], PDO::PARAM_STR);
                    $updStmt->bindValue(':koreksi', $row['koreksi_tagihan'], PDO::PARAM_STR);
                    $updStmt->bindValue(':selisih', $row['selisih_kurang_lebih'], PDO::PARAM_STR);
                    $this->bindNullableInt($updStmt, ':disimpan_oleh', $validUid);
                    $updStmt->bindValue(':id_rekap', (int) $existingId, PDO::PARAM_INT);
                    $updStmt->execute();
                    $updated++;
                } else {
                    $this->bindNullableInt($insStmt, ':id_bu', $idBu);
                    $insStmt->bindValue(':nama', $namaBu, PDO::PARAM_STR);
                    $insStmt->bindValue(':bulan', $row['bulan'], PDO::PARAM_STR);
                    $insStmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
                    $insStmt->bindValue(':jp_bpjs', $row['jml_pekerja_bpjs'], PDO::PARAM_INT);
                    $insStmt->bindValue(':tag_bpjs', $row['tagihan_iuran_bpjs'], PDO::PARAM_STR);
                    $insStmt->bindValue(':dib_bpjs', $row['iuran_dibayar_bpjs'], PDO::PARAM_STR);
                    $insStmt->bindValue(':jp_bu', $row['jml_pekerja_bu'], PDO::PARAM_INT);
                    $insStmt->bindValue(':tag_bu', $row['tagihan_iuran_bu'], PDO::PARAM_STR);
                    $insStmt->bindValue(':dib_bu', $row['iuran_dibayar_bu'], PDO::PARAM_STR);
                    $insStmt->bindValue(':jp_rekon', $row['jml_pekerja_rekonsiliasi'], PDO::PARAM_INT);
                    $insStmt->bindValue(':tag_rekon', $row['tagihan_iuran_rekonsiliasi'], PDO::PARAM_STR);
                    $insStmt->bindValue(':koreksi', $row['koreksi_tagihan'], PDO::PARAM_STR);
                    $insStmt->bindValue(':selisih', $row['selisih_kurang_lebih'], PDO::PARAM_STR);
                    $this->bindNullableInt($insStmt, ':disimpan_oleh', $validUid);
                    $insStmt->execute();
                    $inserted++;
                }
            }

            return [
                'inserted' => $inserted,
                'updated' => $updated,
                'id_bu' => $idBu,
            ];
        });
    }

    public function deleteById(int $idRekap): bool
    {
        if ($idRekap <= 0) {
            return false;
        }

        return Database::transaction(static function (PDO $pdo) use ($idRekap): bool {
            $stmt = $pdo->prepare('DELETE FROM rekap_pdtt_bu WHERE id_rekap = :id LIMIT 1');
            $stmt->bindValue(':id', $idRekap, PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->rowCount() > 0;
        });
    }

    /**
     * Mengubah string/angka desimal menjadi bilangan bulat sen (x100) tanpa galat float biner.
     */
    public static function decimalToCents(string|int|float $value): int
    {
        if (is_int($value)) {
            return $value * 100;
        }

        if (is_float($value)) {
            if (!is_finite($value)) {
                return 0;
            }
            $value = number_format($value, 2, '.', '');
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return 0;
        }

        $negative = false;
        if ($trimmed[0] === '-') {
            $negative = true;
            $trimmed = substr($trimmed, 1);
        } elseif ($trimmed[0] === '+') {
            $trimmed = substr($trimmed, 1);
        }

        $trimmed = str_replace([' ', ','], ['', '.'], $trimmed);
        if (!preg_match('/^\d+(?:\.(\d+))?$/', $trimmed, $m)) {
            return 0;
        }

        $parts = explode('.', $trimmed, 2);
        $intPart = (int) ltrim($parts[0], '0');
        $fracRaw = $parts[1] ?? '';

        $padded = str_pad($fracRaw, 3, '0');
        $centsPart = (int) substr($padded, 0, 2);
        $thirdDigit = (int) substr($padded, 2, 1);

        $cents = ($intPart * 100) + $centsPart;
        if ($thirdDigit >= 5) {
            $cents++;
        }

        return $negative ? -$cents : $cents;
    }

    public static function centsToDecimal(int $cents): string
    {
        $negative = $cents < 0;
        $abs = abs($cents);
        $intPart = intdiv($abs, 100);
        $fracPart = $abs % 100;

        return ($negative ? '-' : '') . $intPart . '.' . str_pad((string) $fracPart, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Format string DECIMAL(16,2) menjadi format Rupiah tampilan ringkas (dibulatkan ke Rupiah terdekat).
     */
    public static function formatRupiah(string $decimalValue): string
    {
        $cents = self::decimalToCents($decimalValue);
        $negative = $cents < 0;
        $absCents = abs($cents);
        $wholeRupiah = intdiv($absCents + 50, 100);

        $formatted = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', (string) $wholeRupiah);
        return 'Rp ' . ($negative && $wholeRupiah > 0 ? '-' : '') . $formatted;
    }

    private function bindNullableInt(\PDOStatement $stmt, string $param, ?int $value): void
    {
        if ($value === null || $value <= 0) {
            $stmt->bindValue($param, null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue($param, $value, PDO::PARAM_INT);
        }
    }
}
