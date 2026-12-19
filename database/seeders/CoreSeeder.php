<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\SeederInterface;
use PDO;

/**
 * Seeder inti wajib untuk semua lingkungan (local & production):
 * - Pengaturan default aplikasi (mengacu pada inc/pengaturan.php tanpa nama pejabat riil hardcoded)
 * - Master butir FKRTL (114 baris)
 * - Master butir FKTP (90 kolom checklist + flag wajib)
 * - Template pesan default PKP (3 modul)
 *
 * Catatan keamanan: TIDAK membuat akun user/admin dengan password hardcoded.
 */
final class CoreSeeder implements SeederInterface
{
    public function run(PDO $pdo): void
    {
        $this->seedDefaultPengaturan($pdo);

        (new FkrtlItemSeeder())->run($pdo);
        (new FktpItemSeeder())->run($pdo);
        (new MessageTemplateSeeder())->run($pdo);
    }

    private function seedDefaultPengaturan(PDO $pdo): void
    {
        $defaults = [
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

        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO pengaturan (kunci, nilai, diubah_oleh) '
            . 'VALUES (:kunci, :nilai, :diubah_oleh)'
        );

        foreach ($defaults as $kunci => $nilai) {
            $stmt->execute([
                'kunci' => $kunci,
                'nilai' => $nilai,
                'diubah_oleh' => 'CoreSeeder',
            ]);
        }
    }
}
