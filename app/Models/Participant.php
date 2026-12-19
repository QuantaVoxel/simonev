<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use App\Enums\PkpModule;
use PDO;

final class Participant extends Model
{
    protected string $table = 'participants';

    protected string $primaryKey = 'id';

    public static function computeImportKey(
        string $noka,
        string $kodeVa,
        string $namaPeserta,
        string $nohp
    ): string {
        $raw = $noka . '|' . $kodeVa . '|' . $namaPeserta . '|' . $nohp;
        return hash('sha256', mb_strtolower($raw, 'UTF-8'));
    }

    /** @return array<string, mixed>|null */
    public function findByIdAndModule(int $id, PkpModule $module): ?array
    {
        $row = $this->fetchOne(
            'SELECT id, module_key AS moduleKey, import_key AS importKey, '
            . 'nama_bu AS namaBU, noka, nama_peserta AS namaPeserta, kode_va AS kodeVA, '
            . 'nohp, email, nilai_tagihan AS nilaiTagihan, '
            . 'status_pesan AS statusPesan, status_pembayaran AS statusPembayaran, '
            . 'created_by AS createdBy, created_at AS createdAt, updated_at AS updatedAt '
            . 'FROM participants WHERE id = :id AND module_key = :module_key LIMIT 1',
            [
                'id' => $id,
                'module_key' => $module->value,
            ]
        );

        return $row !== null ? $this->formatRow($row) : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listByModule(PkpModule $module): array
    {
        $rows = $this->fetchAll(
            'SELECT id, module_key AS moduleKey, import_key AS importKey, '
            . 'nama_bu AS namaBU, noka, nama_peserta AS namaPeserta, kode_va AS kodeVA, '
            . 'nohp, email, nilai_tagihan AS nilaiTagihan, '
            . 'status_pesan AS statusPesan, status_pembayaran AS statusPembayaran, '
            . 'created_by AS createdBy, created_at AS createdAt, updated_at AS updatedAt '
            . 'FROM participants WHERE module_key = :module_key ORDER BY id ASC',
            ['module_key' => $module->value]
        );

        return array_map([$this, 'formatRow'], $rows);
    }

    /**
     * Mengambil daftar peserta berstatus Lunas lintas 3 sub-modul atau terfilter modul/kata kunci.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listLunas(?PkpModule $module = null, string $search = ''): array
    {
        [$whereSql, $params] = $this->buildLunasWhere($module, $search);

        $rows = $this->fetchAll(
            'SELECT id, module_key AS moduleKey, import_key AS importKey, '
            . 'nama_bu AS namaBU, noka, nama_peserta AS namaPeserta, kode_va AS kodeVA, '
            . 'nohp, email, nilai_tagihan AS nilaiTagihan, '
            . 'status_pesan AS statusPesan, status_pembayaran AS statusPembayaran, '
            . 'created_by AS createdBy, created_at AS createdAt, updated_at AS updatedAt '
            . 'FROM participants ' . $whereSql . ' ORDER BY updated_at DESC, id DESC',
            $params
        );

        return array_map([$this, 'formatRow'], $rows);
    }

    /**
     * Menghitung ringkasan jumlah dan total nominal DECIMAL(16,2) peserta Lunas secara eksak di SQL.
     *
     * @return array{
     *     count: int,
     *     totalNominal: string,
     *     byModule: array<string, array{count: int, totalNominal: string}>
     * }
     */
    public function summarizeLunas(?PkpModule $module = null, string $search = ''): array
    {
        [$whereSql, $params] = $this->buildLunasWhere($module, $search);

        $totals = $this->fetchOne(
            'SELECT COUNT(*) AS total_count, '
            . 'COALESCE(SUM(nilai_tagihan), 0.00) AS total_nominal '
            . 'FROM participants ' . $whereSql,
            $params
        );

        $byModule = [];
        foreach (PkpModule::cases() as $case) {
            $byModule[$case->value] = [
                'count' => 0,
                'totalNominal' => '0.00',
            ];
        }

        $grouped = $this->fetchAll(
            'SELECT module_key, COUNT(*) AS total_count, '
            . 'COALESCE(SUM(nilai_tagihan), 0.00) AS total_nominal '
            . 'FROM participants ' . $whereSql . ' GROUP BY module_key',
            $params
        );

        foreach ($grouped as $row) {
            $modKey = (string) ($row['module_key'] ?? '');
            if (array_key_exists($modKey, $byModule)) {
                $byModule[$modKey] = [
                    'count' => (int) ($row['total_count'] ?? 0),
                    'totalNominal' => $this->formatDecimal($row['total_nominal'] ?? '0.00'),
                ];
            }
        }

        return [
            'count' => (int) ($totals['total_count'] ?? 0),
            'totalNominal' => $this->formatDecimal($totals['total_nominal'] ?? '0.00'),
            'byModule' => $byModule,
        ];
    }

    /**
     * Melakukan upsert batch peserta dalam satu transaksi PDO atomik.
     *
     * @param array<int, array{
     *     import_key: string,
     *     nama_bu: string,
     *     noka: string,
     *     nama_peserta: string,
     *     kode_va: string,
     *     nohp: string,
     *     email: string,
     *     nilai_tagihan: string
     * }> $rows
     */
    public function upsertBatch(PkpModule $module, array $rows, ?int $createdBy = null): int
    {
        if ($rows === []) {
            return 0;
        }

        $safeCreatedBy = ($createdBy !== null && $createdBy > 0) ? $createdBy : null;

        return Database::transaction(static function (PDO $pdo) use ($module, $rows, $safeCreatedBy): int {
            $stmt = $pdo->prepare(
                'INSERT INTO participants ('
                . 'module_key, import_key, nama_bu, noka, nama_peserta, '
                . 'kode_va, nohp, email, nilai_tagihan, created_by'
                . ') VALUES ('
                . ':module_key, :import_key, :nama_bu, :noka, :nama_peserta, '
                . ':kode_va, :nohp, :email, :nilai_tagihan, :created_by'
                . ') ON DUPLICATE KEY UPDATE '
                . 'nama_bu = VALUES(nama_bu), '
                . 'noka = VALUES(noka), '
                . 'nama_peserta = VALUES(nama_peserta), '
                . 'kode_va = VALUES(kode_va), '
                . 'nohp = VALUES(nohp), '
                . 'email = VALUES(email), '
                . 'nilai_tagihan = VALUES(nilai_tagihan), '
                . 'created_by = COALESCE(created_by, VALUES(created_by))'
            );

            $count = 0;
            foreach ($rows as $row) {
                $stmt->bindValue(':module_key', $module->value, PDO::PARAM_STR);
                $stmt->bindValue(':import_key', $row['import_key'], PDO::PARAM_STR);
                $stmt->bindValue(':nama_bu', $row['nama_bu'], PDO::PARAM_STR);
                $stmt->bindValue(':noka', $row['noka'], PDO::PARAM_STR);
                $stmt->bindValue(':nama_peserta', $row['nama_peserta'], PDO::PARAM_STR);
                $stmt->bindValue(':kode_va', $row['kode_va'], PDO::PARAM_STR);
                $stmt->bindValue(':nohp', $row['nohp'], PDO::PARAM_STR);
                $stmt->bindValue(':email', $row['email'], PDO::PARAM_STR);
                $stmt->bindValue(':nilai_tagihan', $row['nilai_tagihan'], PDO::PARAM_STR);
                if ($safeCreatedBy === null) {
                    $stmt->bindValue(':created_by', null, PDO::PARAM_NULL);
                } else {
                    $stmt->bindValue(':created_by', $safeCreatedBy, PDO::PARAM_INT);
                }
                $stmt->execute();
                $count++;
            }

            return $count;
        });
    }

    /** @return array{id: int, moduleKey: string, statusPembayaran: string}|null */
    public function togglePayment(int $id, PkpModule $module): ?array
    {
        return Database::transaction(static function (PDO $pdo) use ($id, $module): ?array {
            $sel = $pdo->prepare(
                'SELECT status_pembayaran FROM participants '
                . 'WHERE id = :id AND module_key = :module_key LIMIT 1 FOR UPDATE'
            );
            $sel->execute([
                'id' => $id,
                'module_key' => $module->value,
            ]);
            $current = $sel->fetchColumn();

            if ($current === false) {
                return null;
            }

            $nextStatus = $current === 'Lunas' ? 'Belum Lunas' : 'Lunas';
            $upd = $pdo->prepare(
                'UPDATE participants SET status_pembayaran = :status '
                . 'WHERE id = :id AND module_key = :module_key'
            );
            $upd->execute([
                'status' => $nextStatus,
                'id' => $id,
                'module_key' => $module->value,
            ]);

            return [
                'id' => $id,
                'moduleKey' => $module->value,
                'statusPembayaran' => $nextStatus,
            ];
        });
    }

    public function markSent(int $id, PkpModule $module): bool
    {
        $exists = $this->fetchOne(
            'SELECT id FROM participants WHERE id = :id AND module_key = :module_key LIMIT 1',
            [
                'id' => $id,
                'module_key' => $module->value,
            ]
        );
        if ($exists === null) {
            return false;
        }

        $this->execute(
            "UPDATE participants SET status_pesan = 'Terkirim' WHERE id = :id AND module_key = :module_key",
            [
                'id' => $id,
                'module_key' => $module->value,
            ]
        );

        return true;
    }

    public function deleteByModule(PkpModule $module): int
    {
        return Database::transaction(static function (PDO $pdo) use ($module): int {
            $stmt = $pdo->prepare('DELETE FROM participants WHERE module_key = :module_key');
            $stmt->execute(['module_key' => $module->value]);
            return $stmt->rowCount();
        });
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildLunasWhere(?PkpModule $module, string $search): array
    {
        $conditions = ["status_pembayaran = 'Lunas'"];
        $params = [];

        if ($module !== null) {
            $conditions[] = 'module_key = :module_key';
            $params['module_key'] = $module->value;
        }

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $like = '%' . $trimmed . '%';
            $conditions[] = '(nama_peserta LIKE :q1 OR nama_bu LIKE :q2 OR noka LIKE :q3 OR kode_va LIKE :q4 OR nohp LIKE :q5)';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
        }

        return ['WHERE ' . implode(' AND ', $conditions), $params];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatRow(array $row): array
    {
        $moduleKey = (string) ($row['moduleKey'] ?? '');
        $moduleEnum = PkpModule::tryFromInput($moduleKey);

        return [
            'id' => (int) ($row['id'] ?? 0),
            'moduleKey' => $moduleKey,
            'moduleLabel' => $moduleEnum?->label() ?? $moduleKey,
            'namaBU' => (string) ($row['namaBU'] ?? ''),
            'noka' => (string) ($row['noka'] ?? ''),
            'namaPeserta' => (string) ($row['namaPeserta'] ?? ''),
            'kodeVA' => (string) ($row['kodeVA'] ?? ''),
            'nohp' => (string) ($row['nohp'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'nilaiTagihan' => $this->formatDecimal($row['nilaiTagihan'] ?? '0.00'),
            'statusPesan' => (string) ($row['statusPesan'] ?? 'Belum Dikirim'),
            'statusPembayaran' => (string) ($row['statusPembayaran'] ?? 'Belum Lunas'),
            'createdBy' => isset($row['createdBy']) && $row['createdBy'] !== null ? (int) $row['createdBy'] : null,
            'createdAt' => (string) ($row['createdAt'] ?? ''),
            'updatedAt' => (string) ($row['updatedAt'] ?? ''),
        ];
    }

    private function formatDecimal(mixed $value): string
    {
        $str = trim((string) $value);
        if ($str === '' || !is_numeric($str)) {
            return '0.00';
        }

        if (preg_match('/^-?\d+(\.\d{2})$/', $str) === 1) {
            return $str;
        }

        return number_format((float) $str, 2, '.', '');
    }
}
