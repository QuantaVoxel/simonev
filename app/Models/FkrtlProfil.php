<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use PDO;

/**
 * Model profil tim dan skor kepatuhan FKRTL (tabel rk_fkrtl_profil).
 */
final class FkrtlProfil extends Model
{
    protected string $table = 'rk_fkrtl_profil';

    protected string $primaryKey = 'faskes_id';

    /** @return array<string, mixed>|null */
    public function findByFaskesId(int $faskesId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM rk_fkrtl_profil WHERE faskes_id = :faskes_id LIMIT 1',
            ['faskes_id' => $faskesId]
        );
    }

    /**
     * Memetakan skor_kepatuhan untuk sekumpulan ID FKRTL.
     *
     * @param array<int, int> $faskesIds
     * @return array<int, string|null>
     */
    public function mapScoresByFaskesIds(array $faskesIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): int => (int) $v, $faskesIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($cleanIds === []) {
            return [];
        }

        $ph = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmt = $this->db()->prepare("SELECT faskes_id, skor_kepatuhan FROM rk_fkrtl_profil WHERE faskes_id IN ($ph)");
        $stmt->execute($cleanIds);

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['faskes_id']] = $row['skor_kepatuhan'] !== null ? (string) $row['skor_kepatuhan'] : null;
        }

        return $map;
    }

    /**
     * Menyimpan atau memperbarui profil tim & skor kepatuhan FKRTL.
     *
     * @param array{
     *     skor_kepatuhan?: float|null,
     *     tgl_jadwal?: string|null,
     *     waktu_jadwal?: string|null,
     *     tim_ketua?: string|null,
     *     tim_telp?: string|null,
     *     tim_anggota?: string|null
     * } $data
     */
    public function upsert(int $faskesId, array $data): void
    {
        $existing = $this->findByFaskesId($faskesId) ?? [];

        $skor = array_key_exists('skor_kepatuhan', $data)
            ? $data['skor_kepatuhan']
            : ($existing['skor_kepatuhan'] ?? null);
        $tglJadwal = array_key_exists('tgl_jadwal', $data)
            ? $data['tgl_jadwal']
            : ($existing['tgl_jadwal'] ?? null);
        $waktuJadwal = array_key_exists('waktu_jadwal', $data)
            ? $data['waktu_jadwal']
            : ($existing['waktu_jadwal'] ?? null);
        $ketua = array_key_exists('tim_ketua', $data)
            ? $data['tim_ketua']
            : ($existing['tim_ketua'] ?? null);
        $telp = array_key_exists('tim_telp', $data)
            ? $data['tim_telp']
            : ($existing['tim_telp'] ?? null);
        $anggota = array_key_exists('tim_anggota', $data)
            ? $data['tim_anggota']
            : ($existing['tim_anggota'] ?? null);

        $this->execute(
            'INSERT INTO rk_fkrtl_profil (faskes_id, skor_kepatuhan, tgl_jadwal, waktu_jadwal, tim_ketua, tim_telp, tim_anggota) '
            . 'VALUES (:faskes_id, :skor_kepatuhan, :tgl_jadwal, :waktu_jadwal, :tim_ketua, :tim_telp, :tim_anggota) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'skor_kepatuhan = VALUES(skor_kepatuhan), '
            . 'tgl_jadwal = VALUES(tgl_jadwal), '
            . 'waktu_jadwal = VALUES(waktu_jadwal), '
            . 'tim_ketua = VALUES(tim_ketua), '
            . 'tim_telp = VALUES(tim_telp), '
            . 'tim_anggota = VALUES(tim_anggota)',
            [
                'faskes_id' => $faskesId,
                'skor_kepatuhan' => $skor,
                'tgl_jadwal' => $tglJadwal,
                'waktu_jadwal' => $waktuJadwal,
                'tim_ketua' => $ketua,
                'tim_telp' => $telp,
                'tim_anggota' => $anggota,
            ]
        );
    }
}
