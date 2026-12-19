<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use PDO;
use Throwable;

final class Setting extends Model
{
    protected string $table = 'pengaturan';

    protected string $primaryKey = 'kunci';

    /** @var array<string, string> */
    public const DEFAULTS = [
        'umk' => '4148179',
        'batas_atas' => '12000000',
        'tarif_persen' => '5',
        'judul_1' => 'BERITA ACARA REKONSILIASI JUMLAH PEKERJA DAN BESARAN IURAN JAMINAN KESEHATAN NASIONAL',
        'judul_2' => 'ANTARA BPJS KESEHATAN KANTOR CABANG MAKASSAR',
        'judul_3' => 'DENGAN BADAN USAHA :',
        'kota_ttd' => 'Makassar',
        'jabatan_1' => 'KEPALA BPJS KESEHATAN',
        'jabatan_2' => 'KANTOR CABANG MAKASSAR',
        'pejabat_bpjs' => 'Kepala Cabang',
    ];

    /** @return array<string, string> */
    public function all(string $orderBy = ''): array
    {
        $values = self::DEFAULTS;

        try {
            $sql = 'SELECT kunci, nilai FROM pengaturan';
            if (in_array($orderBy, ['kunci ASC', 'kunci DESC', 'diubah_pada ASC', 'diubah_pada DESC'], true)) {
                $sql .= ' ORDER BY ' . $orderBy;
            }
            $rows = $this->fetchAll($sql);
            foreach ($rows as $row) {
                $key = (string) ($row['kunci'] ?? '');
                $val = (string) ($row['nilai'] ?? '');
                if (array_key_exists($key, $values) && trim($val) !== '') {
                    $values[$key] = $val;
                }
            }
        } catch (Throwable) {
            return self::DEFAULTS;
        }

        // Jaga agar nilai numerik yang rusak di DB tidak merusak perhitungan
        $umk = (int) $values['umk'];
        $maks = (int) $values['batas_atas'];
        $tarif = (float) $values['tarif_persen'];

        if ($umk < 1 || $maks < $umk || $tarif <= 0 || $tarif > 100) {
            $values['umk'] = self::DEFAULTS['umk'];
            $values['batas_atas'] = self::DEFAULTS['batas_atas'];
            $values['tarif_persen'] = self::DEFAULTS['tarif_persen'];
        }

        return $values;
    }

    public function get(string $key, ?string $default = null): string
    {
        $all = $this->all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        return $default ?? (self::DEFAULTS[$key] ?? '');
    }

    /** @return array{umk: int, batas_atas: int, tarif: float, tarif_persen: float} */
    public function iuranRules(): array
    {
        $all = $this->all();
        $persen = (float) $all['tarif_persen'];

        return [
            'umk' => (int) $all['umk'],
            'batas_atas' => (int) $all['batas_atas'],
            'tarif' => $persen / 100,
            'tarif_persen' => $persen,
        ];
    }

    /** @param array<string, string> $values */
    public function saveMany(array $values, ?int $userId = null, string $userName = ''): void
    {
        $safeUid = ($userId !== null && $userId > 0) ? $userId : null;
        $safeName = mb_substr(trim($userName), 0, 100);
        if ($safeName === '') {
            $safeName = 'Admin';
        }

        Database::transaction(static function (PDO $pdo) use ($values, $safeUid, $safeName): void {
            $stmt = $pdo->prepare(
                'INSERT INTO pengaturan (kunci, nilai, diubah_oleh_id, diubah_oleh) '
                . 'VALUES (:kunci, :nilai, :uid, :oleh) '
                . 'ON DUPLICATE KEY UPDATE '
                . 'nilai = VALUES(nilai), '
                . 'diubah_oleh_id = VALUES(diubah_oleh_id), '
                . 'diubah_oleh = VALUES(diubah_oleh)'
            );

            foreach ($values as $key => $val) {
                if (!array_key_exists($key, self::DEFAULTS)) {
                    continue;
                }

                $stmt->bindValue(':kunci', (string) $key, PDO::PARAM_STR);
                $stmt->bindValue(':nilai', (string) $val, PDO::PARAM_STR);
                if ($safeUid === null) {
                    $stmt->bindValue(':uid', null, PDO::PARAM_NULL);
                } else {
                    $stmt->bindValue(':uid', $safeUid, PDO::PARAM_INT);
                }
                $stmt->bindValue(':oleh', $safeName, PDO::PARAM_STR);
                $stmt->execute();
            }
        });
    }

    public function resetToDefaults(): void
    {
        $keys = array_keys(self::DEFAULTS);
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $stmt = $this->db()->prepare("DELETE FROM pengaturan WHERE kunci IN ($placeholders)");
        $stmt->execute($keys);
    }

    /** @return array{diubah_oleh: string, diubah_pada: string}|null */
    public function lastUpdated(): ?array
    {
        try {
            $keys = array_keys(self::DEFAULTS);
            $placeholders = implode(',', array_fill(0, count($keys), '?'));
            $stmt = $this->db()->prepare(
                "SELECT diubah_oleh, diubah_pada FROM pengaturan "
                . "WHERE kunci IN ($placeholders) "
                . "ORDER BY diubah_pada DESC LIMIT 1"
            );
            $stmt->execute($keys);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                return null;
            }

            return [
                'diubah_oleh' => (string) ($row['diubah_oleh'] ?? ''),
                'diubah_pada' => (string) ($row['diubah_pada'] ?? ''),
            ];
        } catch (Throwable) {
            return null;
        }
    }
}
