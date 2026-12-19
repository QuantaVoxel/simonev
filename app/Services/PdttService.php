<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RekapPdtt;
use App\Models\Setting;
use InvalidArgumentException;

/**
 * Service logika bisnis Rekonsiliasi PDTT & Berita Acara Rekonsiliasi (BAR).
 * Seluruh kalkulasi finansial menjaga presisi 2 desimal sesuai kolom DECIMAL(16,2).
 */
final class PdttService
{
    private readonly RekapPdtt $rekap;

    private readonly Setting $settings;

    public function __construct(
        ?RekapPdtt $rekap = null,
        ?Setting $settings = null,
    ) {
        $this->rekap = $rekap ?? new RekapPdtt();
        $this->settings = $settings ?? new Setting();
    }

    /**
     * Mengambil aturan iuran aktif dari tabel pengaturan.
     *
     * @return array{umk: int, batas_atas: int, tarif: float, tarif_persen: float}
     */
    public function getAturanIuran(): array
    {
        return $this->settings->iuranRules();
    }

    /**
     * Membatasi upah pekerja antara UMK (batas bawah) dan Batas Atas Upah.
     */
    public function clampUpah(string|int|float $upahSebenarnya, ?array $aturan = null): string
    {
        $rules = $aturan ?? $this->getAturanIuran();
        $umkCents = max(0, (int) ($rules['umk'] ?? 0)) * 100;
        $maksCents = max($umkCents, (int) ($rules['batas_atas'] ?? 0) * 100);

        $upahCents = RekapPdtt::decimalToCents($upahSebenarnya);
        if ($upahCents < $umkCents) {
            $upahCents = $umkCents;
        } elseif ($upahCents > $maksCents) {
            $upahCents = $maksCents;
        }

        return RekapPdtt::centsToDecimal($upahCents);
    }

    /**
     * Menghitung komponen rekonsiliasi per pekerja dengan presisi DECIMAL(16,2).
     *
     * @param array{umk: int, batas_atas: int, tarif: float, tarif_persen: float}|null $aturan
     * @return array{
     *     upah_dilaporkan: string,
     *     upah_sebenarnya: string,
     *     upah_validasi: string,
     *     selisih_upah: string,
     *     iuran_tercatat: string,
     *     iuran_seharusnya: string,
     *     selisih_iuran: string,
     *     catatan: array<int, string>
     * }
     */
    public function hitungRekonsiliasiPekerja(
        string|int|float $iuranTercatat,
        string|int|float $upahSebenarnya,
        string $nik = '',
        ?array $aturan = null,
    ): array {
        $rules = $aturan ?? $this->getAturanIuran();
        $umk = max(1, (int) ($rules['umk'] ?? 4148179));
        $umkCents = $umk * 100;
        $tarifPersen = (float) ($rules['tarif_persen'] ?? 5.0);
        if ($tarifPersen <= 0) {
            $tarifPersen = 5.0;
        }

        $iuranTercatatCents = max(0, RekapPdtt::decimalToCents($iuranTercatat));
        $upahSebenarnyaCents = max(0, RekapPdtt::decimalToCents($upahSebenarnya));

        $upahDilaporkanCents = $this->divideCentsByRate($iuranTercatatCents, $tarifPersen);
        $upahValidasiDecimal = $this->clampUpah(RekapPdtt::centsToDecimal($upahSebenarnyaCents), $rules);
        $upahValidasiCents = RekapPdtt::decimalToCents($upahValidasiDecimal);

        $iuranSeharusnyaCents = $this->multiplyCentsByRate($upahValidasiCents, $tarifPersen);
        $selisihUpahCents = $upahValidasiCents - $upahDilaporkanCents;
        $selisihIuranCents = $iuranSeharusnyaCents - $iuranTercatatCents;

        $catatan = [];
        if (abs($upahDilaporkanCents - $umkCents) <= 2000) {
            $catatan[] = 'Dilaporkan sebesar UMK';
        }
        if ($selisihUpahCents > 100) {
            $catatan[] = 'Upah dilaporkan lebih rendah';
        } elseif ($selisihUpahCents < -100) {
            $catatan[] = 'Upah dilaporkan lebih tinggi';
        } else {
            $catatan[] = 'Sesuai';
        }

        $cleanNik = preg_replace('/[\s\']+/', '', $nik) ?? '';
        if (preg_match('/^\d{16}$/', $cleanNik) !== 1) {
            $catatan[] = 'NIK tidak lengkap';
        }

        return [
            'upah_dilaporkan' => RekapPdtt::centsToDecimal($upahDilaporkanCents),
            'upah_sebenarnya' => RekapPdtt::centsToDecimal($upahSebenarnyaCents),
            'upah_validasi' => $upahValidasiDecimal,
            'selisih_upah' => RekapPdtt::centsToDecimal($selisihUpahCents),
            'iuran_tercatat' => RekapPdtt::centsToDecimal($iuranTercatatCents),
            'iuran_seharusnya' => RekapPdtt::centsToDecimal($iuranSeharusnyaCents),
            'selisih_iuran' => RekapPdtt::centsToDecimal($selisihIuranCents),
            'catatan' => $catatan,
        ];
    }

    /**
     * Validasi server-side batas upah (UMK s.d. Batas Atas) pada total Tagihan BU bulanan.
     *
     * @param array{umk: int, batas_atas: int, tarif: float, tarif_persen: float}|null $aturan
     */
    public function terapkanBatasUpahTagihan(
        string|int|float $tagihan,
        int $jmlPekerja,
        ?array $aturan = null,
    ): string {
        $tagihanCents = max(0, RekapPdtt::decimalToCents($tagihan));
        if ($tagihanCents <= 0 || $jmlPekerja <= 0) {
            return RekapPdtt::centsToDecimal($tagihanCents);
        }

        $rules = $aturan ?? $this->getAturanIuran();
        $umk = max(1, (int) ($rules['umk'] ?? 4148179));
        $batasAtas = max($umk, (int) ($rules['batas_atas'] ?? 12000000));
        $tarifPersen = (float) ($rules['tarif_persen'] ?? 5.0);
        if ($tarifPersen <= 0) {
            $tarifPersen = 5.0;
        }

        $minPerWorkerCents = $this->multiplyCentsByRate($umk * 100, $tarifPersen);
        $maxPerWorkerCents = $this->multiplyCentsByRate($batasAtas * 100, $tarifPersen);

        $minTotalCents = $minPerWorkerCents * $jmlPekerja;
        $maxTotalCents = $maxPerWorkerCents * $jmlPekerja;

        if ($tagihanCents < $minTotalCents) {
            return RekapPdtt::centsToDecimal($minTotalCents);
        }
        if ($tagihanCents > $maxTotalCents) {
            return RekapPdtt::centsToDecimal($maxTotalCents);
        }

        return RekapPdtt::centsToDecimal($tagihanCents);
    }

    /**
     * Memvalidasi, menerapkan batas upah server-side, dan menyimpan BAR multi-bulan secara atomik.
     *
     * @param array<int, array<string, mixed>> $dataBulan
     * @return array{inserted: int, updated: int, id_bu: ?int, saved_months: int}
     */
    public function simpanBarBanyakBulan(
        string $namaBu,
        int $tahun,
        array $dataBulan,
        ?int $userId = null,
    ): array {
        $cleanNama = trim((string) preg_replace('/\s+/', ' ', $namaBu));
        if ($cleanNama === '' || mb_strlen($cleanNama) > 150) {
            throw new InvalidArgumentException('Nama Badan Usaha wajib diisi (maksimal 150 karakter).');
        }

        if ($tahun < 2000 || $tahun > 2100) {
            throw new InvalidArgumentException('Tahun BAR tidak valid (harus antara 2000 dan 2100).');
        }

        if (count($dataBulan) < 1 || count($dataBulan) > 12) {
            throw new InvalidArgumentException('Data bulan tidak valid (minimal 1 dan maksimal 12 bulan).');
        }

        $aturan = $this->getAturanIuran();
        $normalizedByMonth = [];

        foreach ($dataBulan as $item) {
            if (!is_array($item)) {
                continue;
            }
            $bulan = trim((string) ($item['bulan'] ?? ''));
            if (!in_array($bulan, RekapPdtt::BULAN_SAH, true)) {
                continue;
            }

            $jml = max(0, (int) ($item['jml'] ?? 0));
            $tagBpjsCents = max(0, RekapPdtt::decimalToCents($item['tag_bpjs'] ?? 0));
            $dibBpjsCents = max(0, RekapPdtt::decimalToCents($item['dib_bpjs'] ?? 0));
            $rawTagBuCents = max(0, RekapPdtt::decimalToCents($item['tag_bu'] ?? 0));
            $dibBuCents = max(0, RekapPdtt::decimalToCents($item['dib_bu'] ?? 0));

            $tagBuValidated = $this->terapkanBatasUpahTagihan(
                RekapPdtt::centsToDecimal($rawTagBuCents),
                $jml,
                $aturan
            );
            $tagBuValidatedCents = RekapPdtt::decimalToCents($tagBuValidated);

            $koreksiCents = $tagBuValidatedCents - $tagBpjsCents;
            $selisihCents = $tagBuValidatedCents - $dibBuCents;

            $normalizedByMonth[$bulan] = [
                'bulan' => $bulan,
                'jml_pekerja_bpjs' => $jml,
                'tagihan_iuran_bpjs' => RekapPdtt::centsToDecimal($tagBpjsCents),
                'iuran_dibayar_bpjs' => RekapPdtt::centsToDecimal($dibBpjsCents),
                'jml_pekerja_bu' => $jml,
                'tagihan_iuran_bu' => $tagBuValidated,
                'iuran_dibayar_bu' => RekapPdtt::centsToDecimal($dibBuCents),
                'jml_pekerja_rekonsiliasi' => $jml,
                'tagihan_iuran_rekonsiliasi' => $tagBuValidated,
                'koreksi_tagihan' => RekapPdtt::centsToDecimal($koreksiCents),
                'selisih_kurang_lebih' => RekapPdtt::centsToDecimal($selisihCents),
            ];
        }

        if ($normalizedByMonth === []) {
            throw new InvalidArgumentException('Tidak ada bulan yang valid untuk disimpan ke BAR.');
        }

        $result = $this->rekap->upsertManyAtomic(
            $cleanNama,
            $tahun,
            array_values($normalizedByMonth),
            $userId
        );

        return [
            'inserted' => $result['inserted'],
            'updated' => $result['updated'],
            'id_bu' => $result['id_bu'],
            'saved_months' => count($normalizedByMonth),
        ];
    }

    /**
     * Mengalikan nilai sen dengan tarif persen (mis. 5.0 -> x 0.05) dengan pembulatan setengah ke atas.
     */
    private function multiplyCentsByRate(int $cents, float $tarifPersen): int
    {
        if (function_exists('bcmul')) {
            $rate = number_format($tarifPersen / 100, 6, '.', '');
            $raw = bcmul((string) $cents, $rate, 4);
            return $this->roundScaledString($raw);
        }

        return (int) round($cents * ($tarifPersen / 100), 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Membagi nilai sen iuran dengan tarif persen (mis. iuran / 0.05) dengan pembulatan setengah ke atas.
     */
    private function divideCentsByRate(int $iuranCents, float $tarifPersen): int
    {
        if (function_exists('bcdiv')) {
            $rate = number_format($tarifPersen / 100, 6, '.', '');
            $raw = bcdiv((string) $iuranCents, $rate, 4);
            return $this->roundScaledString($raw);
        }

        return (int) round($iuranCents / ($tarifPersen / 100), 0, PHP_ROUND_HALF_UP);
    }

    private function roundScaledString(string $scaled): int
    {
        $negative = str_starts_with($scaled, '-');
        $clean = ltrim($scaled, '+-');
        $parts = explode('.', $clean, 2);
        $intPart = (int) ($parts[0] !== '' ? $parts[0] : '0');
        $firstFrac = (int) substr($parts[1] ?? '0', 0, 1);
        if ($firstFrac >= 5) {
            $intPart++;
        }

        return $negative ? -$intPart : $intPart;
    }
}
