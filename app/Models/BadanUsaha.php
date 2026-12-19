<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use PDO;

/**
 * Model pengelola tabel master_badan_usaha dan relasinya (100% PDO prepared statement).
 */
final class BadanUsaha extends Model
{
    public const DEFAULT_PER_PAGE = 25;

    protected string $table = 'master_badan_usaha';

    protected string $primaryKey = 'id_bu';

    private readonly SubUnit $subUnits;

    public function __construct(?SubUnit $subUnits = null)
    {
        $this->subUnits = $subUnits ?? new SubUnit();
    }

    /**
     * Memformat NPWP 15 digit menjadi 99.999.999.9-999.999; 16 digit ditampilkan apa adanya.
     */
    public static function formatNpwp(?string $npwp): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($npwp ?? '')) ?? '';
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 15) {
            return substr($digits, 0, 2) . '.'
                . substr($digits, 2, 3) . '.'
                . substr($digits, 5, 3) . '.'
                . substr($digits, 8, 1) . '-'
                . substr($digits, 9, 3) . '.'
                . substr($digits, 12, 3);
        }

        return $digits;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return $this->fetchOne(
            'SELECT id_bu, nama_badan_usaha, nib, npwp, alamat, nama_pimpinan, email, no_hp, created_at, updated_at '
            . 'FROM master_badan_usaha WHERE id_bu = :id LIMIT 1',
            ['id' => $id]
        );
    }

    /** @return array<string, mixed>|null */
    public function findWithSubUnits(int $id): ?array
    {
        $bu = $this->findById($id);
        if ($bu === null) {
            return null;
        }

        $bu['sub_units'] = $this->subUnits->findByBuId($id);
        return $bu;
    }

    public function countAll(): int
    {
        $stmt = $this->db()->query('SELECT COUNT(*) FROM master_badan_usaha');
        return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
    }

    /**
     * Mengambil data Badan Usaha berpaginasi dengan pencarian lintas kolom dan sub unit.
     *
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     perPage: int,
     *     totalPages: int
     * }
     */
    public function paginateFiltered(string $search = '', int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $safePerPage = max(1, min(100, $perPage));
        [$whereSql, $params] = $this->buildSearchWhere($search);

        $countSql = 'SELECT COUNT(*) FROM master_badan_usaha b' . $whereSql;
        $countStmt = $this->db()->prepare($countSql);
        foreach ($params as $key => $val) {
            $countStmt->bindValue(':' . $key, $val, PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $safePerPage));
        $safePage = min($totalPages, max(1, $page));
        $offset = ($safePage - 1) * $safePerPage;

        $dataSql = 'SELECT b.id_bu, b.nama_badan_usaha, b.nib, b.npwp, b.alamat, '
            . 'b.nama_pimpinan, b.email, b.no_hp, b.created_at, b.updated_at '
            . 'FROM master_badan_usaha b'
            . $whereSql
            . ' ORDER BY b.nama_badan_usaha ASC, b.id_bu ASC '
            . 'LIMIT :limit OFFSET :offset';

        $dataStmt = $this->db()->prepare($dataSql);
        foreach ($params as $key => $val) {
            $dataStmt->bindValue(':' . $key, $val, PDO::PARAM_STR);
        }
        $dataStmt->bindValue(':limit', $safePerPage, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->execute();

        $items = $dataStmt->fetchAll();
        $buIds = array_map(static fn (array $row): int => (int) ($row['id_bu'] ?? 0), $items);
        $groupedSubs = $this->subUnits->findGroupedByBuIds($buIds);

        foreach ($items as &$item) {
            $idBu = (int) ($item['id_bu'] ?? 0);
            $item['npwp_formatted'] = self::formatNpwp(isset($item['npwp']) ? (string) $item['npwp'] : null);
            $item['sub_units'] = $groupedSubs[$idBu] ?? [];
        }
        unset($item);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $safePage,
            'perPage' => $safePerPage,
            'totalPages' => $totalPages,
        ];
    }

    /**
     * Daftar perusahaan terdaftar untuk pilihan dropdown Sub Unit (mengecualikan BU yang sedang diedit).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listChoices(int $excludeId = 0): array
    {
        if ($excludeId > 0) {
            return $this->fetchAll(
                'SELECT id_bu, nama_badan_usaha, alamat '
                . 'FROM master_badan_usaha WHERE id_bu <> :exclude_id '
                . 'ORDER BY nama_badan_usaha ASC, id_bu ASC',
                ['exclude_id' => $excludeId]
            );
        }

        return $this->fetchAll(
            'SELECT id_bu, nama_badan_usaha, alamat '
            . 'FROM master_badan_usaha ORDER BY nama_badan_usaha ASC, id_bu ASC'
        );
    }

    /**
     * Menyimpan Badan Usaha baru beserta daftar sub unitnya dalam transaksi PDO atomik.
     *
     * @param array{
     *     nama_badan_usaha: string,
     *     nib?: ?string,
     *     npwp?: ?string,
     *     nama_pimpinan: string,
     *     no_hp: string,
     *     email: string,
     *     alamat: string
     * } $data
     * @param array<int, array{nama_sub_unit: string, kabupaten_kota?: ?string, alamat?: ?string}> $subUnits
     */
    public function createWithSubUnits(array $data, array $subUnits = []): int
    {
        return Database::transaction(function (PDO $pdo) use ($data, $subUnits): int {
            $stmt = $pdo->prepare(
                'INSERT INTO master_badan_usaha '
                . '(nama_badan_usaha, nib, npwp, alamat, nama_pimpinan, email, no_hp) '
                . 'VALUES (:nama_badan_usaha, NULLIF(:nib, \'\'), NULLIF(:npwp, \'\'), :alamat, :nama_pimpinan, :email, :no_hp)'
            );

            $stmt->bindValue(':nama_badan_usaha', (string) $data['nama_badan_usaha'], PDO::PARAM_STR);
            $stmt->bindValue(':nib', (string) ($data['nib'] ?? ''), PDO::PARAM_STR);
            $stmt->bindValue(':npwp', (string) ($data['npwp'] ?? ''), PDO::PARAM_STR);
            $stmt->bindValue(':alamat', (string) $data['alamat'], PDO::PARAM_STR);
            $stmt->bindValue(':nama_pimpinan', (string) $data['nama_pimpinan'], PDO::PARAM_STR);
            $stmt->bindValue(':email', (string) $data['email'], PDO::PARAM_STR);
            $stmt->bindValue(':no_hp', (string) $data['no_hp'], PDO::PARAM_STR);
            $stmt->execute();

            $newId = (int) $pdo->lastInsertId();
            $this->subUnits->replaceForBuWithPdo($pdo, $newId, $subUnits);

            return $newId;
        });
    }

    /**
     * Memperbarui data Badan Usaha beserta daftar sub unitnya dalam transaksi PDO atomik.
     *
     * @param array{
     *     nama_badan_usaha: string,
     *     nib?: ?string,
     *     npwp?: ?string,
     *     nama_pimpinan: string,
     *     no_hp: string,
     *     email: string,
     *     alamat: string
     * } $data
     * @param array<int, array{nama_sub_unit: string, kabupaten_kota?: ?string, alamat?: ?string}> $subUnits
     */
    public function updateWithSubUnits(int $idBu, array $data, array $subUnits = []): bool
    {
        return Database::transaction(function (PDO $pdo) use ($idBu, $data, $subUnits): bool {
            $check = $pdo->prepare('SELECT id_bu FROM master_badan_usaha WHERE id_bu = :id_bu LIMIT 1');
            $check->bindValue(':id_bu', $idBu, PDO::PARAM_INT);
            $check->execute();
            if ($check->fetchColumn() === false) {
                return false;
            }

            $stmt = $pdo->prepare(
                'UPDATE master_badan_usaha SET '
                . 'nama_badan_usaha = :nama_badan_usaha, '
                . 'nib = NULLIF(:nib, \'\'), '
                . 'npwp = NULLIF(:npwp, \'\'), '
                . 'alamat = :alamat, '
                . 'nama_pimpinan = :nama_pimpinan, '
                . 'email = :email, '
                . 'no_hp = :no_hp '
                . 'WHERE id_bu = :id_bu'
            );

            $stmt->bindValue(':nama_badan_usaha', (string) $data['nama_badan_usaha'], PDO::PARAM_STR);
            $stmt->bindValue(':nib', (string) ($data['nib'] ?? ''), PDO::PARAM_STR);
            $stmt->bindValue(':npwp', (string) ($data['npwp'] ?? ''), PDO::PARAM_STR);
            $stmt->bindValue(':alamat', (string) $data['alamat'], PDO::PARAM_STR);
            $stmt->bindValue(':nama_pimpinan', (string) $data['nama_pimpinan'], PDO::PARAM_STR);
            $stmt->bindValue(':email', (string) $data['email'], PDO::PARAM_STR);
            $stmt->bindValue(':no_hp', (string) $data['no_hp'], PDO::PARAM_STR);
            $stmt->bindValue(':id_bu', $idBu, PDO::PARAM_INT);
            $stmt->execute();

            $this->subUnits->replaceForBuWithPdo($pdo, $idBu, $subUnits);

            return true;
        });
    }

    /**
     * Menghapus Badan Usaha secara atomik (master_sub_unit ikut terhapus via FK ON DELETE CASCADE,
     * sedangkan rekap_pdtt_bu.id_bu menjadi NULL via FK ON DELETE SET NULL).
     */
    public function deleteById(int $idBu): bool
    {
        if ($idBu <= 0) {
            return false;
        }

        return Database::transaction(static function (PDO $pdo) use ($idBu): bool {
            $stmt = $pdo->prepare('DELETE FROM master_badan_usaha WHERE id_bu = :id_bu');
            $stmt->bindValue(':id_bu', $idBu, PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->rowCount() > 0;
        });
    }

    /**
     * Menyusun klausa WHERE pencarian lintas kolom dan sub unit dengan parameter terikat unik.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function buildSearchWhere(string $search): array
    {
        $trimmed = trim($search);
        if ($trimmed === '') {
            return ['', []];
        }

        $like = '%' . self::escapeLike($trimmed) . '%';
        $params = [
            'q1' => $like,
            'q2' => $like,
            'q3' => $like,
            'q4' => $like,
            'q5' => $like,
            'q6' => $like,
            'q7' => $like,
            'q8' => $like,
            'q9' => $like,
            'q10' => $like,
        ];

        $digitExtra = '';
        $digitsOnly = preg_replace('/\D+/', '', $trimmed) ?? '';
        if ($digitsOnly !== '' && $digitsOnly !== $trimmed) {
            $digitLike = '%' . self::escapeLike($digitsOnly) . '%';
            $params['q11'] = $digitLike;
            $params['q12'] = $digitLike;
            $digitExtra = " OR COALESCE(b.nib, '') LIKE :q11 ESCAPE '!' OR COALESCE(b.npwp, '') LIKE :q12 ESCAPE '!'";
        }

        $whereSql = ' WHERE ('
            . "b.nama_badan_usaha LIKE :q1 ESCAPE '!' "
            . "OR COALESCE(b.nib, '') LIKE :q2 ESCAPE '!' "
            . "OR COALESCE(b.npwp, '') LIKE :q3 ESCAPE '!' "
            . "OR b.nama_pimpinan LIKE :q4 ESCAPE '!' "
            . "OR b.no_hp LIKE :q5 ESCAPE '!' "
            . "OR b.email LIKE :q6 ESCAPE '!' "
            . "OR b.alamat LIKE :q7 ESCAPE '!' "
            . $digitExtra
            . ' OR EXISTS ('
            . 'SELECT 1 FROM master_sub_unit s '
            . 'WHERE s.id_bu = b.id_bu AND ('
            . "s.nama_sub_unit LIKE :q8 ESCAPE '!' "
            . "OR COALESCE(s.kabupaten_kota, '') LIKE :q9 ESCAPE '!' "
            . "OR COALESCE(s.alamat, '') LIKE :q10 ESCAPE '!'"
            . ')'
            . ')'
            . ')';

        return [$whereSql, $params];
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
