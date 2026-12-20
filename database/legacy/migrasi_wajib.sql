-- Fitur Status Kelengkapan: menambah kolom "wajib" pada rk_item (khusus database yang sudah terlanjur dibuat).
-- Jalankan di phpMyAdmin: pilih database simonev_bpjs -> tab SQL -> Go. Cukup sekali (kalau muncul "Duplicate column", artinya sudah ada).
-- Tanpa kolom ini fitur tetap jalan: semua butir dokumen, alat, obat, dan komitmen dianggap wajib.
ALTER TABLE rk_item ADD COLUMN wajib TINYINT(1) NOT NULL DEFAULT 1;

-- Contoh: butir yang TIDAK wajib dikeluarkan dari perhitungan (ubah sesuai kebutuhan, jalankan hanya bila perlu):
-- UPDATE rk_item SET wajib=0 WHERE nama LIKE '%Propranolol%';
