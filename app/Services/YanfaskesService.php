<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Session;
use App\Models\Faskes;
use App\Models\Penunjang;

/**
 * Service konteks & agregasi Dashboard/Rekap Yanfaskes
 * (periode tahun 2020-2100, switcher jenis, dan ringkasan lintas kategori).
 */
final class YanfaskesService
{
    public const DEFAULT_YEAR = 2026;
    public const MIN_YEAR = 2020;
    public const MAX_YEAR = 2100;

    /** @var array<int, string> */
    public const JENIS_FASKES = ['FKTP', 'FKRTL'];

    /** @var array<string, string> */
    public const KELOMPOK_LABEL = [
        'DOKUMEN' => 'Dokumen & Persyaratan',
        'USG' => 'USG',
        'ALAT' => 'Peralatan',
        'OBAT' => 'Obat & Bahan Habis Pakai',
        'KOMITMEN' => 'Komitmen',
    ];

    /** @var array<string, array{0: string, 1: string}> */
    public const FKRTL_BAGIAN = [
        'A' => ['Persyaratan Utama', 'Dokumen Persyaratan Utama'],
        'B' => ['Hemodialisa', 'Dokumen Persyaratan Tambahan: Pelayanan Hemodialisa'],
        'C' => ['Cathlab', 'Dokumen Persyaratan Tambahan: Laboratorium Kateterisasi / Cathlab'],
        'D' => ['Kemoterapi', 'Dokumen Persyaratan Tambahan: Pelayanan Kemoterapi'],
        'E' => ['Radioterapi', 'Dokumen Persyaratan Tambahan: Pelayanan Radioterapi'],
    ];

    /** @var array<string, array{label: string, badge_class: string}> */
    public const BERKAS_STATUS_META = [
        'LENGKAP' => ['label' => 'Lengkap', 'badge_class' => 'smv-badge-success'],
        'TIDAK LENGKAP' => ['label' => 'Tidak Lengkap', 'badge_class' => 'smv-badge-danger'],
        'TIDAK_LENGKAP' => ['label' => 'Tidak Lengkap', 'badge_class' => 'smv-badge-danger'],
        'BELUM' => ['label' => 'Belum Dicek', 'badge_class' => 'smv-badge-neutral'],
    ];

    private readonly Faskes $faskes;
    private readonly Penunjang $penunjang;
    private readonly YanfaskesKelengkapanService $kelengkapan;

    public function __construct(
        ?Faskes $faskes = null,
        ?Penunjang $penunjang = null,
        ?YanfaskesKelengkapanService $kelengkapan = null,
    ) {
        $this->faskes = $faskes ?? new Faskes();
        $this->penunjang = $penunjang ?? new Penunjang();
        $this->kelengkapan = $kelengkapan ?? new YanfaskesKelengkapanService();
    }

    /**
     * Menentukan tahun aktif (2020-2100) dari query ?tahun= atau sesi.
     * Menolak nilai invalid seperti tahun=0 tanpa menimpa sesi yang valid.
     */
    public function resolveTahun(Request $request, Session $session): int
    {
        $rawQuery = $request->query('tahun');
        if ($rawQuery !== null && $rawQuery !== '') {
            $parsed = filter_var($rawQuery, FILTER_VALIDATE_INT);
            if ($parsed !== false && $parsed >= self::MIN_YEAR && $parsed <= self::MAX_YEAR) {
                $session->set('rk_tahun', $parsed);
                return $parsed;
            }
        }

        $fromSession = (int) $session->get('rk_tahun', self::DEFAULT_YEAR);
        if ($fromSession >= self::MIN_YEAR && $fromSession <= self::MAX_YEAR) {
            if (!$session->has('rk_tahun')) {
                $session->set('rk_tahun', $fromSession);
            }
            return $fromSession;
        }

        $session->set('rk_tahun', self::DEFAULT_YEAR);
        return self::DEFAULT_YEAR;
    }

    /**
     * Menentukan jenis faskes aktif (FKTP / FKRTL) dari query ?jenis= atau sesi.
     */
    public function resolveJenis(Request $request, Session $session): string
    {
        $rawJenis = strtoupper(trim((string) $request->query('jenis', '')));
        if (in_array($rawJenis, self::JENIS_FASKES, true)) {
            $session->set('rk_jenis', $rawJenis);
            return $rawJenis;
        }

        $fromSession = strtoupper(trim((string) $session->get('rk_jenis', 'FKTP')));
        if (in_array($fromSession, self::JENIS_FASKES, true)) {
            if (!$session->has('rk_jenis')) {
                $session->set('rk_jenis', $fromSession);
            }
            return $fromSession;
        }

        $session->set('rk_jenis', 'FKTP');
        return 'FKTP';
    }

    /**
     * Mengembalikan daftar tahun yang tersedia pada dropdown global.
     *
     * @return array<int, int>
     */
    public function availableYears(int $activeYear): array
    {
        $baseMax = max(2029, $activeYear + 1);
        $years = range(self::DEFAULT_YEAR, $baseMax);
        $years[] = $activeYear;

        foreach ($this->faskes->distinctYears() as $yr) {
            if ($yr >= self::MIN_YEAR && $yr <= self::MAX_YEAR) {
                $years[] = $yr;
            }
        }
        foreach ($this->penunjang->distinctYears() as $yr) {
            if ($yr >= self::MIN_YEAR && $yr <= self::MAX_YEAR) {
                $years[] = $yr;
            }
        }

        $years = array_values(array_unique(array_filter(
            $years,
            static fn (int $y): bool => $y >= self::MIN_YEAR && $y <= self::MAX_YEAR
        )));
        sort($years);

        return $years;
    }

    /**
     * Menyusun metadata topbar Yanfaskes (switcher FKTP | FKRTL | Penunjang dan dropdown Tahun).
     *
     * @param array<string, mixed> $preservedQuery
     * @return array<string, mixed>
     */
    public function buildTopbarContext(
        string $routePath,
        string $jenis,
        string $tab,
        int $tahun,
        array $preservedQuery = [],
    ): array {
        return [
            'routePath' => $routePath,
            'jenis' => $jenis,
            'tab' => $tab,
            'tahun' => $tahun,
            'years' => $this->availableYears($tahun),
            'preservedQuery' => $preservedQuery,
        ];
    }

    /**
     * Data lengkap Dashboard FKTP / FKRTL.
     *
     * @return array<string, mixed>
     */
    public function getFaskesDashboardData(string $jenis, int $tahun, string $kab = ''): array
    {
        $kabs = $this->faskes->distinctKabKota($jenis, $tahun);
        $stats = $this->faskes->summaryCounts($jenis, $tahun, $kab);
        $total = $stats['total'];

        $pctCek = $total > 0 ? round(($stats['lengkap'] + $stats['tidak_lengkap']) / $total * 100, 1) : 0.0;
        $pctLkp = $total > 0 ? round($stats['lengkap'] / $total * 100, 1) : 0.0;

        $rows = $this->faskes->listBasic($jenis, $tahun, $kab);
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $klMap = $this->kelengkapan->calculateForFaskes($jenis, $ids, $tahun);
        $klRing = $this->kelengkapan->summarize($klMap);
        $klTotal = count($rows);

        $pctSelesai = $klTotal > 0
            ? round(($klRing[YanfaskesKelengkapanService::STATUS_LENGKAP] + $klRing[YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP]) / $klTotal * 100, 1)
            : 0.0;

        $perKab = $this->groupKelengkapanBy($rows, $klMap, 'kab_kota');
        $perTipe = $this->groupKelengkapanBy($rows, $klMap, 'tipe');

        // Prioritas tindak lanjut (maks 10, Belum Lengkap dahulu lalu persentase terendah)
        $prioritas = [];
        foreach ($rows as $row) {
            $fid = (int) $row['id'];
            $kl = $klMap[$fid] ?? $this->kelengkapan->computeStatus(0, 0, 0);
            if (in_array($kl['status'], [YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP, YanfaskesKelengkapanService::STATUS_PROSES], true)) {
                $prioritas[] = [
                    'id' => $fid,
                    'kode' => (string) $row['kode'],
                    'nama' => (string) $row['nama'],
                    'kab_kota' => (string) ($row['kab_kota'] ?? ''),
                    'tipe' => (string) ($row['tipe'] ?? ''),
                    'kl' => $kl,
                ];
            }
        }
        usort($prioritas, static function (array $a, array $b): int {
            $rankA = $a['kl']['status'] === YanfaskesKelengkapanService::STATUS_PROSES ? 1 : 0;
            $rankB = $b['kl']['status'] === YanfaskesKelengkapanService::STATUS_PROSES ? 1 : 0;
            return [$rankA, $a['kl']['persen']] <=> [$rankB, $b['kl']['persen']];
        });
        $prioritas = array_slice($prioritas, 0, 10);

        $topItems = $this->faskes->topMissingItems($jenis, $tahun, $kab, 10);
        foreach ($topItems as &$ti) {
            $ti['nama'] = YanfaskesKelengkapanService::cleanLabel((string) ($ti['nama'] ?? ''));
            $kelompok = (string) ($ti['kelompok'] ?? '');
            $ti['kelompok_label'] = self::KELOMPOK_LABEL[$kelompok] ?? $kelompok;
        }
        unset($ti);

        $picLoad = $this->faskes->picWorkload($jenis, $tahun, $kab, 10);
        $penunjangSummary = $this->getPenunjangSummary($tahun, '', $kab);

        $statusDefs = $this->statusChartDefs();
        $charts = [
            'hasData' => $klTotal > 0,
            'statusDefs' => $statusDefs,
            'donut' => [
                'id' => 'cStatus',
                'labels' => array_column($statusDefs, 'label'),
                'data' => array_map(static fn (array $d): int => (int) ($klRing[$d['key']] ?? 0), $statusDefs),
                'colors' => array_column($statusDefs, 'hex'),
            ],
            'kab' => $this->toStackedChart($perKab, $statusDefs, 'cKab', false),
            'tipe' => $this->toStackedChart($perTipe, $statusDefs, 'cTipe', true),
        ];

        return [
            'jenis' => $jenis,
            'tahun' => $tahun,
            'kab' => $kab,
            'kabs' => $kabs,
            'stats' => $stats,
            'pctCek' => $pctCek,
            'pctLkp' => $pctLkp,
            'klMap' => $klMap,
            'klRing' => $klRing,
            'klTotal' => $klTotal,
            'pctSelesai' => $pctSelesai,
            'prioritas' => $prioritas,
            'topItems' => $topItems,
            'picLoad' => $picLoad,
            'penunjangSummary' => $penunjangSummary,
            'charts' => $charts,
        ];
    }

    /**
     * Data lengkap Rekapitulasi FKTP / FKRTL.
     *
     * @return array<string, mixed>
     */
    public function getFaskesRekapData(string $jenis, int $tahun, string $kab = ''): array
    {
        $kabs = $this->faskes->distinctKabKota($jenis, $tahun);
        $stats = $this->faskes->summaryCounts($jenis, $tahun, $kab);
        $pctLkp = $stats['total'] > 0 ? round($stats['lengkap'] / $stats['total'] * 100, 1) : 0.0;

        $rows = $this->faskes->listBasic($jenis, $tahun, $kab);
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $klMap = $this->kelengkapan->calculateForFaskes($jenis, $ids, $tahun);
        $klRing = $this->kelengkapan->summarize($klMap);

        $perKlKab = $this->groupKelengkapanBy($rows, $klMap, 'kab_kota', true);
        $perTipeBerkas = $this->faskes->berkasBreakdownBy($jenis, $tahun, 'tipe', $kab);
        $perKabBerkas = $this->faskes->berkasBreakdownBy($jenis, $tahun, 'kab_kota', $kab);

        $topItems = $this->faskes->topMissingItems($jenis, $tahun, $kab, 10);
        foreach ($topItems as &$ti) {
            $ti['nama'] = YanfaskesKelengkapanService::cleanLabel((string) ($ti['nama'] ?? ''));
            $kelompok = (string) ($ti['kelompok'] ?? '');
            $ti['kelompok_label'] = self::KELOMPOK_LABEL[$kelompok] ?? $kelompok;
        }
        unset($ti);

        $penunjangSummary = $this->getPenunjangSummary($tahun, '', $kab);

        return [
            'jenis' => $jenis,
            'tahun' => $tahun,
            'kab' => $kab,
            'kabs' => $kabs,
            'stats' => $stats,
            'pctLkp' => $pctLkp,
            'klRing' => $klRing,
            'klTotal' => count($rows),
            'perKlKab' => $perKlKab,
            'perTipeBerkas' => $perTipeBerkas,
            'perKabBerkas' => $perKabBerkas,
            'topItems' => $topItems,
            'penunjangSummary' => $penunjangSummary,
        ];
    }

    /**
     * Ringkasan & analitik lengkap untuk Faskes Penunjang (Apotek, Lab, Optik),
     * dipakai baik oleh Dashboard Penunjang, Rekap Penunjang, maupun kartu ringkasan lintas kategori.
     *
     * @return array<string, mixed>
     */
    public function getPenunjangSummary(int $tahun, string $filterJenis = '', string $filterKab = ''): array
    {
        $normJenis = in_array(strtoupper($filterJenis), YanfaskesKelengkapanService::PENUNJANG_JENIS, true)
            ? strtoupper($filterJenis)
            : '';

        $rows = $this->penunjang->listByFilter($tahun, $normJenis, $filterKab);
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $nilaiByPid = $this->penunjang->fetchNilaiMap($ids);
        $berkasTotal = $this->penunjang->countAttachments($ids);

        $perJenis = [];
        $kurangItem = [];
        foreach (YanfaskesKelengkapanService::PENUNJANG_JENIS as $j) {
            $meta = YanfaskesKelengkapanService::penunjangMeta($j);
            $items = is_array($meta['items'] ?? null) ? $meta['items'] : [];
            $perJenis[$j] = [
                'kode' => $j,
                'label' => (string) $meta['label'],
                'item_count' => count($items),
                'total' => 0,
                'lengkap' => 0,
                'tidak_lengkap' => 0,
                'belum' => 0,
                'item_ada' => 0,
                'item_slot' => 0,
                YanfaskesKelengkapanService::STATUS_LENGKAP => 0,
                YanfaskesKelengkapanService::STATUS_PROSES => 0,
                YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP => 0,
                YanfaskesKelengkapanService::STATUS_BELUM_DICEK => 0,
            ];
            foreach ($items as $k => $it) {
                $kurangItem[$j . ':' . $k] = [
                    'jenis' => (string) $meta['label'],
                    'label' => (string) ($it['short'] ?? $k),
                    'n' => 0,
                ];
            }
        }

        $perKabBerkas = [];
        $perKlKab = [];
        $klRing = [
            YanfaskesKelengkapanService::STATUS_LENGKAP => 0,
            YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP => 0,
            YanfaskesKelengkapanService::STATUS_BELUM_DICEK => 0,
            YanfaskesKelengkapanService::STATUS_PROSES => 0,
        ];

        $total = 0;
        $lengkap = 0;
        $tidakLengkap = 0;
        $belum = 0;
        $butuhTindak = [];

        foreach ($rows as $row) {
            $j = (string) $row['jenis'];
            $pid = (int) $row['id'];
            $st = (string) ($row['berkas_status'] ?? 'BELUM');
            if (!in_array($st, ['LENGKAP', 'TIDAK_LENGKAP', 'BELUM'], true)) {
                $st = 'BELUM';
            }

            $total++;
            $perJenis[$j]['total']++;
            if ($st === 'LENGKAP') {
                $lengkap++;
                $perJenis[$j]['lengkap']++;
            } elseif ($st === 'TIDAK_LENGKAP') {
                $tidakLengkap++;
                $perJenis[$j]['tidak_lengkap']++;
            } else {
                $belum++;
                $perJenis[$j]['belum']++;
            }

            $kb = trim((string) ($row['kab_kota'] ?? ''));
            if ($kb === '') {
                $kb = '(kosong)';
            }
            if (!isset($perKabBerkas[$kb])) {
                $perKabBerkas[$kb] = ['total' => 0, 'LENGKAP' => 0, 'TIDAK_LENGKAP' => 0, 'BELUM' => 0];
            }
            $perKabBerkas[$kb]['total']++;
            $perKabBerkas[$kb][$st]++;

            $nMap = $nilaiByPid[$pid] ?? [];
            $kl = $this->kelengkapan->calculatePenunjangRow($j, $nMap);
            $klStatus = $kl['status'];

            $klRing[$klStatus]++;
            $perJenis[$j][$klStatus]++;

            if (!isset($perKlKab[$kb])) {
                $perKlKab[$kb] = [
                    'total' => 0,
                    YanfaskesKelengkapanService::STATUS_LENGKAP => 0,
                    YanfaskesKelengkapanService::STATUS_PROSES => 0,
                    YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP => 0,
                    YanfaskesKelengkapanService::STATUS_BELUM_DICEK => 0,
                ];
            }
            $perKlKab[$kb]['total']++;
            $perKlKab[$kb][$klStatus]++;

            $itemsDef = YanfaskesKelengkapanService::penunjangMeta($j)['items'];
            foreach (array_keys($itemsDef) as $k) {
                $cell = $nMap[$k] ?? null;
                $isAda = is_array($cell) && (($cell['status'] ?? '') === 'ADA' || !empty($cell['tanggal']));
                if (!$isAda) {
                    $kurangItem[$j . ':' . $k]['n']++;
                }
            }

            $perJenis[$j]['item_ada'] += $kl['terpenuhi'];
            $perJenis[$j]['item_slot'] += $kl['total'];

            if ($klStatus !== YanfaskesKelengkapanService::STATUS_LENGKAP || $st !== 'LENGKAP') {
                $butuhTindak[] = [
                    'id' => $pid,
                    'jenis' => $j,
                    'jenis_label' => $perJenis[$j]['label'],
                    'kode' => (string) $row['kode_faskes'],
                    'nama' => (string) $row['nama_faskes'],
                    'kab_kota' => (string) ($row['kab_kota'] ?? ''),
                    'berkas_status' => $st,
                    'kl' => $kl,
                ];
            }
        }

        uasort($perKabBerkas, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
        uasort($perKlKab, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        usort($kurangItem, static fn (array $a, array $b): int => $b['n'] <=> $a['n']);
        $kurangItem = array_values(array_filter($kurangItem, static fn (array $x): bool => $x['n'] > 0));

        usort($butuhTindak, static function (array $a, array $b): int {
            $prioA = $a['kl']['status'] === YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP ? 0 : ($a['kl']['status'] === YanfaskesKelengkapanService::STATUS_PROSES ? 1 : 2);
            $prioB = $b['kl']['status'] === YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP ? 0 : ($b['kl']['status'] === YanfaskesKelengkapanService::STATUS_PROSES ? 1 : 2);
            return [$prioA, $a['kl']['persen']] <=> [$prioB, $b['kl']['persen']];
        });

        $pctLkp = $total > 0 ? round($lengkap / $total * 100, 1) : 0.0;
        $pctCek = $total > 0 ? round(($lengkap + $tidakLengkap) / $total * 100, 1) : 0.0;
        $pctSelesai = $total > 0
            ? round(($klRing[YanfaskesKelengkapanService::STATUS_LENGKAP] + $klRing[YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP]) / $total * 100, 1)
            : 0.0;

        $statusDefs = $this->statusChartDefs();
        $perJenisChartRows = [];
        foreach ($perJenis as $jKode => $jData) {
            if ($normJenis !== '' && $normJenis !== $jKode) {
                continue;
            }
            $perJenisChartRows[$jData['label']] = [
                YanfaskesKelengkapanService::STATUS_LENGKAP => $jData[YanfaskesKelengkapanService::STATUS_LENGKAP],
                YanfaskesKelengkapanService::STATUS_PROSES => $jData[YanfaskesKelengkapanService::STATUS_PROSES],
                YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP => $jData[YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP],
                YanfaskesKelengkapanService::STATUS_BELUM_DICEK => $jData[YanfaskesKelengkapanService::STATUS_BELUM_DICEK],
            ];
        }

        $charts = [
            'hasData' => $total > 0,
            'statusDefs' => $statusDefs,
            'donut' => [
                'id' => 'cPjStatus',
                'labels' => array_column($statusDefs, 'label'),
                'data' => array_map(static fn (array $d): int => (int) ($klRing[$d['key']] ?? 0), $statusDefs),
                'colors' => array_column($statusDefs, 'hex'),
            ],
            'jenis' => $this->toStackedChart($perJenisChartRows, $statusDefs, 'cPjJenis', false),
            'kab' => $this->toStackedChart($perKlKab, $statusDefs, 'cPjKab', false),
        ];

        return [
            'tahun' => $tahun,
            'filter_jenis' => $normJenis,
            'filter_kab' => $filterKab,
            'kabs' => $this->penunjang->distinctKabKota($tahun),
            'total' => $total,
            'lengkap' => $lengkap,
            'tidak_lengkap' => $tidakLengkap,
            'belum' => $belum,
            'pct_lkp' => $pctLkp,
            'pct_cek' => $pctCek,
            'pct_selesai' => $pctSelesai,
            'berkas_total' => $berkasTotal,
            'kl_ring' => $klRing,
            'per_jenis' => $perJenis,
            'per_kab_berkas' => $perKabBerkas,
            'per_kl_kab' => $perKlKab,
            'kurang_item' => array_slice($kurangItem, 0, 10),
            'butuh_tindak' => array_slice($butuhTindak, 0, 12),
            'charts' => $charts,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, array<string, mixed>> $klMap
     * @return array<string, array<string, int>>
     */
    private function groupKelengkapanBy(array $rows, array $klMap, string $field, bool $includeTotal = false): array
    {
        $out = [];
        foreach ($rows as $row) {
            $group = trim((string) ($row[$field] ?? ''));
            if ($group === '') {
                $group = '(kosong)';
            }

            if (!isset($out[$group])) {
                $out[$group] = [
                    YanfaskesKelengkapanService::STATUS_LENGKAP => 0,
                    YanfaskesKelengkapanService::STATUS_PROSES => 0,
                    YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP => 0,
                    YanfaskesKelengkapanService::STATUS_BELUM_DICEK => 0,
                ];
                if ($includeTotal) {
                    $out[$group]['total'] = 0;
                }
            }

            $fid = (int) $row['id'];
            $status = (string) ($klMap[$fid]['status'] ?? YanfaskesKelengkapanService::STATUS_BELUM_DICEK);
            if (!isset($out[$group][$status])) {
                $status = YanfaskesKelengkapanService::STATUS_BELUM_DICEK;
            }
            $out[$group][$status]++;
            if ($includeTotal) {
                $out[$group]['total']++;
            }
        }

        uasort($out, static function (array $a, array $b) use ($includeTotal): int {
            $sumA = $includeTotal ? (int) ($a['total'] ?? 0) : array_sum($a);
            $sumB = $includeTotal ? (int) ($b['total'] ?? 0) : array_sum($b);
            return $sumB <=> $sumA;
        });

        return $out;
    }

    /**
     * @return array<int, array{key: string, label: string, hex: string}>
     */
    private function statusChartDefs(): array
    {
        $order = [
            YanfaskesKelengkapanService::STATUS_LENGKAP,
            YanfaskesKelengkapanService::STATUS_PROSES,
            YanfaskesKelengkapanService::STATUS_BELUM_LENGKAP,
            YanfaskesKelengkapanService::STATUS_BELUM_DICEK,
        ];

        $defs = [];
        foreach ($order as $key) {
            $meta = YanfaskesKelengkapanService::STATUS_META[$key];
            $defs[] = [
                'key' => $key,
                'label' => $meta['label'],
                'hex' => $meta['hex'],
            ];
        }

        return $defs;
    }

    /**
     * @param array<string, array<string, int>> $groupedRows
     * @param array<int, array{key: string, label: string, hex: string}> $statusDefs
     * @return array<string, mixed>
     */
    private function toStackedChart(array $groupedRows, array $statusDefs, string $canvasId, bool $horizontal): array
    {
        $labels = array_keys($groupedRows);
        $series = [];
        foreach ($statusDefs as $def) {
            $k = $def['key'];
            $series[$k] = array_values(array_map(
                static fn (array $r): int => (int) ($r[$k] ?? 0),
                $groupedRows
            ));
        }

        return [
            'id' => $canvasId,
            'horizontal' => $horizontal,
            'labels' => $labels,
            'series' => $series,
        ];
    }
}
