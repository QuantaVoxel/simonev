-- SIMONEV BPJS - database gabungan (PKP + Kepesertaan + Yanfaskes). Aman diimpor ulang (IF NOT EXISTS).
-- Import lewat phpMyAdmin: menu Import -> pilih file ini -> Go.
CREATE DATABASE IF NOT EXISTS simonev_bpjs CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE simonev_bpjs;

-- ===== Pengguna bersama: satu akun = satu divisi. divisi 'admin' = akses semua modul + kelola pengguna =====
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(40) NOT NULL UNIQUE,
  nama VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  divisi ENUM('admin','pkp','kepesertaan','yanfaskes') NOT NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  gagal INT NOT NULL DEFAULT 0,
  terkunci_sampai DATETIME NULL,
  login_terakhir DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ===== PKP (SiBlast) =====
CREATE TABLE IF NOT EXISTS participants (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  module_key ENUM('siblast','autodebit','rehab') NOT NULL,
  import_key CHAR(64) NOT NULL,
  nama_bu VARCHAR(190) NOT NULL DEFAULT '',
  noka VARCHAR(50) NOT NULL DEFAULT '',
  nama_peserta VARCHAR(190) NOT NULL DEFAULT '',
  kode_va VARCHAR(80) NOT NULL DEFAULT '',
  nohp VARCHAR(40) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  nilai_tagihan DECIMAL(16,2) NOT NULL DEFAULT 0,
  status_pesan ENUM('Belum Dikirim','Terkirim') NOT NULL DEFAULT 'Belum Dikirim',
  status_pembayaran ENUM('Belum Lunas','Lunas') NOT NULL DEFAULT 'Belum Lunas',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_module_import (module_key, import_key),
  KEY idx_module_status (module_key, status_pesan, status_pembayaran),
  KEY idx_nama (nama_peserta),
  KEY idx_noka (noka)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS officers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(120) NOT NULL UNIQUE,
  jabatan VARCHAR(120) NOT NULL DEFAULT '',
  target VARCHAR(60) NOT NULL DEFAULT '',
  iuran_bu DECIMAL(16,2) NOT NULL DEFAULT 0,
  m1 INT UNSIGNED NOT NULL DEFAULT 0,
  m2 INT UNSIGNED NOT NULL DEFAULT 0,
  m3 INT UNSIGNED NOT NULL DEFAULT 0,
  m4 INT UNSIGNED NOT NULL DEFAULT 0,
  m5 INT UNSIGNED NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rekap_pn (
  id TINYINT UNSIGNED PRIMARY KEY,
  penerimaan_lalu DECIMAL(16,2) NOT NULL DEFAULT 0,
  data_peserta INT UNSIGNED NOT NULL DEFAULT 0,
  m1 INT UNSIGNED NOT NULL DEFAULT 0,
  m2 INT UNSIGNED NOT NULL DEFAULT 0,
  m3 INT UNSIGNED NOT NULL DEFAULT 0,
  m4 INT UNSIGNED NOT NULL DEFAULT 0,
  m5 INT UNSIGNED NOT NULL DEFAULT 0,
  penerimaan_ini DECIMAL(16,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS message_templates (
  module_key ENUM('siblast','autodebit','rehab') PRIMARY KEY,
  body MEDIUMTEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS message_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  participant_id BIGINT UNSIGNED NOT NULL,
  module_key ENUM('siblast','autodebit','rehab') NOT NULL,
  channel ENUM('whatsapp','email') NOT NULL,
  officer_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_log_module_date (module_key, created_at),
  CONSTRAINT fk_log_participant FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE,
  CONSTRAINT fk_log_officer FOREIGN KEY (officer_id) REFERENCES officers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO officers (nama,jabatan,target,iuran_bu,sort_order) VALUES
('Wahri','Kabag PKP','Target: 50/Hr',47376623,1),
('Indah Wardani','Staf Wasrik','Target: 35/Hr',42772435,2),
('Dini Fauziyah','Adm Wasrik','Target: 25/Hr',62066176,3),
('Surya Oktavianty','Kasir','Target: 15/Hr',19532676,4),
('Erni Ekawaty','Pembukuan KC','Target: 15/Hr',21452361,5)
ON DUPLICATE KEY UPDATE nama=VALUES(nama);

INSERT INTO rekap_pn (id,penerimaan_lalu,data_peserta,m1,m2,m3,m4,m5,penerimaan_ini)
VALUES (1,99161878,2646,1961,685,0,0,0,16204149)
ON DUPLICATE KEY UPDATE id=id;


-- ===== Kepesertaan (PDTT) =====
CREATE TABLE IF NOT EXISTS master_badan_usaha (
  id_bu INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nama_badan_usaha VARCHAR(150) NOT NULL,
  alamat TEXT NOT NULL,
  nama_pimpinan VARCHAR(100) NOT NULL,
  email VARCHAR(100) NOT NULL,
  no_hp VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rekap_pdtt_bu (
  id_rekap INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nama_badan_usaha VARCHAR(150) NOT NULL,
  bulan VARCHAR(20) NOT NULL,
  jml_pekerja_bpjs INT NOT NULL DEFAULT 0,
  tagihan_iuran_bpjs DOUBLE NOT NULL DEFAULT 0,
  iuran_dibayar_bpjs DOUBLE NOT NULL DEFAULT 0,
  jml_pekerja_bu INT NOT NULL DEFAULT 0,
  tagihan_iuran_bu DOUBLE NOT NULL DEFAULT 0,
  iuran_dibayar_bu DOUBLE NOT NULL DEFAULT 0,
  jml_pekerja_rekonsiliasi INT NOT NULL DEFAULT 0,
  tagihan_iuran_rekonsiliasi DOUBLE NOT NULL DEFAULT 0,
  koreksi_tagihan DOUBLE NOT NULL DEFAULT 0,
  selisih_kurang_lebih DOUBLE NOT NULL DEFAULT 0,
  waktu_simpan TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO master_badan_usaha (id_bu,nama_badan_usaha,alamat,nama_pimpinan,email,no_hp) VALUES
(1,'PT Sejahtera Utama','Jl. Jend. Sudirman No. 12, Makassar','Andi Firmansyah','hrd@sejahterautama.co.id','081122334455'),
(2,'PT Hasil Rekon','Jl. Perintis Kemerdekaan KM 9, Makassar','Budi Santoso','admin@hasilrekon.com','081234567890')
ON DUPLICATE KEY UPDATE id_bu=id_bu;

-- ===== Pengaturan aplikasi (diubah admin lewat menu Pengaturan; tabel juga dibuat otomatis bila belum ada) =====
-- Kosong = aplikasi memakai nilai bawaan (UMK, batas atas, tarif iuran, judul Excel BAR).
CREATE TABLE IF NOT EXISTS pengaturan (
  kunci VARCHAR(60) NOT NULL PRIMARY KEY,
  nilai TEXT NOT NULL,
  diubah_oleh VARCHAR(100) NULL,
  diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Yanfaskes (Rekredensialing) =====
CREATE TABLE IF NOT EXISTS rk_faskes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(20) NOT NULL,
  nama VARCHAR(150) NOT NULL,
  kab_kota VARCHAR(60) NULL,
  kecamatan VARCHAR(60) NULL,
  kelurahan VARCHAR(60) NULL,
  alamat VARCHAR(255) NULL,
  tipe VARCHAR(40) NULL,
  jumlah_peserta INT NULL,
  status_berkas ENUM('LENGKAP','TIDAK LENGKAP','BELUM') NOT NULL DEFAULT 'BELUM',
  pengiriman VARCHAR(60) NULL,
  jadwal VARCHAR(60) NULL,
  pic VARCHAR(100) NULL,
  jenis ENUM('FKTP','FKRTL') NOT NULL DEFAULT 'FKTP',
  tahun SMALLINT UNSIGNED NOT NULL DEFAULT 2026,
  catatan_rekred TEXT NULL,
  diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rk_faskes_kode_tahun (kode, tahun),
  KEY idx_rk_faskes_tahun (tahun, jenis),
  KEY idx_kab (kab_kota), KEY idx_tipe (tipe), KEY idx_status (status_berkas)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Master butir pemeriksaan (1 baris = 1 kolom checklist di Excel, kolom M..AA dan AD..CZ)
CREATE TABLE IF NOT EXISTS rk_item (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kolom_no SMALLINT NOT NULL UNIQUE,
  kelompok ENUM('DOKUMEN','USG','ALAT','OBAT','KOMITMEN') NOT NULL,
  nama VARCHAR(255) NOT NULL,
  header_asli TEXT NULL,
  wajib TINYINT(1) NOT NULL DEFAULT 1    -- 1 = dihitung sebagai persyaratan wajib pada status kelengkapan; 0 = tidak dihitung
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Nilai butir per faskes (EAV: tidak perlu 90+ kolom di tabel faskes)
CREATE TABLE IF NOT EXISTS rk_faskes_item (
  faskes_id INT NOT NULL,
  item_id INT NOT NULL,
  nilai VARCHAR(255) NOT NULL,
  PRIMARY KEY (faskes_id, item_id),
  CONSTRAINT fk_rk_fi_f FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id) ON DELETE CASCADE,
  CONSTRAINT fk_rk_fi_i FOREIGN KEY (item_id) REFERENCES rk_item(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Checklist FKRTL (dokumen persyaratan kredensialing-rekredensialing rumah sakit 2026)
-- Jalankan di phpMyAdmin pada database db_simontor. Aman dijalankan ulang (tidak menggandakan butir).
-- Hanya MENAMBAH 3 tabel baru berawalan rk_fkrtl_; tabel lama tidak disentuh.

-- Kolom jenis di rk_faskes dipakai kode terbaru tetapi tidak ada di schema.sql lama.
-- Baris ini hanya menambahkannya bila belum ada (sintaks MariaDB bawaan XAMPP).

CREATE TABLE IF NOT EXISTS rk_fkrtl_item (
  id INT AUTO_INCREMENT PRIMARY KEY,
  urut SMALLINT NOT NULL UNIQUE,
  bagian CHAR(1) NOT NULL,                -- A=utama, B=hemodialisa, C=cathlab, D=kemoterapi, E=radioterapi
  sub VARCHAR(4) NOT NULL DEFAULT '',     -- I=administrasi, II=teknis
  grup VARCHAR(80) NOT NULL DEFAULT '',
  nomor VARCHAR(10) NOT NULL DEFAULT '',
  level TINYINT NOT NULL DEFAULT 1,
  tipe ENUM('INPUT','JUDUL','CATATAN') NOT NULL,
  teks TEXT NOT NULL,
  KEY idx_bagian (bagian)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rk_fkrtl_nilai (
  faskes_id INT NOT NULL,
  item_id INT NOT NULL,
  nilai ENUM('ADA','TIDAK') NOT NULL,
  PRIMARY KEY (faskes_id, item_id),
  CONSTRAINT fk_rk_fn_f FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id) ON DELETE CASCADE,
  CONSTRAINT fk_rk_fn_i FOREIGN KEY (item_id) REFERENCES rk_fkrtl_item(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Layanan tambahan (B..E) yang diselenggarakan tiap rumah sakit; hanya yang tercatat yang dihitung.
CREATE TABLE IF NOT EXISTS rk_fkrtl_layanan (
  faskes_id INT NOT NULL,
  bagian CHAR(1) NOT NULL,
  PRIMARY KEY (faskes_id, bagian),
  CONSTRAINT fk_rk_fl_f FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Berkas lampiran per butir dokumen (FKTP & FKRTL)
CREATE TABLE IF NOT EXISTS rk_berkas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  faskes_id INT NOT NULL,
  jenis ENUM('FKTP','FKRTL') NOT NULL,
  item_id INT NOT NULL,
  nama_asli VARCHAR(255) NOT NULL,
  nama_file VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL DEFAULT 'application/octet-stream',
  ukuran INT UNSIGNED NOT NULL DEFAULT 0,
  diunggah_oleh INT UNSIGNED NULL,
  diunggah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rk_berkas_item (faskes_id, jenis, item_id),
  CONSTRAINT fk_rk_berkas_f FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO rk_fkrtl_item (urut,bagian,sub,grup,nomor,level,tipe,teks) VALUES
(1,'A','I','','1',1,'INPUT','Surat Permohonan Pengajuan /Perpanjangan Kerja Sama menjadi Faskes BPJS'),
(2,'A','I','','2',1,'INPUT','Surat Izin Operasional Penyelenggaraan Faskes/ sertifikat standar'),
(3,'A','I','','3',1,'INPUT','Surat Penetapan Kelas Rumah Sakit ( bisa dengan surat rekomendasi dinkes/llembaga perizinan setempat- utk OSS terdapat di lampiran 3'),
(4,'A','I','','4',1,'JUDUL','Surat Izin Praktik (SIP) tenaga kesehatan yang berpraktik, dengan ketentuan sebagai berikut'),
(5,'A','I','','a',2,'INPUT','List SIP dokter disiapkan sesuai dengan format pada Lampiran III (dikirimkan kembali dalam bentuk file Excel)'),
(6,'A','I','','b',2,'INPUT','SIP discan dengan Format PDF dan diurutkan sesuai List SIP pada pada point a diatas.'),
(7,'A','I','','',2,'CATATAN','(Khusus untuk Dokter Sub-Spesialis, mohon dapat dilampirkan STR KT/ Ijazah dan/atau bukti pendukung lainnya)'),
(8,'A','I','','c',2,'INPUT','Melampirkan rekapan jumlah SDM (Perawat, Bidan, Apoteker dan tenaga kesehatan lainnya) dengan keterangan tenaga tetap dan tidak tetap yang mencantumkan nomor SK untuk pegawai tetap dan Nomor PKS untuk pegawai tidak tetap (Sesuai Format Lampiran IV)'),
(9,'A','I','','5',1,'INPUT','Nomor Pokok Wajib Pajak (NPWP) badan atas nama Faskes'),
(10,'A','I','','6',1,'JUDUL','Salinan perjanjian kerja sama dengan jejaring (bagi faskes yang melakukan kerja sama dengan jejaring ), meliputi :'),
(11,'A','I','','a',2,'INPUT','PKS dengan PMI.'),
(12,'A','I','','b',2,'INPUT','PKS dengan Pihak jasa pengangkutan limbah B3.'),
(13,'A','I','','c',2,'INPUT','PKS dengan Laboratorium luar.'),
(14,'A','I','','d',2,'INPUT','dll (jika masih ada diluar point di atas mohon dilampirkan)'),
(15,'A','I','','',1,'CATATAN','Note : rekap data perjanjian kerjasama pada Lampiran VIII'),
(16,'A','I','','7',1,'INPUT','Sertifikat Akreditasi yang masih berlaku'),
(17,'A','I','','8',1,'INPUT','Surat Pernyataan Kesediaan Mematuhi Ketentuan yang Terkait dengan Jaminan Kesehatan Nasional'),
(18,'A','I','','9',1,'INPUT','Sertifikat Kepesertaan JKN (yang masih berlaku) atau Surat Keterangan Terdaftar JKN'),
(19,'A','I','','10',1,'INPUT','Dokumen Akta Notaris Pendirian Badan Hukum (untuk faskes milik non pemerintah)'),
(20,'A','I','','11',1,'INPUT','Dokumen Struktur Organisasi Rumah Sakit'),
(21,'A','I','','12',1,'INPUT','Informasi Afiliasi Faskes'),
(22,'A','I','','13',1,'INPUT','Perencanaan Penambahan Pelayanan Selama Setahun (tertera rbulan penambahan)'),
(23,'A','I','','14',1,'INPUT','Formulir penilaian KRIS'),
(24,'A','I','','15',1,'INPUT','Surat pernyataan komitmen penyelesaian tunggakan iuran pekerja'),
(25,'A','II','A. Profil Sarana dan Prasarana','1',1,'JUDUL','Rekapitulasi Jumlah Tempat Tidur Perawatan disertai dengan keterangan Luas masing-masing kamar perawatan (sesuai format lampiran IV), dengan melampirkan data pendukung :'),
(26,'A','II','A. Profil Sarana dan Prasarana','a',2,'INPUT','SK Penetapan Jumlah TT beserta rincian jumlahnya dari Direktur RS (lengkapi sesuai format Lampiran VI)'),
(27,'A','II','A. Profil Sarana dan Prasarana','b',2,'INPUT','Surat Rekomendasi Dinas Kesehatan Terakhir terkait (Perubahan Tempat Tidur)'),
(28,'A','II','A. Profil Sarana dan Prasarana','c',2,'INPUT','Surat Keputusan penetapan tempat tidur alokasi KRIS (Kelas Rawat Inap Standar)'),
(29,'A','II','A. Profil Sarana dan Prasarana','2',1,'JUDUL','Data pendukung Tempat Tidur Perawatan Intensive, meliputi :'),
(30,'A','II','A. Profil Sarana dan Prasarana','a',2,'INPUT','List jumlah ventilator disertai dengan sertifkat kalibrasi yang masih berlaku (sesuai format lampiran VII)'),
(31,'A','II','A. Profil Sarana dan Prasarana','b',2,'INPUT','SK Tim unit intensif dan melampirkan sertifikasi ACLS untuk masing-masing orang dalam tim'),
(32,'A','II','A. Profil Sarana dan Prasarana','c',2,'INPUT','List perawat intensive terlatih yang dibuktikan dengan sertifikat pelatihan (sesuai format lampiran V)'),
(33,'A','II','A. Profil Sarana dan Prasarana','d',2,'INPUT','List inventaris peralatan di ruang perawatan intensive yang disertai masa kalibrasi alat.'),
(34,'A','II','A. Profil Sarana dan Prasarana','3',1,'JUDUL','Dokumentasi/Foto Alat Penunjang Medik (meliputi : Radiologi, laboratorium dan Rehabilitasi Medik), dengan melampirkan data pendukung sebagai berikut :'),
(35,'A','II','A. Profil Sarana dan Prasarana','a',2,'JUDUL','Radiologi'),
(36,'A','II','A. Profil Sarana dan Prasarana','',3,'CATATAN','Melampirkan list peralatan radiologi yang dimiliki oleh rumah sakit dengan melampirkan data pendukung sebagai berikut :'),
(37,'A','II','A. Profil Sarana dan Prasarana','1',3,'INPUT','Surat izin Pelayanan Radiologi'),
(38,'A','II','A. Profil Sarana dan Prasarana','2',3,'INPUT','Izin Bapeten'),
(39,'A','II','A. Profil Sarana dan Prasarana','3',3,'INPUT','List peralatan dan serifikat kalibrasi peralatan'),
(40,'A','II','A. Profil Sarana dan Prasarana','b',2,'INPUT','Laboratorium'),
(41,'A','II','A. Profil Sarana dan Prasarana','',3,'CATATAN','Melampirkan list peralatan laboratorium yang dimiliki oleh rumah sakit dengan melampirkan sertifikat kalibrasi peralatannya.'),
(42,'A','II','A. Profil Sarana dan Prasarana','c',2,'INPUT','Rehabilitasi Medik'),
(43,'A','II','A. Profil Sarana dan Prasarana','',3,'CATATAN','Melampirkan list peralatan rehabilitasi medik yang dimiliki oleh rumah sakit dengan melampirkan sertifikat kalibrasi peralatannya.'),
(44,'A','II','B. Prosedur dan Administrasi','1',1,'INPUT','Melampirkan peraturan internal rumah sakit'),
(45,'A','II','B. Prosedur dan Administrasi','2',1,'INPUT','Melampirkan standar pelayanan medis atau protokol pelayanan klinis'),
(46,'A','II','B. Prosedur dan Administrasi','3',1,'INPUT','Melampirkan hasil pelaksanaan indikator mutu keperawatan dan indikator keselamatan pasien'),
(47,'A','II','B. Prosedur dan Administrasi','4',1,'INPUT','Melampirkan SS Sistem Informasi Manajemen Rumah Sakit yang telah terintegrasi dengan aplikasi BPJS Kesehatan (vclaim, antrean, farmasi/ apotek online, rekam medis elektronik)'),
(48,'A','II','B. Prosedur dan Administrasi','5',1,'INPUT','Melampirkan SK tim yang berfungsi untuk pecegahan kecurangan dan kendali mutu kendali biaya dan Hasil Kegiatan Tim yang berfungsi untuk pencegahan kecurangan dan kendali mutu kendali biaya'),
(49,'A','II','B. Prosedur dan Administrasi','6',1,'INPUT','Melampirkan standar pelayanan kefarmasian atau protokol pelayanan kefarmasian yang ditetapkan dan hasil monitoring dan evaluasi penerapan standar pelayanan keefarmasian dan protokol'),
(50,'A','II','B. Prosedur dan Administrasi','7',1,'INPUT','Melampirkan SK Pembetukan Komite/ Tim Farmasi dan Terapi'),
(51,'A','II','B. Prosedur dan Administrasi','8',1,'INPUT','Melampirkan bukti kepemilikan Account e-Purchasing dan pelaporan RKO tahun 2026'),
(52,'A','II','B. Prosedur dan Administrasi','9',1,'INPUT','Melampirkan SOP Pengadaan Sediaan Farmasi, Penyimpanan Obat dan Penyerahan obat.'),
(53,'A','II','B. Prosedur dan Administrasi','10',1,'INPUT','Melampirkan Surat pernyataan Bersedia menjamin ketersediaan obat dan alat kesehatan sesuai kebutuhan peserta'),
(54,'A','II','B. Prosedur dan Administrasi','11',1,'INPUT','Melampirkan Surat Komitmen Bersedia memberikan pelayanan obat kronis dan menjalankan Program Rujuk Balik'),
(55,'A','II','B. Prosedur dan Administrasi','12',1,'INPUT','Melampirkan SS billing system dengan luaran satu tagihan yang tidak terpisah'),
(56,'A','II','B. Prosedur dan Administrasi','13',1,'INPUT','Melampirkan Informed Consent sesuai ketentuan'),
(57,'A','II','B. Prosedur dan Administrasi','14',1,'INPUT','Melampirkan hasil Survei Kepuasan Pasien (rutin) minimal satu kali per tahun oleh pihak RS'),
(58,'A','II','B. Prosedur dan Administrasi','15',1,'INPUT','Melampirkan Struktur Organisasi Fasilitas Kesehatan'),
(59,'A','II','B. Prosedur dan Administrasi','16',1,'INPUT','Melampirkan SK Personal In Charge (PIC) RS, Personal In Charge (PIC) PRB, Petugas Pengentry dan Pencetak SEP, Petugas Pengentry tagihan klaim (INA-CBGs)/ koder, Petugas Personal In Charge (PIC) khusus Tehnologi Informasi, serta petugas pemberian dan penanganan pengaduan peserta Jaminan Kesehatan informasi'),
(60,'A','II','B. Prosedur dan Administrasi','17',1,'INPUT','Melampirkan List Peralatan fingerprint dan penempatannya'),
(61,'A','II','B. Prosedur dan Administrasi','18',1,'INPUT','Melampirkan Surat Komitmen Bersedia melakukan audit medis internal dan Laporan pelaksanaan audit medis internal'),
(62,'A','II','B. Prosedur dan Administrasi','19',1,'INPUT','Melampirkan Surat pernyataan Komitmen untuk tidak melakukan kecurangan/Fraud'),
(63,'A','II','B. Prosedur dan Administrasi','20',1,'INPUT','Melampirkan PKS dengan penyelenggara jaminan lainnya (apabila ada)'),
(64,'A','II','B. Prosedur dan Administrasi','21',1,'INPUT','SOP obat kosong'),
(65,'A','II','B. Prosedur dan Administrasi','22',1,'INPUT','Surat Keputusan (SK) Pengangkatan Direktur/Pimpinan FKRTL'),
(66,'A','II','B. Prosedur dan Administrasi','23',1,'INPUT','Hasil self security assesment oleh RS / vendor SIMRS (format terlampir)'),
(67,'A','II','B. Prosedur dan Administrasi','24',1,'INPUT','Surat Pernyataan Komitmen Implementasi RME dan TTE (format terlampir)'),
(68,'A','II','B. Prosedur dan Administrasi','25',1,'INPUT','PKS dengan pihak ketiga yang memuat perlindungan data pribadi'),
(69,'A','II','B. Prosedur dan Administrasi','26',1,'INPUT','PKS dengan penyelenggara jaminan lain (BPJS TK, Jasa Raharja, Taspen, Asabri, AKT)'),
(70,'B','I','','1',1,'INPUT','Surat Izin Operasional Penyelenggaraan Hemodialisa * / sertifikat PB UMKU'),
(71,'B','I','','',1,'CATATAN','*izin penyelenggaraan unit pelayanan dialisis melekat dan menjadi bagian dari izin penyelenggaraan RS, Izin penyelenggaraan unit pelayanan dialisis di RS yang merupakan pengembangan pelayanan setelah beroperasinya RS harus terlebih dahulu mendapat izin Dinkes Kab/Kota'),
(72,'B','I','','2',1,'INPUT','Surat Izin Praktik (SIP) tenaga kesehatan yang berpraktik (dokter, perawat, dan tenaga elektromedik)'),
(73,'B','I','','3',1,'INPUT','Sertifikat Pelatihan HD untuk Dokter Spesialis Penyakit Dalam , Dokter Umum dan Perawat HD)'),
(74,'B','I','','4',1,'INPUT','Salinan Dokumen struktur organisasi Unit Dialisis'),
(75,'B','I','','5',1,'INPUT','Perjanjian Kerja Sama (PKS) pengadaan bahan medis habis pakai (BMHP) dengan salah satu vendor BMHP CAPD*)'),
(76,'B','II','A. Profil Sarana dan Prasarana','1',1,'INPUT','Melampirkan kalibrasi mesin HD'),
(77,'B','II','B Prosedur dan Administrasi','1',1,'INPUT','Melampirkan Surat Penunjukan Kesediaan Konsulen/Supervisor Manajemen'),
(78,'B','II','B Prosedur dan Administrasi','2',1,'INPUT','Melampirkan Surat Pernyataan Kesediaan Sebagai Konsulen dari DPJP'),
(79,'B','II','B Prosedur dan Administrasi','3',1,'INPUT','Melampirkan Surat Penunjukan Penanggung Jawab HD dari manajemen'),
(80,'B','II','B Prosedur dan Administrasi','4',1,'INPUT','Melampirkan Surat Penyataan Kesediaan Sebagai Penanggung Jawab HD dari DPJP'),
(81,'B','II','B Prosedur dan Administrasi','5',1,'INPUT','Melampirkan SOP Pelayanan HD dan Clinical Pathway HD'),
(82,'B','II','B Prosedur dan Administrasi','6',1,'INPUT','Melampirkan Clinical Pathway HD'),
(83,'B','II','B Prosedur dan Administrasi','7',1,'INPUT','Melampirkan Eviden Pelaporan Rutin Kepada Dinas Kesehatan Setempat atas pelayanan dialisis yang diselenggarakan, meliputi: jumlah pasien, jenis penyakit, jenis pelayanan dialisis yang diberikan, jumlah rujukan'),
(84,'B','II','B Prosedur dan Administrasi','8',1,'INPUT','Standar Prosedur Operasional penyelenggaraan dialisis'),
(85,'C','I','','1',1,'INPUT','Surat Izin Penyelenggaraan Pelayanan Cathlab dari dinas kesehatan *'),
(86,'C','I','','2',1,'INPUT','Surat Izin Praktik (SIP) tenaga kesehatan yang berpraktik (dokter, perawat, radiografer dan Fisikawan Medis)'),
(87,'C','I','','3',1,'INPUT','Sertifikat Kompetensi (Intervensi Kardiologi) DPJP yang melakukan Cathlab, dan Eviden Pelatihan sedasi ringan, pelatihan proteksi radiasi dan pelatihan resusitasi jantung paru dasar dan lanjut (Basic Life Support dan Advance Cardiac Life Support) dengan SIP yang masih berlakuresusitasi jantung'),
(88,'C','I','','4',1,'INPUT','Melampirkan izin pemanfaatan tenaga nuklir dari BAPETEN'),
(89,'C','I','','5',1,'INPUT','Melampirkan Eviden sertifikat pelatihan untuk Dokter spesialis anestesi yang telah mendapat pelatihan proteksi radiasi dan pelatihan resusitasi jantung paru dasar dan lanjut (Basic Life Support dan Advance Cardiac Life Support) dengan SIP yang masih berlaku'),
(90,'C','I','','6',1,'INPUT','Melampirkan Eviden sertifikat pelatihan bagi perawat dan perawat anestesi serta radiografer yang telah mendapatkan pendidikan kardiologi dasar, pelatihan kateterisasi jantung, dan pelatihan resusitasi jantung paru dasar dan/atau lanjut(Basic Life suport dan Advance Cardiac Life Support) dengan SIK yang masih berlaku.'),
(91,'C','I','','7',1,'INPUT','Melampirkan tenaga Fisikawan Medis yang telah mempunyai surat izin praktik di rumah sakit.'),
(92,'C','I','','8',1,'INPUT','Melampirkan SK dokter penanggung jawab, perawat dan tenaga medis yang bertugas di ruangan CVCU dan ICU.'),
(93,'C','II','A Prosedur dan Administrasi','1',1,'INPUT','Melampirkan Surat Pernyataan Komitmen Pelayanan Laboratorium Kateterisasi Jantung Kepada Peserta JKN'),
(94,'C','II','A Prosedur dan Administrasi','2',1,'INPUT','Melampirkan Matrix Self Assesment Laboratorium Kateterisasi / Cathlab(sesuai format pada lampiran XI)'),
(95,'C','II','A Prosedur dan Administrasi','3',1,'INPUT','Melampirkan SOP pelayanan laboratorium kateterisasi jantung yang dilengkapi oleh clinical pathway sebagai panduan pelayanan.'),
(96,'C','II','A Prosedur dan Administrasi','4',1,'INPUT','Melampirkan clinical previlage dari Direktur Rumah Sakit untuk memberikan batasan tegas mengenai kompetensi dokter spesialis sebagai penanggungjawab pasien dalam suatu tindakan tertentu, khususnya tindakan-tindakan yang melibatkan kewenangangan dua atau lebih dokter spesialis yang bersinggungan'),
(97,'C','II','A Prosedur dan Administrasi','5',1,'INPUT','Surat pengelolaan limbah B3 dari lembaga terkait'),
(98,'C','II','A Prosedur dan Administrasi','6',1,'INPUT','Surat Pernyataan Dokter Purna Waktu bagi DPJP dari Direktur RS'),
(99,'D','I','','1',1,'INPUT','Surat Izin Praktik (SIP) Dokter Onkologi dan tenaga kesehatan yang berpraktik'),
(100,'D','I','','2',1,'INPUT','Memiliki Tim Onkologi (Cancer/Tumor Board) yang terdiri Dokter Ahli Onkologi, perawat onkologi dan apoteker yang dididik khusus untuk pemberian Kemoterapi; dengan dibuktikan SK dari Direktur RS dan Melampirkan Sertifikat Pelatihannya.'),
(101,'D','I','','3',1,'INPUT','Memiliki SK Ruangan Tindakan Kemoterapi'),
(102,'D','I','','4',1,'INPUT','Melampirkan rekomendasi pelayanan kemoterapi'),
(103,'D','II','','1',1,'INPUT','Melampirkan prosedur tetap untuk penyimpanan, pengelolaan dan penatalaksanaan kemoterapi'),
(104,'D','II','','2',1,'INPUT','Melampirkan Panduan Pelayanan Kemoterapi dan Clinical Pathway'),
(105,'D','II','','3',1,'INPUT','Surat pengelolaan limbah B3 dari lembaga terkait'),
(106,'D','II','','4',1,'INPUT','SK Direktur penetapan Tim K3RS (Tim Keselamatan dan Kesehatan Kerja Rumah Sakit)'),
(107,'E','','','1',1,'INPUT','Surat Izin Penyelenggaraan dari Kementerian Kesehatan'),
(108,'E','','','2',1,'INPUT','Surat Izin dari Badan Pengawas Tenaga Nuklir'),
(109,'E','','','3',1,'INPUT','Surat pengelolaan limbah dari lembaga terkait (BATAN)'),
(110,'E','','','4',1,'INPUT','SIP dan sertifikat tenaga fisikawan medik asisten fisika medik (dosimetris), tenaga teknisi radioterapi, tenaga petugas proteksi radiasi (ppr) yang memiliki SIB Bapeten, tenaga teknik elektromedik (instrumentasi) tenaga perawat terlatih untuk radioterapi, tenaga teknisi mould room'),
(111,'E','','','5',1,'INPUT','SOP/PPK pelayanan radioterapi'),
(112,'E','','','6',1,'INPUT','SIP dan sertifikat kompetensi dari Kolegium atau STR KT dari KKI untuk DPJP, dokter spesialis onkologi atau dokter spesialis lainnya, dan dokter patologi anatomi'),
(113,'E','','','7',1,'INPUT','SK Kewenangan Klinis dari Direktur RS untuk DPJP, dokter spesialis onkologi atau dokter spesialis lainnya, dan dokter patologi anatomi'),
(114,'E','','','',1,'INPUT','SIP dan Sertifikat kompetensi pelayanan radioterapi/pelayanan medik onkologi radiasi untuk perawat, Elektromedis dan/atau Fisikawan Medis, radioterapis,')
ON DUPLICATE KEY UPDATE bagian=VALUES(bagian), sub=VALUES(sub), grup=VALUES(grup), nomor=VALUES(nomor), level=VALUES(level), tipe=VALUES(tipe), teks=VALUES(teks);

CREATE TABLE IF NOT EXISTS rk_penunjang (
  id INT AUTO_INCREMENT PRIMARY KEY,
  jenis ENUM('APOTEK','LAB','OPTIK') NOT NULL,
  tahun SMALLINT UNSIGNED NOT NULL DEFAULT 2026,
  kode_faskes VARCHAR(40) NOT NULL,
  nama_faskes VARCHAR(200) NOT NULL,
  kab_kota VARCHAR(120) NOT NULL DEFAULT '',
  alamat VARCHAR(255) DEFAULT NULL,
  kecamatan VARCHAR(120) DEFAULT NULL,
  kelurahan VARCHAR(120) DEFAULT NULL,
  berkas_status ENUM('','LENGKAP','TIDAK_LENGKAP') NOT NULL DEFAULT '',
  self_assessment VARCHAR(60) NOT NULL DEFAULT '',
  tgl_rekredensialing DATE DEFAULT NULL,
  rekred_berkas_status ENUM('','LENGKAP','TIDAK_LENGKAP') NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rk_penunjang_jkt (jenis, kode_faskes, tahun),
  KEY idx_rk_penunjang_jenis (jenis, kab_kota),
  KEY idx_rk_penunjang_tahun (tahun, jenis)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rk_penunjang_nilai (
  id INT AUTO_INCREMENT PRIMARY KEY,
  penunjang_id INT NOT NULL,
  item_key VARCHAR(40) NOT NULL,
  status ENUM('','ADA','TIDAK_ADA') NOT NULL DEFAULT '',
  tanggal DATE DEFAULT NULL,
  catatan VARCHAR(255) DEFAULT NULL,
  UNIQUE KEY uq_rpn_pi (penunjang_id, item_key),
  CONSTRAINT fk_rpn_p FOREIGN KEY (penunjang_id) REFERENCES rk_penunjang(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rk_penunjang_berkas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  penunjang_id INT NOT NULL,
  jenis ENUM('APOTEK','LAB','OPTIK') NOT NULL,
  item_key VARCHAR(40) NOT NULL,
  nama_asli VARCHAR(255) NOT NULL,
  nama_simpan VARCHAR(255) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  ukuran BIGINT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rpb_p (penunjang_id, item_key),
  CONSTRAINT fk_rpb_p FOREIGN KEY (penunjang_id) REFERENCES rk_penunjang(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rk_penunjang_seed (
  jenis VARCHAR(20) PRIMARY KEY,
  seeded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
