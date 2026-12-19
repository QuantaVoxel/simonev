<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PkpModule;
use App\Models\Participant;
use InvalidArgumentException;

final class PkpImportService
{
    public const MAX_ROWS = 10000;

    private readonly Participant $participants;

    public function __construct(?Participant $participants = null)
    {
        $this->participants = $participants ?? new Participant();
    }

    /**
     * Memvalidasi dan mengimpor (upsert) hingga 10.000 baris peserta dalam transaksi PDO atomik.
     *
     * @param array<int|string, mixed> $rows
     * @return array{count: int, skipped: int}
     */
    public function import(PkpModule $module, array $rows, ?int $createdBy = null): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw new InvalidArgumentException(
                sprintf('Maksimal %d baris peserta per impor.', self::MAX_ROWS)
            );
        }

        $normalized = [];
        $skipped = 0;

        foreach ($rows as $row) {
            if (!is_array($row)) {
                $skipped++;
                continue;
            }

            $namaPeserta = $this->cleanText($row['namaPeserta'] ?? $row['nama_peserta'] ?? '', 190);
            if ($namaPeserta === '') {
                $skipped++;
                continue;
            }

            $namaBu = $this->cleanText($row['namaBU'] ?? $row['nama_bu'] ?? '', 190);
            $noka = $this->cleanText($row['noka'] ?? '', 50);
            $kodeVa = $this->cleanText($row['kodeVA'] ?? $row['kode_va'] ?? '', 80);
            $nohp = $this->cleanText($row['nohp'] ?? '', 40);
            $email = $this->cleanText($row['email'] ?? '', 190);
            $nilaiTagihan = self::parseNominal($row['nilaiTagihan'] ?? $row['nilai_tagihan'] ?? 0);

            $importKey = Participant::computeImportKey($noka, $kodeVa, $namaPeserta, $nohp);

            $normalized[] = [
                'import_key' => $importKey,
                'nama_bu' => $namaBu,
                'noka' => $noka,
                'nama_peserta' => $namaPeserta,
                'kode_va' => $kodeVa,
                'nohp' => $nohp,
                'email' => $email,
                'nilai_tagihan' => $nilaiTagihan,
            ];
        }

        $count = $this->participants->upsertBatch($module, $normalized, $createdBy);

        return [
            'count' => $count,
            'skipped' => $skipped,
        ];
    }

    public static function parseNominal(mixed $raw): string
    {
        if (is_int($raw) || is_float($raw)) {
            $num = (float) $raw;
            if (!is_finite($num) || $num <= 0.0) {
                return '0.00';
            }

            return number_format($num, 2, '.', '');
        }

        if (!is_string($raw)) {
            return '0.00';
        }

        $cleaned = preg_replace('/[^\d.,-]/', '', trim($raw)) ?? '';
        if ($cleaned === '' || str_starts_with($cleaned, '-')) {
            return '0.00';
        }

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $cleaned) === 1) {
            $cleaned = str_replace('.', '', $cleaned);
            $cleaned = str_replace(',', '.', $cleaned);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $cleaned) === 1) {
            $cleaned = str_replace(',', '', $cleaned);
        } elseif (preg_match('/^\d+,\d{1,2}$/', $cleaned) === 1) {
            $cleaned = str_replace(',', '.', $cleaned);
        } else {
            $cleaned = str_replace(',', '', $cleaned);
        }

        if (!is_numeric($cleaned)) {
            return '0.00';
        }

        $num = (float) $cleaned;
        if (!is_finite($num) || $num <= 0.0) {
            return '0.00';
        }

        return number_format($num, 2, '.', '');
    }

    private function cleanText(mixed $value, int $maxLength): string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return '';
        }

        return mb_substr($text, 0, $maxLength, 'UTF-8');
    }
}
