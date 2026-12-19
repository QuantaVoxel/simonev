<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Service proteksi anti CSV Formula Injection (SEC-03).
 * Menetralkan karakter pemicu formula Excel/LibreOffice (=, +, -, @, \t, \r)
 * termasuk setelah spasi/whitespace awal sebelum ditulis ke CSV.
 */
final class CsvSecurityService
{
    public const UTF8_BOM = "\xEF\xBB\xBF";

    /**
     * Menetralkan satu nilai sel sebelum ditulis ke berkas CSV.
     */
    public static function sanitizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $text = (string) $value;
        if ($text === '') {
            return '';
        }

        $isFormulaStart = @preg_match('/^[\s]*[=+\-@\t\r]/u', $text);
        if ($isFormulaStart === false) {
            $isFormulaStart = preg_match('/^[ \t\n\r\f\v]*[=+\-@\t\r]/', $text);
        }

        if ($isFormulaStart === 1) {
            return "'" . $text;
        }

        return $text;
    }

    /**
     * Menetralkan seluruh sel dalam satu baris CSV.
     *
     * @param array<int|string, mixed> $row
     * @return array<int|string, string>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map([self::class, 'sanitizeCell'], $row);
    }

    /**
     * Menghapus UTF-8 BOM di awal string bila ada.
     */
    public static function stripUtf8Bom(string $text): string
    {
        return str_starts_with($text, self::UTF8_BOM) ? substr($text, 3) : $text;
    }

    /**
     * Menulis satu baris CSV yang seluruh selnya telah disanitasi via sanitizeRow().
     *
     * @param resource $handle
     * @param array<int|string, mixed> $row
     */
    public static function writeCsvRow($handle, array $row, string $delimiter = ';'): void
    {
        if (!is_resource($handle)) {
            throw new InvalidArgumentException('Handle berkas CSV tidak valid.');
        }

        fputcsv($handle, self::sanitizeRow(array_values($row)), $delimiter, '"', '');
    }
}
