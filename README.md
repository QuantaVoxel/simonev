SIMONEV BPJS - SISTEM GABUNGAN (PKP + Kepesertaan + Yanfaskes)
Satu database, satu login, menu sesuai divisi.

STRUKTUR
  login.php        Halaman masuk tunggal: pilih divisi, isi username dan password
  portal.php       Beranda admin (pintu ke semua modul)
  pengguna.php     Kelola akun (khusus admin)      akun.php   Ganti password sendiri
  pengaturan.php   Pengaturan (khusus admin): UMK, batas atas upah, tarif iuran, judul & penandatangan Excel BAR
  inc/pengaturan.php  Pembaca/penyimpan pengaturan (tabel `pengaturan`; nilai bawaan ada di file ini)
  setup.php        Membuat admin pertama (sekali saja)
  config.php       Pengaturan database (satu-satunya yang perlu diubah)
  pkp/             SiBlast: pesan dan penagihan peserta (WA-Blast)
  kepesertaan/     Rekonsiliasi PDTT, master badan usaha, cetak Excel
  yanfaskes/       Rekredensialing FKTP/FKRTL, checklist, import/export CSV
  database.sql     Semua tabel (aman diimpor ulang)
  database/        Data contoh (dummy) untuk demo

HAK AKSES
  admin         semua modul + kelola pengguna
  pkp           hanya pkp/
  kepesertaan   hanya kepesertaan/
  yanfaskes     hanya yanfaskes/
  Akun divisi lain yang membuka alamat modul ini ditolak (403). Admin masuk lewat pilihan "Admin".

CARA MEMASANG (XAMPP)
 1. Ekstrak folder simonev-bpjs ke C:\xampp\htdocs\  (hasil: C:\xampp\htdocs\simonev-bpjs\login.php)
 2. XAMPP Control Panel: jalankan Apache dan MySQL.
 3. http://localhost/phpmyadmin -> Import -> pilih database.sql -> Go.
 4. Buka config.php: cek DB_USER / DB_PASS; isi SETUP_KEY dengan kode rahasia (min. 8 karakter).
 5. Buka http://localhost/simonev-bpjs/setup.php -> buat admin -> KOSONGKAN lagi SETUP_KEY di config.php.
 6. Masuk di http://localhost/simonev-bpjs/ dengan pilihan "Admin", lalu menu Pengguna -> buat satu akun per divisi.
 7. (Opsional, untuk demo) Import database/data_contoh_fkrtl.sql di phpMyAdmin pada database simonev_bpjs,
    lalu Yanfaskes -> Import -> contoh_data_dummy.csv.
 Tidak ada akun bawaan. Semua akun dibuat sendiri, jadi tidak ada password default yang bisa ditebak.

YANG BERUBAH DARI TIGA PROJECT ASLI
 - Login: tiga sistem login diganti satu tabel users (password di-hash, kunci akun 10 menit setelah 5 kali salah).
 - Database: simonev_siblast, db_kepesertaan, dan monitor/db_simontor menjadi satu database simonev_bpjs.
 - Kepesertaan: login lama (password teks biasa, kueri rentan injeksi) dihapus; hapus data badan usaha
   kini lewat POST + token CSRF (dulu lewat tautan GET); semua formulir POST diperiksa token CSRF.
 - Yanfaskes: file *_lama.php, login mandiri, dan SQL login dibuang (digantikan login bersama).
 - PKP: login di api.php dibuang; endpoint hanya melayani divisi PKP dan admin.

CATATAN
 - Kueri lain di modul Kepesertaan masih memakai mysqli + real_escape_string/intval (aman untuk penggunaan biasa,
   tetapi belum prepared statement). Modul PKP dan Yanfaskes sudah memakai prepared statement.
 - database.sql mengisi tabel officers (nama PIC dan angka iuran) dari project SiBlast asli. Ganti dengan data dummy
   bila dipakai untuk laporan kampus.
 - Pakai HTTPS di hosting. Jangan unggah data peserta/faskes asli ke laptop atau hosting pribadi tanpa izin pembimbing.

  Lihat CATATAN-PENGGABUNGAN.txt untuk riwayat penggabungan versi (3) ke versi _1.
