-- DATA CONTOH (FIKTIF) untuk uji coba modul FKRTL. Nama, kode, tim, dan isian dibuat acak; bukan data sungguhan.
-- Jalankan SETELAH schema.sql dan migrasi_fkrtl_checklist.sql (dan migrasi_catatan_rekred.sql bila database lama). Aman diulang.

ALTER TABLE rk_faskes ADD COLUMN IF NOT EXISTS jenis ENUM('FKTP','FKRTL') NOT NULL DEFAULT 'FKTP';
ALTER TABLE rk_faskes ADD COLUMN IF NOT EXISTS catatan_rekred TEXT NULL;

CREATE TABLE IF NOT EXISTS rk_fkrtl_profil (
  faskes_id INT NOT NULL PRIMARY KEY,
  skor_kepatuhan DECIMAL(4,1) NULL,
  tgl_jadwal DATE NULL,
  waktu_jadwal VARCHAR(40) NULL,
  tim_ketua VARCHAR(60) NULL,
  tim_telp VARCHAR(30) NULL,
  tim_anggota VARCHAR(200) NULL,
  diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_rk_fp_f FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO rk_faskes (kode,nama,kab_kota,jenis,tipe,pengiriman,jadwal,pic) VALUES
('0399R001','RS CONTOH 01','KOTA CONTOH A','FKRTL','RS Khusus','Sudah Mengirim','26/10/2026 13.00 sd selesai','Petugas C'),
('0399R002','RS CONTOH 02','KAB. CONTOH B','FKRTL','RS Swasta',NULL,'26/10/2026 14.00 sd selesai','Petugas B'),
('0399R003','RS CONTOH 03','KAB. CONTOH C','FKRTL','RS Umum','Belum, rencana kirim hari ini','26/10/2026 09.00 sd selesai','Petugas B'),
('0399R004','RS CONTOH 04','KOTA CONTOH A','FKRTL','RS Khusus',NULL,'26/10/2026 13.00 sd selesai','Petugas B'),
('0399R005','RS CONTOH 05','KAB. CONTOH B','FKRTL','RS Swasta','Belum, rencana kirim hari ini','27/10/2026 09.00 sd selesai','Petugas C'),
('0399R006','RS CONTOH 06','KAB. CONTOH C','FKRTL','RS Umum','Belum, rencana kirim hari ini','27/10/2026 09.00 sd selesai','Petugas C'),
('0399R007','RS CONTOH 07','KOTA CONTOH A','FKRTL','RS Khusus','Sudah Mengirim','27/10/2026 13.00 sd selesai','Petugas C'),
('0399R008','RS CONTOH 08','KAB. CONTOH B','FKRTL','RS Swasta',NULL,'27/10/2026 14.00 sd selesai','Petugas B'),
('0399R009','RS CONTOH 09','KAB. CONTOH C','FKRTL','RS Umum','Sudah Mengirim','28/10/2026 09.00 sd selesai','Petugas A'),
('0399R010','RS CONTOH 10','KOTA CONTOH A','FKRTL','RS Khusus',NULL,'28/10/2026 09.00 sd selesai','Petugas A'),
('0399R011','RS CONTOH 11','KAB. CONTOH B','FKRTL','RS Swasta',NULL,'28/10/2026 14.00 sd selesai','Petugas B'),
('0399R012','RS CONTOH 12','KAB. CONTOH C','FKRTL','RS Umum','Belum, rencana kirim hari ini','28/10/2026 13.00 sd selesai','Petugas A')
ON DUPLICATE KEY UPDATE nama=VALUES(nama), kab_kota=VALUES(kab_kota), jenis='FKRTL', tipe=VALUES(tipe), pengiriman=VALUES(pengiriman), jadwal=VALUES(jadwal), pic=VALUES(pic);

INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,45,'2026-10-26','13.00 sd selesai','Tim 1','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R001'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,60,'2026-10-26','14.00 sd selesai','Tim 1','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R002'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,40,'2026-10-26','09.00 sd selesai','Tim 2','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R003'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,75,'2026-10-26','13.00 sd selesai','Tim 2','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R004'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,67.5,'2026-10-27','09.00 sd selesai','Tim 2','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R005'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,75,'2026-10-27','09.00 sd selesai','Tim 2','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R006'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,90,'2026-10-27','13.00 sd selesai','Tim 1','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R007'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,82.5,'2026-10-27','14.00 sd selesai','Tim 2','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R008'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,45,'2026-10-28','09.00 sd selesai','Tim 2','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R009'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,90,'2026-10-28','09.00 sd selesai','Tim 2','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R010'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,90,'2026-10-28','14.00 sd selesai','Tim 2','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R011'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);
INSERT INTO rk_fkrtl_profil (faskes_id,skor_kepatuhan,tgl_jadwal,waktu_jadwal,tim_ketua,tim_telp,tim_anggota)
SELECT id,40,'2026-10-28','13.00 sd selesai','Tim 1','08000000000','Tim 1, Tim 2, Tim 3, Tim 4' FROM rk_faskes WHERE kode='0399R012'
ON DUPLICATE KEY UPDATE skor_kepatuhan=VALUES(skor_kepatuhan), tgl_jadwal=VALUES(tgl_jadwal), waktu_jadwal=VALUES(waktu_jadwal), tim_ketua=VALUES(tim_ketua), tim_telp=VALUES(tim_telp), tim_anggota=VALUES(tim_anggota);

-- Isian checklist contoh (acak) dan layanan tambahan
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (2,3,5,6,8,9,11,12,13,14,16,17,18,19,21,23,24,26,28,31,32,37,39,40,42,45,46,47,48,49,50,51,52,53,54,55,58,60,61,62,63,64,65,66,67,68,69,99,100,101,102,103,104,106,107,109,112,113,114)
WHERE f.kode='0399R001' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (30,33,38,44,57,108)
WHERE f.kode='0399R001' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'D' AS bagian UNION ALL SELECT 'E' AS bagian) b
WHERE f.kode='0399R001' AND f.jenis='FKRTL';
UPDATE rk_faskes SET catatan_rekred='1. Contoh catatan pertama\n2. Contoh catatan kedua' WHERE kode='0399R001';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (2,3,5,6,8,9,11,12,13,14,16,17,18,19,20,22,24,26,27,28,30,31,37,38,39,40,42,45,46,47,48,50,51,52,53,54,55,56,57,58,59,60,61,62,63,64,67,68,70,72,73,74,75,76,77,78,79,80,81,82,83,84,107,108,109,110,111,112,113,114)
WHERE f.kode='0399R002' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,23,32,33,44,65,66,69)
WHERE f.kode='0399R002' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'B' AS bagian UNION ALL SELECT 'E' AS bagian) b
WHERE f.kode='0399R002' AND f.jenis='FKRTL';
UPDATE rk_faskes SET catatan_rekred='1. Contoh catatan pertama\n2. Contoh catatan kedua' WHERE kode='0399R002';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,3,5,6,11,13,14,16,17,18,21,22,23,24,26,27,28,30,31,32,33,37,38,40,42,44,45,46,48,49,50,51,53,54,55,56,58,59,61,62,63,64,65,67,68,69,70,72,73,74,75,76,77,78,79,80,82,83,84,99,100,102,103,104,105,106)
WHERE f.kode='0399R003' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (8,9,20,47,52,81)
WHERE f.kode='0399R003' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'B' AS bagian UNION ALL SELECT 'D' AS bagian) b
WHERE f.kode='0399R003' AND f.jenis='FKRTL';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (2,3,5,6,8,11,12,13,14,16,17,18,20,21,22,23,24,27,28,30,31,33,37,38,39,40,42,44,46,47,48,49,50,51,52,53,54,56,58,59,60,61,62,64,65,67,68,69,70,72,73,74,75,77,78,79,80,82,84,100,101,102,104,105,106)
WHERE f.kode='0399R004' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,9,19,26,32,55,57,76,83,103)
WHERE f.kode='0399R004' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'B' AS bagian UNION ALL SELECT 'D' AS bagian) b
WHERE f.kode='0399R004' AND f.jenis='FKRTL';
UPDATE rk_faskes SET catatan_rekred='1. Contoh catatan pertama\n2. Contoh catatan kedua' WHERE kode='0399R004';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,2,3,5,6,8,11,12,13,14,16,17,18,19,21,22,23,24,26,27,28,30,31,32,37,38,40,42,44,45,46,47,48,49,51,52,53,54,55,58,59,61,62,63,64,65,66,67,68,69,86,87,88,89,90,91,92,93,94,95,96,97,98)
WHERE f.kode='0399R005' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (9,20,33,50,56,57,60,85)
WHERE f.kode='0399R005' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'C' AS bagian) b
WHERE f.kode='0399R005' AND f.jenis='FKRTL';
UPDATE rk_faskes SET catatan_rekred='1. Contoh catatan pertama\n2. Contoh catatan kedua' WHERE kode='0399R005';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,2,3,5,8,9,11,12,13,14,16,17,18,19,20,21,23,26,27,28,30,31,33,37,38,39,40,42,44,45,46,48,51,52,53,54,55,56,57,58,59,61,62,63,64,66,67,68,69,107,108,109,110,111,112,113,114)
WHERE f.kode='0399R006' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (6,22,24)
WHERE f.kode='0399R006' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'E' AS bagian) b
WHERE f.kode='0399R006' AND f.jenis='FKRTL';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,2,3,5,6,8,9,12,13,14,16,19,22,23,24,26,27,28,30,31,37,39,44,45,46,48,49,51,52,53,54,56,57,58,59,60,61,62,63,64,65,66,67,68,107,108,109,110,112,113,114)
WHERE f.kode='0399R007' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (11,17,20,38,47,50,55,69)
WHERE f.kode='0399R007' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'E' AS bagian) b
WHERE f.kode='0399R007' AND f.jenis='FKRTL';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,2,3,5,9,11,13,14,16,18,19,20,21,22,24,26,27,28,30,32,33,37,39,40,42,44,45,47,48,49,50,51,52,54,55,57,58,59,60,61,62,63,64,65,68,69,70,73,74,75,76,77,78,79,80,82,83,84,99,100,101,102,103,104,105)
WHERE f.kode='0399R008' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (6,12,17,23,31,38,46,56,66,72)
WHERE f.kode='0399R008' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'B' AS bagian UNION ALL SELECT 'D' AS bagian) b
WHERE f.kode='0399R008' AND f.jenis='FKRTL';
UPDATE rk_faskes SET catatan_rekred='1. Contoh catatan pertama\n2. Contoh catatan kedua' WHERE kode='0399R008';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,2,3,8,9,11,12,13,14,16,17,18,20,21,22,23,24,26,27,30,31,33,37,38,40,42,45,46,47,48,49,51,52,53,54,55,56,57,58,59,60,61,62,63,64,65,67,68,85,86,88,89,90,91,92,93,94,95,96,97,98)
WHERE f.kode='0399R009' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (5,28,39,50,66,69,87)
WHERE f.kode='0399R009' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'C' AS bagian) b
WHERE f.kode='0399R009' AND f.jenis='FKRTL';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,2,3,5,6,8,9,12,13,14,16,17,18,19,20,23,26,27,31,32,33,37,38,39,40,42,44,45,46,48,49,50,51,52,54,55,56,57,58,59,60,61,62,63,64,65,66,67,69,99,100,101,102,104,105,106,107,109,110,111,112,113,114)
WHERE f.kode='0399R010' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (21,30,47,53,108)
WHERE f.kode='0399R010' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'D' AS bagian UNION ALL SELECT 'E' AS bagian) b
WHERE f.kode='0399R010' AND f.jenis='FKRTL';
UPDATE rk_faskes SET catatan_rekred='1. Contoh catatan pertama\n2. Contoh catatan kedua' WHERE kode='0399R010';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,2,3,5,8,9,11,12,13,17,18,20,21,22,23,26,27,28,30,31,32,38,39,40,42,44,46,47,49,50,51,52,53,54,55,58,59,61,62,63,64,66,67,68,69,86,89,90,91,92,93,94,95,96,97,98)
WHERE f.kode='0399R011' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (14,56,65)
WHERE f.kode='0399R011' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'C' AS bagian) b
WHERE f.kode='0399R011' AND f.jenis='FKRTL';
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'ADA' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (1,2,3,6,8,9,11,13,16,17,19,20,21,22,23,24,26,28,30,37,38,40,42,45,46,47,48,49,51,53,54,55,56,58,59,60,61,63,64,65,66,68,69,99,100,101,103,104,105,106,108,109,110,111,112,114)
WHERE f.kode='0399R012' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT INTO rk_fkrtl_nilai (faskes_id,item_id,nilai)
SELECT f.id, i.id, 'TIDAK' FROM rk_faskes f JOIN rk_fkrtl_item i ON i.tipe='INPUT' AND i.urut IN (5,12,14,27,31,32,39,50,57,102,107,113)
WHERE f.kode='0399R012' AND f.jenis='FKRTL'
ON DUPLICATE KEY UPDATE nilai=VALUES(nilai);
INSERT IGNORE INTO rk_fkrtl_layanan (faskes_id,bagian)
SELECT f.id, b.bagian FROM rk_faskes f JOIN (SELECT 'D' AS bagian UNION ALL SELECT 'E' AS bagian) b
WHERE f.kode='0399R012' AND f.jenis='FKRTL';
