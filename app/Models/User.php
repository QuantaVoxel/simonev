<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use PDO;
use Throwable;

final class User extends Model
{
    protected string $table = 'users';

    protected string $primaryKey = 'id';

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT id, username, nama, id_petugas, unit_kerja, password_hash, divisi, aktif, '
            . 'gagal, terkunci_sampai, login_terakhir, created_at, updated_at '
            . 'FROM users WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    /** @return array<string, mixed>|null */
    public function findByUsername(string $username): ?array
    {
        return $this->fetchOne(
            'SELECT id, username, nama, id_petugas, unit_kerja, password_hash, divisi, aktif, '
            . 'gagal, terkunci_sampai, login_terakhir, '
            . 'CASE WHEN terkunci_sampai IS NOT NULL AND terkunci_sampai > NOW() '
            . 'THEN TIMESTAMPDIFF(SECOND, NOW(), terkunci_sampai) ELSE 0 END AS sisa_kunci_detik '
            . 'FROM users WHERE username = :username LIMIT 1',
            ['username' => $username]
        );
    }

    /**
     * Kueri ringan untuk SessionValidatorMiddleware (SEC-02) pada setiap request.
     *
     * @return array<string, mixed>|null
     */
    public function findForSession(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT id, username, nama, id_petugas, unit_kerja, divisi, aktif '
            . 'FROM users WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    public function usersTableExists(): bool
    {
        try {
            $stmt = $this->db()->query(
                "SELECT COUNT(*) FROM information_schema.TABLES "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'"
            );
            return $stmt !== false && (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    public function hasAnyUsers(): bool
    {
        if (!$this->usersTableExists()) {
            return false;
        }

        $stmt = $this->db()->query('SELECT COUNT(*) FROM users');
        return $stmt !== false && (int) $stmt->fetchColumn() > 0;
    }

    public function hasActiveAdmin(): bool
    {
        if (!$this->usersTableExists()) {
            return false;
        }

        $stmt = $this->db()->query("SELECT COUNT(*) FROM users WHERE divisi = 'admin' AND aktif = 1");
        return $stmt !== false && (int) $stmt->fetchColumn() > 0;
    }

    public function usernameExists(string $username, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $row = $this->fetchOne(
                'SELECT id FROM users WHERE username = :username AND id <> :exclude_id LIMIT 1',
                ['username' => $username, 'exclude_id' => $excludeId]
            );
            return $row !== null;
        }

        $row = $this->fetchOne(
            'SELECT id FROM users WHERE username = :username LIMIT 1',
            ['username' => $username]
        );
        return $row !== null;
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $this->execute(
            'INSERT INTO users (username, nama, id_petugas, unit_kerja, password_hash, divisi, aktif) '
            . 'VALUES (:username, :nama, :id_petugas, :unit_kerja, :password_hash, :divisi, :aktif)',
            [
                'username' => (string) $data['username'],
                'nama' => (string) $data['nama'],
                'id_petugas' => $data['id_petugas'] ?? null,
                'unit_kerja' => $data['unit_kerja'] ?? null,
                'password_hash' => (string) $data['password_hash'],
                'divisi' => (string) $data['divisi'],
                'aktif' => isset($data['aktif']) ? (int) $data['aktif'] : 1,
            ]
        );

        return (int) $this->lastInsertId();
    }

    public function recordLoginSuccess(int $id): void
    {
        $this->execute(
            'UPDATE users SET gagal = 0, terkunci_sampai = NULL, login_terakhir = NOW() WHERE id = :id',
            ['id' => $id]
        );
    }

    /**
     * Mencatat percobaan login gagal secara atomik dan mengunci akun setelah mencapai batas maksimum.
     *
     * @return array{locked: bool, attempts: int, lockout_seconds: int}
     */
    public function recordFailedAttempt(int $id, int $maxAttempts = 5, int $lockoutSeconds = 600): array
    {
        return Database::transaction(static function (PDO $pdo) use ($id, $maxAttempts, $lockoutSeconds): array {
            $sel = $pdo->prepare('SELECT gagal FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
            $sel->execute(['id' => $id]);
            $current = $sel->fetchColumn();

            if ($current === false) {
                return ['locked' => false, 'attempts' => 0, 'lockout_seconds' => 0];
            }

            $nextAttempts = ((int) $current) + 1;
            if ($nextAttempts >= $maxAttempts) {
                $upd = $pdo->prepare(
                    'UPDATE users SET gagal = 0, terkunci_sampai = DATE_ADD(NOW(), INTERVAL :secs SECOND) WHERE id = :id'
                );
                $upd->bindValue(':secs', $lockoutSeconds, PDO::PARAM_INT);
                $upd->bindValue(':id', $id, PDO::PARAM_INT);
                $upd->execute();

                return [
                    'locked' => true,
                    'attempts' => $maxAttempts,
                    'lockout_seconds' => $lockoutSeconds,
                ];
            }

            $upd = $pdo->prepare('UPDATE users SET gagal = :gagal WHERE id = :id');
            $upd->execute([
                'gagal' => $nextAttempts,
                'id' => $id,
            ]);

            return [
                'locked' => false,
                'attempts' => $nextAttempts,
                'lockout_seconds' => 0,
            ];
        });
    }

    public function updatePasswordHash(int $id, string $passwordHash): bool
    {
        return $this->execute(
            'UPDATE users SET password_hash = :password_hash WHERE id = :id',
            [
                'password_hash' => $passwordHash,
                'id' => $id,
            ]
        ) > 0;
    }

    /**
     * Ringkasan jumlah akun per divisi serta total keseluruhan untuk Portal Admin.
     *
     * @return array{
     *     total: int,
     *     aktif: int,
     *     nonaktif: int,
     *     by_divisi: array<string, array{total: int, aktif: int}>
     * }
     */
    public function summaryByDivision(): array
    {
        $rows = $this->fetchAll(
            'SELECT divisi, COUNT(*) AS total, SUM(CASE WHEN aktif = 1 THEN 1 ELSE 0 END) AS aktif '
            . 'FROM users GROUP BY divisi'
        );

        $byDivisi = [];
        $total = 0;
        $aktif = 0;

        foreach ($rows as $row) {
            $div = strtolower((string) ($row['divisi'] ?? ''));
            $divTotal = (int) ($row['total'] ?? 0);
            $divAktif = (int) ($row['aktif'] ?? 0);
            $byDivisi[$div] = [
                'total' => $divTotal,
                'aktif' => $divAktif,
            ];
            $total += $divTotal;
            $aktif += $divAktif;
        }

        return [
            'total' => $total,
            'aktif' => $aktif,
            'nonaktif' => max(0, $total - $aktif),
            'by_divisi' => $byDivisi,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function recentLogins(int $limit = 6): array
    {
        $safeLimit = max(1, min(20, $limit));
        $stmt = $this->db()->prepare(
            'SELECT id, nama, username, divisi, login_terakhir '
            . 'FROM users '
            . 'WHERE login_terakhir IS NOT NULL '
            . 'ORDER BY login_terakhir DESC '
            . 'LIMIT :limit'
        );
        $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public function listFiltered(string $search = '', string $divisi = '', string $status = ''): array
    {
        $where = [];
        $params = [];

        $search = trim($search);
        if ($search !== '') {
            $where[] = '(nama LIKE :q1 OR username LIKE :q2 OR COALESCE(id_petugas, \'\') LIKE :q3 OR COALESCE(unit_kerja, \'\') LIKE :q4)';
            $like = '%' . $search . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
        }

        $divisi = strtolower(trim($divisi));
        if ($divisi !== '') {
            $where[] = 'divisi = :divisi';
            $params['divisi'] = $divisi;
        }

        if ($status === '1' || $status === '0') {
            $where[] = 'aktif = :aktif';
            $params['aktif'] = (int) $status;
        }

        $sql = 'SELECT id, username, nama, id_petugas, unit_kerja, divisi, aktif, gagal, terkunci_sampai, login_terakhir, created_at '
            . 'FROM users';

        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY divisi ASC, username ASC';

        return $this->fetchAll($sql, $params);
    }

    /** @param array<string, mixed> $data */
    public function updateProfile(int $id, array $data): bool
    {
        return $this->execute(
            'UPDATE users SET nama = :nama, divisi = :divisi, id_petugas = :id_petugas, unit_kerja = :unit_kerja '
            . 'WHERE id = :id',
            [
                'nama' => (string) $data['nama'],
                'divisi' => (string) $data['divisi'],
                'id_petugas' => $data['id_petugas'] ?? null,
                'unit_kerja' => $data['unit_kerja'] ?? null,
                'id' => $id,
            ]
        ) >= 0;
    }

    public function toggleActive(int $id): ?int
    {
        $user = $this->findById($id);
        if ($user === null) {
            return null;
        }

        $nextStatus = ((int) ($user['aktif'] ?? 0)) === 1 ? 0 : 1;
        $this->execute(
            'UPDATE users SET aktif = :aktif WHERE id = :id',
            ['aktif' => $nextStatus, 'id' => $id]
        );

        return $nextStatus;
    }

    public function resetPasswordAndUnlock(int $id, string $passwordHash): bool
    {
        return $this->execute(
            'UPDATE users SET password_hash = :password_hash, gagal = 0, terkunci_sampai = NULL WHERE id = :id',
            [
                'password_hash' => $passwordHash,
                'id' => $id,
            ]
        ) > 0;
    }

    public function deleteById(int $id): bool
    {
        return $this->execute('DELETE FROM users WHERE id = :id', ['id' => $id]) > 0;
    }
}
