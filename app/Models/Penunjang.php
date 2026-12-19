<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use PDO;

/**
 * Model data Faskes Penunjang (APOTEK, LAB, OPTIK) pada tabel rk_penunjang.
 */
final class Penunjang extends Model
{
    protected string $table = 'rk_penunjang';

    protected string $primaryKey = 'id';

    /** @return array<int, int> */
    public function distinctYears(): array
    {
        $rows = $this->db()->query('SELECT DISTINCT tahun FROM rk_penunjang ORDER BY tahun ASC')->fetchAll(PDO::FETCH_COLUMN);
        return array_map(static fn (mixed $v): int => (int) $v, $rows);
    }

    /** @return array<int, string> */
    public function distinctKabKota(int $tahun): array
    {
        $stmt = $this->db()->prepare(
            "SELECT DISTINCT kab_kota FROM rk_penunjang "
            . "WHERE tahun = :tahun AND TRIM(kab_kota) <> '' "
            . "ORDER BY kab_kota ASC"
        );
        $stmt->execute(['tahun' => $tahun]);

        return array_map(static fn (mixed $v): string => (string) $v, $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByFilter(int $tahun, string $jenis = '', string $kab = ''): array
    {
        $sql = 'SELECT * FROM rk_penunjang WHERE tahun = :tahun';
        $params = ['tahun' => $tahun];

        if ($jenis !== '') {
            $sql .= ' AND jenis = :jenis';
            $params['jenis'] = $jenis;
        }
        if ($kab !== '') {
            $sql .= ' AND kab_kota = :kab';
            $params['kab'] = $kab;
        }

        $sql .= ' ORDER BY jenis ASC, kab_kota ASC, nama_faskes ASC, id ASC';

        return $this->fetchAll($sql, $params);
    }

    /**
     * Mengambil peta nilai checklist per penunjang_id.
     *
     * @param array<int, int> $ids
     * @return array<int, array<string, array<string, mixed>>>
     */
    public function fetchNilaiMap(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db()->prepare(
            "SELECT penunjang_id, item_key, status, tanggal FROM rk_penunjang_nilai WHERE penunjang_id IN ($ph)"
        );
        $stmt->execute(array_values($ids));

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['penunjang_id']][(string) $row['item_key']] = $row;
        }

        return $map;
    }

    /**
     * Menghitung total lampiran file untuk sekumpulan faskes penunjang.
     *
     * @param array<int, int> $ids
     */
    public function countAttachments(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db()->prepare(
            "SELECT COUNT(*) FROM rk_penunjang_berkas WHERE penunjang_id IN ($ph)"
        );
        $stmt->execute(array_values($ids));

        return (int) $stmt->fetchColumn();
    }

    /** @return array<int, string> */
    public function distinctKabKotaByJenis(string $jenis, int $tahun): array
    {
        $stmt = $this->db()->prepare(
            "SELECT DISTINCT kab_kota FROM rk_penunjang "
            . "WHERE jenis = :jenis AND tahun = :tahun AND TRIM(kab_kota) <> '' "
            . "ORDER BY kab_kota ASC"
        );
        $stmt->execute([
            'jenis' => strtoupper(trim($jenis)),
            'tahun' => $tahun,
        ]);

        return array_map(static fn (mixed $v): string => (string) $v, $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listFiltered(
        string $jenis,
        int $tahun,
        string $kab = '',
        string $berkasStatus = '',
        string $search = '',
    ): array {
        $sql = 'SELECT * FROM rk_penunjang WHERE jenis = :jenis AND tahun = :tahun';
        $params = [
            'jenis' => strtoupper(trim($jenis)),
            'tahun' => $tahun,
        ];

        if ($kab !== '') {
            $sql .= ' AND kab_kota = :kab';
            $params['kab'] = $kab;
        }

        if (in_array($berkasStatus, ['BELUM', 'LENGKAP', 'TIDAK_LENGKAP'], true)) {
            $sql .= ' AND berkas_status = :berkas_status';
            $params['berkas_status'] = $berkasStatus;
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' AND (kode_faskes LIKE :q_kode OR nama_faskes LIKE :q_nama OR kab_kota LIKE :q_kab)';
            $params['q_kode'] = $like;
            $params['q_nama'] = $like;
            $params['q_kab'] = $like;
        }

        $sql .= ' ORDER BY kab_kota ASC, nama_faskes ASC, id ASC';

        return $this->fetchAll($sql, $params);
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM rk_penunjang WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findByIdAndJenis(int $id, string $jenis): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM rk_penunjang WHERE id = :id AND jenis = :jenis LIMIT 1',
            [
                'id' => $id,
                'jenis' => strtoupper(trim($jenis)),
            ]
        );
    }

    public function existsKodeInYear(
        string $jenis,
        int $tahun,
        string $kodeFaskes,
        ?int $excludeId = null,
    ): bool {
        $sql = 'SELECT id FROM rk_penunjang WHERE jenis = :jenis AND tahun = :tahun AND kode_faskes = :kode_faskes';
        $params = [
            'jenis' => strtoupper(trim($jenis)),
            'tahun' => $tahun,
            'kode_faskes' => $kodeFaskes,
        ];

        if ($excludeId !== null && $excludeId > 0) {
            $sql .= ' AND id <> :exclude_id';
            $params['exclude_id'] = $excludeId;
        }

        $sql .= ' LIMIT 1';

        return $this->fetchOne($sql, $params) !== null;
    }

    /**
     * @param array{
     *     jenis: string,
     *     tahun: int,
     *     kode_faskes: string,
     *     nama_faskes: string,
     *     kab_kota: string,
     *     alamat: string|null,
     *     kecamatan: string|null,
     *     kelurahan: string|null,
     *     berkas_status: string,
     *     self_assessment: string,
     *     tgl_rekredensialing: string|null,
     *     rekred_berkas_status: string
     * } $data
     */
    public function create(array $data): int
    {
        $this->execute(
            'INSERT INTO rk_penunjang '
            . '(jenis, tahun, kode_faskes, nama_faskes, kab_kota, alamat, kecamatan, kelurahan, '
            . 'berkas_status, self_assessment, tgl_rekredensialing, rekred_berkas_status) '
            . 'VALUES (:jenis, :tahun, :kode_faskes, :nama_faskes, :kab_kota, :alamat, :kecamatan, :kelurahan, '
            . ':berkas_status, :self_assessment, :tgl_rekredensialing, :rekred_berkas_status)',
            [
                'jenis' => strtoupper(trim($data['jenis'])),
                'tahun' => $data['tahun'],
                'kode_faskes' => $data['kode_faskes'],
                'nama_faskes' => $data['nama_faskes'],
                'kab_kota' => $data['kab_kota'],
                'alamat' => $data['alamat'],
                'kecamatan' => $data['kecamatan'],
                'kelurahan' => $data['kelurahan'],
                'berkas_status' => $data['berkas_status'],
                'self_assessment' => $data['self_assessment'],
                'tgl_rekredensialing' => $data['tgl_rekredensialing'],
                'rekred_berkas_status' => $data['rekred_berkas_status'],
            ]
        );

        return (int) $this->lastInsertId();
    }

    /**
     * @param array{
     *     kode_faskes: string,
     *     nama_faskes: string,
     *     kab_kota: string,
     *     alamat: string|null,
     *     kecamatan: string|null,
     *     kelurahan: string|null,
     *     berkas_status: string,
     *     self_assessment: string,
     *     tgl_rekredensialing: string|null,
     *     rekred_berkas_status: string
     * } $data
     */
    public function updateByIdAndJenis(int $id, string $jenis, array $data): int
    {
        return $this->execute(
            'UPDATE rk_penunjang SET '
            . 'kode_faskes = :kode_faskes, '
            . 'nama_faskes = :nama_faskes, '
            . 'kab_kota = :kab_kota, '
            . 'alamat = :alamat, '
            . 'kecamatan = :kecamatan, '
            . 'kelurahan = :kelurahan, '
            . 'berkas_status = :berkas_status, '
            . 'self_assessment = :self_assessment, '
            . 'tgl_rekredensialing = :tgl_rekredensialing, '
            . 'rekred_berkas_status = :rekred_berkas_status '
            . 'WHERE id = :id AND jenis = :jenis',
            [
                'kode_faskes' => $data['kode_faskes'],
                'nama_faskes' => $data['nama_faskes'],
                'kab_kota' => $data['kab_kota'],
                'alamat' => $data['alamat'],
                'kecamatan' => $data['kecamatan'],
                'kelurahan' => $data['kelurahan'],
                'berkas_status' => $data['berkas_status'],
                'self_assessment' => $data['self_assessment'],
                'tgl_rekredensialing' => $data['tgl_rekredensialing'],
                'rekred_berkas_status' => $data['rekred_berkas_status'],
                'id' => $id,
                'jenis' => strtoupper(trim($jenis)),
            ]
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function fetchNilaiDetail(int $penunjangId): array
    {
        $rows = $this->fetchAll(
            'SELECT item_key, status, tanggal, catatan FROM rk_penunjang_nilai WHERE penunjang_id = :penunjang_id',
            ['penunjang_id' => $penunjangId]
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['item_key']] = $row;
        }

        return $map;
    }

    public function upsertNilai(
        int $penunjangId,
        string $itemKey,
        ?string $status,
        ?string $tanggal,
        ?string $catatan,
    ): void {
        $this->execute(
            'INSERT INTO rk_penunjang_nilai (penunjang_id, item_key, status, tanggal, catatan) '
            . 'VALUES (:penunjang_id, :item_key, :status, :tanggal, :catatan) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'status = :status_upd, tanggal = :tanggal_upd, catatan = :catatan_upd',
            [
                'penunjang_id' => $penunjangId,
                'item_key' => $itemKey,
                'status' => $status,
                'tanggal' => $tanggal,
                'catatan' => $catatan,
                'status_upd' => $status,
                'tanggal_upd' => $tanggal,
                'catatan_upd' => $catatan,
            ]
        );
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, int>
     */
    public function countAttachmentsByPenunjang(array $ids): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): int => (int) $v, $ids),
            static fn (int $id): bool => $id > 0
        )));

        if ($cleanIds === []) {
            return [];
        }

        $ph = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT penunjang_id, COUNT(*) AS jml FROM rk_penunjang_berkas WHERE penunjang_id IN ($ph) GROUP BY penunjang_id"
        );
        $stmt->execute($cleanIds);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(int) $row['penunjang_id']] = (int) $row['jml'];
        }

        return $out;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listMasterForYearCopy(string $jenis, int $sourceYear): array
    {
        return $this->fetchAll(
            'SELECT kode_faskes, nama_faskes, kab_kota, alamat, kecamatan, kelurahan '
            . 'FROM rk_penunjang WHERE jenis = :jenis AND tahun = :tahun ORDER BY id ASC',
            [
                'jenis' => strtoupper(trim($jenis)),
                'tahun' => $sourceYear,
            ]
        );
    }

    /**
     * @param array<int, array<string, mixed>> $sourceRows
     */
    public function copyMasterRowsToYear(string $jenis, int $targetYear, array $sourceRows): int
    {
        if ($sourceRows === []) {
            return 0;
        }

        $normJenis = strtoupper(trim($jenis));
        $stmt = $this->db()->prepare(
            'INSERT IGNORE INTO rk_penunjang '
            . '(jenis, tahun, kode_faskes, nama_faskes, kab_kota, alamat, kecamatan, kelurahan, '
            . 'berkas_status, self_assessment, tgl_rekredensialing, rekred_berkas_status) '
            . 'VALUES (:jenis, :tahun, :kode_faskes, :nama_faskes, :kab_kota, :alamat, :kecamatan, :kelurahan, '
            . "'BELUM', '', NULL, 'BELUM')"
        );

        $copied = 0;
        foreach ($sourceRows as $row) {
            $stmt->execute([
                'jenis' => $normJenis,
                'tahun' => $targetYear,
                'kode_faskes' => (string) ($row['kode_faskes'] ?? ''),
                'nama_faskes' => (string) ($row['nama_faskes'] ?? ''),
                'kab_kota' => (string) ($row['kab_kota'] ?? ''),
                'alamat' => $row['alamat'] ?? null,
                'kecamatan' => $row['kecamatan'] ?? null,
                'kelurahan' => $row['kelurahan'] ?? null,
            ]);
            $copied += $stmt->rowCount();
        }

        return $copied;
    }

    public function deleteByIdAndJenis(int $id, string $jenis): int
    {
        return $this->execute(
            'DELETE FROM rk_penunjang WHERE id = :id AND jenis = :jenis',
            [
                'id' => $id,
                'jenis' => strtoupper(trim($jenis)),
            ]
        );
    }
}
