# Dokumentasi Lengkap & Materi Presentasi — SIMONEV BPJS Kesehatan (Cabang Makassar)

> **Tujuan Dokumen**: Panduan baca menyeluruh sekaligus bahan presentasi mengenai keseluruhan fitur/fungsi aplikasi **SIMONEV BPJS** versi terbaru (**PHP >= 8.1 MVC Kustom + Composer + PDO**) serta perbandingan detail (*sebelum vs sesudah*) terhadap proyek prosedural lama di `docs/simonev-bpjs-old/`.

---

## 1. Ringkasan Eksekutif (Bahan Pembuka Presentasi)

**SIMONEV BPJS** (*Sistem Informasi Monitoring dan Evaluasi BPJS Kesehatan — Cabang Makassar*) adalah aplikasi web internal terpadu yang menyatukan operasional **3 divisi utama** (**PKP**, **Kepesertaan**, dan **Yanfaskes**) serta **Administrasi Terpusat** ke dalam **satu pintu masuk (Single Login)**, **satu basis data (`simonev_bpjs`)**, dan **satu standar antarmuka BPJS Kesehatan**.

Proyek ini telah dimodernisasi secara menyeluruh dari aplikasi PHP prosedural gabungan (45 file PHP tanpa arsitektur dan tanpa pengujian otomatis) menjadi aplikasi **PHP >= 8.1 MVC Kustom berbasis Composer (PSR-4)** yang aman, teruji otomatis, mudah dipasang di **XAMPP / Laragon (Windows)**, dan berjalan **100% offline tanpa ketergantungan CDN internet**.

### Angka Kunci Transformasi (Lama vs Baru)

| Indikator | Proyek Lama (`simonev-bpjs-old`) | Proyek Baru (MVC v2) |
| :--- | :---: | :---: |
| **Gaya Arsitektur** | PHP Prosedural (campur SQL + HTML + JS) | **PHP >= 8.1 MVC Kustom + Composer (PSR-4)** |
| **Struktur Kode** | 45 file PHP lepas di root & subfolder | **144 file terstruktur** (23 Controller, 19 Model, 15 Service, 8 Middleware, 39 View) |
| **Driver Basis Data** | Campuran **PDO + `mysqli`** (ada kueri non-prepared) | **100% PDO Prepared Statement** (`EMULATE_PREPARES => false`), nol `mysqli` |
| **Skema Database** | 22 tabel (20 di `database.sql` + 2 dibuat *ad-hoc* saat runtime) | **23 tabel terversi** lewat 5 file migrasi + `CoreSeeder` + `DemoSeeder` + Rollback |
| **Keamanan (`CATATAN-PENGGABUNGAN.txt`)** | 7 celah keamanan terbuka (XSS, sesi tak gugur, CSV Injection, MIME palsu, file `.sql` publik, `mysqli`) | **100% celah ditutup** (`SEC-01` s.d. `SEC-07` + CSP & `.htaccess` 3 lapis) |
| **Tampilan & UI/UX** | 4 kerangka berbeda (Bootstrap 5.3.0, 5.3.3, Tailwind CDN, SVG manual) + `alert()`/`confirm()` + `<iframe>` | **1 Design System BPJS terpadu** (WCAG 2.1 AA, lokal offline, modal standar, halaman penuh) |
| **Ekspor Excel BAR** | Di browser (wajib internet CDN ExcelJS/FileSaver) | **Server-side via `PhpSpreadsheet`** (100% offline, rumus aktif) |
| **Pengujian Otomatis** | 0 pengujian otomatis | **24 file uji PHPUnit: 113 test, 3.993 assertions (100% lulus)** |
| **Utilitas CLI & Migrasi Data** | Impor manual phpMyAdmin + edit `config.php` | **CLI `bin/console`** (10 perintah: `preflight`, `migrate`, `rollback`, `db:seed`, `make:admin`, **ETL `db:migrate-legacy` & `db:verify-legacy`**) |

---

## 2. Arsitektur & Alur Kerja Sistem

```mermaid
flowchart LR
    U["Pengguna Browser"] --> P["public/index.php\n(Satu-satunya DocumentRoot)"]
    P --> MW["Middleware Keamanan\n(SecurityHeaders + CSRF + Auth +\nSessionValidator + Role/RBAC)"]
    MW --> R["Router (routes/web.php)"]
    R --> C["Controllers (23)\nAdmin | PKP | Kepesertaan | Yanfaskes"]
    C --> S["Services (15)\nLogika Bisnis, Transaksi, Excel,\nCSV, Upload, Backup, Mail"]
    S --> M["Models (19)\n100% PDO Prepared Statement"]
    M --> DB[("MySQL / MariaDB\n23 Tabel InnoDB utf8mb4")]
    C --> V["Views (39) + App Shell Terpadu\n(layouts/app.php, anti-XSS $e())"]
    S --> ST[("storage/ (di luar public/)\nuploads, logs, backups")]
```

---

## 3. Penjelasan Lengkap Keseluruhan Fitur & Fungsi Aplikasi

Aplikasi dibagi menjadi **4 area fungsional utama** dengan pembatasan hak akses berbasis peran (**RBAC**).

### 3.1 Modul Inti & Administrasi (Admin & Semua Pengguna)

| Fitur | Rute | Fungsi & Manfaat Operasional |
| :--- | :--- | :--- |
| **Setup Admin Pertama** | `/setup` atau `composer make:admin` | Membuat akun administrator pertama secara aman memakai `SETUP_KEY` di `.env` (min. 8 karakter) + *Preflight Check* prasyarat sistem. **Otomatis terkunci `403`** begitu 1 akun terbentuk — nol password default hardcoded. |
| **Login Tunggal & Proteksi Brute-Force** | `/login`, `POST /logout` | Pengguna cukup mengisi username & password; sistem otomatis mengarahkan ke dashboard sesuai divisi akun (`PKP`, `Kepesertaan`, `Yanfaskes`, `Admin`). Salah password **5 kali berturut-turut** mengunci akun selama **10 menit**. Logout wajib `POST` + token CSRF. |
| **Portal Admin** | `/portal` (`/admin/portal`) | Ringkasan statistik akun (Total, Aktif, Nonaktif), kartu informasi statistik akun aktif per divisi (tanpa akses masuk ke modul divisi lain), 6 riwayat login terbaru, dan panel akses cepat administrasi sistem (`/pengguna`, `/pengaturan`, `/backup`, `/akun`). |
| **Kelola Pengguna (RBAC)** | `/pengguna` (`/admin/pengguna`) | CRUD akun lintas divisi, generator password acak 12 karakter, filter divisi & pencarian live, kolom khusus Kepesertaan (`id_petugas` & `unit_kerja`), reset password (otomatis membuka kunci), toggle aktif/nonaktif (**langsung memutus sesi akun aktif di browser lain**), serta blokir hapus/nonaktif akun milik sendiri. |
| **Pengaturan Iuran & BAR** | `/pengaturan` (`/admin/pengaturan`) | Mengatur nilai dinamis **UMK**, **Batas Atas Upah**, **Tarif Iuran (%)**, **3 baris judul BAR**, **Kota Tanda Tangan**, **2 baris jabatan**, dan **Nama Pejabat BPJS**. Dilengkapi **pratinjau live** perhitungan iuran (contoh upah 3,5 jt, 7 jt, 15 jt) serta pratinjau kop/tanda tangan Excel BAR dan tombol *Kembalikan ke Bawaan*. |
| **Ganti Password Pribadi** | `/akun` | Tersedia bagi semua divisi terautentikasi untuk mengganti password sendiri dengan verifikasi password lama dan indikator kekuatan password (*strength meter*). |
| **Backup Database & Lampiran** *(Baru)* | `/admin/backup` (`/backup`) | Khusus `admin`. Mewajibkan **konfirmasi ulang password admin + CSRF**, lalu menghasilkan unduhan paket **ZIP** berisi dump SQL database dan seluruh lampiran di `storage/uploads/` secara aman (tidak pernah disimpan di `public/`, langsung di-stream dengan `Cache-Control: no-store`). |
| **Health Check** *(Baru)* | `/health` | Endpoint JSON ringan untuk memeriksa status aplikasi dan versi PHP aktif. |

---

### 3.2 Modul Divisi PKP — SiBlast (Penagihan & Telekolekting)

Digunakan oleh staf divisi **PKP** (dan **Admin**) untuk mengelola peserta menunggak, mengirim pesan penagihan massal, melacak pelunasan, dan memantau capaian telekolekting.

| Fitur | Rute | Fungsi & Manfaat Operasional |
| :--- | :--- | :--- |
| **Beranda & 3 Sub-Modul Blast** | `/pkp` (`?modul=siblast\|autodebit\|rehab`) | Memisahkan daftar peserta dan template pesan ke 3 layanan: **SiBlast-WE (Alihsegment)**, **SiBlast-AutoDebit**, dan **SiBlast-REHAB**. |
| **Impor Massal Excel & Tambah Manual** | `/pkp` + `/pkp/api/*` | Unggah `.xlsx`/`.xls` (hingga **10.000 baris/impor** dalam transaksi PDO atomik) dengan **deduplikasi otomatis SHA-256** (`import_key`) agar data peserta yang sama tidak ganda, tambah peserta manual via modal, unduh template `.xlsx`, serta ekspor rekap `.xlsx`. |
| **Editor Template Pesan Dinamis** | `/pkp` | Menyunting dan menyimpan teks pesan per sub-modul dengan placeholder otomatis `[nama peserta]`, `[nomor kartu]`, dan `[jumlah tagihan]` / `[tagihan]`, ditambah tombol reset ke bawaan. |
| **Kirim WA-Blast & Email (+ SMTP Opsional)** | `/pkp` | Memilih petugas pengirim (Telekolekting). Klik **WA** menormalisasi nomor (`08...` → `628...`) dan membuka `wa.me` berisi pesan terformat. Klik **Email** mendukung mode `mailto:` bawaan **atau pengiriman langsung dari server via SMTP (`PHPMailer`)** bila `MAIL_ENABLED=true` di `.env` (dilengkapi *rate limit*). Setiap kirim menandai status `Terkirim`, mencatat ke `message_log`, dan menambah capaian `m1` petugas pada periode aktif. |
| **Pelacakan Pembayaran & Menu LUNAS** | `/pkp/lunas` | Toggle `Belum Lunas` ↔ `Lunas` yang memperbarui 3 kartu metrik piutang secara instan. **Menu LUNAS** menampilkan seluruh peserta lunas **lintas 3 sub-modul** langsung dari database, lengkap dengan filter modul, total akumulasi rupiah (`DECIMAL(16,2)`), paginasi, dan tombol batalkan lunas. |
| **Rekap Alihsegmen PPU BU** | `/pkp/rekap-bu` | Tabel monitoring capaian per petugas (`pkp_rekap_bu`) berdasarkan **periode nyata `(Tahun, Bulan)`**: target harian, realisasi mingguan `M1–M5`, total & persentase capaian otomatis, serta iuran terkumpul. Mendukung *inline edit* dengan indikator tersimpan otomatis dan reset `M1–M5`. |
| **Rekap Alihsegmen PPU PN** | `/pkp/rekap-pn` | Tabel rekap cabang (`rekap_pn`) per **periode `(Tahun, Bulan)`**: penerimaan s/d bulan lalu, target data peserta, `M1–M5`, total otomatis, sisa data peserta, penerimaan bulan ini, dan akumulasi total. |

---

### 3.3 Modul Divisi Kepesertaan — Rekonsiliasi PDTT & Master Badan Usaha

Digunakan oleh staf divisi **Kepesertaan** (dan **Admin**) untuk mengelola master perusahaan peserta, mencocokkan data iuran BPJS terhadap upah riil perusahaan (PDTT), dan menerbitkan Berita Acara Rekonsiliasi (BAR).

| Fitur | Rute | Fungsi & Manfaat Operasional |
| :--- | :--- | :--- |
| **Dashboard Multi-Tahun** | `/kepesertaan` | Filter **Tahun**, kartu KPI **Total Badan Usaha (REKON)** dan **Akumulasi Selisih**, tabel perbandingan lintas tahun yang dapat diklik, pintasan modul, dan kartu **Identitas Petugas Kepesertaan** (`id_petugas` & `unit_kerja`). |
| **Master Data Badan Usaha & Sub Unit** | `/kepesertaan/badan-usaha` | CRUD perusahaan (`master_badan_usaha`) dengan validasi **NIB (13 digit)** dan **NPWP (15/16 digit)** serta pengelolaan hingga **50 Sub Unit** (`master_sub_unit`) dalam transaksi PDO atomik. Dilengkapi pencarian lintas kolom + sub unit, baris *expandable* sub unit, paginasi 25 baris, dan hapus aman (otomatis membersihkan sub unit lewat FK `ON DELETE CASCADE` tanpa menghapus riwayat BAR). |
| **Rekonsiliasi PDTT (VLOOKUP Multi-Bulan)** | `/kepesertaan/rekonsiliasi` | Unggah 2 file Excel (**File Master BPJS** dan **File Data BU** — mendukung format menyamping baru maupun format lama Gaji Pokok + Tunjangan). Otomatis mendeteksi header & bulan, mencocokkan berdasarkan **NIK lalu Nomor Kartu** (tidak pernah berdasar nama), menghitung batas upah dinamis mengikuti **Pengaturan Admin** (`clamp(Upah, UMK, Batas Atas)` × Tarif), menampilkan tab **Cocok** & **Gagal**, serta mengunduh **`Laporan_Detail_Pekerja.xlsx`** (3 sheet). |
| **Berita Acara Rekonsiliasi (BAR)** | `/kepesertaan/rekonsiliasi` | Hasil VLOOKUP tersimpan otomatis (*upsert* atomik tanpa duplikasi per `(nama_badan_usaha, bulan, tahun)`) ke `rekap_pdtt_bu` bertipe **`DECIMAL(16,2)`**. Tabel BAR merangkum total tahunan per perusahaan dengan modal **Lihat Bulan** (rincian Jan–Des) dan hapus baris bulan via modal konfirmasi + CSRF. |
| **Cetak Excel BAR Multi-Sheet** | `/kepesertaan/rekonsiliasi/cetak-excel` | Menghasilkan berkas **`Berita_Acara_Rekonsiliasi_{TAHUN}.xlsx`** langsung di server via **`PhpSpreadsheet`** (100% offline): 1 sheet per perusahaan (nama unik maks 31 karakter), format cetak *landscape fit-to-width*, **rumus Excel aktif** (`SUM`, selisih `J-D`/`J-H`), keterangan otomatis (*Rekon kurang/lebih/sesuai*), serta judul & blok tanda tangan dinamis dari Pengaturan Admin. |
| **Panduan & Unduh Template** | `/kepesertaan/panduan` | Panduan alur PDTT yang rumus contohnya otomatis mengikuti angka UMK/batas atas/tarif aktif, serta tautan unduh `Template_Master_BPJS.xlsx` dan `Template_Data_BU.xlsx`. |

---

### 3.4 Modul Divisi Yanfaskes — Rekredensialing FKTP, FKRTL & Penunjang

Digunakan oleh staf divisi **Yanfaskes** (dan **Admin**) untuk memantau kelengkapan berkas dan persyaratan rekredensialing seluruh fasilitas kesehatan per tahun.

| Fitur | Rute | Fungsi & Manfaat Operasional |
| :--- | :--- | :--- |
| **Pemilih Periode Tahun & Salin Tahun** | Topbar global + modal di daftar | Filter global **Tahun (`2020–2100`)** dan switcher cepat `FKTP \| FKRTL \| Penunjang`. Fitur **Salin dari Tahun Lain** menyalin daftar master faskes ke tahun baru dengan status awal `BELUM` tanpa menimpa kode yang sudah ada. |
| **Dashboard Analitik & Rekapitulasi** | `/yanfaskes`, `/yanfaskes/rekap` | Filter Kab/Kota (+ jenis Penunjang), kartu KPI, progress bar 4 status kelengkapan otomatis (**Belum Dicek**, **Sedang dalam Proses**, **Belum Lengkap**, **Lengkap**), grafik **Chart.js lokal** (Donut & Stacked Bar), daftar faskes prioritas tindak lanjut, top 10 butir paling sering tidak ada, tabel beban kerja PIC, rekap tabular, dan dukungan cetak (`@media print`). |
| **Daftar, Form & Detail FKTP** | `/yanfaskes/daftar?jenis=FKTP`, `/yanfaskes/faskes/{id}/detail` | Pencarian, filter multi-kriteria, paginasi 25 baris, tambah/ubah identitas (validasi unik `(kode, tahun)`), dan halaman penuh **Detail FKTP** berisi **5 kelompok accordion** (`DOKUMEN`, `USG`, `ALAT`, `OBAT`, `KOMITMEN`) yang menghormati status `wajib` tiap butir serta kotak unggah berkas di setiap butir dokumen. |
| **Daftar & Checklist FKRTL + Profil Tim** | `/yanfaskes/daftar?jenis=FKRTL`, `/yanfaskes/faskes/{id}/checklist` | Ringkasan skor kepatuhan, capaian per bagian (**A. Persyaratan Utama**, **B. Hemodialisa**, **C. Cathlab**, **D. Kemoterapi**, **E. Radioterapi**), Top 10 kekurangan, serta halaman penuh **Checklist FKRTL (114 baris)** dengan checkbox aktivasi layanan tambahan B–E, profil tim (`rk_fkrtl_profil`), dan unggah berkas per butir. |
| **Faskes Penunjang (Apotek, Lab, Optik)** | `/yanfaskes/penunjang`, `/yanfaskes/penunjang/{id}` | Pengelolaan 3 sub-jenis: **Apotek** (9 butir + self assessment & tanggal/status rekredensialing), **Lab** (6 butir + alamat/kecamatan/kelurahan), dan **Optik** (9 butir), lengkap dengan filter, paginasi, salin tahun, checklist detail penuh, dan lampiran berkas. |
| **Manajemen Berkas Lampiran Aman** | `/yanfaskes/berkas/*`, `/yanfaskes/penunjang/berkas/*` | Batas ukuran seragam **15 MB**, validasi ganda ekstensi + MIME nyata (`finfo_file()`), nama file acak (`random_bytes`), disimpan di luar `public/` (`storage/uploads/`), disajikan lewat controller terautentikasi dengan header `X-Content-Type-Options: nosniff`, pratinjau inline untuk PDF/gambar, audit pengunggah (`diunggah_oleh`/`uploaded_by`), dan pembersihan file fisik otomatis saat faskes/berkas dihapus. |
| **Import CSV & Pusat Export CSV/ZIP** | `/yanfaskes/import`, `/yanfaskes/export` | **Import CSV**: deteksi otomatis delimiter `;`/`,`, bersihkan BOM, bedakan FKTP vs FKRTL otomatis, normalisasi variasi penulisan *"Ada/Tidak Ada"*, transaksi PDO atomik, dan laporan impor detail. **Pusat Export**: filter Kab/Kota untuk unduh CSV UTF-8 BOM (FKTP 105 kolom, FKRTL, Apotek, Lab, Optik, Penunjang Gabungan) atau **Paket Lengkap (.zip)** dengan proteksi anti **CSV Formula Injection**. |
| **Pengelola Master Butir & Toggle Wajib** *(Baru)* | `/yanfaskes/master-item` | Mengelola daftar master butir pemeriksaan FKTP (`rk_item`), mengubah status **Wajib / Opsional** (`wajib = 1/0`), serta menyunting label tampilan tanpa merusak urutan 105 kolom CSV. Perubahan langsung memengaruhi perhitungan skor kelengkapan. |

---

### 3.5 Matriks Hak Akses (RBAC)

| Fitur / Modul | Tamu | `admin` | `pkp` | `kepesertaan` | `yanfaskes` |
| :--- | :---: | :---: | :---: | :---: | :---: |
| Setup Awal (`/setup` saat user = 0) | Publik* | 403 | 403 | 403 | 403 |
| Login & Logout (`POST` + CSRF) | Publik | Penuh | Penuh | Penuh | Penuh |
| Ganti Password Pribadi (`/akun`) | Login | Pribadi | Pribadi | Pribadi | Pribadi |
| Portal Admin, Pengguna, Pengaturan, Backup | Login | **Penuh** | 403 | 403 | 403 |
| Modul PKP (`/pkp` & API) | Login / 401 | **Penuh** | **Penuh** | 403 | 403 |
| Modul Kepesertaan (`/kepesertaan`) | Login | **Penuh** | 403 | **Penuh** | 403 |
| Modul Yanfaskes (`/yanfaskes` & Berkas) | Login / 401 | **Penuh** | 403 | 403 | **Penuh** |

---

## 4. Perbandingan Detail: Proyek Lama vs Proyek Baru

Perbandingan berikut disusun langsung dari audit kode proyek lama di `docs/simonev-bpjs-old/simonev-bpjs/` terhadap implementasi terbaru saat ini.

### 4.1 Apa yang DIUBAH (Refaktor, Standarisasi & Perbaikan)

| Area | Kondisi Proyek Lama (`simonev-bpjs-old`) | Kondisi Proyek Baru (MVC v2) | Dampak / Manfaat |
| :--- | :--- | :--- | :--- |
| **Arsitektur & Autoloading** | 45 file PHP prosedural dengan `require_once` manual; SQL, validasi, dan HTML bercampur dalam satu file (mis. `pkp/index.php` 1.127 baris). | **PHP >= 8.1 MVC Kustom** (`declare(strict_types=1)`) + **Composer PSR-4**: pemisahan tegas `Core`, `Middleware`, `Controllers`, `Services`, `Models`, `Views`, `routes/web.php`, `config/`. | Kode rapi, mudah dirawat, mudah dipelajari programmer pemula tanpa framework berat. |
| **Koneksi Database** | Terbelah: inti/PKP/Yanfaskes memakai PDO, sedangkan Kepesertaan membuka koneksi kedua dengan **`mysqli`** dan kueri non-prepared (`mysqli_real_escape_string` / interpolasi `$id_bu`). | **100% PDO Prepared Statement** (`ATTR_EMULATE_PREPARES => false`) + `Database::transaction()` untuk mutasi multi-tabel. | Menutup penuh risiko SQL Injection (`SEC-06`) dan konsisten di seluruh modul. |
| **Manajemen Skema DB** | Tabel & kolom diubah *ad-hoc* saat halaman dibuka (`CREATE TABLE`/`ALTER TABLE`/`SHOW COLUMNS` di `pengguna.php`, `koneksi.php`, `master_badan_usaha.php`, `config.php`, `penunjang_lib.php`); tabel `rk_fkrtl_profil` & `master_sub_unit` hilang dari `database.sql`; `migrasi_wajib.sql` terpisah. | Seluruh **23 tabel** didefinisikan deterministik dalam **5 file migrasi terversi** (`database/migrations/`) dengan pelacak `schema_migrations`, advisory lock `GET_LOCK`, dan `up()`/`down()`. | Instalasi baru tidak pernah error tabel hilang; perubahan skema terdokumentasi & bisa di-rollback. |
| **Presisi Data Finansial** | `rekap_pdtt_bu` memakai tipe **`DOUBLE`** (rawan galat pembulatan biner) tanpa `UNIQUE KEY` periode dan tanpa FK ke `master_badan_usaha`. | Dikonversi ke **`DECIMAL(16,2)`**, ditambah `UNIQUE KEY (nama_badan_usaha, bulan, tahun)` dan FK opsional `id_bu` (`ON DELETE SET NULL`). | Perhitungan rupiah PDTT presisi 2 desimal dan bebas duplikasi BAR bulanan. |
| **Periode Rekap PKP** | Dropdown Bulan/Tahun di Rekap PPU BU & PPU PN hanya mengganti teks judul HTML; data di `officers` & `rekap_pn` saling menimpa. | `officers` menjadi master petugas, ditambah tabel **`pkp_rekap_bu`** `(officer_id, tahun, bulan)` dan kolom `(tahun, bulan)` di `rekap_pn`. | Histori rekap telekolekting tersimpan nyata per bulan dan tahun. |
| **Cakupan Menu LUNAS PKP** | Hanya memfilter memori klien (`dataStore`) dari sub-modul yang terakhir dibuka. | Mengambil data langsung dari API server lintas **3 sub-modul** (`siblast`, `autodebit`, `rehab`) dengan filter modul & total akurat. | Petugas PKP melihat seluruh pelunasan lintas layanan dalam satu layar. |
| **Keamanan XSS (`SEC-01`)** | `renderLunasTable()`, `renderRekapBuTable()`, `populateOfficerDropdown()` menyisipkan data mentah ke `innerHTML` tanpa escape; plus bug regex parsing angka tagihan Excel. | 100% view PHP memakai `$e()`, JS memakai DOM API (`document.createElement` + `textContent`), dan regex parsing nominal Excel diperbaiki. | Celah XSS tertutup penuh dan nominal tagihan format Indonesia (`1.500.000`) terbaca akurat. |
| **Keamanan Sesi (`SEC-02`)** | Akun yang dinonaktifkan/dihapus oleh admin tetap bisa memakai aplikasi sampai sesi habis. | `SessionValidatorMiddleware` memvalidasi ulang status `aktif = 1` di DB pada **setiap request** (web & JSON). | Akses akun nonaktif/dihapus langsung gugur seketika (`302 /login` atau `401 JSON`). |
| **Keamanan Unggahan (`SEC-04`)** | Cek ekstensi saja (file `.php` disamarkan `.jpg` bisa lolos), batas ukuran beda (15 MB vs 10 MB), `berkas.php` tanpa `nosniff`, `.htaccess` penunjang tidak `Require all denied`, dan **bug `uploaded_by` selalu `NULL`** (`$_SESSION['user']['id']`). | `UploadService` memvalidasi ekstensi **+ MIME nyata `finfo_file()`**, batas seragam **15 MB**, simpan di `storage/uploads/` (di luar `public/`), header wajib `nosniff`, dan `uploaded_by` diambil dari `$_SESSION['user_id']`. | Bebas unggahan file palsu/berbahaya, berkas tidak bisa diakses langsung lewat URL, dan jejak pengunggah selalu tercatat. |
| **Keamanan CSV (`SEC-03`)** | Ekspor CSV Yanfaskes menulis nilai langsung ke `fputcsv()` sehingga rawan *CSV Formula Injection* (`=`, `+`, `-`, `@`). | Seluruh sel ekspor CSV & isi ZIP melewati `CsvSecurityService::sanitizeCell()` (mengawali `'`). | File CSV/ZIP aman dibuka di Microsoft Excel tanpa risiko eksekusi rumus berbahaya. |
| **Keamanan Konfigurasi (`SEC-05`)** | Kredensial `root` kosong di `config.php`; file `database.sql`, `README.txt`, `*.csv` dapat diunduh lewat browser; belum ada `.htaccess` utama & header keamanan. | Seluruh konfigurasi di `.env` (diabaikan Git), `public/` sebagai satu-satunya DocumentRoot, **`.htaccess` 3 lapis** (root, `public/`, `storage/`), serta header **CSP, `X-Frame-Options`, `nosniff`, `Referrer-Policy`**. | Tidak ada kebocoran kredensial, skema SQL, maupun file sensitif ke publik. |
| **UI/UX & Navigasi** | 4 library CSS berbeda (Bootstrap 5.3.0/5.3.3, Tailwind Play CDN, SVG manual), PKP tanpa sidebar, posisi profil beda-beda, banyak `alert()`/`confirm()`, modal `<iframe>` bertumpuk di Yanfaskes, kontras badge `PROSES` `#FFC107` teks putih hanya `1.63:1` (gagal WCAG). | **1 Design System BPJS terpadu** (`public/assets/css/app.css`, `.smv-*`), App Shell seragam di semua modul, kontras **WCAG 2.1 AA (>= 4.5:1)**, modal `#smvConfirmModal` & `SMV.toast`, halaman penuh tanpa `<iframe>`, dan aset lokal 100% offline. | Tampilan modern, seragam, aksesibel, responsif desktop–mobile, dan tetap jalan tanpa internet. |
| **Ekspor Excel BAR** | `cetak_excel_pdtt.php` merender HTML + memanggil CDN ExcelJS & FileSaver di browser. | `PdttExcelService` membangun file `.xlsx` langsung di server memakai **`phpoffice/phpspreadsheet`**. | Tetap bekerja 100% di jaringan intranet offline dengan hasil Excel resmi yang konsisten. |
| **Standarisasi Penunjang** | Status berkas memakai string kosong `''` vs `'TIDAK_LENGKAP'`, timestamp campuran `DATETIME`/`TIMESTAMP`. | Status diseragamkan menjadi `'BELUM'`, `'LENGKAP'`, `'TIDAK_LENGKAP'` (dan `NULL` untuk nilai item belum diisi) dengan `TIMESTAMP` konsisten. | Kueri dan laporan konsisten di seluruh tabel Yanfaskes. |

---

### 4.2 Apa yang DIKURANGI / DIHAPUS (Pembersihan Teknis)

> **Catatan Penting untuk Presentasi**: **Nol (0) fitur operasional pengguna yang dihilangkan.** Seluruh fungsionalitas kerja harian Admin, PKP, Kepesertaan, dan Yanfaskes dipertahankan 100%. Yang dihapus hanyalah **utang teknis, celah keamanan, kode mati, dan ketergantungan rapuh**:

1. **Penghapusan Driver `mysqli` & Kueri Non-Prepared**: File `kepesertaan/koneksi.php` dihapus sepenuhnya dan digantikan oleh lapisan tunggal PDO (`App\Core\Database`).
2. **Penghapusan 45 File PHP Prosedural di Web Root**: Seluruh skrip prosedural lama (`login.php`, `portal.php`, `pkp/index.php`, `kepesertaan/*.php`, `yanfaskes/*.php`, dll.) digantikan arsitektur MVC di `app/` & `public/` (arsip kode lama tetap aman pada git tag `legacy-baseline` dan referensi SQL di `database/legacy/`).
3. **Penghapusan DDL *Runtime* di Halaman Web**: Tidak ada lagi `CREATE TABLE`, `ALTER TABLE`, atau `SHOW COLUMNS` yang dieksekusi di dalam halaman operasional.
4. **Penghapusan Ketergantungan CDN Eksternal**: Tidak lagi memanggil Tailwind Play CDN, Bootstrap CDN, Font Awesome CDN, SheetJS CDN, ExcelJS CDN, FileSaver CDN, atau Chart.js CDN dari internet.
5. **Penghapusan `config.php` Hardcoded & Paparan File Sensitif**: File `config.php` diganti `.env` + `config/*.php`, dan akses langsung ke `.sql`, `.md`, `.txt`, `.csv`, serta folder internal diblokir.
6. **Penghapusan Tabel `rk_penunjang_seed` & Data Riil Tertanam di Kode**: Data nama petugas PKP riil (`database.sql`), daftar puluhan apotek/lab/optik nyata (`penunjang_lib.php`), dan nama pejabat riil hardcoded (`inc/pengaturan.php`) dipisahkan dari skema inti agar repositori & demo kampus bersih dari data sensitif nyata.
7. **Penghapusan Kode Mati & Duplikat Aset**: Elemen mati `#authScreen`/`handleLogin()` di PKP, duplikat `kepesertaan/logout.php` & `kepesertaan/layout.php`, duplikat logo di `pkp/`, serta tautan yatim `backup.php` (kini menjadi fitur nyata di `/admin/backup`).
8. **Penghapusan `window.alert()`, `window.confirm()`, dan Modal `<iframe>` Bertumpuk**: Digantikan oleh komponen UI standar (`#smvConfirmModal`, `SMV.toast`, dan halaman detail penuh).

---

### 4.3 Apa yang DITAMBAHKAN (Fitur & Kemampuan Baru)

1. **Sistem Auto Migrasi, Seeder Terpisah & Rollback (`bin/console` + Composer Scripts)**:
   - 10 perintah CLI siap pakai: `preflight`, `migrate`, `migrate:status`, `migrate:rollback [--steps=N]`, `migrate:reset`, `migrate:fresh`, `db:seed` (`CoreSeeder` vs `--demo` `DemoSeeder`), `make:admin`, `db:migrate-legacy`, dan `db:verify-legacy`.
   - Dilengkapi *advisory lock* (`GET_LOCK`), validasi checksum SHA-256, auto-backup pra-rollback, proteksi produksi (`APP_ENV=production`), dan `AUTO_MIGRATE=true` khusus lokal.
2. **Fitur Preflight Check & Setup Ramah Pemula (<= 5 Langkah)**:
   - Memeriksa versi PHP, ekstensi (`pdo_mysql`, `mbstring`, `fileinfo`, `zip`, `gd`, `xml`), izin tulis `storage/`, `.env`, dan koneksi DB dengan pesan Bahasa Indonesia yang jelas.
3. **Skrip ETL Migrasi Data Lama *Side-by-Side* (`database/etl/`)**:
   - Memindahkan data dari database lama `simonev_bpjs` ke skema v2 (`simonev_bpjs_v2`) **tanpa mengubah DB lama** (`RTO < 5 menit`, `RPO = 0`), mendukung mode `--dry-run`, konversi `DOUBLE → DECIMAL(16,2)`, deduplikasi BAR, pembersihan *orphan*, serta perintah audit `db:verify-legacy` (*Row Count Parity*, paritas nominal, dan cek keberadaan file fisik di `storage/uploads/`).
4. **Fitur Backup Database & Lampiran via Web (`/admin/backup`)**:
   - Menjawab celah #1 `CATATAN-PENGGABUNGAN.txt`: Admin dapat mengunduh paket ZIP (SQL dump + seluruh unggahan) langsung dari aplikasi dengan verifikasi ulang password & CSRF.
5. **Pengiriman Email Otomatis PKP via SMTP (`PkpMailService` + `PHPMailer`)**:
   - Menjawab celah #2 `CATATAN-PENGGABUNGAN.txt`: Mendukung pengiriman email pengingat langsung via SMTP terkonfigurasi `.env` (`MAIL_ENABLED=true`) dengan *rate limit* per menit, sambil tetap menjaga fallback `mailto:` saat mode lokal tanpa SMTP.
6. **Antarmuka Pengelola Master Butir FKTP & Toggle `wajib` (`/yanfaskes/master-item`)**:
   - Menjawab celah #3 `CATATAN-PENGGABUNGAN.txt`: Pengelola dapat mengatur butir mana yang wajib atau opsional langsung dari antarmuka web tanpa menjalankan file SQL terpisah.
7. **Lapisan Keamanan & Observabilitas Modern**:
   - `SessionValidatorMiddleware`, `SecurityHeadersMiddleware` (termasuk **Content-Security-Policy**), `UploadService` (`finfo_file()`), `CsvSecurityService`, `.htaccess` 3 lapis, dan rotasi log harian via **Monolog** (`storage/logs/app-YYYY-MM-DD.log`).
8. **Suite Pengujian Otomatis PHPUnit Lengkap**:
   - **24 file uji** mencakup **113 test dan 3.993 assertions** (Core MVC, Migrasi/Seeder/Rollback, Auth & Security Middleware, Admin & Backup, PKP Backend/Frontend/Mail, Kepesertaan BU/PDTT/Excel BAR, Yanfaskes Kelengkapan/Upload/FKTP/FKRTL/Penunjang/Import-Export/MasterItem, ETL Legacy, serta Audit Keamanan `SEC-01` s.d. `SEC-07`), berjalan pada database terpisah `simonev_bpjs_test` dengan `failOnWarning=true` dan `failOnDeprecation=true`.
9. **Dokumentasi Rekayasa Perangkat Lunak Lengkap**:
   - `PRD.md`, `DATABASE-SCHEME.md`, `ARCHITECTURE.md`, `DESIGN.md`, `README.md`, `AGENTS.md`, serta dokumen presentasi ini.

---

## 5. Panduan Struktur Slide & Alur Presentasi (10–15 Menit)

Gunakan susunan 8 slide berikut agar presentasi Anda mengalir logis, meyakinkan, dan mudah dipahami penguji/pembimbing maupun staf BPJS:

| Slide | Judul Slide | Poin Utama yang Disampaikan |
| :---: | :--- | :--- |
| **1** | **Judul & Latar Belakang** | SIMONEV BPJS Cabang Makassar menyatukan 3 divisi (PKP, Kepesertaan, Yanfaskes) + Admin. Sebelumnya berupa gabungan 3 proyek prosedural yang sulit dirawat, rentan keamanan, dan beda-beda tampilan. |
| **2** | **Audit Masalah Sistem Lama** | Tunjukkan 4 akar masalah nyata dari `simonev-bpjs-old`: (1) kode prosedural + `mysqli`, (2) skema DB *ad-hoc* & tabel hilang, (3) 7 celah keamanan di `CATATAN-PENGGABUNGAN.txt`, (4) 4 gaya UI & ketergantungan CDN internet. |
| **3** | **Solusi Arsitektur Baru** | PHP >= 8.1 **MVC Kustom + Composer (PSR-4)** tanpa framework berat (ramah pemula/penerus), 100% PDO, isolasi `public/` & `storage/`, serta 100% berjalan offline di XAMPP/Laragon. |
| **4** | **Fitur Utama 4 Area** | Paparkan ringkas 4 area: (1) Admin/Auth/Pengaturan/Backup, (2) PKP SiBlast + Rekap Berperiode + Menu LUNAS, (3) Kepesertaan Master BU/Sub Unit + VLOOKUP PDTT + Excel BAR, (4) Yanfaskes FKTP/FKRTL/Penunjang + Upload Aman + CSV/ZIP + Master Butir. |
| **5** | **Perbandingan: Diubah, Dikurangi, Ditambah** | Tekankan **0 fitur bisnis hilang**. Yang **diubah**: MVC, PDO, `DECIMAL(16,2)`, WCAG AA, `PhpSpreadsheet`. Yang **dikurangi**: `mysqli`, DDL runtime, CDN wajib, kode mati, data riil hardcoded. Yang **ditambah**: Auto Migrasi/Seeder/Rollback, ETL *side-by-side*, Backup Web, Email SMTP PKP, Master Item `wajib`, 113 PHPUnit test. |
| **6** | **Peningkatan Keamanan (`SEC-01` s.d. `SEC-07`)** | Tunjukkan bagaimana 100% temuan lama ditutup: Anti-XSS (`$e()` + `textContent`), cabut sesi real-time, anti CSV Formula Injection, validasi MIME `finfo_file()` + `nosniff`, `.htaccess` 3 lapis + CSP, 100% PDO, dan CSRF + lockout 5x/10 menit. |
| **7** | **Demo Langsung (5 Menit)** | Ikuti urutan skenario demo di bawah ini. |
| **8** | **Hasil Pengujian & Kemudahan Serah Terima** | Tunjukkan hasil `composer test` (**113 tests, 3.993 assertions — 100% lulus**), instalasi 5 langkah (`composer setup` → `composer serve`), dan kesiapan migrasi data lama via `db:migrate-legacy`. |

### Skenario Demo Langsung (5 Menit, Tanpa Error)
1. **Terminal (30 detik)**: Jalankan `composer preflight` dan `composer db:status` untuk menunjukkan kesiapan sistem & 5 file migrasi (23 tabel) yang terversi rapi.
2. **Admin & Keamanan (1 menit)**: Login di `/login` sebagai Admin → tunjukkan Portal Admin (`/portal`), Pengaturan Iuran & pratinjau live (`/pengaturan`), dan fitur baru Backup ZIP (`/admin/backup`).
3. **PKP (1 menit)**: Buka `/pkp` → tunjukkan 3 modul SiBlast, Menu LUNAS lintas modul (`/pkp/lunas`), dan Rekap PPU BU berperiode Bulan/Tahun (`/pkp/rekap-bu`).
4. **Kepesertaan (1 menit)**: Buka `/kepesertaan/badan-usaha` (baris *expandable* Sub Unit) → `/kepesertaan/rekonsiliasi` (VLOOKUP & tombol **Cetak ke Excel** `PhpSpreadsheet` offline).
5. **Yanfaskes (1,5 menit)**: Buka `/yanfaskes` (Dashboard grafik lokal) → `/yanfaskes/daftar?jenis=FKTP` (tombol `+ Tambah FKTP` & `Salin dari Tahun Lain`) → buka Detail FKTP / Checklist FKRTL → tunjukkan `/yanfaskes/master-item` (toggle `wajib`) dan Pusat Export CSV/ZIP (`/yanfaskes/export?pilih=1`).

### Antisipasi Pertanyaan Penguji / Pembimbing

- **T: Mengapa memakai PHP MVC Kustom dan bukan Laravel?**
  - **J**: Karena konteks aplikasi adalah sistem internal cabang yang akan diteruskan oleh mahasiswa magang atau programmer pemula di XAMPP/Laragon Windows. MVC kustom dengan Composer PSR-4 memisahkan tanggung jawab (`Router → Middleware → Controller → Service → Model → View`) secara transparan dan ringan tanpa kompleksitas *framework* besar, sehingga mudah dipelajari dan dipelihara.
- **T: Bagaimana nasib data yang sudah berjalan di database lama `simonev_bpjs`?**
  - **J**: Tersedia perintah CLI `php bin/console db:migrate-legacy` (*side-by-side*) yang menyalin dan mentransformasi data ke database target tanpa menyentuh database lama, lengkap dengan `--dry-run` dan audit `db:verify-legacy` (*Row Count Parity*, total nominal, dan cek file fisik). Jika terjadi kendala saat cutover, sistem dapat kembali ke DB lama dalam < 5 menit tanpa kehilangan data.
- **T: Apakah aplikasi tetap jalan jika kantor BPJS tidak ada akses internet?**
  - **J**: Ya, 100% offline. Seluruh aset frontend (Bootstrap 5.3.3, Font Awesome 6, Chart.js, SheetJS) disimpan lokal di `public/assets/vendor/`, dan pembuatan Excel BAR diproses langsung di server dengan `PhpSpreadsheet`.
- **T: Bagaimana membuktikan seluruh celah keamanan proyek lama benar-benar sudah ditutup?**
  - **J**: Selain pengujian manual, seluruh kontrol keamanan `SEC-01` s.d. `SEC-07` telah diotomatisasi dalam suite pengujian PHPUnit (`tests/SecurityAndComplianceAuditTest.php` dan test per modul) dengan total **113 test dan 3.993 assertions** yang seluruhnya lulus.
