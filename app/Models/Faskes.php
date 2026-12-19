<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use App\Services\YanfaskesKelengkapanService;
use PDO;

/**
 * Model data faskes FKTP & FKRTL (tabel rk_faskes serta agregasi terkait).
 */
final class Faskes extends Model
{
    public const DEFAULT_PER_PAGE = 25;

    protected string $table = 'rk_faskes';

    protected string $primaryKey = 'id';

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM rk_faskes WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    /** @return array<int, int> */
    public function distinctYears(): array
    {
        $rows = $this->db()->query('SELECT DISTINCT tahun FROM rk_faskes ORDER BY tahun ASC')->fetchAll(PDO::FETCH_COLUMN);
        return array_map(static fn (mixed $v): int => (int) $v, $rows);
    }

    /** @return array<int, string> */
    public function distinctKabKota(string $jenis, int $tahun): array
    {
        $stmt = $this->db()->prepare(
            "SELECT DISTINCT kab_kota FROM rk_faskes "
            . "WHERE jenis = :jenis AND tahun = :tahun AND kab_kota IS NOT NULL AND TRIM(kab_kota) <> '' "
            . "ORDER BY kab_kota ASC"
        );
        $stmt->execute([
            'jenis' => $jenis,
            'tahun' => $tahun,
        ]);

        return array_map(static fn (mixed $v): string => (string) $v, $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return array<int, string> */
    public function distinctTipe(string $jenis, int $tahun): array
    {
        $stmt = $this->db()->prepare(
            "SELECT DISTINCT tipe FROM rk_faskes "
            . "WHERE jenis = :jenis AND tahun = :tahun AND tipe IS NOT NULL AND TRIM(tipe) <> '' "
            . "ORDER BY tipe ASC"
        );
        $stmt->execute([
            'jenis' => $jenis,
            'tahun' => $tahun,
        ]);

        return array_map(static fn (mixed $v): string => (string) $v, $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function kodeExistsInYear(string $kode, int $tahun, int $excludeId = 0): bool
    {
        $row = $this->fetchOne(
            'SELECT id FROM rk_faskes WHERE kode = :kode AND tahun = :tahun AND id <> :exclude_id LIMIT 1',
            [
                'kode' => $kode,
                'tahun' => $tahun,
                'exclude_id' => $excludeId,
            ]
        );

        return $row !== null;
    }

    /**
     * @param array{
     *     kode: string,
     *     nama: string,
     *     kab_kota: ?string,
     *     kecamatan: ?string,
     *     kelurahan: ?string,
     *     alamat: ?string,
     *     tipe: ?string,
     *     jumlah_peserta: ?int,
     *     status_berkas: string,
     *     pengiriman: ?string,
     *     jadwal: ?string,
     *     pic: ?string,
     *     catatan_rekred: ?string,
     *     jenis: string,
     *     tahun: int
     * } $data
     */
    public function create(array $data): int
    {
        $this->execute(
            'INSERT INTO rk_faskes (kode, nama, kab_kota, kecamatan, kelurahan, alamat, tipe, jumlah_peserta, status_berkas, pengiriman, jadwal, pic, catatan_rekred, jenis, tahun) '
            . 'VALUES (:kode, :nama, :kab_kota, :kecamatan, :kelurahan, :alamat, :tipe, :jumlah_peserta, :status_berkas, :pengiriman, :jadwal, :pic, :catatan_rekred, :jenis, :tahun)',
            [
                'kode' => $data['kode'],
                'nama' => $data['nama'],
                'kab_kota' => $data['kab_kota'],
                'kecamatan' => $data['kecamatan'],
                'kelurahan' => $data['kelurahan'],
                'alamat' => $data['alamat'],
                'tipe' => $data['tipe'],
                'jumlah_peserta' => $data['jumlah_peserta'],
                'status_berkas' => $data['status_berkas'],
                'pengiriman' => $data['pengiriman'],
                'jadwal' => $data['jadwal'],
                'pic' => $data['pic'],
                'catatan_rekred' => $data['catatan_rekred'],
                'jenis' => $data['jenis'],
                'tahun' => $data['tahun'],
            ]
        );

        return (int) $this->lastInsertId();
    }

    /**
     * @param array{
     *     kode: string,
     *     nama: string,
     *     kab_kota: ?string,
     *     kecamatan: ?string,
     *     kelurahan: ?string,
     *     alamat: ?string,
     *     tipe: ?string,
     *     jumlah_peserta: ?int,
     *     status_berkas: string,
     *     pengiriman: ?string,
     *     jadwal: ?string,
     *     pic: ?string,
     *     catatan_rekred: ?string
     * } $data
     */
    public function updateById(int $id, array $data): int
    {
        return $this->execute(
            'UPDATE rk_faskes SET '
            . 'kode = :kode, nama = :nama, kab_kota = :kab_kota, kecamatan = :kecamatan, kelurahan = :kelurahan, '
            . 'alamat = :alamat, tipe = :tipe, jumlah_peserta = :jumlah_peserta, status_berkas = :status_berkas, '
            . 'pengiriman = :pengiriman, jadwal = :jadwal, pic = :pic, catatan_rekred = :catatan_rekred '
            . 'WHERE id = :id',
            [
                'kode' => $data['kode'],
                'nama' => $data['nama'],
                'kab_kota' => $data['kab_kota'],
                'kecamatan' => $data['kecamatan'],
                'kelurahan' => $data['kelurahan'],
                'alamat' => $data['alamat'],
                'tipe' => $data['tipe'],
                'jumlah_peserta' => $data['jumlah_peserta'],
                'status_berkas' => $data['status_berkas'],
                'pengiriman' => $data['pengiriman'],
                'jadwal' => $data['jadwal'],
                'pic' => $data['pic'],
                'catatan_rekred' => $data['catatan_rekred'],
                'id' => $id,
            ]
        );
    }

    /**
     * @param array{
     *     status_berkas: string,
     *     pengiriman: ?string,
     *     jadwal: ?string,
     *     pic: ?string,
     *     jumlah_peserta: ?int,
     *     alamat: ?string,
     *     catatan_rekred: ?string
     * } $data
     */
    public function updateDetailFields(int $id, array $data): int
    {
        return $this->execute(
            'UPDATE rk_faskes SET '
            . 'status_berkas = :status_berkas, pengiriman = :pengiriman, jadwal = :jadwal, pic = :pic, '
            . 'jumlah_peserta = :jumlah_peserta, alamat = :alamat, catatan_rekred = :catatan_rekred '
            . 'WHERE id = :id',
            [
                'status_berkas' => $data['status_berkas'],
                'pengiriman' => $data['pengiriman'],
                'jadwal' => $data['jadwal'],
                'pic' => $data['pic'],
                'jumlah_peserta' => $data['jumlah_peserta'],
                'alamat' => $data['alamat'],
                'catatan_rekred' => $data['catatan_rekred'],
                'id' => $id,
            ]
        );
    }

    public function updateCatatanRekred(int $id, ?string $catatan): int
    {
        return $this->execute(
            'UPDATE rk_faskes SET catatan_rekred = :catatan WHERE id = :id',
            [
                'catatan' => $catatan,
                'id' => $id,
            ]
        );
    }

    /**
     * Paginasi daftar faskes dengan filter multi-kriteria (q, kab, tipe, status, kl).
     *
     * @param array{q?: string, kab?: string, tipe?: string, status?: string, kl?: string} $filters
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     klMap: array<int, array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     perPage: int,
     *     totalPages: int
     * }
     */
    public function paginateFiltered(
        string $jenis,
        int $tahun,
        array $filters = [],
        int $page = 1,
        int $perPage = self::DEFAULT_PER_PAGE,
        ?YanfaskesKelengkapanService $kelengkapan = null,
    ): array {
        $jenisNorm = strtoupper(trim($jenis)) === 'FKRTL' ? 'FKRTL' : 'FKTP';
        $safePerPage = max(1, min(100, $perPage));
        $kelService = $kelengkapan ?? new YanfaskesKelengkapanService($this->db());

        $where = ['f.jenis = ?', 'f.tahun = ?'];
        $params = [$jenisNorm, $tahun];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(f.nama LIKE ? OR f.kode LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $kab = trim((string) ($filters['kab'] ?? ''));
        if ($kab !== '') {
            $where[] = 'f.kab_kota = ?';
            $params[] = $kab;
        }

        $tipe = trim((string) ($filters['tipe'] ?? ''));
        if ($tipe !== '') {
            $where[] = 'f.tipe = ?';
            $params[] = $tipe;
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if (in_array($status, ['LENGKAP', 'TIDAK LENGKAP', 'BELUM'], true)) {
            $where[] = 'f.status_berkas = ?';
            $params[] = $status;
        }

        $klFilter = trim((string) ($filters['kl'] ?? ''));
        $precomputedKl = [];
        if ($klFilter !== '' && array_key_exists($klFilter, YanfaskesKelengkapanService::STATUS_META)) {
            $idStmt = $this->db()->prepare('SELECT f.id FROM rk_faskes f WHERE ' . implode(' AND ', $where));
            $idStmt->execute($params);
            $candidateIds = array_map(static fn (mixed $v): int => (int) $v, $idStmt->fetchAll(PDO::FETCH_COLUMN));

            if ($candidateIds === []) {
                return [
                    'items' => [],
                    'klMap' => [],
                    'total' => 0,
                    'page' => 1,
                    'perPage' => $safePerPage,
                    'totalPages' => 1,
                ];
            }

            $precomputedKl = $kelService->calculateForFaskes($jenisNorm, $candidateIds, $tahun);
            $matchedIds = [];
            foreach ($candidateIds as $cid) {
                if (($precomputedKl[$cid]['status'] ?? '') === $klFilter) {
                    $matchedIds[] = $cid;
                }
            }

            if ($matchedIds === []) {
                return [
                    'items' => [],
                    'klMap' => [],
                    'total' => 0,
                    'page' => 1,
                    'perPage' => $safePerPage,
                    'totalPages' => 1,
                ];
            }

            $where[] = 'f.id IN (' . implode(',', array_fill(0, count($matchedIds), '?')) . ')';
            foreach ($matchedIds as $mid) {
                $params[] = $mid;
            }
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $cntStmt = $this->db()->prepare("SELECT COUNT(*) FROM rk_faskes f $whereSql");
        $cntStmt->execute($params);
        $total = (int) $cntStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $safePerPage));
        $safePage = min($totalPages, max(1, $page));
        $offset = ($safePage - 1) * $safePerPage;

        if ($jenisNorm === 'FKRTL') {
            $sql = "SELECT f.* FROM rk_faskes f $whereSql ORDER BY f.kab_kota ASC, f.nama ASC, f.id ASC LIMIT $safePerPage OFFSET $offset";
        } else {
            $sql = "SELECT f.*, ("
                . "SELECT COUNT(*) FROM rk_faskes_item fi "
                . "INNER JOIN rk_item i ON i.id = fi.item_id "
                . "WHERE fi.faskes_id = f.id AND fi.nilai = 'TIDAK' "
                . "AND i.kelompok IN ('ALAT', 'OBAT', 'KOMITMEN') AND i.wajib = 1"
                . ") AS kurang "
                . "FROM rk_faskes f $whereSql ORDER BY f.kab_kota ASC, f.nama ASC, f.id ASC LIMIT $safePerPage OFFSET $offset";
        }

        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $rowIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        if ($precomputedKl !== []) {
            $klMap = [];
            foreach ($rowIds as $rid) {
                $klMap[$rid] = $precomputedKl[$rid] ?? $kelService->computeStatus(0, 0, 0);
            }
        } else {
            $klMap = $kelService->calculateForFaskes($jenisNorm, $rowIds, $tahun);
        }

        return [
            'items' => $rows,
            'klMap' => $klMap,
            'total' => $total,
            'page' => $safePage,
            'perPage' => $safePerPage,
            'totalPages' => $totalPages,
        ];
    }

    /**
     * Menyalin identitas master faskes dari tahun sumber ke tahun tujuan dengan status_berkas='BELUM'
     * tanpa menimpa pasangan (kode, tahun) yang sudah ada.
     *
     * @return array{found: int, copied: int, skipped: int}
     */
    public function copyFromYear(string $jenis, int $sourceYear, int $targetYear): array
    {
        $jenisNorm = strtoupper(trim($jenis)) === 'FKRTL' ? 'FKRTL' : 'FKTP';
        if ($sourceYear === $targetYear) {
            return ['found' => 0, 'copied' => 0, 'skipped' => 0];
        }

        $srcStmt = $this->db()->prepare(
            'SELECT kode, nama, kab_kota, kecamatan, kelurahan, alamat, tipe, jumlah_peserta, pic '
            . 'FROM rk_faskes WHERE jenis = :jenis AND tahun = :tahun ORDER BY id ASC'
        );
        $srcStmt->execute([
            'jenis' => $jenisNorm,
            'tahun' => $sourceYear,
        ]);
        $srcRows = $srcStmt->fetchAll();
        $found = count($srcRows);
        if ($found === 0) {
            return ['found' => 0, 'copied' => 0, 'skipped' => 0];
        }

        $copied = Database::transaction(static function (PDO $pdo) use ($srcRows, $jenisNorm, $targetYear): int {
            $ins = $pdo->prepare(
                "INSERT IGNORE INTO rk_faskes "
                . "(kode, nama, kab_kota, kecamatan, kelurahan, alamat, tipe, jumlah_peserta, status_berkas, pic, jenis, tahun) "
                . "VALUES (:kode, :nama, :kab_kota, :kecamatan, :kelurahan, :alamat, :tipe, :jumlah_peserta, 'BELUM', :pic, :jenis, :tahun)"
            );
            $count = 0;
            foreach ($srcRows as $sr) {
                $ins->execute([
                    'kode' => $sr['kode'],
                    'nama' => $sr['nama'],
                    'kab_kota' => $sr['kab_kota'],
                    'kecamatan' => $sr['kecamatan'],
                    'kelurahan' => $sr['kelurahan'],
                    'alamat' => $sr['alamat'],
                    'tipe' => $sr['tipe'],
                    'jumlah_peserta' => $sr['jumlah_peserta'],
                    'pic' => $sr['pic'],
                    'jenis' => $jenisNorm,
                    'tahun' => $targetYear,
                ]);
                $count += $ins->rowCount();
            }
            return $count;
        });

        return [
            'found' => $found,
            'copied' => $copied,
            'skipped' => max(0, $found - $copied),
        ];
    }

    public function deleteById(int $id): int
    {
        return Database::transaction(static function (PDO $pdo) use ($id): int {
            $stmt = $pdo->prepare('DELETE FROM rk_faskes WHERE id = :id');
            $stmt->execute(['id' => $id]);
            return $stmt->rowCount();
        });
    }

    /**
     * @return array{total: int, lengkap: int, tidak_lengkap: int, belum: int, peserta: int}
     */
    public function summaryCounts(string $jenis, int $tahun, string $kab = ''): array
    {
        $sql = "SELECT "
            . "COUNT(*) AS total, "
            . "COALESCE(SUM(status_berkas = 'LENGKAP'), 0) AS lengkap, "
            . "COALESCE(SUM(status_berkas = 'TIDAK LENGKAP'), 0) AS tidak_lengkap, "
            . "COALESCE(SUM(status_berkas = 'BELUM'), 0) AS belum, "
            . "COALESCE(SUM(jumlah_peserta), 0) AS peserta "
            . "FROM rk_faskes "
            . "WHERE jenis = :jenis AND tahun = :tahun";

        $params = [
            'jenis' => $jenis,
            'tahun' => $tahun,
        ];
        if ($kab !== '') {
            $sql .= ' AND kab_kota = :kab';
            $params['kab'] = $kab;
        }

        $row = $this->fetchOne($sql, $params) ?? [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'lengkap' => (int) ($row['lengkap'] ?? 0),
            'tidak_lengkap' => (int) ($row['tidak_lengkap'] ?? 0),
            'belum' => (int) ($row['belum'] ?? 0),
            'peserta' => (int) ($row['peserta'] ?? 0),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listBasic(string $jenis, int $tahun, string $kab = ''): array
    {
        $sql = "SELECT id, kode, nama, kab_kota, tipe, status_berkas, jumlah_peserta, pic "
            . "FROM rk_faskes "
            . "WHERE jenis = :jenis AND tahun = :tahun";
        $params = [
            'jenis' => $jenis,
            'tahun' => $tahun,
        ];
        if ($kab !== '') {
            $sql .= ' AND kab_kota = :kab';
            $params['kab'] = $kab;
        }
        $sql .= ' ORDER BY nama ASC, id ASC';

        return $this->fetchAll($sql, $params);
    }

    /**
     * Rekap jumlah status berkas per tipe faskes atau per kab/kota.
     *
     * @return array<int, array{group_label: string, total: int, lengkap: int, tidak_lengkap: int, belum: int}>
     */
    public function berkasBreakdownBy(string $jenis, int $tahun, string $column, string $kab = ''): array
    {
        $col = $column === 'tipe' ? 'tipe' : 'kab_kota';
        $sql = "SELECT COALESCE(NULLIF(TRIM($col), ''), '(kosong)') AS group_label, "
            . "COUNT(*) AS total, "
            . "COALESCE(SUM(status_berkas = 'LENGKAP'), 0) AS lengkap, "
            . "COALESCE(SUM(status_berkas = 'TIDAK LENGKAP'), 0) AS tidak_lengkap, "
            . "COALESCE(SUM(status_berkas = 'BELUM'), 0) AS belum "
            . "FROM rk_faskes "
            . "WHERE jenis = :jenis AND tahun = :tahun";

        $params = [
            'jenis' => $jenis,
            'tahun' => $tahun,
        ];
        if ($kab !== '') {
            $sql .= ' AND kab_kota = :kab';
            $params['kab'] = $kab;
        }

        $sql .= ' GROUP BY group_label ORDER BY total DESC, group_label ASC';

        $rows = $this->fetchAll($sql, $params);
        return array_map(static fn (array $r): array => [
            'group_label' => (string) $r['group_label'],
            'total' => (int) $r['total'],
            'lengkap' => (int) $r['lengkap'],
            'tidak_lengkap' => (int) $r['tidak_lengkap'],
            'belum' => (int) $r['belum'],
        ], $rows);
    }

    /**
     * Daftar top butir paling sering bernilai 'TIDAK'.
     *
     * @return array<int, array{nama: string, kelompok: string, n: int}>
     */
    public function topMissingItems(string $jenis, int $tahun, string $kab = '', int $limit = 10): array
    {
        $safeLimit = max(1, min(50, $limit));
        $jenisNorm = strtoupper(trim($jenis)) === 'FKRTL' ? 'FKRTL' : 'FKTP';

        if ($jenisNorm === 'FKRTL') {
            $sql = "SELECT i.teks AS nama, CONCAT('Bagian ', i.bagian) AS kelompok, COUNT(*) AS n "
                . "FROM rk_fkrtl_nilai n "
                . "INNER JOIN rk_fkrtl_item i ON i.id = n.item_id AND i.tipe = 'INPUT' "
                . "INNER JOIN rk_faskes f ON f.id = n.faskes_id "
                . "LEFT JOIN rk_fkrtl_layanan l ON l.faskes_id = f.id AND l.bagian = i.bagian "
                . "WHERE n.nilai = 'TIDAK' "
                . "AND (i.bagian = 'A' OR l.bagian IS NOT NULL) "
                . "AND f.jenis = :jenis AND f.tahun = :tahun";
            if ($kab !== '') {
                $sql .= ' AND f.kab_kota = :kab';
            }
            $sql .= ' GROUP BY i.id, i.teks, i.bagian, i.urut ORDER BY n DESC, i.urut ASC LIMIT :limit';
        } else {
            $sql = "SELECT i.nama, i.kelompok, COUNT(*) AS n "
                . "FROM rk_faskes_item fi "
                . "INNER JOIN rk_item i ON i.id = fi.item_id "
                . "INNER JOIN rk_faskes f ON f.id = fi.faskes_id "
                . "WHERE fi.nilai = 'TIDAK' "
                . "AND i.kelompok IN ('ALAT', 'OBAT', 'KOMITMEN') "
                . "AND i.wajib = 1 "
                . "AND f.jenis = :jenis AND f.tahun = :tahun";
            if ($kab !== '') {
                $sql .= ' AND f.kab_kota = :kab';
            }
            $sql .= ' GROUP BY i.id, i.nama, i.kelompok, i.kolom_no ORDER BY n DESC, i.kolom_no ASC LIMIT :limit';
        }

        $stmt = $this->db()->prepare($sql);
        $stmt->bindValue(':jenis', $jenisNorm, PDO::PARAM_STR);
        $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
        if ($kab !== '') {
            $stmt->bindValue(':kab', $kab, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static fn (array $r): array => [
            'nama' => (string) ($r['nama'] ?? ''),
            'kelompok' => (string) ($r['kelompok'] ?? ''),
            'n' => (int) ($r['n'] ?? 0),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Beban kerja per PIC (sisa = status_berkas <> 'LENGKAP').
     *
     * @return array<int, array{pic: string, total: int, lengkap: int, sisa: int}>
     */
    public function picWorkload(string $jenis, int $tahun, string $kab = '', int $limit = 10): array
    {
        $safeLimit = max(1, min(50, $limit));
        $sql = "SELECT TRIM(pic) AS pic, "
            . "COUNT(*) AS total, "
            . "COALESCE(SUM(status_berkas = 'LENGKAP'), 0) AS lengkap, "
            . "COALESCE(SUM(status_berkas <> 'LENGKAP'), 0) AS sisa "
            . "FROM rk_faskes "
            . "WHERE pic IS NOT NULL AND TRIM(pic) <> '' "
            . "AND jenis = :jenis AND tahun = :tahun";
        if ($kab !== '') {
            $sql .= ' AND kab_kota = :kab';
        }
        $sql .= ' GROUP BY TRIM(pic) ORDER BY sisa DESC, total DESC, pic ASC LIMIT :limit';

        $stmt = $this->db()->prepare($sql);
        $stmt->bindValue(':jenis', $jenis, PDO::PARAM_STR);
        $stmt->bindValue(':tahun', $tahun, PDO::PARAM_INT);
        if ($kab !== '') {
            $stmt->bindValue(':kab', $kab, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static fn (array $r): array => [
            'pic' => (string) ($r['pic'] ?? ''),
            'total' => (int) ($r['total'] ?? 0),
            'lengkap' => (int) ($r['lengkap'] ?? 0),
            'sisa' => (int) ($r['sisa'] ?? 0),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}
