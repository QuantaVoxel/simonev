<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\SeederInterface;
use PDO;

/**
 * Seeder data contoh fiktif untuk demonstrasi, pengujian fitur, dan laporan kampus.
 * Aman dijalankan berulang (100% idempoten) dan bebas dari data sensitif asli.
 */
final class DemoSeeder implements SeederInterface
{
    public function run(PDO $pdo): void
    {
        // Pastikan data referensi inti (rk_item, rk_fkrtl_item, pengaturan, template) tersedia.
        (new CoreSeeder())->run($pdo);

        $tahun = (int) date('Y');
        $bulanNum = (int) date('n');

        $this->seedPkp($pdo, $tahun, $bulanNum);
        $this->seedKepesertaan($pdo, $tahun);
        $this->seedYanfaskesFktp($pdo, $tahun);
        $this->seedYanfaskesFkrtl($pdo, $tahun);
        $this->seedYanfaskesPenunjang($pdo, $tahun);
    }

    private function seedPkp(PDO $pdo, int $tahun, int $bulanNum): void
    {
        $officers = [
            ['Petugas Telekolekting A', 'Staf Penagihan Wilayah I', 'Target: 50/Hr', 1, 12500000.00, 18, 22, 19, 15, 8],
            ['Petugas Telekolekting B', 'Staf Penagihan Wilayah II', 'Target: 50/Hr', 2, 9800000.00, 14, 19, 21, 12, 6],
            ['Petugas Telekolekting C', 'Staf Penagihan Wilayah III', 'Target: 45/Hr', 3, 11250000.00, 16, 17, 20, 18, 9],
            ['Petugas Telekolekting D', 'Staf Penagihan Wilayah IV', 'Target: 45/Hr', 4, 7600000.00, 11, 15, 13, 14, 5],
            ['Petugas Telekolekting E', 'Staf Penagihan Wilayah V', 'Target: 40/Hr', 5, 8450000.00, 12, 14, 16, 11, 7],
        ];

        $insOfficer = $pdo->prepare(
            'INSERT INTO officers (nama, jabatan, target, sort_order, aktif) '
            . 'VALUES (:nama, :jabatan, :target, :sort_order, 1) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'jabatan = VALUES(jabatan), target = VALUES(target), sort_order = VALUES(sort_order), aktif = 1'
        );
        $selOfficerId = $pdo->prepare('SELECT id FROM officers WHERE nama = :nama LIMIT 1');
        $insRekapBu = $pdo->prepare(
            'INSERT INTO pkp_rekap_bu (officer_id, tahun, bulan, iuran_bu, m1, m2, m3, m4, m5) '
            . 'VALUES (:officer_id, :tahun, :bulan, :iuran_bu, :m1, :m2, :m3, :m4, :m5) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'iuran_bu = VALUES(iuran_bu), m1 = VALUES(m1), m2 = VALUES(m2), '
            . 'm3 = VALUES(m3), m4 = VALUES(m4), m5 = VALUES(m5)'
        );

        foreach ($officers as [$nama, $jabatan, $target, $sortOrder, $iuranBu, $m1, $m2, $m3, $m4, $m5]) {
            $insOfficer->execute([
                'nama' => $nama,
                'jabatan' => $jabatan,
                'target' => $target,
                'sort_order' => $sortOrder,
            ]);
            $selOfficerId->execute(['nama' => $nama]);
            $officerId = (int) $selOfficerId->fetchColumn();

            if ($officerId > 0) {
                $insRekapBu->execute([
                    'officer_id' => $officerId,
                    'tahun' => $tahun,
                    'bulan' => $bulanNum,
                    'iuran_bu' => $iuranBu,
                    'm1' => $m1,
                    'm2' => $m2,
                    'm3' => $m3,
                    'm4' => $m4,
                    'm5' => $m5,
                ]);
            }
        }

        $insRekapPn = $pdo->prepare(
            'INSERT INTO rekap_pn (tahun, bulan, penerimaan_lalu, data_peserta, m1, m2, m3, m4, m5, penerimaan_ini) '
            . 'VALUES (:tahun, :bulan, :penerimaan_lalu, :data_peserta, :m1, :m2, :m3, :m4, :m5, :penerimaan_ini) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'penerimaan_lalu = VALUES(penerimaan_lalu), data_peserta = VALUES(data_peserta), '
            . 'm1 = VALUES(m1), m2 = VALUES(m2), m3 = VALUES(m3), m4 = VALUES(m4), m5 = VALUES(m5), '
            . 'penerimaan_ini = VALUES(penerimaan_ini)'
        );
        $insRekapPn->execute([
            'tahun' => $tahun,
            'bulan' => $bulanNum,
            'penerimaan_lalu' => 45000000.00,
            'data_peserta' => 1200,
            'm1' => 310,
            'm2' => 280,
            'm3' => 195,
            'm4' => 140,
            'm5' => 65,
            'penerimaan_ini' => 12750000.00,
        ]);

        $participants = [
            ['siblast', 'PT Contoh Sejahtera', '0001900000001', 'Peserta Contoh Satu', '888800000001', '080011110001', 'peserta1@contoh.test', 150000.00, 'Belum Dikirim', 'Belum Lunas'],
            ['siblast', 'PT Contoh Sejahtera', '0001900000002', 'Peserta Contoh Dua', '888800000002', '080011110002', 'peserta2@contoh.test', 250000.00, 'Terkirim', 'Belum Lunas'],
            ['siblast', 'CV Maju Bersama', '0001900000003', 'Peserta Contoh Tiga', '888800000003', '080011110003', 'peserta3@contoh.test', 180000.00, 'Terkirim', 'Lunas'],
            ['autodebit', 'CV Maju Bersama', '0001900000004', 'Peserta Contoh Empat', '888800000004', '080011110004', 'peserta4@contoh.test', 120000.00, 'Belum Dikirim', 'Belum Lunas'],
            ['autodebit', 'PT Nusantara Karya', '0001900000005', 'Peserta Contoh Lima', '888800000005', '080011110005', 'peserta5@contoh.test', 300000.00, 'Terkirim', 'Lunas'],
            ['rehab', 'PT Nusantara Karya', '0001900000006', 'Peserta Contoh Enam', '888800000006', '080011110006', 'peserta6@contoh.test', 420000.00, 'Belum Dikirim', 'Belum Lunas'],
            ['rehab', 'PT Contoh Sejahtera', '0001900000007', 'Peserta Contoh Tujuh', '888800000007', '080011110007', 'peserta7@contoh.test', 210000.00, 'Terkirim', 'Belum Lunas'],
        ];

        $insParticipant = $pdo->prepare(
            'INSERT INTO participants '
            . '(module_key, import_key, nama_bu, noka, nama_peserta, kode_va, nohp, email, nilai_tagihan, status_pesan, status_pembayaran) '
            . 'VALUES (:module_key, :import_key, :nama_bu, :noka, :nama_peserta, :kode_va, :nohp, :email, :nilai_tagihan, :status_pesan, :status_pembayaran) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'nama_bu = VALUES(nama_bu), noka = VALUES(noka), nama_peserta = VALUES(nama_peserta), '
            . 'kode_va = VALUES(kode_va), nohp = VALUES(nohp), email = VALUES(email), '
            . 'nilai_tagihan = VALUES(nilai_tagihan), status_pesan = VALUES(status_pesan), status_pembayaran = VALUES(status_pembayaran)'
        );

        foreach ($participants as [$mod, $bu, $noka, $nama, $va, $hp, $email, $tagihan, $pesan, $bayar]) {
            $importKey = hash('sha256', strtolower($noka . '|' . $va . '|' . $nama . '|' . $hp));
            $insParticipant->execute([
                'module_key' => $mod,
                'import_key' => $importKey,
                'nama_bu' => $bu,
                'noka' => $noka,
                'nama_peserta' => $nama,
                'kode_va' => $va,
                'nohp' => $hp,
                'email' => $email,
                'nilai_tagihan' => $tagihan,
                'status_pesan' => $pesan,
                'status_pembayaran' => $bayar,
            ]);
        }
    }

    private function seedKepesertaan(PDO $pdo, int $tahun): void
    {
        $companies = [
            [
                'nama' => 'PT Contoh Sejahtera',
                'nib' => '1234567890001',
                'npwp' => '0123456789012001',
                'alamat' => 'Jl. Contoh Perintis No. 10, Makassar',
                'pimpinan' => 'Pimpinan Contoh Satu',
                'email' => 'hrd@contoh-sejahtera.test',
                'no_hp' => '080022220001',
                'sub_units' => [
                    ['Cabang Contoh Makassar', 'Kota Makassar', 'Jl. Contoh Cabang No. 1'],
                    ['Cabang Contoh Gowa', 'Kabupaten Gowa', 'Jl. Contoh Cabang No. 2'],
                ],
                'rekap' => ['Januari', 50, 10370447.50, 10000000.00, 52, 10785265.40, 10000000.00, 52, 10785265.40, 414817.90, 785265.40],
            ],
            [
                'nama' => 'CV Maju Bersama',
                'nib' => '1234567890002',
                'npwp' => '0123456789012002',
                'alamat' => 'Jl. Contoh Urip Sumoharjo No. 22, Makassar',
                'pimpinan' => 'Pimpinan Contoh Dua',
                'email' => 'hrd@maju-bersama.test',
                'no_hp' => '080022220002',
                'sub_units' => [
                    ['Unit Contoh Maros', 'Kabupaten Maros', 'Jl. Contoh Poros Maros No. 5'],
                ],
                'rekap' => ['Februari', 30, 6222268.50, 6222268.50, 30, 6222268.50, 6222268.50, 30, 6222268.50, 0.00, 0.00],
            ],
            [
                'nama' => 'PT Nusantara Karya',
                'nib' => '1234567890003',
                'npwp' => '0123456789012003',
                'alamat' => 'Jl. Contoh Pettarani No. 35, Makassar',
                'pimpinan' => 'Pimpinan Contoh Tiga',
                'email' => 'hrd@nusantara-karya.test',
                'no_hp' => '080022220003',
                'sub_units' => [],
                'rekap' => ['Maret', 75, 18000000.00, 17500000.00, 75, 18000000.00, 17500000.00, 75, 18000000.00, 0.00, 500000.00],
            ],
        ];

        $selBu = $pdo->prepare('SELECT id_bu FROM master_badan_usaha WHERE nama_badan_usaha = :nama LIMIT 1');
        $insBu = $pdo->prepare(
            'INSERT INTO master_badan_usaha (nama_badan_usaha, nib, npwp, alamat, nama_pimpinan, email, no_hp) '
            . 'VALUES (:nama, :nib, :npwp, :alamat, :pimpinan, :email, :no_hp)'
        );
        $selSub = $pdo->prepare(
            'SELECT id_sub FROM master_sub_unit WHERE id_bu = :id_bu AND nama_sub_unit = :nama LIMIT 1'
        );
        $insSub = $pdo->prepare(
            'INSERT INTO master_sub_unit (id_bu, nama_sub_unit, kabupaten_kota, alamat) '
            . 'VALUES (:id_bu, :nama, :kab, :alamat)'
        );
        $insRekap = $pdo->prepare(
            'INSERT INTO rekap_pdtt_bu ('
            . 'id_bu, nama_badan_usaha, bulan, tahun, '
            . 'jml_pekerja_bpjs, tagihan_iuran_bpjs, iuran_dibayar_bpjs, '
            . 'jml_pekerja_bu, tagihan_iuran_bu, iuran_dibayar_bu, '
            . 'jml_pekerja_rekonsiliasi, tagihan_iuran_rekonsiliasi, koreksi_tagihan, selisih_kurang_lebih'
            . ') VALUES ('
            . ':id_bu, :nama, :bulan, :tahun, '
            . ':jp_bpjs, :tag_bpjs, :dib_bpjs, '
            . ':jp_bu, :tag_bu, :dib_bu, '
            . ':jp_rekon, :tag_rekon, :koreksi, :selisih'
            . ') ON DUPLICATE KEY UPDATE '
            . 'id_bu = VALUES(id_bu), '
            . 'jml_pekerja_bpjs = VALUES(jml_pekerja_bpjs), tagihan_iuran_bpjs = VALUES(tagihan_iuran_bpjs), iuran_dibayar_bpjs = VALUES(iuran_dibayar_bpjs), '
            . 'jml_pekerja_bu = VALUES(jml_pekerja_bu), tagihan_iuran_bu = VALUES(tagihan_iuran_bu), iuran_dibayar_bu = VALUES(iuran_dibayar_bu), '
            . 'jml_pekerja_rekonsiliasi = VALUES(jml_pekerja_rekonsiliasi), tagihan_iuran_rekonsiliasi = VALUES(tagihan_iuran_rekonsiliasi), '
            . 'koreksi_tagihan = VALUES(koreksi_tagihan), selisih_kurang_lebih = VALUES(selisih_kurang_lebih)'
        );

        foreach ($companies as $c) {
            $selBu->execute(['nama' => $c['nama']]);
            $idBu = $selBu->fetchColumn();
            if ($idBu === false) {
                $insBu->execute([
                    'nama' => $c['nama'],
                    'nib' => $c['nib'],
                    'npwp' => $c['npwp'],
                    'alamat' => $c['alamat'],
                    'pimpinan' => $c['pimpinan'],
                    'email' => $c['email'],
                    'no_hp' => $c['no_hp'],
                ]);
                $idBu = (int) $pdo->lastInsertId();
            } else {
                $idBu = (int) $idBu;
            }

            foreach ($c['sub_units'] as [$subNama, $kab, $subAlamat]) {
                $selSub->execute(['id_bu' => $idBu, 'nama' => $subNama]);
                if ($selSub->fetchColumn() === false) {
                    $insSub->execute([
                        'id_bu' => $idBu,
                        'nama' => $subNama,
                        'kab' => $kab,
                        'alamat' => $subAlamat,
                    ]);
                }
            }

            [$bulan, $jpBpjs, $tagBpjs, $dibBpjs, $jpBu, $tagBu, $dibBu, $jpRekon, $tagRekon, $koreksi, $selisih] = $c['rekap'];
            $insRekap->execute([
                'id_bu' => $idBu,
                'nama' => $c['nama'],
                'bulan' => $bulan,
                'tahun' => $tahun,
                'jp_bpjs' => $jpBpjs,
                'tag_bpjs' => $tagBpjs,
                'dib_bpjs' => $dibBpjs,
                'jp_bu' => $jpBu,
                'tag_bu' => $tagBu,
                'dib_bu' => $dibBu,
                'jp_rekon' => $jpRekon,
                'tag_rekon' => $tagRekon,
                'koreksi' => $koreksi,
                'selisih' => $selisih,
            ]);
        }
    }

    private function seedYanfaskesFktp(PDO $pdo, int $tahun): void
    {
        $fktps = [
            ['FKTP-CONTOH-01', 'PKM CONTOH SATU', 'Kota Makassar', 'Kec. Contoh Barat', 'Kel. Contoh Satu', 'Jl. Contoh Kesehatan No. 1', 'Puskesmas', 12500, 'LENGKAP', 'Sudah Dikirim', 'Minggu ke-1', 'PIC Contoh A'],
            ['FKTP-CONTOH-02', 'KLINIK CONTOH DUA', 'Kab. Gowa', 'Kec. Contoh Timur', 'Kel. Contoh Dua', 'Jl. Contoh Melati No. 2', 'Klinik Pratama', 4300, 'TIDAK LENGKAP', 'Sebagian', 'Minggu ke-2', 'PIC Contoh B'],
            ['FKTP-CONTOH-03', 'TPMD CONTOH TIGA', 'Kab. Maros', 'Kec. Contoh Tengah', 'Kel. Contoh Tiga', 'Jl. Contoh Anggrek No. 3', 'TPMD', 1850, 'BELUM', 'Belum Dikirim', 'Minggu ke-3', 'PIC Contoh C'],
        ];

        $insFaskes = $pdo->prepare(
            'INSERT INTO rk_faskes (kode, nama, kab_kota, kecamatan, kelurahan, alamat, tipe, jumlah_peserta, status_berkas, pengiriman, jadwal, pic, jenis, tahun, catatan_rekred) '
            . 'VALUES (:kode, :nama, :kab_kota, :kecamatan, :kelurahan, :alamat, :tipe, :jumlah_peserta, :status_berkas, :pengiriman, :jadwal, :pic, \'FKTP\', :tahun, :catatan) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'nama = VALUES(nama), kab_kota = VALUES(kab_kota), tipe = VALUES(tipe), '
            . 'jumlah_peserta = VALUES(jumlah_peserta), status_berkas = VALUES(status_berkas)'
        );
        $selFaskesId = $pdo->prepare('SELECT id FROM rk_faskes WHERE kode = :kode AND tahun = :tahun LIMIT 1');
        $insItemNilai = $pdo->prepare(
            'INSERT INTO rk_faskes_item (faskes_id, item_id, nilai) '
            . 'VALUES (:faskes_id, :item_id, :nilai) '
            . 'ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
        );

        $itemIds = $pdo->query("SELECT id, kolom_no, kelompok FROM rk_item ORDER BY kolom_no")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($fktps as $idx => [$kode, $nama, $kab, $kec, $kel, $alamat, $tipe, $peserta, $status, $pengiriman, $jadwal, $pic]) {
            $insFaskes->execute([
                'kode' => $kode,
                'nama' => $nama,
                'kab_kota' => $kab,
                'kecamatan' => $kec,
                'kelurahan' => $kel,
                'alamat' => $alamat,
                'tipe' => $tipe,
                'jumlah_peserta' => $peserta,
                'status_berkas' => $status,
                'pengiriman' => $pengiriman,
                'jadwal' => $jadwal,
                'pic' => $pic,
                'tahun' => $tahun,
                'catatan' => 'Data simulasi demo FKTP.',
            ]);
            $selFaskesId->execute(['kode' => $kode, 'tahun' => $tahun]);
            $faskesId = (int) $selFaskesId->fetchColumn();

            if ($faskesId > 0) {
                foreach ($itemIds as $item) {
                    $nilai = match ($item['kelompok']) {
                        'DOKUMEN' => ($idx === 0 ? '1' : ($idx === 1 && ((int) $item['kolom_no']) % 2 === 0 ? '1' : '0')),
                        'USG' => ((int) $item['kolom_no'] === 30 ? '1' : date('Y-12-31')),
                        default => ($idx === 0 ? 'ADA' : (((int) $item['kolom_no']) % 3 === 0 ? 'TIDAK' : 'ADA')),
                    };
                    $insItemNilai->execute([
                        'faskes_id' => $faskesId,
                        'item_id' => (int) $item['id'],
                        'nilai' => $nilai,
                    ]);
                }
            }
        }
    }

    private function seedYanfaskesFkrtl(PDO $pdo, int $tahun): void
    {
        $fkrtls = [
            ['FKRTL-CONTOH-01', 'RS CONTOH UTAMA', 'Kota Makassar', 'RS Umum Kelas B', 92.5, '2026-04-10', '09:00 WITA', 'Ketua Tim Contoh 1', '080033330001', 'Anggota A, Anggota B', ['B', 'C']],
            ['FKRTL-CONTOH-02', 'RS CONTOH HARAPAN', 'Kab. Gowa', 'RS Umum Kelas C', 84.0, '2026-04-15', '10:00 WITA', 'Ketua Tim Contoh 2', '080033330002', 'Anggota C, Anggota D', ['B']],
            ['FKRTL-CONTOH-03', 'RSIA CONTOH MANDIRI', 'Kab. Maros', 'RS Khusus Ibu & Anak', 78.5, '2026-04-20', '13:30 WITA', 'Ketua Tim Contoh 3', '080033330003', 'Anggota E', []],
        ];

        $insFaskes = $pdo->prepare(
            'INSERT INTO rk_faskes (kode, nama, kab_kota, tipe, status_berkas, jenis, tahun, catatan_rekred) '
            . 'VALUES (:kode, :nama, :kab_kota, :tipe, \'LENGKAP\', \'FKRTL\', :tahun, :catatan) '
            . 'ON DUPLICATE KEY UPDATE nama = VALUES(nama), kab_kota = VALUES(kab_kota), tipe = VALUES(tipe)'
        );
        $selFaskesId = $pdo->prepare('SELECT id FROM rk_faskes WHERE kode = :kode AND tahun = :tahun LIMIT 1');
        $insProfil = $pdo->prepare(
            'INSERT INTO rk_fkrtl_profil (faskes_id, skor_kepatuhan, tgl_jadwal, waktu_jadwal, tim_ketua, tim_telp, tim_anggota) '
            . 'VALUES (:faskes_id, :skor, :tgl, :waktu, :ketua, :telp, :anggota) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'skor_kepatuhan = VALUES(skor_kepatuhan), tgl_jadwal = VALUES(tgl_jadwal), '
            . 'waktu_jadwal = VALUES(waktu_jadwal), tim_ketua = VALUES(tim_ketua)'
        );
        $insLayanan = $pdo->prepare(
            'INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id, bagian) VALUES (:faskes_id, :bagian)'
        );
        $insNilai = $pdo->prepare(
            'INSERT INTO rk_fkrtl_nilai (faskes_id, item_id, nilai) '
            . 'VALUES (:faskes_id, :item_id, :nilai) '
            . 'ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
        );

        $inputItems = $pdo->query("SELECT id, bagian FROM rk_fkrtl_item WHERE tipe = 'INPUT' ORDER BY urut")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($fkrtls as $idx => [$kode, $nama, $kab, $tipe, $skor, $tgl, $waktu, $ketua, $telp, $anggota, $layanan]) {
            $insFaskes->execute([
                'kode' => $kode,
                'nama' => $nama,
                'kab_kota' => $kab,
                'tipe' => $tipe,
                'tahun' => $tahun,
                'catatan' => 'Data simulasi demo FKRTL.',
            ]);
            $selFaskesId->execute(['kode' => $kode, 'tahun' => $tahun]);
            $faskesId = (int) $selFaskesId->fetchColumn();

            if ($faskesId > 0) {
                $insProfil->execute([
                    'faskes_id' => $faskesId,
                    'skor' => $skor,
                    'tgl' => $tgl,
                    'waktu' => $waktu,
                    'ketua' => $ketua,
                    'telp' => $telp,
                    'anggota' => $anggota,
                ]);

                foreach ($layanan as $bagian) {
                    $insLayanan->execute([
                        'faskes_id' => $faskesId,
                        'bagian' => $bagian,
                    ]);
                }

                $allowedBagian = array_merge(['A'], $layanan);
                foreach ($inputItems as $item) {
                    if (!in_array($item['bagian'], $allowedBagian, true)) {
                        continue;
                    }
                    $nilai = ($idx === 0 || ((int) $item['id']) % 4 !== 0) ? 'ADA' : 'TIDAK';
                    $insNilai->execute([
                        'faskes_id' => $faskesId,
                        'item_id' => (int) $item['id'],
                        'nilai' => $nilai,
                    ]);
                }
            }
        }
    }

    private function seedYanfaskesPenunjang(PDO $pdo, int $tahun): void
    {
        $penunjang = [
            ['APOTEK', 'APT-CONTOH-01', 'APOTEK CONTOH SEHAT', 'Kota Makassar', 'Jl. Contoh Apotek No. 1', 'Kec. Contoh Barat', 'Kel. Contoh Satu', 'LENGKAP', '88', $tahun . '-05-01', 'LENGKAP'],
            ['APOTEK', 'APT-CONTOH-02', 'APOTEK CONTOH PRIMA', 'Kab. Gowa', 'Jl. Contoh Apotek No. 2', 'Kec. Contoh Timur', 'Kel. Contoh Dua', 'TIDAK_LENGKAP', '75', null, 'BELUM'],
            ['LAB', 'LAB-CONTOH-01', 'LABORATORIUM CONTOH MEDIKA', 'Kota Makassar', 'Jl. Contoh Lab No. 10', 'Kec. Contoh Tengah', 'Kel. Contoh Tiga', 'LENGKAP', '', $tahun . '-05-10', 'LENGKAP'],
            ['LAB', 'LAB-CONTOH-02', 'LABORATORIUM CONTOH UTAMA', 'Kab. Maros', 'Jl. Contoh Lab No. 20', 'Kec. Contoh Utara', 'Kel. Contoh Empat', 'BELUM', '', null, 'BELUM'],
            ['OPTIK', 'OPT-CONTOH-01', 'OPTIK CONTOH CAHAYA', 'Kota Makassar', 'Jl. Contoh Optik No. 5', 'Kec. Contoh Selatan', 'Kel. Contoh Lima', 'LENGKAP', '', $tahun . '-05-15', 'LENGKAP'],
            ['OPTIK', 'OPT-CONTOH-02', 'OPTIK CONTOH SINAR', 'Kab. Takalar', 'Jl. Contoh Optik No. 8', 'Kec. Contoh Pesisir', 'Kel. Contoh Enam', 'BELUM', '', null, 'BELUM'],
        ];

        $insPenunjang = $pdo->prepare(
            'INSERT INTO rk_penunjang '
            . '(jenis, tahun, kode_faskes, nama_faskes, kab_kota, alamat, kecamatan, kelurahan, berkas_status, self_assessment, tgl_rekredensialing, rekred_berkas_status) '
            . 'VALUES (:jenis, :tahun, :kode, :nama, :kab_kota, :alamat, :kecamatan, :kelurahan, :berkas_status, :self_assessment, :tgl_rekred, :rekred_status) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'nama_faskes = VALUES(nama_faskes), kab_kota = VALUES(kab_kota), berkas_status = VALUES(berkas_status), '
            . 'self_assessment = VALUES(self_assessment), rekred_berkas_status = VALUES(rekred_berkas_status)'
        );
        $selPenunjangId = $pdo->prepare(
            'SELECT id FROM rk_penunjang WHERE jenis = :jenis AND kode_faskes = :kode AND tahun = :tahun LIMIT 1'
        );
        $insNilai = $pdo->prepare(
            'INSERT INTO rk_penunjang_nilai (penunjang_id, item_key, status, tanggal, catatan) '
            . 'VALUES (:penunjang_id, :item_key, :status, :tanggal, :catatan) '
            . 'ON DUPLICATE KEY UPDATE status = VALUES(status), tanggal = VALUES(tanggal), catatan = VALUES(catatan)'
        );

        foreach ($penunjang as [$jenis, $kode, $nama, $kab, $alamat, $kec, $kel, $status, $sa, $tgl, $rekredStatus]) {
            $insPenunjang->execute([
                'jenis' => $jenis,
                'tahun' => $tahun,
                'kode' => $kode,
                'nama' => $nama,
                'kab_kota' => $kab,
                'alamat' => $alamat,
                'kecamatan' => $kec,
                'kelurahan' => $kel,
                'berkas_status' => $status,
                'self_assessment' => $sa,
                'tgl_rekred' => $tgl,
                'rekred_status' => $rekredStatus,
            ]);

            $selPenunjangId->execute([
                'jenis' => $jenis,
                'kode' => $kode,
                'tahun' => $tahun,
            ]);
            $penunjangId = (int) $selPenunjangId->fetchColumn();

            if ($penunjangId > 0) {
                for ($k = 1; $k <= 5; $k++) {
                    $itemStatus = $status === 'LENGKAP' ? 'ADA' : ($k <= 2 ? 'ADA' : 'TIDAK_ADA');
                    $insNilai->execute([
                        'penunjang_id' => $penunjangId,
                        'item_key' => 'k_' . $k,
                        'status' => $itemStatus,
                        'tanggal' => $itemStatus === 'ADA' ? $tahun . '-12-31' : null,
                        'catatan' => $itemStatus === 'ADA' ? 'Terverifikasi (data demo)' : 'Belum dilengkapi (data demo)',
                    ]);
                }
            }
        }
    }
}
