<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\SeederInterface;
use PDO;

/**
 * Seeder inti untuk 3 template pesan default modul PKP (siblast, autodebit, rehab).
 */
final class MessageTemplateSeeder implements SeederInterface
{
    public function run(PDO $pdo): void
    {
        $templates = [
            'siblast' => "Yth. Bapak/Ibu. *[nama peserta]* peserta JKN-KIS *BPJS Kesehatan*.\n\n"
                . "Kami menginfokan bahwa nomor kartu *[nomor kartu]* memiliki tunggakan Iuran PBPU (Mandiri) sebesar *[jumlah tagihan]*.\n\n"
                . "Tunggakan diatas adalah tunggakan saat masih sebagai peserta mandiri (membayar iuran sendiri), sebelum beralih ke perusahaan. Untuk mengecek tunggakan bisa melalui Aplikasi Mobile JKN pada Menu Lainnya lalu Info Iuran kemudian masukkan nomor *BPJS Kesehatan*.\n\n"
                . "Segera lakukan pembayaran di kanal pembayaran iuran (BRI, BCA, Indomaret, Tokopedia, Alfamart, PT Pos dan lain-lain).\n\n"
                . "Tunggakan bisa juga dibayar melalui mekanisme cicilan melalui Program Rencana Pembayaran Bertahap (REHAB) melalui Aplikasi Mobile JKN atau daftar langsung ke Kantor *BPJS Kesehatan* terdekat.\n\n"
                . "*Abaikan pesan ini jika sudah membayar iuran BPJS Kesehatan.*\n\n"
                . "Salam sehat *BPJS Kesehatan* 🙏",
            'autodebit' => "Yth. Bapak/Ibu. *[nama peserta]* peserta JKN-KIS BPJS Kesehatan Nomor Kartu *[nomor kartu]*\n\n"
                . "Bayarlah Iuran BPJS Kesehatan rutin setiap bulan. *Agar tidak lupa / terlambat membayar iuran, segera daftarkan pembayaran iuran BPJS Kesehatan Anda melalui Layanan AUTODEBIT yaitu penarikan otomatis dari rekening tabungan.*\n"
                . "Layanan AUTODEBIT dapat didaftarkan melalui *Bank Mandiri/BNI/BRI/BCA atau melalui Aplikasi Mobile JKN*.\n\n"
                . "*Pastikan saldo Tabungan diawal bulan tersedia cukup*, sebesar tagihan iuran *BPJS Kesehatan* agar berhasil dibayar otomatis dari rekening tabungan Bpk/Ibu..\n"
                . "*Abaikan pesan ini jika sudah membayar dan terdaftar layanan AUTODEBIT.*\n\n"
                . "Salam sehat *BPJS Kesehatan* 🙏",
            'rehab' => "Yth. Bapak/Ibu. *[nama peserta]* peserta JKN-KIS BPJS Kesehatan Nomor Kartu *[nomor kartu]*\n\n"
                . "Kami bermaksud menyampaikan informasi *keringanan dan kemudahan membayar tunggakan iuran BPJS Kesehatan melalui Rencana Pembayaran Bertahap (REHAB)* dengan cara mencicil tunggakan, khusus untuk Peserta yang menunggak 4 s/d 24 bulan dan *cicilannya rutin dibayarkan setiap bulan.*\n\n"
                . "Segera lakukan pembayaran di kanal pembayaran iuran *BPJS Kesehatan* (Bank Mandiri, BNI, BTN, BRI, BCA, Indomaret, Tokopedia, Alfamart, PT Pos dan lain-lain). Mohon membayar iuran secara rutin setiap bulan.\n"
                . "*Abaikan pesan ini jika sudah membayar iuran BPJS Kesehatan.*\n\n"
                . "Salam sehat *BPJS Kesehatan* 🙏",
        ];

        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO message_templates (module_key, body) VALUES (:module_key, :body)'
        );

        foreach ($templates as $moduleKey => $body) {
            $stmt->execute([
                'module_key' => $moduleKey,
                'body' => $body,
            ]);
        }
    }
}
