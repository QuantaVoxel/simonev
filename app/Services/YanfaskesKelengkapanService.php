<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Mesin kalkulasi status kelengkapan data otomatis untuk modul Yanfaskes
 * (FKTP, FKRTL, dan Faskes Penunjang: Apotek, Lab, Optik).
 */
final class YanfaskesKelengkapanService
{
    public const STATUS_LENGKAP = 'LENGKAP';
    public const STATUS_PROSES = 'PROSES';
    public const STATUS_BELUM_LENGKAP = 'BELUM_LENGKAP';
    public const STATUS_BELUM_DICEK = 'BELUM_DICEK';

    /** @var array<string, array<string, string>> */
    public const STATUS_META = [
        self::STATUS_LENGKAP => [
            'label' => 'Lengkap',
            'badge_class' => 'smv-badge-success',
            'bar_class' => 'is-lengkap',
            'hex' => '#007A3D',
            'tampil' => 'Kelengkapan',
        ],
        self::STATUS_PROSES => [
            'label' => 'Sedang dalam Proses',
            'badge_class' => 'smv-badge-warning',
            'bar_class' => 'is-proses',
            'hex' => '#D97706',
            'tampil' => 'Progres pemeriksaan',
        ],
        self::STATUS_BELUM_LENGKAP => [
            'label' => 'Belum Lengkap',
            'badge_class' => 'smv-badge-danger',
            'bar_class' => 'is-belum-lengkap',
            'hex' => '#C62F3B',
            'tampil' => 'Kelengkapan',
        ],
        self::STATUS_BELUM_DICEK => [
            'label' => 'Belum Dicek',
            'badge_class' => 'smv-badge-neutral',
            'bar_class' => 'is-belum-dicek',
            'hex' => '#64748B',
            'tampil' => 'Progres',
        ],
    ];

    /** @var array<int, string> */
    public const PENUNJANG_JENIS = ['APOTEK', 'LAB', 'OPTIK'];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $penunjangConfig = null;

    private readonly PDO $pdo;

    /** @var array<int, int>|null */
    private ?array $cachedFktpRequiredItemIds = null;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * Menghitung status kelengkapan 1 faskes dari jumlah total syarat wajib,
     * jumlah syarat yang sudah diperiksa (terisi), dan jumlah syarat yang terpenuhi.
     *
     * @return array{
     *   status: string,
     *   label: string,
     *   badge_class: string,
     *   bar_class: string,
     *   hex: string,
     *   tampil: string,
     *   persen: int,
     *   total: int,
     *   terisi: int,
     *   terpenuhi: int,
     *   ket: string
     * }
     */
    public function computeStatus(int $total, int $terisi, int $terpenuhi): array
    {
        $safeTotal = max(0, $total);
        $safeTerisi = max(0, $terisi);
        $safeTerpenuhi = max(0, $terpenuhi);

        if ($safeTotal <= 0 || $safeTerisi <= 0) {
            $status = self::STATUS_BELUM_DICEK;
            $persen = 0;
            $ket = 'Pemeriksaan belum dilakukan';
            $safeTerisi = 0;
            $safeTerpenuhi = 0;
        } elseif ($safeTerisi < $safeTotal) {
            $status = self::STATUS_PROSES;
            $persen = min(99, (int) round($safeTerisi / $safeTotal * 100));
            $ket = $safeTerisi . ' dari ' . $safeTotal . ' persyaratan sudah diperiksa';
        } elseif ($safeTerpenuhi >= $safeTotal) {
            $status = self::STATUS_LENGKAP;
            $persen = 100;
            $ket = 'Seluruh ' . $safeTotal . ' persyaratan terpenuhi';
        } else {
            $status = self::STATUS_BELUM_LENGKAP;
            $persen = min(99, (int) round($safeTerpenuhi / $safeTotal * 100));
            $ket = $safeTerpenuhi . ' dari ' . $safeTotal . ' persyaratan terpenuhi';
        }

        $meta = self::STATUS_META[$status];

        return [
            'status' => $status,
            'label' => $meta['label'],
            'badge_class' => $meta['badge_class'],
            'bar_class' => $meta['bar_class'],
            'hex' => $meta['hex'],
            'tampil' => $meta['tampil'],
            'persen' => $persen,
            'total' => $safeTotal,
            'terisi' => $safeTerisi,
            'terpenuhi' => $safeTerpenuhi,
            'ket' => $ket,
        ];
    }

    /**
     * Daftar ID butir wajib FKTP:
     * mengecualikan kelompok USG, kolom ringkasan non-syarat, dan butir dengan wajib = 0.
     *
     * @return array<int, int>
     */
    public function getFktpRequiredItemIds(): array
    {
        if ($this->cachedFktpRequiredItemIds !== null) {
            return $this->cachedFktpRequiredItemIds;
        }

        $stmt = $this->pdo->query(
            "SELECT id, kelompok, nama "
            . "FROM rk_item "
            . "WHERE kelompok IN ('DOKUMEN', 'ALAT', 'OBAT', 'KOMITMEN') AND wajib = 1 "
            . "ORDER BY kolom_no ASC"
        );

        $ids = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $kelompok = (string) ($row['kelompok'] ?? '');
            $nama = (string) ($row['nama'] ?? '');
            if (!self::isFktpRequirementEligible($kelompok, $nama)) {
                continue;
            }
            $ids[] = (int) $row['id'];
        }

        $this->cachedFktpRequiredItemIds = $ids;
        return $ids;
    }

    /**
     * Menentukan apakah sebuah butir rk_item berpotensi dihitung sebagai syarat kelengkapan FKTP
     * (mengecualikan kelompok USG dan kolom ringkasan non-syarat pada kelompok DOKUMEN).
     */
    public static function isFktpRequirementEligible(string $kelompok, string $nama): bool
    {
        if (!in_array($kelompok, ['DOKUMEN', 'ALAT', 'OBAT', 'KOMITMEN'], true)) {
            return false;
        }

        if (
            $kelompok === 'DOKUMEN'
            && preg_match('/^(tim|layanan tambahan|belum diisi|nilai rekredensialing|nama input)\b|^jumlah/iu', trim($nama)) === 1
        ) {
            return false;
        }

        return true;
    }

    /**
     * Menghapus cache internal daftar ID butir wajib dalam satu instance service.
     */
    public function clearCache(): void
    {
        $this->cachedFktpRequiredItemIds = null;
    }

    /**
     * Menghitung status kelengkapan untuk sekumpulan FKTP atau FKRTL.
     *
     * @param array<int, int|string>|null $ids Null untuk seluruh faskes pada jenis & tahun tersebut.
     * @return array<int, array<string, mixed>> Map [faskes_id => computeStatus()]
     */
    public function calculateForFaskes(string $jenis, ?array $ids = null, ?int $tahun = null): array
    {
        $jenisNorm = strtoupper(trim($jenis)) === 'FKRTL' ? 'FKRTL' : 'FKTP';

        if ($ids === null) {
            $th = $tahun ?? YanfaskesService::DEFAULT_YEAR;
            $stmt = $this->pdo->prepare('SELECT id FROM rk_faskes WHERE jenis = ? AND tahun = ?');
            $stmt->execute([$jenisNorm, $th]);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }

        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): int => (int) $v, $ids),
            static fn (int $id): bool => $id > 0
        )));

        if ($cleanIds === []) {
            return [];
        }

        return $jenisNorm === 'FKRTL'
            ? $this->calculateFkrtl($cleanIds)
            : $this->calculateFktp($cleanIds);
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function calculateFktp(array $ids): array
    {
        $cleanIds = $this->normalizeIds($ids);
        if ($cleanIds === []) {
            return [];
        }

        $requiredItemIds = $this->getFktpRequiredItemIds();
        $total = count($requiredItemIds);
        $agg = [];

        if ($total > 0) {
            $faskesPh = implode(',', array_fill(0, count($cleanIds), '?'));
            $itemPh = implode(',', array_fill(0, count($requiredItemIds), '?'));

            $sql = "SELECT fi.faskes_id, "
                . "COUNT(*) AS terisi, "
                . "SUM(CASE "
                . "WHEN i.kelompok IN ('ALAT', 'OBAT', 'KOMITMEN') THEN (UPPER(TRIM(fi.nilai)) = 'ADA') "
                . "ELSE (LOWER(TRIM(fi.nilai)) NOT IN ('0', 'tidak ada', 'tidak')) "
                . "END) AS terpenuhi "
                . "FROM rk_faskes_item fi "
                . "INNER JOIN rk_item i ON i.id = fi.item_id "
                . "WHERE fi.faskes_id IN ($faskesPh) "
                . "AND fi.item_id IN ($itemPh) "
                . "AND TRIM(fi.nilai) <> '' "
                . "GROUP BY fi.faskes_id";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array_merge($cleanIds, $requiredItemIds));

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $agg[(int) $row['faskes_id']] = [
                    (int) ($row['terisi'] ?? 0),
                    (int) ($row['terpenuhi'] ?? 0),
                ];
            }
        }

        $out = [];
        foreach ($cleanIds as $id) {
            [$terisi, $terpenuhi] = $agg[$id] ?? [0, 0];
            $out[$id] = $this->computeStatus($total, $terisi, $terpenuhi);
        }

        return $out;
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function calculateFkrtl(array $ids): array
    {
        $cleanIds = $this->normalizeIds($ids);
        if ($cleanIds === []) {
            return [];
        }

        $out = [];
        try {
            $cntStmt = $this->pdo->query(
                "SELECT bagian, COUNT(*) AS jml FROM rk_fkrtl_item WHERE tipe = 'INPUT' GROUP BY bagian"
            );
            $cntByBagian = [];
            foreach ($cntStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cntByBagian[(string) $row['bagian']] = (int) $row['jml'];
            }

            $ph = implode(',', array_fill(0, count($cleanIds), '?'));

            $layStmt = $this->pdo->prepare(
                "SELECT faskes_id, bagian FROM rk_fkrtl_layanan WHERE faskes_id IN ($ph)"
            );
            $layStmt->execute($cleanIds);
            $layanan = [];
            foreach ($layStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $layanan[(int) $row['faskes_id']][(string) $row['bagian']] = true;
            }

            $isiStmt = $this->pdo->prepare(
                "SELECT n.faskes_id, i.bagian, "
                . "COUNT(*) AS terisi, "
                . "SUM(CASE WHEN n.nilai = 'ADA' THEN 1 ELSE 0 END) AS ada "
                . "FROM rk_fkrtl_nilai n "
                . "INNER JOIN rk_fkrtl_item i ON i.id = n.item_id AND i.tipe = 'INPUT' "
                . "WHERE n.faskes_id IN ($ph) AND n.nilai IN ('ADA', 'TIDAK') "
                . "GROUP BY n.faskes_id, i.bagian"
            );
            $isiStmt->execute($cleanIds);
            $isi = [];
            foreach ($isiStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $isi[(int) $row['faskes_id']][(string) $row['bagian']] = [
                    (int) ($row['terisi'] ?? 0),
                    (int) ($row['ada'] ?? 0),
                ];
            }
        } catch (Throwable) {
            foreach ($cleanIds as $id) {
                $out[$id] = $this->computeStatus(0, 0, 0);
            }
            return $out;
        }

        foreach ($cleanIds as $id) {
            $total = 0;
            $terisi = 0;
            $terpenuhi = 0;

            foreach ($cntByBagian as $bagian => $count) {
                // Bagian A selalu wajib; Bagian B..E hanya dihitung bila layanan aktif pada faskes tersebut
                if ($bagian !== 'A' && empty($layanan[$id][$bagian])) {
                    continue;
                }
                $total += $count;
                [$ti, $ad] = $isi[$id][$bagian] ?? [0, 0];
                $terisi += $ti;
                $terpenuhi += $ad;
            }

            $out[$id] = $this->computeStatus($total, $terisi, $terpenuhi);
        }

        return $out;
    }

    /**
     * Menghitung status kelengkapan 1 Faskes Penunjang berdasarkan array nilai item dari DB.
     *
     * @param array<string, array<string, mixed>> $nilaiByItemKey
     * @return array<string, mixed>
     */
    public function calculatePenunjangRow(string $jenis, array $nilaiByItemKey): array
    {
        $meta = self::penunjangMeta($jenis);
        $items = is_array($meta['items'] ?? null) ? $meta['items'] : [];
        $total = count($items);
        $terisi = 0;
        $terpenuhi = 0;

        foreach (array_keys($items) as $itemKey) {
            $cell = $nilaiByItemKey[$itemKey] ?? null;
            if (!is_array($cell)) {
                continue;
            }

            $hasTanggal = !empty($cell['tanggal']);
            $status = strtoupper(trim((string) ($cell['status'] ?? '')));

            if ($status === 'ADA' || $hasTanggal) {
                $terisi++;
                $terpenuhi++;
            } elseif ($status === 'TIDAK_ADA') {
                $terisi++;
            }
        }

        return $this->computeStatus($total, $terisi, $terpenuhi);
    }

    /**
     * Menghitung status kelengkapan sekumpulan baris rk_penunjang.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>> Map [penunjang_id => computeStatus()]
     */
    public function calculatePenunjang(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }

        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT penunjang_id, item_key, status, tanggal FROM rk_penunjang_nilai WHERE penunjang_id IN ($ph)"
        );
        $stmt->execute($ids);

        $nilaiByPid = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $nr) {
            $nilaiByPid[(int) $nr['penunjang_id']][(string) $nr['item_key']] = $nr;
        }

        $out = [];
        foreach ($rows as $row) {
            $pid = (int) ($row['id'] ?? 0);
            if ($pid <= 0) {
                continue;
            }
            $jenis = strtoupper(trim((string) ($row['jenis'] ?? 'APOTEK')));
            $out[$pid] = $this->calculatePenunjangRow($jenis, $nilaiByPid[$pid] ?? []);
        }

        return $out;
    }

    /**
     * Meringkas jumlah faskes per 4 status kelengkapan.
     *
     * @param array<int|string, array<string, mixed>> $klMap
     * @return array<string, int>
     */
    public function summarize(array $klMap): array
    {
        $summary = [
            self::STATUS_LENGKAP => 0,
            self::STATUS_BELUM_LENGKAP => 0,
            self::STATUS_BELUM_DICEK => 0,
            self::STATUS_PROSES => 0,
        ];

        foreach ($klMap as $item) {
            $status = (string) ($item['status'] ?? self::STATUS_BELUM_DICEK);
            if (array_key_exists($status, $summary)) {
                $summary[$status]++;
            }
        }

        return $summary;
    }

    /**
     * Merapikan label butir FKTP (membuang awalan kode seperti "[A01] " dan spasi ganda).
     */
    public static function cleanLabel(string $label): string
    {
        $cleaned = preg_replace('/^\s*\[[A-Za-z]{1,3}\d{1,3}\]\s*/u', '', $label) ?? $label;
        return trim(preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * Metadata resmi item kelengkapan Faskes Penunjang (Apotek 9 butir, Lab 6 butir, Optik 9 butir).
     *
     * @return array<string, mixed>
     */
    public static function penunjangMeta(string $jenis): array
    {
        $all = self::allPenunjangMeta();
        $key = strtoupper(trim($jenis));
        return $all[$key] ?? $all['APOTEK'];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function allPenunjangMeta(): array
    {
        if (self::$penunjangConfig !== null) {
            return self::$penunjangConfig;
        }

        self::$penunjangConfig = [
            'APOTEK' => [
                'kode' => 'APOTEK',
                'label' => 'Apotek',
                'judul' => 'Monitoring & Kelengkapan Berkas Apotek',
                'sub' => 'Rekredensialing, status kelengkapan berkas, serta 9 item dokumen Apotek mitra.',
                'has_alamat' => false,
                'has_rekred' => true,
                'items' => [
                    'k_1' => [
                        'short' => 'Surat Pengajuan Kerja Sama',
                        'label' => 'Surat Pengajuan Perpanjangan Kerja Sama dengan BPJS Kesehatan',
                        'date_hint' => false,
                    ],
                    'k_2' => [
                        'short' => 'Izin Operasional / Sertifikat Standar',
                        'label' => 'Surat Izin Operasional Penyelenggaraan Apotek (Sertifikat Standar Apotek)',
                        'date_hint' => true,
                    ],
                    'k_3' => [
                        'short' => 'SIP (SIPA / SIPTTK)',
                        'label' => 'Surat Izin Praktik (SIP) tenaga kesehatan yang berpraktik *) : a. SIPA bagi Apoteker; atau b. SIPTTK bagi Tenaga Teknis Kefarmasian',
                        'date_hint' => false,
                    ],
                    'k_4' => [
                        'short' => 'NPWP Badan Apotek',
                        'label' => 'Nomor Pokok Wajib Pajak (NPWP) badan atas nama Apotek',
                        'date_hint' => false,
                    ],
                    'k_5' => [
                        'short' => 'Pernyataan Kepatuhan JKN',
                        'label' => 'Surat Pernyataan kesediaan mematuhi seluruh ketentuan program Jaminan Kesehatan',
                        'date_hint' => false,
                    ],
                    'k_6' => [
                        'short' => 'Surat Komitmen Pelayanan',
                        'label' => 'Surat Komitmen Pelayanan Apotek',
                        'date_hint' => false,
                    ],
                    'k_7' => [
                        'short' => 'Struktur Organisasi SDM',
                        'label' => 'Struktur Organisasi SDM',
                        'date_hint' => false,
                    ],
                    'k_8' => [
                        'short' => 'Standar Pelayanan Kefarmasian',
                        'label' => 'Standar Pelayanan/Operasional Kefarmasian',
                        'date_hint' => false,
                    ],
                    'k_9' => [
                        'short' => 'Sertifikat Kepesertaan JKN',
                        'label' => 'Sertifikat Kepesertaan JKN',
                        'date_hint' => true,
                    ],
                ],
            ],
            'LAB' => [
                'kode' => 'LAB',
                'label' => 'Lab',
                'judul' => 'Monitoring & Kelengkapan Berkas Laboratorium',
                'sub' => 'Data identitas lokasi serta 6 item kelengkapan berkas Laboratorium mitra.',
                'has_alamat' => true,
                'has_rekred' => false,
                'items' => [
                    'k_1' => [
                        'short' => 'Surat Permohonan Kerja Sama',
                        'label' => 'Surat permohonan kerja sama',
                        'date_hint' => false,
                    ],
                    'k_2' => [
                        'short' => 'Izin Operasional Lab',
                        'label' => 'Surat izin operasional penyelenggaraan laboratorium',
                        'date_hint' => true,
                    ],
                    'k_3' => [
                        'short' => 'SIP Tenaga Kesehatan',
                        'label' => 'Surat izin praktik (SIP) tenaga kesehatan yang berpraktik',
                        'date_hint' => false,
                    ],
                    'k_4' => [
                        'short' => 'NPWP',
                        'label' => 'Nomor Pokok Wajib Pajak (NPWP)',
                        'date_hint' => false,
                    ],
                    'k_5' => [
                        'short' => 'Pernyataan Kepatuhan JKN',
                        'label' => 'Surat Pernyataan Kesediaan Mematuhi Ketentuan yang Terkait dengan Jaminan Kesehatan Nasional',
                        'date_hint' => false,
                    ],
                    'k_6' => [
                        'short' => 'Sertifikat JKN',
                        'label' => 'Sertifikat JKN',
                        'date_hint' => true,
                    ],
                ],
            ],
            'OPTIK' => [
                'kode' => 'OPTIK',
                'label' => 'Optik',
                'judul' => 'Monitoring & Kelengkapan Berkas Optik',
                'sub' => 'Status berkas serta 9 item dokumen kelengkapan Optik mitra.',
                'has_alamat' => false,
                'has_rekred' => false,
                'items' => [
                    'k_1' => [
                        'short' => 'Surat Permohonan Kerja Sama',
                        'label' => 'Surat permohonan kerja sama',
                        'date_hint' => false,
                    ],
                    'k_2' => [
                        'short' => 'Akta Pendirian (Notaris)',
                        'label' => 'Akta pendirian perusahaan optikal yang disahkan oleh Notaris',
                        'date_hint' => false,
                    ],
                    'k_3' => [
                        'short' => 'Izin Penyelenggaraan / Standar Optik',
                        'label' => 'Surat Izin Penyelenggaraan Optik/ Sertifikat standar optik',
                        'date_hint' => true,
                    ],
                    'k_4' => [
                        'short' => 'NPWP',
                        'label' => 'Nomor Pokok Wajib Pajak (NPWP)',
                        'date_hint' => false,
                    ],
                    'k_5' => [
                        'short' => 'Surat Izin Refraksionis (SIRO)',
                        'label' => 'Surat Izin Refraksionis Optisien (SIRO)',
                        'date_hint' => false,
                    ],
                    'k_6' => [
                        'short' => 'Pernyataan Kepatuhan JKN',
                        'label' => 'Surat Pernyataan Kesediaan Mematuhi Ketentuan yang Terkait dengan Jaminan Kesehatan Nasional',
                        'date_hint' => false,
                    ],
                    'k_7' => [
                        'short' => 'Standar Pelayanan / SPO',
                        'label' => 'Standar pelayanan/ standar prosedur operasional',
                        'date_hint' => false,
                    ],
                    'k_8' => [
                        'short' => 'Izin Edar Kacamata Korektif',
                        'label' => 'Izin Edar bagi Kacamata Korektif',
                        'date_hint' => false,
                    ],
                    'k_9' => [
                        'short' => 'Sertifikat JKN',
                        'label' => 'Sertifikat JKN',
                        'date_hint' => true,
                    ],
                ],
            ],
        ];

        return self::$penunjangConfig;
    }

    /**
     * @param array<int, int|string> $ids
     * @return array<int, int>
     */
    private function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): int => (int) $v, $ids),
            static fn (int $id): bool => $id > 0
        )));
    }
}
