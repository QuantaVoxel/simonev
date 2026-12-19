<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Penunjang;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Service ekspor CSV UTF-8 BOM (FKTP, FKRTL, Apotek, Lab, Optik, Penunjang Gabungan)
 * serta Paket Lengkap Semua Faskes (.zip) dengan sanitasi anti CSV Formula Injection (SEC-03).
 */
final class YanfaskesExportService
{
    public const EXPORT_COLS = 105;
    public const COL_JADWAL = 28;
    public const COL_PIC = 29;
    public const COL_CATATAN = 105;

    /** @var array<int, string> */
    public const STATIC_HEADERS = [
        1 => 'NO',
        2 => 'NAMA KAB/ KOTA',
        3 => 'KODE FASKES',
        4 => 'NAMA FASKES',
        5 => 'Jumlah Peserta',
        6 => 'ALAMAT',
        7 => 'KECAMATAN',
        8 => 'KELURAHAN',
        9 => 'TIPE FASKES',
        10 => 'LENGKAP',
        11 => 'TIDAK LENGKAP',
        12 => 'Pengiriman berkas',
        28 => 'Jadwal rekredensialing',
        29 => 'PIC',
        105 => 'Catatan Hasil Rekredensialing',
    ];

    private readonly PDO $pdo;
    private readonly YanfaskesKelengkapanService $kelengkapan;

    public function __construct(
        ?PDO $pdo = null,
        ?YanfaskesKelengkapanService $kelengkapan = null,
    ) {
        $this->pdo = $pdo ?? Database::connection();
        $this->kelengkapan = $kelengkapan ?? new YanfaskesKelengkapanService($this->pdo);
    }

    /**
     * Mengambil metadata & jumlah faskes per kategori untuk halaman Pusat Export.
     *
     * @return array{
     *     tahun: int,
     *     kab: string,
     *     kabs: array<int, string>,
     *     counts: array{
     *         FKTP: int,
     *         FKRTL: int,
     *         APOTEK: int,
     *         LAB: int,
     *         OPTIK: int,
     *         PENUNJANG: int,
     *         SEMUA: int
     *     },
     *     zipAvailable: bool
     * }
     */
    public function getExportCenterData(int $tahun, string $kab = ''): array
    {
        $qK1 = $this->pdo->prepare(
            "SELECT DISTINCT kab_kota FROM rk_faskes WHERE tahun = ? AND kab_kota IS NOT NULL AND TRIM(kab_kota) <> ''"
        );
        $qK1->execute([$tahun]);
        $kabs1 = array_map(static fn (mixed $v): string => (string) $v, $qK1->fetchAll(PDO::FETCH_COLUMN));

        $qK2 = $this->pdo->prepare(
            "SELECT DISTINCT kab_kota FROM rk_penunjang WHERE tahun = ? AND TRIM(kab_kota) <> ''"
        );
        $qK2->execute([$tahun]);
        $kabs2 = array_map(static fn (mixed $v): string => (string) $v, $qK2->fetchAll(PDO::FETCH_COLUMN));

        $allKabs = array_values(array_unique(array_merge($kabs1, $kabs2)));
        sort($allKabs);

        $kabSql = $kab !== '' ? ' AND kab_kota = ?' : '';
        $fktpParams = $kab !== '' ? ['FKTP', $tahun, $kab] : ['FKTP', $tahun];
        $qFktp = $this->pdo->prepare("SELECT COUNT(*) FROM rk_faskes WHERE jenis = ? AND tahun = ?{$kabSql}");
        $qFktp->execute($fktpParams);
        $cntFktp = (int) $qFktp->fetchColumn();

        $fkrtlParams = $kab !== '' ? ['FKRTL', $tahun, $kab] : ['FKRTL', $tahun];
        $qFkrtl = $this->pdo->prepare("SELECT COUNT(*) FROM rk_faskes WHERE jenis = ? AND tahun = ?{$kabSql}");
        $qFkrtl->execute($fkrtlParams);
        $cntFkrtl = (int) $qFkrtl->fetchColumn();

        $cntPen = ['APOTEK' => 0, 'LAB' => 0, 'OPTIK' => 0];
        $penParams = $kab !== '' ? [$tahun, $kab] : [$tahun];
        $qPen = $this->pdo->prepare(
            "SELECT jenis, COUNT(*) AS jml FROM rk_penunjang WHERE tahun = ?{$kabSql} GROUP BY jenis"
        );
        $qPen->execute($penParams);
        foreach ($qPen->fetchAll(PDO::FETCH_ASSOC) as $pr) {
            $j = strtoupper((string) ($pr['jenis'] ?? ''));
            if (array_key_exists($j, $cntPen)) {
                $cntPen[$j] = (int) ($pr['jml'] ?? 0);
            }
        }

        $totPen = $cntPen['APOTEK'] + $cntPen['LAB'] + $cntPen['OPTIK'];

        return [
            'tahun' => $tahun,
            'kab' => $kab,
            'kabs' => $allKabs,
            'counts' => [
                'FKTP' => $cntFktp,
                'FKRTL' => $cntFkrtl,
                'APOTEK' => $cntPen['APOTEK'],
                'LAB' => $cntPen['LAB'],
                'OPTIK' => $cntPen['OPTIK'],
                'PENUNJANG' => $totPen,
                'SEMUA' => $cntFktp + $cntFkrtl + $totPen,
            ],
            'zipAvailable' => class_exists(ZipArchive::class),
        ];
    }

    /**
     * Menghasilkan muatan unduhan (binary, nama berkas, dan MIME) berdasarkan jenis ekspor.
     *
     * @return array{binary: string, filename: string, mime: string}
     */
    public function exportByJenis(string $jenis, int $tahun, string $kab = '', ?bool $useZip = null): array
    {
        $norm = strtoupper(trim($jenis));
        $stamp = date('Ymd_His');

        if ($norm === 'SEMUA') {
            return $this->buildAllExport($tahun, $kab, $useZip);
        }

        if ($norm === 'FKRTL') {
            return [
                'binary' => $this->buildFkrtlCsv($tahun, $kab),
                'filename' => 'Checklist_FKRTL_' . $stamp . '.csv',
                'mime' => 'text/csv; charset=utf-8',
            ];
        }

        if (in_array($norm, YanfaskesKelengkapanService::PENUNJANG_JENIS, true)) {
            return [
                'binary' => $this->buildPenunjangCsv($norm, $tahun, $kab),
                'filename' => 'Rekredensialing_' . $norm . '_export_' . $stamp . '.csv',
                'mime' => 'text/csv; charset=utf-8',
            ];
        }

        if ($norm === 'PENUNJANG') {
            return [
                'binary' => $this->buildPenunjangGabunganCsv($tahun, $kab),
                'filename' => 'Rekredensialing_Penunjang_Gabungan_' . $stamp . '.csv',
                'mime' => 'text/csv; charset=utf-8',
            ];
        }

        return [
            'binary' => $this->buildFktpCsv($tahun, $kab, 'FKTP'),
            'filename' => 'Rekredensialing_FKTP_export_' . $stamp . '.csv',
            'mime' => 'text/csv; charset=utf-8',
        ];
    }

    public function buildFktpCsv(int $tahun, string $kab = '', string $jenis = 'FKTP', string $delimiter = ';'): string
    {
        return $this->renderStreamToString(function ($out) use ($tahun, $kab, $jenis, $delimiter): void {
            $this->writeFktpCsv($out, $tahun, $kab, $jenis, $delimiter);
        });
    }

    /**
     * Menulis CSV FKTP 105 kolom ber-BOM UTF-8 dengan sanitasi SEC-03.
     *
     * @param resource $out
     */
    public function writeFktpCsv($out, int $tahun, string $kab = '', string $jenis = 'FKTP', string $delimiter = ';'): void
    {
        $itemsStmt = $this->pdo->query('SELECT id, kolom_no, kelompok, nama, header_asli FROM rk_item ORDER BY kolom_no ASC');
        $byCol = [];
        if ($itemsStmt !== false) {
            foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $i) {
                $byCol[(int) $i['kolom_no']] = $i;
            }
        }

        fwrite($out, CsvSecurityService::UTF8_BOM);

        $head = [];
        for ($n = 1; $n <= self::EXPORT_COLS; $n++) {
            $head[] = self::STATIC_HEADERS[$n]
                ?? (($byCol[$n]['header_asli'] ?? '') !== '' ? (string) $byCol[$n]['header_asli'] : (string) ($byCol[$n]['nama'] ?? ''));
        }
        CsvSecurityService::writeCsvRow($out, $head, $delimiter);

        $sql = 'SELECT * FROM rk_faskes WHERE jenis = :j AND tahun = :t'
            . ($kab !== '' ? ' AND kab_kota = :k' : '')
            . ' ORDER BY kab_kota ASC, nama ASC, id ASC';
        $params = [':j' => $jenis, ':t' => $tahun];
        if ($kab !== '') {
            $params[':k'] = $kab;
        }
        $qf = $this->pdo->prepare($sql);
        $qf->execute($params);
        $faskesRows = $qf->fetchAll(PDO::FETCH_ASSOC);

        $vals = [];
        if ($faskesRows !== []) {
            $fids = array_map(static fn (array $r): int => (int) $r['id'], $faskesRows);
            $ph = implode(',', array_fill(0, count($fids), '?'));
            $qv = $this->pdo->prepare("SELECT faskes_id, item_id, nilai FROM rk_faskes_item WHERE faskes_id IN ($ph)");
            $qv->execute($fids);
            foreach ($qv->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $vals[(int) $r['faskes_id']][(int) $r['item_id']] = (string) $r['nilai'];
            }
        }

        $no = 0;
        foreach ($faskesRows as $f) {
            $fid = (int) $f['id'];
            $row = array_fill(1, self::EXPORT_COLS, '');
            $row[1] = ++$no;
            $row[2] = $f['kab_kota'] ?? '';
            $row[3] = $f['kode'] ?? '';
            $row[4] = $f['nama'] ?? '';
            $row[5] = $f['jumlah_peserta'] ?? '';
            $row[6] = $f['alamat'] ?? '';
            $row[7] = $f['kecamatan'] ?? '';
            $row[8] = $f['kelurahan'] ?? '';
            $row[9] = $f['tipe'] ?? '';
            $row[10] = ($f['status_berkas'] ?? '') === 'LENGKAP' ? 1 : '';
            $row[11] = ($f['status_berkas'] ?? '') === 'TIDAK LENGKAP' ? 1 : '';
            $row[12] = $f['pengiriman'] ?? '';
            $row[self::COL_JADWAL] = $f['jadwal'] ?? '';
            $row[self::COL_PIC] = $f['pic'] ?? '';
            $row[self::COL_CATATAN] = $f['catatan_rekred'] ?? '';

            foreach ($byCol as $n => $it) {
                $itemId = (int) $it['id'];
                $v = $vals[$fid][$itemId] ?? '';
                $row[$n] = $v === 'ADA' ? 'Ada' : ($v === 'TIDAK' ? 'Tidak Ada' : $v);
            }

            CsvSecurityService::writeCsvRow($out, array_values($row), $delimiter);
        }
    }

    public function buildFkrtlCsv(int $tahun, string $kab = '', string $delimiter = ';'): string
    {
        return $this->renderStreamToString(function ($out) use ($tahun, $kab, $delimiter): void {
            $this->writeFkrtlCsv($out, $tahun, $kab, $delimiter);
        });
    }

    /**
     * Menulis CSV FKRTL (1 baris per RS, seluruh butir Bagian A-E + profil) dengan sanitasi SEC-03.
     *
     * @param resource $out
     */
    public function writeFkrtlCsv($out, int $tahun, string $kab = '', string $delimiter = ';'): void
    {
        $itemsStmt = $this->pdo->query('SELECT * FROM rk_fkrtl_item ORDER BY urut ASC');
        $items = $itemsStmt !== false ? $itemsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $kolom = [];
        $stack = [];
        $bagLast = null;
        foreach ($items as $it) {
            if ($it['bagian'] !== $bagLast) {
                $stack = [];
                $bagLast = (string) $it['bagian'];
            }
            $lv = max(1, (int) $it['level']);
            if ($it['tipe'] === 'JUDUL') {
                $stack[$lv] = (string) $it['teks'];
                foreach (array_keys($stack) as $k) {
                    if ($k > $lv) {
                        unset($stack[$k]);
                    }
                }
                continue;
            }
            if ($it['tipe'] !== 'INPUT') {
                continue;
            }
            $ctx = '';
            for ($k = $lv - 1; $k >= 1; $k--) {
                if (isset($stack[$k])) {
                    $ctx = mb_substr($stack[$k], 0, 50) . ' > ';
                    break;
                }
            }
            $kolom[] = [
                'id' => (int) $it['id'],
                'bagian' => (string) $it['bagian'],
                'judul' => $ctx . mb_substr((string) $it['teks'], 0, 100),
            ];
        }

        $sql = "SELECT * FROM rk_faskes WHERE jenis = 'FKRTL' AND tahun = :tahun"
            . ($kab !== '' ? ' AND kab_kota = :kab' : '')
            . ' ORDER BY kab_kota ASC, nama ASC, id ASC';
        $params = [':tahun' => $tahun];
        if ($kab !== '') {
            $params[':kab'] = $kab;
        }
        $qf = $this->pdo->prepare($sql);
        $qf->execute($params);
        $faskes = $qf->fetchAll(PDO::FETCH_ASSOC);

        $nil = [];
        $lay = [];
        $prof = [];
        if ($faskes !== []) {
            $fids = array_map(static fn (array $r): int => (int) $r['id'], $faskes);
            $ph = implode(',', array_fill(0, count($fids), '?'));

            $qn = $this->pdo->prepare("SELECT faskes_id, item_id, nilai FROM rk_fkrtl_nilai WHERE faskes_id IN ($ph)");
            $qn->execute($fids);
            foreach ($qn->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $nil[(int) $r['faskes_id']][(int) $r['item_id']] = (string) $r['nilai'];
            }

            $ql = $this->pdo->prepare("SELECT faskes_id, bagian FROM rk_fkrtl_layanan WHERE faskes_id IN ($ph)");
            $ql->execute($fids);
            foreach ($ql->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $lay[(int) $r['faskes_id']][(string) $r['bagian']] = true;
            }

            $qp = $this->pdo->prepare("SELECT * FROM rk_fkrtl_profil WHERE faskes_id IN ($ph)");
            $qp->execute($fids);
            foreach ($qp->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $prof[(int) $r['faskes_id']] = $r;
            }
        }

        fwrite($out, CsvSecurityService::UTF8_BOM);

        $head = [
            'NO',
            'NAMA KAB/ KOTA',
            'KODE FASKES',
            'NAMA FASKES',
            'ALAMAT',
            'TIPE FASKES',
            'LENGKAP',
            'TIDAK LENGKAP',
            'Pengiriman berkas',
            'Jadwal rekredensialing',
            'PIC',
            'Skor Kepatuhan',
            'Tim',
            'Layanan Tambahan',
            'Jumlah Ada',
            'Jumlah Tidak Ada',
            'Belum Diisi',
        ];
        foreach ($kolom as $k) {
            $head[] = $k['judul'];
        }
        $head[] = 'Catatan Hasil Rekredensialing';
        CsvSecurityService::writeCsvRow($out, $head, $delimiter);

        $no = 0;
        foreach ($faskes as $f) {
            $id = (int) $f['id'];
            $ada = 0;
            $tdk = 0;
            $kos = 0;
            $cells = [];

            foreach ($kolom as $k) {
                $berlaku = $k['bagian'] === 'A' || isset($lay[$id][$k['bagian']]);
                $v = $nil[$id][$k['id']] ?? '';
                if ($v === 'ADA') {
                    $cells[] = 'Ada';
                } elseif ($v === 'TIDAK') {
                    $cells[] = 'Tidak Ada';
                } else {
                    $cells[] = $berlaku ? '' : '-';
                }

                if ($berlaku) {
                    if ($v === 'ADA') {
                        $ada++;
                    } elseif ($v === 'TIDAK') {
                        $tdk++;
                    } else {
                        $kos++;
                    }
                }
            }

            $layananLabels = [];
            foreach (YanfaskesService::FKRTL_BAGIAN as $bagKey => $bagMeta) {
                if ($bagKey !== 'A' && isset($lay[$id][$bagKey])) {
                    $layananLabels[] = $bagMeta[0];
                }
            }
            $layanan = implode(', ', $layananLabels);

            $pr = $prof[$id] ?? [];
            $skorRaw = $pr['skor_kepatuhan'] ?? null;
            $skor = '';
            if ($skorRaw !== null && $skorRaw !== '') {
                $skorStr = trim((string) $skorRaw);
                if (str_contains($skorStr, '.')) {
                    $skorStr = rtrim(rtrim($skorStr, '0'), '.');
                }
                $skor = str_replace('.', ',', $skorStr);
            }

            $row = [
                ++$no,
                $f['kab_kota'] ?? '',
                $f['kode'] ?? '',
                $f['nama'] ?? '',
                $f['alamat'] ?? '',
                $f['tipe'] ?? '',
                ($f['status_berkas'] ?? '') === 'LENGKAP' ? 1 : '',
                ($f['status_berkas'] ?? '') === 'TIDAK LENGKAP' ? 1 : '',
                $f['pengiriman'] ?? '',
                $f['jadwal'] ?? '',
                $f['pic'] ?? '',
                $skor,
                $pr['tim_anggota'] ?? '',
                $layanan,
                $ada,
                $tdk,
                $kos,
            ];

            CsvSecurityService::writeCsvRow($out, array_merge($row, $cells, [$f['catatan_rekred'] ?? '']), $delimiter);
        }
    }

    public function buildPenunjangCsv(string $jenis, int $tahun, string $kab = '', string $delimiter = ';'): string
    {
        return $this->renderStreamToString(function ($out) use ($jenis, $tahun, $kab, $delimiter): void {
            $this->writePenunjangCsv($out, $jenis, $tahun, $kab, $delimiter);
        });
    }

    /**
     * Menulis CSV per jenis Faskes Penunjang (APOTEK, LAB, OPTIK) dengan sanitasi SEC-03.
     *
     * @param resource $out
     */
    public function writePenunjangCsv($out, string $jenis, int $tahun, string $kab = '', string $delimiter = ';'): void
    {
        $normJenis = PenunjangService::normalizeJenis($jenis);
        $meta = YanfaskesKelengkapanService::penunjangMeta($normJenis);
        $itemsMeta = is_array($meta['items'] ?? null) ? $meta['items'] : [];
        $hasAlamat = !empty($meta['has_alamat']);
        $hasRekred = !empty($meta['has_rekred']);

        $penunjangModel = new Penunjang($this->pdo);
        $list = $penunjangModel->listByFilter($tahun, $normJenis, $kab);
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $list);
        $nilaiMap = $penunjangModel->fetchNilaiMap($ids);

        fwrite($out, CsvSecurityService::UTF8_BOM);

        $hdr = ['NO.', 'NAMA KAB/ KOTA', 'KODE FASKES', 'NAMA FASKES'];
        if ($hasAlamat) {
            array_push($hdr, 'ALAMAT', 'KECAMATAN', 'KELURAHAN');
        }
        array_push($hdr, 'BERKAS LENGKAP', 'BERKAS TIDAK LENGKAP');
        if ($hasRekred) {
            array_push(
                $hdr,
                'SELF ASSESSMENT',
                'TANGGAL PELAKSANAAN REKREDENSIALING',
                'REKRED BERKAS LENGKAP',
                'REKRED BERKAS TIDAK LENGKAP'
            );
        }
        array_push($hdr, 'KELENGKAPAN BUTIR (%)', 'BUTIR ADA / TOTAL');
        foreach ($itemsMeta as $it) {
            $hdr[] = (string) ($it['label'] ?? '');
        }
        CsvSecurityService::writeCsvRow($out, $hdr, $delimiter);

        $no = 1;
        foreach ($list as $r) {
            $pid = (int) $r['id'];
            $nRow = $nilaiMap[$pid] ?? [];
            $kl = $this->kelengkapan->calculatePenunjangRow($normJenis, $nRow);

            $row = [$no++, $r['kab_kota'] ?? '', $r['kode_faskes'] ?? '', $r['nama_faskes'] ?? ''];
            if ($hasAlamat) {
                array_push(
                    $row,
                    (string) ($r['alamat'] ?? ''),
                    (string) ($r['kecamatan'] ?? ''),
                    (string) ($r['kelurahan'] ?? '')
                );
            }
            array_push(
                $row,
                ($r['berkas_status'] ?? '') === 'LENGKAP' ? '1' : '',
                ($r['berkas_status'] ?? '') === 'TIDAK_LENGKAP' ? '1' : ''
            );
            if ($hasRekred) {
                array_push(
                    $row,
                    (string) ($r['self_assessment'] ?? ''),
                    !empty($r['tgl_rekredensialing']) ? PenunjangService::formatTanggal((string) $r['tgl_rekredensialing']) : '',
                    ($r['rekred_berkas_status'] ?? '') === 'LENGKAP' ? '1' : '',
                    ($r['rekred_berkas_status'] ?? '') === 'TIDAK_LENGKAP' ? '1' : ''
                );
            }
            array_push($row, $kl['persen'] . '%', $kl['terpenuhi'] . '/' . $kl['total']);

            foreach (array_keys($itemsMeta) as $itemKey) {
                $cell = $nRow[$itemKey] ?? null;
                if (!is_array($cell)) {
                    $row[] = '';
                } elseif (!empty($cell['tanggal'])) {
                    $row[] = PenunjangService::formatTanggal((string) $cell['tanggal']);
                } elseif (($cell['status'] ?? '') === 'ADA') {
                    $row[] = '1';
                } elseif (($cell['status'] ?? '') === 'TIDAK_ADA') {
                    $row[] = 'TIDAK ADA';
                } else {
                    $row[] = '';
                }
            }

            CsvSecurityService::writeCsvRow($out, $row, $delimiter);
        }
    }

    public function buildPenunjangGabunganCsv(int $tahun, string $kab = '', string $delimiter = ';'): string
    {
        return $this->renderStreamToString(function ($out) use ($tahun, $kab, $delimiter): void {
            $this->writePenunjangGabunganCsv($out, $tahun, $kab, $delimiter);
        });
    }

    /**
     * Menulis CSV rekap gabungan seluruh Faskes Penunjang (APOTEK, LAB, OPTIK) dengan sanitasi SEC-03.
     *
     * @param resource $out
     */
    public function writePenunjangGabunganCsv($out, int $tahun, string $kab = '', string $delimiter = ';'): void
    {
        $penunjangModel = new Penunjang($this->pdo);
        $rows = $penunjangModel->listByFilter($tahun, '', $kab);
        $klMap = $this->kelengkapan->calculatePenunjang($rows);

        fwrite($out, CsvSecurityService::UTF8_BOM);
        CsvSecurityService::writeCsvRow($out, [
            'NO.',
            'JENIS PENUNJANG',
            'NAMA KAB/ KOTA',
            'KODE FASKES',
            'NAMA FASKES',
            'ALAMAT',
            'KECAMATAN',
            'KELURAHAN',
            'STATUS BERKAS',
            'SELF ASSESSMENT',
            'TGL REKREDENSIALING',
            'BERKAS REKREDENSIALING',
            'STATUS KELENGKAPAN',
            'BUTIR DIPERIKSA',
            'BUTIR ADA',
            'TOTAL BUTIR',
            'PERSENTASE (%)',
        ], $delimiter);

        $no = 1;
        foreach ($rows as $r) {
            $pid = (int) $r['id'];
            $kl = $klMap[$pid] ?? $this->kelengkapan->computeStatus(0, 0, 0);
            $stRaw = (string) ($r['berkas_status'] ?? 'BELUM');
            $stTxt = $stRaw === 'LENGKAP'
                ? 'LENGKAP'
                : ($stRaw === 'TIDAK_LENGKAP' ? 'TIDAK LENGKAP' : 'BELUM DICEK');

            $rekRaw = (string) ($r['rekred_berkas_status'] ?? 'BELUM');
            $rekTxt = $rekRaw === 'LENGKAP'
                ? 'LENGKAP'
                : ($rekRaw === 'TIDAK_LENGKAP' ? 'TIDAK LENGKAP' : '');

            $jenisMeta = YanfaskesKelengkapanService::penunjangMeta((string) $r['jenis']);
            $klStatus = (string) ($kl['status'] ?? YanfaskesKelengkapanService::STATUS_BELUM_DICEK);
            $klLabel = YanfaskesKelengkapanService::STATUS_META[$klStatus]['label'] ?? $klStatus;

            CsvSecurityService::writeCsvRow($out, [
                $no++,
                (string) ($jenisMeta['label'] ?? $r['jenis']),
                (string) ($r['kab_kota'] ?? ''),
                (string) ($r['kode_faskes'] ?? ''),
                (string) ($r['nama_faskes'] ?? ''),
                (string) ($r['alamat'] ?? ''),
                (string) ($r['kecamatan'] ?? ''),
                (string) ($r['kelurahan'] ?? ''),
                $stTxt,
                (string) ($r['self_assessment'] ?? ''),
                !empty($r['tgl_rekredensialing']) ? PenunjangService::formatTanggal((string) $r['tgl_rekredensialing']) : '',
                $rekTxt,
                $klLabel,
                (int) ($kl['terisi'] ?? 0),
                (int) ($kl['terpenuhi'] ?? 0),
                (int) ($kl['total'] ?? 0),
                (int) ($kl['persen'] ?? 0),
            ], $delimiter);
        }
    }

    /**
     * Membangun paket arsip ZIP seluruh 6 dataset CSV, atau fallback CSV gabungan bila ZipArchive tidak tersedia.
     *
     * @return array{binary: string, filename: string, mime: string}
     */
    public function buildAllExport(int $tahun, string $kab = '', ?bool $useZip = null): array
    {
        $stamp = date('Ymd_His');
        $zipEnabled = ($useZip ?? true) && class_exists(ZipArchive::class);

        if ($zipEnabled) {
            $tmpZip = tempnam(sys_get_temp_dir(), 'rkzip_');
            if ($tmpZip !== false) {
                $zip = new ZipArchive();
                if ($zip->open($tmpZip, ZipArchive::OVERWRITE | ZipArchive::CREATE) === true) {
                    $zip->addFromString('Rekredensialing_FKTP.csv', $this->buildFktpCsv($tahun, $kab, 'FKTP'));
                    $zip->addFromString('Checklist_FKRTL.csv', $this->buildFkrtlCsv($tahun, $kab));
                    foreach (YanfaskesKelengkapanService::PENUNJANG_JENIS as $pj) {
                        $zip->addFromString('Penunjang_' . $pj . '.csv', $this->buildPenunjangCsv($pj, $tahun, $kab));
                    }
                    $zip->addFromString('Penunjang_GABUNGAN.csv', $this->buildPenunjangGabunganCsv($tahun, $kab));
                    $zip->close();

                    $binary = file_get_contents($tmpZip);
                    @unlink($tmpZip);

                    if (is_string($binary)) {
                        return [
                            'binary' => $binary,
                            'filename' => 'Rekredensialing_Semua_Faskes_' . $stamp . '.zip',
                            'mime' => 'application/zip',
                        ];
                    }
                }
                @unlink($tmpZip);
            }
        }

        // Fallback bila ekstensi ZipArchive tidak tersedia: CSV gabungan penunjang
        return [
            'binary' => $this->buildPenunjangGabunganCsv($tahun, $kab),
            'filename' => 'Rekredensialing_Penunjang_Semua_' . $stamp . '.csv',
            'mime' => 'text/csv; charset=utf-8',
        ];
    }

    /**
     * @param callable(resource): void $writer
     */
    private function renderStreamToString(callable $writer): string
    {
        $mem = fopen('php://temp', 'w+');
        if ($mem === false) {
            throw new RuntimeException('Gagal membuka stream memori untuk ekspor CSV.');
        }

        try {
            $writer($mem);
            rewind($mem);
            $data = stream_get_contents($mem);
            return is_string($data) ? $data : '';
        } finally {
            fclose($mem);
        }
    }
}
