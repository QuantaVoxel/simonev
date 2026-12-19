<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RekapPdtt;
use App\Models\Setting;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Layanan ekspor Berita Acara Rekonsiliasi (BAR) ke Excel (.xlsx) multi-sheet di server.
 * Menggunakan PhpSpreadsheet 100% offline dengan konfigurasi dinamis dari tabel pengaturan.
 */
final class PdttExcelService
{
    public const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public const SHEET_TITLE_MAX_LEN = 31;

    public const NUMBER_FORMAT_RUPIAH = '#,##0.00';

    public const NUMBER_FORMAT_INT = '#,##0';

    /** @var array<string, int> */
    private const COLUMN_WIDTHS = [
        'A' => 5,
        'B' => 14,
        'C' => 9,
        'D' => 16,
        'E' => 16,
        'F' => 10,
        'G' => 16,
        'H' => 16,
        'I' => 9,
        'J' => 16,
        'K' => 16,
        'L' => 16,
    ];

    /** @var array<int, string> */
    private const MONETARY_COLUMNS = ['D', 'E', 'G', 'H', 'J', 'K', 'L'];

    /** @var array<int, string> */
    private const COUNT_COLUMNS = ['C', 'F', 'I'];

    private readonly RekapPdtt $rekap;

    private readonly Setting $settings;

    public function __construct(
        ?RekapPdtt $rekap = null,
        ?Setting $settings = null,
    ) {
        $this->rekap = $rekap ?? new RekapPdtt();
        $this->settings = $settings ?? new Setting();
    }

    public static function buildDownloadFilename(int $tahun): string
    {
        return 'Berita_Acara_Rekonsiliasi_' . $tahun . '.xlsx';
    }

    /**
     * Membuat Spreadsheet BAR untuk tahun terpilih, atau null bila belum ada data BAR.
     */
    public function createSpreadsheetForYear(int $tahun): ?Spreadsheet
    {
        $this->assertValidYear($tahun);

        $rows = $this->rekap->findByTahun($tahun);
        if ($rows === []) {
            return null;
        }

        return $this->buildWorkbook($tahun, $rows, $this->settings->all());
    }

    /**
     * Menghasilkan biner file .xlsx untuk tahun terpilih, atau null bila belum ada data BAR.
     */
    public function exportYearToBinary(int $tahun): ?string
    {
        $spreadsheet = $this->createSpreadsheetForYear($tahun);
        if ($spreadsheet === null) {
            return null;
        }

        try {
            return $this->toXlsxBinary($spreadsheet);
        } finally {
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }
    }

    /**
     * Menyusun workbook multi-sheet (1 sheet per badan usaha) dari baris data BAR dan pengaturan.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, string>|null $settings
     */
    public function buildWorkbook(int $tahun, array $rows, ?array $settings = null): Spreadsheet
    {
        $this->assertValidYear($tahun);

        $groups = $this->groupRowsByCompany($rows);
        if ($groups === []) {
            throw new InvalidArgumentException(
                'Belum ada data Berita Acara Rekonsiliasi untuk tahun ' . $tahun . '.'
            );
        }

        $resolvedSettings = array_merge(Setting::DEFAULTS, $settings ?? $this->settings->all());

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('SIMONEV BPJS Cabang Makassar')
            ->setLastModifiedBy('SIMONEV BPJS Cabang Makassar')
            ->setTitle('Berita Acara Rekonsiliasi ' . $tahun)
            ->setSubject('Berita Acara Rekonsiliasi PDTT Tahun ' . $tahun);

        $usedLowerNames = [];
        $first = true;

        foreach ($groups as $group) {
            $sheet = $first ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $first = false;

            $sheetTitle = $this->sanitizeSheetName($group['nama'], $usedLowerNames);
            $this->populateCompanySheet(
                $sheet,
                $sheetTitle,
                $group['nama'],
                $group['rows'],
                $tahun,
                $resolvedSettings
            );
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Mengubah objek Spreadsheet menjadi biner .xlsx siap unduh.
     */
    public function toXlsxBinary(Spreadsheet $spreadsheet): string
    {
        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(true);

        $level = ob_get_level();
        ob_start();
        try {
            $writer->save('php://output');
            $binary = ob_get_contents();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }

        return is_string($binary) ? $binary : '';
    }

    /**
     * Membersihkan nama badan usaha agar sah sebagai nama sheet Excel:
     * tanpa karakter ilegal (\ / ? * [ ] :), maksimal 31 karakter, dan unik.
     *
     * @param array<string, bool> $usedLowerNames
     */
    public function sanitizeSheetName(string $nama, array &$usedLowerNames = []): string
    {
        $cleaned = preg_replace('/[\\\\\/\?\*\[\]:]+/u', ' ', $nama) ?? '';
        $cleaned = trim((string) preg_replace('/\s+/u', ' ', $cleaned));

        if ($cleaned === '') {
            $cleaned = 'Tanpa Nama';
        }

        $base = trim(mb_substr($cleaned, 0, self::SHEET_TITLE_MAX_LEN, 'UTF-8'));
        if ($base === '') {
            $base = 'Tanpa Nama';
        }

        $candidate = $base;
        $suffixIndex = 2;

        while (isset($usedLowerNames[mb_strtolower($candidate, 'UTF-8')])) {
            $suffix = ' (' . $suffixIndex . ')';
            $suffixIndex++;

            $maxPrefixLen = max(1, self::SHEET_TITLE_MAX_LEN - mb_strlen($suffix, 'UTF-8'));
            $prefix = trim(mb_substr($base, 0, $maxPrefixLen, 'UTF-8'));
            if ($prefix === '') {
                $prefix = mb_substr('Tanpa Nama', 0, $maxPrefixLen, 'UTF-8');
            }
            $candidate = $prefix . $suffix;
        }

        $usedLowerNames[mb_strtolower($candidate, 'UTF-8')] = true;

        return $candidate;
    }

    /**
     * Mengelompokkan baris BAR berdasarkan nama badan usaha (case-insensitive, spasi dirapikan)
     * serta mengurutkan perusahaan secara alfabetis dan baris bulan Januari–Desember.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array{nama: string, rows: array<int, array<string, mixed>>}>
     */
    private function groupRowsByCompany(array $rows): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $displayName = trim((string) preg_replace('/\s+/u', ' ', (string) ($row['nama_badan_usaha'] ?? '')));
            if ($displayName === '') {
                $displayName = 'Tanpa Nama';
            }

            $key = mb_strtolower($displayName, 'UTF-8');
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'nama' => $displayName,
                    'rows' => [],
                ];
            }

            $grouped[$key]['rows'][] = $row;
        }

        $monthOrder = array_flip(RekapPdtt::BULAN_SAH);

        foreach ($grouped as &$group) {
            usort($group['rows'], static function (array $a, array $b) use ($monthOrder): int {
                $mA = $monthOrder[(string) ($a['bulan'] ?? '')] ?? 99;
                $mB = $monthOrder[(string) ($b['bulan'] ?? '')] ?? 99;
                if ($mA !== $mB) {
                    return $mA <=> $mB;
                }

                return ((int) ($a['id_rekap'] ?? 0)) <=> ((int) ($b['id_rekap'] ?? 0));
            });
        }
        unset($group);

        $values = array_values($grouped);
        usort($values, static fn (array $a, array $b): int => strnatcasecmp($a['nama'], $b['nama']));

        return $values;
    }

    /**
     * Mengisi satu sheet lengkap untuk satu badan usaha.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, string> $settings
     */
    private function populateCompanySheet(
        Worksheet $sheet,
        string $sheetTitle,
        string $namaPerusahaan,
        array $rows,
        int $tahun,
        array $settings,
    ): void {
        $sheet->setTitle($sheetTitle);

        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToPage(true);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);
        $sheet->setShowGridlines(false);

        foreach (self::COLUMN_WIDTHS as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        // Judul 3 baris dari pengaturan
        $judul3 = trim((string) ($settings['judul_3'] ?? Setting::DEFAULTS['judul_3'])) . ' ' . $namaPerusahaan;
        $titles = [
            1 => (string) ($settings['judul_1'] ?? Setting::DEFAULTS['judul_1']),
            2 => (string) ($settings['judul_2'] ?? Setting::DEFAULTS['judul_2']),
            3 => $judul3,
        ];

        foreach ($titles as $rowNum => $text) {
            $sheet->mergeCells("A{$rowNum}:L{$rowNum}");
            $sheet->setCellValueExplicit("A{$rowNum}", $text, DataType::TYPE_STRING);
            $sheet->getStyle("A{$rowNum}:L{$rowNum}")->applyFromArray([
                'font' => ['name' => 'Arial', 'size' => 11, 'bold' => true],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);
        }

        // Header tabel (baris 5–7)
        $sheet->mergeCells('A5:A6');
        $sheet->mergeCells('B5:B6');
        $sheet->mergeCells('C5:E5');
        $sheet->mergeCells('F5:H5');
        $sheet->mergeCells('I5:L5');

        $sheet->setCellValueExplicit('A5', 'No', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B5', 'Bulan', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C5', 'Data BPJS Kesehatan', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('F5', 'Data Badan Usaha', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('I5', 'Data Hasil Rekonsiliasi', DataType::TYPE_STRING);

        $subHeaders = [
            'C6' => 'Jml. Pekerja',
            'D6' => 'Tagihan Iuran',
            'E6' => 'Iuran Dibayar',
            'F6' => 'Jml. Pekerja',
            'G6' => 'Tagihan Iuran',
            'H6' => 'Iuran Dibayar',
            'I6' => 'Jml. Pekerja',
            'J6' => 'Tagihan Iuran',
            'K6' => 'Koreksi Tagihan',
            'L6' => 'Lebih/Kurang Bayar',
        ];
        foreach ($subHeaders as $coord => $label) {
            $sheet->setCellValueExplicit($coord, $label, DataType::TYPE_STRING);
        }

        $colNumbers = [
            'A7' => 1,
            'B7' => 2,
            'C7' => 3,
            'D7' => 4,
            'E7' => 5,
            'F7' => 6,
            'G7' => 7,
            'H7' => 8,
            'I7' => 9,
            'J7' => 10,
            'K7' => '11 = 10 - 4',
            'L7' => '12 = 10 - 8',
        ];
        foreach ($colNumbers as $coord => $val) {
            if (is_int($val)) {
                $sheet->setCellValue($coord, $val);
            } else {
                $sheet->setCellValueExplicit($coord, $val, DataType::TYPE_STRING);
            }
        }

        $thinBorder = [
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN],
            ],
        ];

        $sheet->getStyle('A5:L7')->applyFromArray($thinBorder);
        $sheet->getStyle('A5:L7')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getStyle('A5:L6')->getFont()->setName('Arial')->setSize(10)->setBold(true);
        $sheet->getStyle('A7:L7')->getFont()->setName('Arial')->setSize(9)->setItalic(true);
        $sheet->getRowDimension(6)->setRowHeight(30);

        // Baris data (mulai baris 8)
        $startRow = 8;
        $totLCents = 0;

        foreach (array_values($rows) as $idx => $row) {
            $r = $startRow + $idx;

            $jpBpjs = (int) ($row['jml_pekerja_bpjs'] ?? 0);
            $dCents = RekapPdtt::decimalToCents((string) ($row['tagihan_iuran_bpjs'] ?? '0.00'));
            $eCents = RekapPdtt::decimalToCents((string) ($row['iuran_dibayar_bpjs'] ?? '0.00'));

            $jpBu = (int) ($row['jml_pekerja_bu'] ?? 0);
            $gCents = RekapPdtt::decimalToCents((string) ($row['tagihan_iuran_bu'] ?? '0.00'));
            $hCents = RekapPdtt::decimalToCents((string) ($row['iuran_dibayar_bu'] ?? '0.00'));

            $jpRek = (int) ($row['jml_pekerja_rekonsiliasi'] ?? 0);
            $jCents = RekapPdtt::decimalToCents((string) ($row['tagihan_iuran_rekonsiliasi'] ?? '0.00'));

            $totLCents += ($jCents - $hCents);

            $bulanLabel = trim((string) ($row['bulan'] ?? '')) . ' ' . $tahun;

            $sheet->setCellValue("A{$r}", $idx + 1);
            $sheet->setCellValueExplicit("B{$r}", $bulanLabel, DataType::TYPE_STRING);
            $sheet->setCellValue("C{$r}", $jpBpjs);
            $sheet->setCellValue("D{$r}", $dCents / 100);
            $sheet->setCellValue("E{$r}", $eCents / 100);
            $sheet->setCellValue("F{$r}", $jpBu);
            $sheet->setCellValue("G{$r}", $gCents / 100);
            $sheet->setCellValue("H{$r}", $hCents / 100);
            $sheet->setCellValue("I{$r}", $jpRek);
            $sheet->setCellValue("J{$r}", $jCents / 100);
            $sheet->setCellValue("K{$r}", "=J{$r}-D{$r}");
            $sheet->setCellValue("L{$r}", "=J{$r}-H{$r}");

            $sheet->getStyle("A{$r}:L{$r}")->applyFromArray($thinBorder);
            $sheet->getStyle("A{$r}:L{$r}")->getFont()->setName('Arial')->setSize(10);
            $sheet->getStyle("A{$r}:L{$r}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

            foreach (self::COUNT_COLUMNS as $col) {
                $sheet->getStyle("{$col}{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode(self::NUMBER_FORMAT_INT);
            }

            foreach (self::MONETARY_COLUMNS as $col) {
                $sheet->getStyle("{$col}{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode(self::NUMBER_FORMAT_RUPIAH);
            }
        }

        // Baris JUMLAH
        $sumRow = $startRow + count($rows);
        $endRow = $sumRow - 1;

        $sheet->mergeCells("A{$sumRow}:B{$sumRow}");
        $sheet->setCellValueExplicit("A{$sumRow}", 'JUMLAH', DataType::TYPE_STRING);

        $sheet->getStyle("A{$sumRow}:L{$sumRow}")->applyFromArray($thinBorder);
        $sheet->getStyle("A{$sumRow}:L{$sumRow}")->getFont()->setName('Arial')->setSize(10)->setBold(true);
        $sheet->getStyle("A{$sumRow}:L{$sumRow}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        foreach (self::MONETARY_COLUMNS as $col) {
            $sheet->setCellValue("{$col}{$sumRow}", "=SUM({$col}{$startRow}:{$col}{$endRow})");
            $sheet->getStyle("{$col}{$sumRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("{$col}{$sumRow}")->getNumberFormat()->setFormatCode(self::NUMBER_FORMAT_RUPIAH);
        }

        // Keterangan hasil rekonsiliasi otomatis
        $hasilRekon = $totLCents > 50 ? 'kurang' : ($totLCents < -50 ? 'lebih' : 'sesuai');
        $ketRow = $sumRow + 2;
        $sheet->setCellValueExplicit("A{$ketRow}", "Ket: Rekon {$hasilRekon}, hasil PDTT", DataType::TYPE_STRING);
        $sheet->getStyle("A{$ketRow}")->applyFromArray([
            'font' => [
                'name' => 'Arial',
                'size' => 10,
                'italic' => true,
                'color' => ['argb' => 'FFFF0000'],
            ],
        ]);

        // Blok tanda tangan Pihak Pertama & Pihak Kedua
        $sigRow = $sumRow + 5;
        $kotaTtd = trim((string) ($settings['kota_ttd'] ?? Setting::DEFAULTS['kota_ttd']));
        $jabatan1 = (string) ($settings['jabatan_1'] ?? Setting::DEFAULTS['jabatan_1']);
        $jabatan2 = (string) ($settings['jabatan_2'] ?? Setting::DEFAULTS['jabatan_2']);
        $pejabatBpjs = (string) ($settings['pejabat_bpjs'] ?? Setting::DEFAULTS['pejabat_bpjs']);

        $signatureCells = [
            "G{$sigRow}" => ($kotaTtd !== '' ? $kotaTtd : Setting::DEFAULTS['kota_ttd']) . ',',
            'C' . ($sigRow + 1) => 'PIHAK PERTAMA',
            'G' . ($sigRow + 1) => 'PIHAK KEDUA',
            'C' . ($sigRow + 2) => $jabatan1,
            'C' . ($sigRow + 3) => $jabatan2,
            'C' . ($sigRow + 9) => $pejabatBpjs,
        ];

        foreach ($signatureCells as $coord => $text) {
            $sheet->setCellValueExplicit($coord, $text, DataType::TYPE_STRING);
            $sheet->getStyle($coord)->getFont()->setName('Arial')->setSize(10);
        }
    }

    private function assertValidYear(int $tahun): void
    {
        if ($tahun < 2000 || $tahun > 2100) {
            throw new InvalidArgumentException('Tahun BAR tidak valid (harus antara 2000 dan 2100).');
        }
    }
}
