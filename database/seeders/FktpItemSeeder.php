<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\SeederInterface;
use PDO;

/**
 * Seeder inti untuk master butir pemeriksaan FKTP (rk_item)
 * mencakup kelompok DOKUMEN, USG, ALAT, OBAT, dan KOMITMEN.
 */
final class FktpItemSeeder implements SeederInterface
{
    public function run(PDO $pdo): void
    {
        $items = [
            // DOKUMEN (kolom 13..27)
            [13, 'DOKUMEN', 'Surat Pengajuan Kerja Sama'],
            [14, 'DOKUMEN', 'Surat Izin Operasional (TMT)'],
            [15, 'DOKUMEN', 'Surat Izin Praktik (SIP)'],
            [16, 'DOKUMEN', 'Nomor Pokok Wajib Pajak (NPWP)'],
            [17, 'DOKUMEN', 'Perjanjian kerja sama dengan jejaring, jika diperlukan (tidak satu atap) Bid/Apt/Lab'],
            [18, 'DOKUMEN', 'Bidan Jejaring'],
            [19, 'DOKUMEN', 'Apotek Jejaring'],
            [20, 'DOKUMEN', 'Laboratorium Jejaring'],
            [21, 'DOKUMEN', 'Surat pernyataan kesediaan mematuhi ketentuan yang terkait dengan Jaminan Kesehatan Nasional'],
            [22, 'DOKUMEN', 'Sertifikat Akreditasi / INM untuk TPMD/TPMDG'],
            [23, 'DOKUMEN', 'Sertifikat Pelatihan'],
            [24, 'DOKUMEN', 'Masa berlaku Sertifikat JKN sd'],
            [25, 'DOKUMEN', 'Jadwal Pelayanan Dokter di FKTP'],
            [26, 'DOKUMEN', 'Komitmen Pemenuhan Ketersediaan Obat'],
            [27, 'DOKUMEN', 'Komitmen Rujukan Horizontal'],

            // USG (kolom 30..31)
            [30, 'USG', 'Jumlah USG'],
            [31, 'USG', 'Tanggal Berlaku USG Kalibrasi sd'],

            // ALAT (kolom 32..38)
            [32, 'ALAT', 'Opthalmoscope'],
            [33, 'ALAT', 'Snellen Chart'],
            [34, 'ALAT', 'Kartu Baca (Kartu Jaeger)'],
            [35, 'ALAT', 'Trial Lens Set dan Trial Frame'],
            [36, 'ALAT', 'Pinhole'],
            [37, 'ALAT', 'Penlight'],
            [38, 'ALAT', 'Tonometri Schiotz'],

            // OBAT (kolom 39..103)
            [39, 'OBAT', 'Adrenalin (epinefrin) inj 1 mg/mL'],
            [40, 'OBAT', 'Lidokain inj 2%'],
            [41, 'OBAT', 'Atropin inj 0,25mg/mL'],
            [42, 'OBAT', 'Isosorbid dinitrat tab 5 mg'],
            [43, 'OBAT', 'Isosorbid dinitrat tab 10 mg'],
            [44, 'OBAT', 'NaCl 0,9% inf'],
            [45, 'OBAT', 'Deksametason Inj 5mg/mL'],
            [46, 'OBAT', 'Salbutamol cairan ih 1 mg/mL'],
            [47, 'OBAT', 'Ringer Lactat inf'],
            [48, 'OBAT', 'Glukosa 40 %'],
            [49, 'OBAT', 'Diazepam inj 5 mg/mL'],
            [50, 'OBAT', 'Diazepam enema 5 mg/2,5 mL'],
            [51, 'OBAT', 'Diazepam enema 10 mg/2,5 mL'],
            [52, 'OBAT', 'Klorpromazin (inj) inj 5 mg/mL (i.m.)'],
            [53, 'OBAT', 'Ketoprofen supp 100 mg'],
            [54, 'OBAT', 'Parasetamol supp 80 mg'],
            [55, 'OBAT', 'Parasetamol supp 125 mg'],
            [56, 'OBAT', 'Parasetamol drops 100 mg/mL'],
            [57, 'OBAT', 'Propranolol tab 10 mg'],
            [58, 'OBAT', 'Propranolol inj 1 mg/mL'],
            [59, 'OBAT', 'Fitomenadion (vitamin K1) inj 2 mg/mL (i.m.)'],
            [60, 'OBAT', 'Fitomenadion (vitamin K1) inj 10 mg/mL (i.m.)'],
            [61, 'OBAT', 'Magnesium sulfat inj 40% (i.v.)'],
            [62, 'OBAT', 'Nifedipin tab 10 mg'],
            [63, 'OBAT', 'Gliseril trinitrat tab sublingual 500 mcg'],
            [64, 'OBAT', 'beta bloker (atenolol, bisoprolol, karvedilol dll)'],
            [65, 'OBAT', 'diuretik (hidroklortiazid, spironolakton dll)'],
            [66, 'OBAT', 'penghambat reseptor angiotensin (benazepril, captopril, lisinopril, dll)'],
            [67, 'OBAT', 'penghambat saluran kalsium (amlodipine, nifedipine dll)'],
            [68, 'OBAT', 'Obat Anti Hiperglikemia Oral, Biguanid (Metformin 500 mg)'],
            [69, 'OBAT', 'Obat Anti Hiperglikemia Oral, Sulfonilurea (Glibenklamid 5 mg, Glimepirid 2 mg)'],
            [70, 'OBAT', 'Obat Anti Hiperglikemia Oral, Obat lain (thiazolidinedione, glinid, dll)'],
            [71, 'OBAT', 'Antitusif (obat penekan batuk)'],
            [72, 'OBAT', 'Analgetik/antipiretik (paracetamol, ibuprofen, dll)'],
            [73, 'OBAT', 'Bronkodilator (salbutamol, terbutalin sulfat, teofilin, dll)'],
            [74, 'OBAT', 'Dekongestan oral/topikal'],
            [75, 'OBAT', 'Antihistamin (difenhidramin, klorfeniramin, siproheptadin, loratadin, cetirizine, dll)'],
            [76, 'OBAT', 'Antibiotik oral'],
            [77, 'OBAT', 'Ekspektoran (GG/Glyceryl Guaiacolate, bromheksin, ambroksol, dll)'],
            [78, 'OBAT', 'Obat antidiare/pengeras tinja (loperamid/attapulgit, dll)'],
            [79, 'OBAT', 'Larutan rehidrasi oral (oralit, dll)'],
            [80, 'OBAT', 'Obat antimikroba (ciprofloksasin, trimetropim, sulfametoksazol, metronidazol, dll)'],
            [81, 'OBAT', 'Zinc, untuk diare anak'],
            [82, 'OBAT', 'antipiretik'],
            [83, 'OBAT', 'antibiotik (kloramfenikol, ampisilin, amoksisilin, kotrimoksazol, dll)'],
            [84, 'OBAT', 'Cairan irigasi telinga'],
            [85, 'OBAT', 'Irigator telinga (spuit 20 - 50 cc + cateter wing needle)'],
            [86, 'OBAT', 'Alkohol 70%'],
            [87, 'OBAT', 'H202 3%'],
            [88, 'OBAT', 'Karbogliserin 10%'],
            [89, 'OBAT', 'Povidone Iodine'],
            [90, 'OBAT', 'Obat dan Salep Antibiotik'],
            [91, 'OBAT', 'Obat analgetik (asam mefenamat, paracetamol, ibuprofen, dll)'],
            [92, 'OBAT', 'Antibiotik tetes telinga'],
            [93, 'OBAT', 'Agonis Beta 2 (Salbutamol, Albuterol, Terbutaline, Salmeterol, Formoterol, dll)'],
            [94, 'OBAT', 'Kortikosteroid oral'],
            [95, 'OBAT', 'Kortikosteroid inhalasi'],
            [96, 'OBAT', 'Antimuskarinik (Ipratropium, Tiotropium, dll)'],
            [97, 'OBAT', 'Zat besi'],
            [98, 'OBAT', 'asam folat'],
            [99, 'OBAT', 'kortikosteroid oral'],
            [100, 'OBAT', 'kortikosteroid topikal'],
            [101, 'OBAT', 'Antihistamin (difenhidramin, klorfeniramin, siproheptadin, loratadin, cetirizine, dll)'],
            [102, 'OBAT', 'Obat antijamur topikal (klotrimazol, miconazol, ketokonazol)'],
            [103, 'OBAT', 'Sampo antijamur (sampo ketokonazol, dll)'],

            // KOMITMEN (kolom 104)
            [104, 'KOMITMEN', 'Komitmen FKTP Menerima Rujukan Horizontal'],
        ];

        $stmt = $pdo->prepare(
            'INSERT INTO rk_item (kolom_no, kelompok, nama, header_asli, wajib) '
            . 'VALUES (:kolom_no, :kelompok, :nama, :header_asli, 1) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'kelompok = VALUES(kelompok), nama = VALUES(nama), header_asli = VALUES(header_asli)'
        );

        foreach ($items as [$kolomNo, $kelompok, $nama]) {
            $stmt->execute([
                'kolom_no' => $kolomNo,
                'kelompok' => $kelompok,
                'nama' => $nama,
                'header_asli' => $nama,
            ]);
        }
    }
}
