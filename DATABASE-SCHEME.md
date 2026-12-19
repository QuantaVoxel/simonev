# Rancangan Skema Database, Auto Migrasi, Seeder & Rollback — SIMONEV BPJS

| Atribut | Keterangan |
| --- | --- |
| **Nama Dokumen** | `DATABASE-SCHEME.md` |
| **Proyek** | **SIMONEV BPJS** (*Sistem Informasi Monitoring dan Evaluasi BPJS Kesehatan — Cabang Makassar*) |
| **Target Engine & Versi** | MySQL `8.0+` / MariaDB `10.4+` (kompatibel **XAMPP** & **Laragon** Windows), `InnoDB`, `utf8mb4_unicode_ci` |
| **Target Runtime PHP** | **PHP >= 8.1** (100% **PDO** + *prepared statement*, tanpa `mysqli`) |
| **Dokumen Acuan** | [`PRD.md`](PRD.md) (Bagian 1.2, 3.1–3.5, 4.2, `AC-NFR-02`, dan Bagian 6.2) |
| **Status Dokumen** | Final — Acuan Implementasi Database untuk `ARCHITECTURE.md` & Fase Pengembangan v1 |

---

## 1. Audit Skema Database `simonev_bpjs` Saat Ini (*As-Is*)

Audit ini dilakukan secara langsung terhadap [`database.sql`](database.sql), seluruh berkas di folder [`database/`](database/) (`migrasi_wajib.sql`, `data_contoh_fkrtl.sql`, `contoh_data_dummy.csv`), serta seluruh kueri SQL dan DDL *runtime* pada [`inc/`](inc/), [`pengguna.php`](pengguna.php), [`pengaturan.php`](pengaturan.php), [`setup.php`](setup.php), [`login.php`](login.php), [`portal.php`](portal.php), [`akun.php`](akun.php), [`pkp/`](pkp/), [`kepesertaan/`](kepesertaan/), dan [`yanfaskes/`](yanfaskes/).

### 1.1 Inventaris Seluruh Tabel Eksisting (22 Tabel)

Secara keseluruhan terdapat **22 tabel** yang dipakai oleh aplikasi berjalan: **20 tabel** didefinisikan di `database.sql` dan **2 tabel** berada di luar `database.sql` (dibuat secara *runtime* atau hanya ada di berkas contoh FKRTL).

| No | Nama Tabel | Modul | Sumber Definisi | Kolom Kunci & Tipe Utama | Relasi / Indeks Eksisting |
| :---: | --- | --- | --- | --- | --- |
| 1 | `users` | Inti / Auth | `database.sql`, `pengguna.php` | `id` (`INT UNSIGNED PK`), `username` (`VARCHAR(40) UQ`), `nama` (`VARCHAR(100)`), `id_petugas` (`VARCHAR(30) NULL` — *runtime*), `unit_kerja` (`VARCHAR(100) NULL` — *runtime*), `password_hash` (`VARCHAR(255)`), `divisi` (`ENUM('admin','pkp','kepesertaan','yanfaskes')`), `aktif` (`TINYINT(1)`), `gagal` (`INT`), `terkunci_sampai` (`DATETIME NULL`), `login_terakhir` (`DATETIME NULL`), `created_at` (`TIMESTAMP`) | PK `id`, UQ `username`. Tidak mencantumkan `CHARSET=utf8mb4` eksplisit pada tabel. |
| 2 | `pengaturan` | Inti / Admin | `database.sql`, `inc/pengaturan.php` | `kunci` (`VARCHAR(60) PK`), `nilai` (`TEXT`), `diubah_oleh` (`VARCHAR(100) NULL`), `diubah_pada` (`TIMESTAMP`) | PK `kunci`. Dipakai campur antara konfigurasi bisnis dan bendera migrasi `rk_tahun_migrated_2026`. |
| 3 | `participants` | PKP | `database.sql` | `id` (`BIGINT UNSIGNED PK`), `module_key` (`ENUM('siblast','autodebit','rehab')`), `import_key` (`CHAR(64)`), `nama_bu` (`VARCHAR(190)`), `noka` (`VARCHAR(50)`), `nama_peserta` (`VARCHAR(190)`), `kode_va` (`VARCHAR(80)`), `nohp` (`VARCHAR(40)`), `email` (`VARCHAR(190)`), `nilai_tagihan` (`DECIMAL(16,2)`), `status_pesan` (`ENUM`), `status_pembayaran` (`ENUM`), `created_at`, `updated_at` | PK `id`, UQ `(module_key, import_key)`, KEY `idx_module_status`, `idx_nama`, `idx_noka`. |
| 4 | `officers` | PKP | `database.sql` | `id` (`INT UNSIGNED PK`), `nama` (`VARCHAR(120) UQ`), `jabatan` (`VARCHAR(120)`), `target` (`VARCHAR(60)`), `iuran_bu` (`DECIMAL(16,2)`), `m1`–`m5` (`INT UNSIGNED`), `sort_order` (`INT`) | PK `id`, UQ `nama`. **Tidak memiliki kolom `bulan`/`tahun`**. |
| 5 | `rekap_pn` | PKP | `database.sql` | `id` (`TINYINT UNSIGNED PK`), `penerimaan_lalu` (`DECIMAL(16,2)`), `data_peserta` (`INT UNSIGNED`), `m1`–`m5` (`INT UNSIGNED`), `penerimaan_ini` (`DECIMAL(16,2)`) | PK `id` (terkunci 1 baris `id=1`). **Tidak memiliki kolom `bulan`/`tahun`**. |
| 6 | `message_templates` | PKP | `database.sql` | `module_key` (`ENUM('siblast','autodebit','rehab') PK`), `body` (`MEDIUMTEXT`), `updated_at` (`TIMESTAMP`) | PK `module_key`. |
| 7 | `message_log` | PKP | `database.sql` | `id` (`BIGINT UNSIGNED PK`), `participant_id` (`BIGINT UNSIGNED`), `module_key` (`ENUM`), `channel` (`ENUM('whatsapp','email')`), `officer_id` (`INT UNSIGNED NULL`), `created_at` (`TIMESTAMP`) | PK `id`, KEY `(module_key, created_at)`, FK `participant_id` -> `participants(id)` `ON DELETE CASCADE`, FK `officer_id` -> `officers(id)` `ON DELETE SET NULL`. |
| 8 | `master_badan_usaha` | Kepesertaan | `database.sql`, `master_badan_usaha.php`, `tambah_badan_usaha.php` | `id_bu` (`INT PK`), `nama_badan_usaha` (`VARCHAR(150)`), `nib` (`VARCHAR(20) NULL` — *runtime*), `npwp` (`VARCHAR(20) NULL` — *runtime*), `alamat` (`TEXT NOT NULL`), `nama_pimpinan` (`VARCHAR(100) NOT NULL`), `email` (`VARCHAR(100) NOT NULL`), `no_hp` (`VARCHAR(20) NOT NULL`) | PK `id_bu`. Tidak ada indeks pada `nama_badan_usaha`, `nib`, atau `npwp`. |
| 9 | `master_sub_unit` | Kepesertaan | **Tidak ada di `database.sql`** (dibuat *runtime* di `master_badan_usaha.php` & `tambah_badan_usaha.php`) | `id_sub` (`INT PK`), `id_bu` (`INT NOT NULL`), `nama_sub_unit` (`VARCHAR(150)`), `kabupaten_kota` (`VARCHAR(100) NULL`), `alamat` (`TEXT NULL`) | PK `id_sub`, KEY `idx_sub_bu (id_bu)`. **Tidak ada Foreign Key** ke `master_badan_usaha`. |
| 10 | `rekap_pdtt_bu` | Kepesertaan | `database.sql`, `kepesertaan/koneksi.php` | `id_rekap` (`INT PK`), `nama_badan_usaha` (`VARCHAR(150)`), `bulan` (`VARCHAR(20)`), `tahun` (`SMALLINT NOT NULL DEFAULT 0` — *runtime*), `jml_pekerja_*` (`INT`), `tagihan_iuran_*` / `iuran_dibayar_*` / `koreksi_tagihan` / `selisih_kurang_lebih` (**`DOUBLE`**), `waktu_simpan` (`TIMESTAMP`) | PK `id_rekap`. **Tidak ada FK ke `master_badan_usaha`**, **tidak ada `UNIQUE KEY (nama_badan_usaha, bulan, tahun)`**, dan **tidak ada indeks `tahun`**. |
| 11 | `rk_faskes` | Yanfaskes | `database.sql`, `yanfaskes/config.php` | `id` (`INT PK`), `kode` (`VARCHAR(20)`), `nama` (`VARCHAR(150)`), `kab_kota` (`VARCHAR(60) NULL`), `kecamatan` (`VARCHAR(60) NULL`), `kelurahan` (`VARCHAR(60) NULL`), `alamat` (`VARCHAR(255) NULL`), `tipe` (`VARCHAR(40) NULL`), `jumlah_peserta` (`INT NULL`), `status_berkas` (`ENUM('LENGKAP','TIDAK LENGKAP','BELUM')`), `pengiriman` (`VARCHAR(60) NULL`), `jadwal` (`VARCHAR(60) NULL`), `pic` (`VARCHAR(100) NULL`), `jenis` (`ENUM('FKTP','FKRTL')`), `tahun` (`SMALLINT UNSIGNED DEFAULT 2026`), `catatan_rekred` (`TEXT NULL`), `diubah_pada` (`TIMESTAMP`) | PK `id`, UQ `(kode, tahun)`, KEY `(tahun, jenis)`, `kab_kota`, `tipe`, `status_berkas`. |
| 12 | `rk_item` | Yanfaskes | `database.sql`, `database/migrasi_wajib.sql` | `id` (`INT PK`), `kolom_no` (`SMALLINT UQ`), `kelompok` (`ENUM('DOKUMEN','USG','ALAT','OBAT','KOMITMEN')`), `nama` (`VARCHAR(255)`), `header_asli` (`TEXT NULL`), `wajib` (`TINYINT(1) DEFAULT 1`) | PK `id`, UQ `kolom_no`. Kolom `wajib` sempat terpisah di `migrasi_wajib.sql`. |
| 13 | `rk_faskes_item` | Yanfaskes | `database.sql` | `faskes_id` (`INT`), `item_id` (`INT`), `nilai` (`VARCHAR(255)`) | Composite PK `(faskes_id, item_id)`, FK `faskes_id` & `item_id` `ON DELETE CASCADE`. |
| 14 | `rk_fkrtl_item` | Yanfaskes | `database.sql` | `id` (`INT PK`), `urut` (`SMALLINT UQ`), `bagian` (`CHAR(1)`), `sub` (`VARCHAR(4)`), `grup` (`VARCHAR(80)`), `nomor` (`VARCHAR(10)`), `level` (`TINYINT`), `tipe` (`ENUM('INPUT','JUDUL','CATATAN')`), `teks` (`TEXT`) | PK `id`, UQ `urut`, KEY `bagian`. Berisi 114 baris seed referensi langsung di `database.sql`. |
| 15 | `rk_fkrtl_nilai` | Yanfaskes | `database.sql` | `faskes_id` (`INT`), `item_id` (`INT`), `nilai` (`ENUM('ADA','TIDAK')`) | Composite PK `(faskes_id, item_id)`, FK `faskes_id` & `item_id` `ON DELETE CASCADE`. |
| 16 | `rk_fkrtl_layanan` | Yanfaskes | `database.sql` | `faskes_id` (`INT`), `bagian` (`CHAR(1)`) | Composite PK `(faskes_id, bagian)`, FK `faskes_id` `ON DELETE CASCADE`. |
| 17 | `rk_fkrtl_profil` | Yanfaskes | **Tidak ada di `database.sql`** (hanya ada di `database/data_contoh_fkrtl.sql`) | `faskes_id` (`INT PK`), `skor_kepatuhan` (`DECIMAL(4,1) NULL`), `tgl_jadwal` (`DATE NULL`), `waktu_jadwal` (`VARCHAR(40) NULL`), `tim_ketua` (`VARCHAR(60) NULL`), `tim_telp` (`VARCHAR(30) NULL`), `tim_anggota` (`VARCHAR(200) NULL`), `diubah_pada` (`TIMESTAMP`) | PK `faskes_id`, FK `faskes_id` -> `rk_faskes(id)` `ON DELETE CASCADE`. |
| 18 | `rk_berkas` | Yanfaskes | `database.sql` & `yanfaskes/berkas_lib.php` | `id` (`INT PK`), `faskes_id` (`INT`), `jenis` (`ENUM('FKTP','FKRTL')`), `item_id` (`INT`), `nama_asli` (`VARCHAR(255)`), `nama_file` (`VARCHAR(255)`), `mime_type` (`VARCHAR(100)`), `ukuran` (`INT UNSIGNED`), `diunggah_oleh` (`INT UNSIGNED NULL`), `diunggah_pada` (`TIMESTAMP`) | PK `id`, KEY `(faskes_id, jenis, item_id)`, FK `faskes_id` `ON DELETE CASCADE`. **Tanpa FK ke `users(id)`**. |
| 19 | `rk_penunjang` | Yanfaskes | `database.sql` & `yanfaskes/penunjang_lib.php` | `id` (`INT PK`), `jenis` (`ENUM('APOTEK','LAB','OPTIK')`), `tahun` (`SMALLINT UNSIGNED DEFAULT 2026`), `kode_faskes` (`VARCHAR(40)`), `nama_faskes` (`VARCHAR(200)`), `kab_kota` (`VARCHAR(120) DEFAULT ''`), `alamat` (`VARCHAR(255) NULL`), `kecamatan` (`VARCHAR(120) NULL`), `kelurahan` (`VARCHAR(120) NULL`), `berkas_status` (`ENUM('','LENGKAP','TIDAK_LENGKAP')`), `self_assessment` (`VARCHAR(60) DEFAULT ''`), `tgl_rekredensialing` (`DATE NULL`), `rekred_berkas_status` (`ENUM('','LENGKAP','TIDAK_LENGKAP')`), `created_at`, `updated_at` (`DATETIME`) | PK `id`, UQ `(jenis, kode_faskes, tahun)`, KEY `(jenis, kab_kota)`, KEY `(tahun, jenis)`. |
| 20 | `rk_penunjang_nilai` | Yanfaskes | `database.sql` & `yanfaskes/penunjang_lib.php` | `id` (`INT PK`), `penunjang_id` (`INT`), `item_key` (`VARCHAR(40)`), `status` (`ENUM('','ADA','TIDAK_ADA')`), `tanggal` (`DATE NULL`), `catatan` (`VARCHAR(255) NULL`) | PK `id`, UQ `(penunjang_id, item_key)`, FK `penunjang_id` `ON DELETE CASCADE`. |
| 21 | `rk_penunjang_berkas` | Yanfaskes | `database.sql` & `yanfaskes/penunjang_lib.php` | `id` (`INT PK`), `penunjang_id` (`INT`), `jenis` (`ENUM('APOTEK','LAB','OPTIK')`), `item_key` (`VARCHAR(40)`), `nama_asli` (`VARCHAR(255)`), `nama_simpan` (`VARCHAR(255)`), `mime_type` (`VARCHAR(120)`), `ukuran` (`BIGINT UNSIGNED`), **`uploaded_by` (`INT NULL`)**, `created_at` (`DATETIME`) | PK `id`, KEY `(penunjang_id, item_key)`, FK `penunjang_id` `ON DELETE CASCADE`. **Tanpa FK ke `users(id)` dan tipe `INT` bertanda tidak cocok dengan `users.id` (`INT UNSIGNED`)**. |
| 22 | `rk_penunjang_seed` | Yanfaskes | `database.sql` & `yanfaskes/penunjang_lib.php` | `jenis` (`VARCHAR(20) PK`), `seeded_at` (`DATETIME`) | PK `jenis`. Tabel pelacak *auto-seed ad-hoc* di aplikasi lama. |

---

### 1.2 Temuan Ketidakkonsistenan, Cacat Skema & Risiko Kueri

#### A. DDL *Runtime* yang Tersebar & Skema Tidak Lengkap di `database.sql`
1. **Tabel `rk_fkrtl_profil` hilang dari `database.sql`**: Definisi tabel hanya berada di `database/data_contoh_fkrtl.sql`. Jika instalasi baru hanya mengimpor `database.sql`, fitur tambah/ubah identitas FKRTL di [`yanfaskes/faskes_form.php`](yanfaskes/faskes_form.php) langsung gagal saat menyimpan profil kepatuhan/tim FKRTL.
2. **Tabel `master_sub_unit` hilang dari `database.sql`**: Tabel dibuat secara *runtime* di fungsi `pastikan_tabel_master_bu()` pada [`kepesertaan/master_badan_usaha.php`](kepesertaan/master_badan_usaha.php) dan [`kepesertaan/tambah_badan_usaha.php`](kepesertaan/tambah_badan_usaha.php).
3. **Banyak `ALTER TABLE` & `CREATE TABLE` di dalam halaman web**:
   - [`pengguna.php`](pengguna.php) menyisipkan kolom `id_petugas` dan `unit_kerja` pada `users` via `SHOW COLUMNS`.
   - [`inc/pengaturan.php`](inc/pengaturan.php) membuat tabel `pengaturan`, menambal kolom `diubah_oleh`/`diubah_pada`, dan memigrasikan nama kunci versi lama secara *runtime*.
   - [`kepesertaan/koneksi.php`](kepesertaan/koneksi.php) menyisipkan kolom `tahun` pada `rekap_pdtt_bu` + `UPDATE ... YEAR(waktu_simpan)`.
   - [`yanfaskes/config.php`](yanfaskes/config.php) menyisipkan kolom `tahun` pada `rk_faskes` & `rk_penunjang`, menjatuhkan indeks unik lama pada `kode`, dan menyimpan status migrasi satu kali (`rk_tahun_migrated_2026`) ke tabel `pengaturan`.
   - [`yanfaskes/berkas_lib.php`](yanfaskes/berkas_lib.php) dan [`yanfaskes/penunjang_lib.php`](yanfaskes/penunjang_lib.php) mengulang `CREATE TABLE IF NOT EXISTS` pada setiap permintaan yang memanggilnya.
   - [`database/migrasi_wajib.sql`](database/migrasi_wajib.sql) menjadi berkas migrasi manual terpisah untuk kolom `rk_item.wajib`, memaksa [`yanfaskes/kelengkapan.php`](yanfaskes/kelengkapan.php) mengecek `SHOW COLUMNS FROM rk_item LIKE 'wajib'`.
   - Praktik ini mensyaratkan akun DB aplikasi memiliki hak `CREATE`/`ALTER` di produksi, berisiko memicu *implicit commit* & *metadata lock* saat *traffic* bersamaan, dan mengaburkan versi skema aktual.

#### B. Ketidakkonsistenan Kolom `tahun` & Default Tahun `2026`
1. **Tipe & Default Tidak Seragam**:
   - `rekap_pdtt_bu.tahun`: `SMALLINT NOT NULL DEFAULT 0` (bertanda/*signed*, default `0` yang tidak valid sebagai tahun).
   - `rk_faskes.tahun` & `rk_penunjang.tahun`: `SMALLINT UNSIGNED NOT NULL DEFAULT 2026`.
2. **Riwayat Default `2027` vs `2026`**: Sesuai `CATATAN-PENGGABUNGAN.txt` poin 5 dan fungsi `rk_tahun_ensure()` di `yanfaskes/config.php`, versi terdahulu pernah memakai default tahun `2027` sebelum disamakan ke `2026`. Penulisan `DEFAULT 2026` keras di level DDL akan menjadi usang pada tahun-tahun berikutnya jika aplikasi lupa mengisi kolom `tahun` secara eksplisit.
3. **Absennya `tahun` & `bulan` di Rekap PKP (`officers` & `rekap_pn`)**: Antarmuka [`pkp/index.php`](pkp/index.php#L308-L401) menampilkan dropdown pemilih **Bulan** dan **Tahun** pada halaman *Rekap Alihsegmen PPU BU* dan *Rekap Alihsegmen PPU PN*, namun di [`database.sql`](database.sql) tabel `officers` dan `rekap_pn` tidak memiliki kolom `bulan` ataupun `tahun`. Mengubah dropdown tersebut di UI saat ini hanya mengubah teks judul HTML, sementara seluruh angka masih menimpa satu dataset tunggal (`officers` dan `rekap_pn.id = 1`).

#### C. Ketidakkonsistenan Kolom Wajib vs Opsional, Tipe Data & Penamaan
1. **Wajib vs Opsional**:
   - `master_badan_usaha` mewajibkan (`NOT NULL` tanpa default) pada `alamat`, `nama_pimpinan`, `email`, dan `no_hp`, sedangkan `nib` dan `npwp` nullable.
   - `rk_faskes` mengizinkan `NULL` pada atribut wilayah (`kab_kota`, `kecamatan`, `kelurahan`, `alamat`), `tipe`, `pengiriman`, `jadwal`, `pic`, sedangkan `rk_penunjang` memaksakan `NOT NULL DEFAULT ''` (string kosong) pada `kab_kota`, `berkas_status`, `self_assessment`, `rekred_berkas_status`, namun `DEFAULT NULL` pada `alamat`, `kecamatan`, `kelurahan`, dan `tgl_rekredensialing`.
2. **Tipe Data Finansial (`DOUBLE` vs `DECIMAL`)**:
   - `rekap_pdtt_bu` memakai `DOUBLE` (floating-point biner IEEE 754) untuk 8 kolom uang (`tagihan_iuran_*`, `iuran_dibayar_*`, `koreksi_tagihan`, `selisih_kurang_lebih`), sehingga rentan terhadap galat presisi desimal saat penjumlahan dan pengurangan nilai rupiah. Bandingkan dengan modul PKP yang sudah benar memakai `DECIMAL(16,2)`.
3. **Inkonsistensi Status & Penamaan Kolom Audit**:
   - Status berkas `rk_faskes.status_berkas` menggunakan `'TIDAK LENGKAP'` (spasi) dan `'BELUM'`, sedangkan `rk_penunjang` menggunakan `'TIDAK_LENGKAP'` (garis bawah) dan `''` (string kosong).
   - Kolom timestamp campuran antara `TIMESTAMP` (`created_at`, `updated_at`, `diubah_pada`, `waktu_simpan`, `diunggah_pada`) dan `DATETIME` (`rk_penunjang*.created_at`, `updated_at`).
   - Kolom audit pengunggah berkas: `rk_berkas.diunggah_oleh` (`INT UNSIGNED NULL`) vs `rk_penunjang_berkas.uploaded_by` (`INT NULL`).
4. **Charset Eksplisit Tidak Seragam**: Tabel pada kelompok Inti, PKP, dan Kepesertaan di `database.sql` tidak menuliskan `DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` pada level `CREATE TABLE` (hanya mengandalkan charset database), sedangkan tabel Yanfaskes menuliskan `utf8mb4` (tanpa atau dengan `utf8mb4_unicode_ci`).

#### D. Audit Khusus Tabel `rk_berkas` & `rk_penunjang*`
1. **Bug `uploaded_by` Selalu `NULL`**: Di [`yanfaskes/penunjang_berkas.php`](yanfaskes/penunjang_berkas.php#L57), aplikasi membaca `$_SESSION['user']['id']`, padahal sistem login menyimpan ID di `$_SESSION['user_id']`. Akibatnya kolom `rk_penunjang_berkas.uploaded_by` tidak pernah terisi ID pengguna.
2. **Ketidakcocokan Tipe FK User**: `rk_penunjang_berkas.uploaded_by` bertipe `INT` (signed), sedangkan `users.id` bertipe `INT UNSIGNED`. InnoDB menolak pembuatan Foreign Key jika *signedness* berbeda.
3. **Kolom Penyimpanan Nama Berkas Berbeda**: `rk_berkas` memakai `nama_file`, sedangkan `rk_penunjang_berkas` memakai `nama_simpan`.
4. **Relasi Polimorfik `rk_berkas.item_id`**: Kolom `item_id` pada `rk_berkas` merujuk ke `rk_item.id` ketika `jenis = 'FKTP'` dan ke `rk_fkrtl_item.id` ketika `jenis = 'FKRTL'`. Karena merujuk dua tabel berbeda, MySQL tidak dapat menegakkan Foreign Key tunggal pada `item_id`; selain itu kolom `jenis` pada `rk_berkas` terduplikasi dari `rk_faskes.jenis`.
5. **Tabel `rk_penunjang_seed`**: Digunakan semata-mata agar `penunjang_lib.php` tidak mengulang auto-seed setiap kali halaman `penunjang.php` dibuka. Pada arsitektur MVC dengan seeder terdedikasi, tabel *flag* ini tidak diperlukan.
6. **Inkonsistensi Batas Ukuran & Proteksi File**: `berkas_lib.php` membatasi 15 MB (`15728640` byte) dan tidak mengirim header `X-Content-Type-Options: nosniff` di `berkas.php`, sedangkan `penunjang_lib.php` membatasi 10 MB dan `.htaccess` di `uploads/penunjang/` belum memakai `Require all denied`.

#### E. Data Non-Dummy di `database.sql` & Kode Sumber
1. **Tabel `officers` (`database.sql` baris 85–91)**: Menyimpan 5 baris data personel beserta angka nominal iuran BU yang berasal dari proyek SiBlast asli (`Wahri`, `Indah Wardani`, `Dini Fauziyah`, `Surya Oktavianty`, `Erni Ekawaty` dengan nominal `47376623`, `42772435`, `62066176`, `19532676`, `21452361`).
2. **Tabel `rekap_pn` (`database.sql` baris 93–95)**: Menyimpan angka operasional riil (`penerimaan_lalu = 99161878`, `data_peserta = 2646`, `m1 = 1961`, `m2 = 685`, `penerimaan_ini = 16204149`).
3. **Hardcoded Data di Kode PHP**:
   - [`yanfaskes/penunjang_lib.php`](yanfaskes/penunjang_lib.php#L283-L364) (`penunjang_seed_data()`) memuat puluhan kode dan nama Apotek, Lab, dan Optik nyata di Makassar, Gowa, Maros, Pangkep, dan Takalar lalu otomatis menyuntikkannya ke DB.
   - [`inc/pengaturan.php`](inc/pengaturan.php#L18) menyematkan nama pejabat nyata (`dr. Prabowo, M.Kes, AAK`) sebagai konstanta bawaan.
   - Untuk laporan kampus, demo publik, maupun repositori Git, seluruh data di atas harus dipindahkan dari skema inti ke **DemoSeeder** dengan data fiktif yang aman (atau konfigurasi lingkungan).

#### F. Relasi (Foreign Key) dan Indeks yang Hilang
| Tabel | Masalah Relasi / Indeks Saat Ini | Dampak Operasional |
| --- | --- | --- |
| `master_sub_unit` | Hanya punya `INDEX idx_sub_bu (id_bu)` tanpa `FOREIGN KEY` ke `master_badan_usaha(id_bu)` | Penghapusan BU bergantung pada dua `DELETE` terpisah di PHP tanpa transaksi; rentan meninggalkan baris yatim (*orphan*). |
| `rekap_pdtt_bu` | Tidak ada `id_bu` (FK ke `master_badan_usaha`), tidak ada `UNIQUE KEY (nama_badan_usaha, bulan, tahun)`, tidak ada indeks `(tahun, nama_badan_usaha)` | Duplikasi BAR per bulan hanya dicegah via `SELECT ... LIMIT 1` di PHP (rentan *race condition*); kueri filter `tahun` melakukan *full table scan*. |
| `rk_berkas` | Tidak ada FK `diunggah_oleh -> users(id)` | Jika user pengunggah dihapus atau dicek integritasnya, tidak ada `ON DELETE SET NULL`. |
| `rk_penunjang_berkas` | Tidak ada FK `uploaded_by -> users(id)` + beda signedness `INT` vs `INT UNSIGNED` | Sama seperti `rk_berkas`; tidak bisa dikaitkan langsung sebagai FK. |
| `rk_faskes` | Belum ada indeks komposit `(tahun, jenis, status_berkas)` dan `(tahun, jenis, kab_kota)` | Filter daftar & agregasi dashboard per tahun + jenis + status/wilayah kurang optimal saat data membesar. |
| `participants` | Belum ada kolom/FK `created_by` (opsional) dan belum ada indeks langsung `(module_key, status_pembayaran)` untuk Menu LUNAS lintas modul | Kueri Menu LUNAS lintas 3 sub-modul memerlukan pemindaian indeks lebih luas. |

#### G. Audit Kueri Non-Prepared di Modul Kepesertaan (dan Inkonsistensi Driver)
Modul Kepesertaan masih membuka koneksi **`mysqli`** terpisah di [`kepesertaan/koneksi.php`](kepesertaan/koneksi.php) (mengakibatkan 2 koneksi DB terbuka per *request* karena `inc/bootstrap.php` sudah menyediakan `PDO`), serta mengandung kueri non-prepared berikut:
1. [`kepesertaan/master_badan_usaha.php`](kepesertaan/master_badan_usaha.php#L27-L29):
   - `DELETE FROM master_sub_unit WHERE id_bu = $id_bu` dan `DELETE FROM master_badan_usaha WHERE id_bu = $id_bu` memakai interpolasi `intval` langsung tanpa *prepared statement* dan tanpa transaksi DB.
2. [`kepesertaan/tambah_badan_usaha.php`](kepesertaan/tambah_badan_usaha.php):
   - Baris 35 & 45: `SELECT * FROM master_badan_usaha WHERE id_bu = $id_bu` dan `SELECT ... FROM master_sub_unit WHERE id_bu = $id_bu` (interpolasi langsung).
   - Baris 96–114: `UPDATE master_badan_usaha SET ...` dan `INSERT INTO master_badan_usaha ...` merangkai string SQL dengan `mysqli_real_escape_string()` alih-alih *prepared statement*.
   - Baris 118: `DELETE FROM master_sub_unit WHERE id_bu = " . (int)$id_simpan` tanpa transaksi bersama *insert/update* induk dan sub unit.
   - Baris 132: `SELECT ... WHERE id_bu <> " . (int)$id_bu`.
3. [`kepesertaan/rekap_pdtt.php`](kepesertaan/rekap_pdtt.php):
   - Baris 67: `DELETE FROM rekap_pdtt_bu WHERE id_rekap = $id_rekap` (interpolasi langsung).
   - Baris 73: `SELECT * FROM rekap_pdtt_bu WHERE tahun = $tahun_pilih ...` (interpolasi langsung).
4. [`kepesertaan/cetak_excel_pdtt.php`](kepesertaan/cetak_excel_pdtt.php#L12):
   - `SELECT * FROM rekap_pdtt_bu WHERE tahun = " . (int)$tahun ...` (interpolasi langsung).

> **Keputusan Wajib v1**: Seluruh berkas di modul Kepesertaan wajib dimigrasikan ke lapisan akses data tunggal **PDO** dengan *prepared statement* (`ATTR_EMULATE_PREPARES => false`) dan transaksi atomik (`beginTransaction` / `commit` / `rollBack`).

---

## 2. Rancangan Skema Database Target (MySQL / MariaDB)

### 2.1 Standar Teknis & Konvensi Global
- **Database**: `simonev_bpjs` (dapat dikonfigurasi lewat `.env` `DB_NAME`).
- **Storage Engine**: `ENGINE=InnoDB` di **100% tabel** (mendukung transaksi ACID dan Foreign Key).
- **Character Set & Collation**: `DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` pada level database dan seluruh tabel (kompatibel penuh dengan MySQL 8.0+ dan MariaDB 10.4+ bawaan XAMPP/Laragon).
- **Konvensi Kunci & Tipe Data**:
  - Primary Key menggunakan `INT UNSIGNED AUTO_INCREMENT` (atau `BIGINT UNSIGNED` untuk tabel berpotensi tinggi seperti `participants` dan `message_log`).
  - Seluruh nilai uang memakai `DECIMAL(16,2) NOT NULL DEFAULT 0.00` (menghilangkan `DOUBLE`).
  - Seluruh referensi ke `users.id` memakai `INT UNSIGNED NULL` dengan `ON DELETE SET NULL ON UPDATE CASCADE`.
  - Kolom `tahun` memakai `SMALLINT UNSIGNED NOT NULL` tanpa hardcode tahun usang (`2026`/`2027`) — nilai tahun selalu dikirim eksplisit oleh aplikasi/seeder.
  - Tidak ada lagi tabel `rk_penunjang_seed`; digantikan oleh `schema_migrations` dan mekanisme Seeder resmi.
  - Menambahkan tabel `pkp_rekap_bu` dan kolom `(tahun, bulan)` pada `rekap_pn` untuk menyelesaikan ketidaksesuaian filter Bulan/Tahun PKP yang tercatat di `PRD.md` Bagian 3.5 poin 7.

---

### 2.2 Diagram Entity-Relationship (ERD)

```mermaid
erDiagram
    schema_migrations {
        int_unsigned id PK
        varchar version UK
        int_unsigned batch
        char checksum
        int_unsigned execution_ms
        timestamp executed_at
    }

    users {
        int_unsigned id PK
        varchar username UK
        varchar nama
        varchar id_petugas
        varchar unit_kerja
        varchar password_hash
        enum divisi
        tinyint aktif
        int_unsigned gagal
        datetime terkunci_sampai
        datetime login_terakhir
        timestamp created_at
        timestamp updated_at
    }

    pengaturan {
        varchar kunci PK
        text nilai
        int_unsigned diubah_oleh_id FK
        varchar diubah_oleh
        timestamp diubah_pada
    }

    officers {
        int_unsigned id PK
        varchar nama UK
        varchar jabatan
        varchar target
        int sort_order
        tinyint aktif
        timestamp created_at
        timestamp updated_at
    }

    pkp_rekap_bu {
        bigint_unsigned id PK
        int_unsigned officer_id FK
        smallint_unsigned tahun
        tinyint_unsigned bulan
        decimal iuran_bu
        int_unsigned m1
        int_unsigned m2
        int_unsigned m3
        int_unsigned m4
        int_unsigned m5
        timestamp updated_at
    }

    rekap_pn {
        int_unsigned id PK
        smallint_unsigned tahun
        tinyint_unsigned bulan
        decimal penerimaan_lalu
        int_unsigned data_peserta
        int_unsigned m1
        int_unsigned m2
        int_unsigned m3
        int_unsigned m4
        int_unsigned m5
        decimal penerimaan_ini
        timestamp updated_at
    }

    participants {
        bigint_unsigned id PK
        enum module_key
        char import_key
        varchar nama_bu
        varchar noka
        varchar nama_peserta
        varchar kode_va
        varchar nohp
        varchar email
        decimal nilai_tagihan
        enum status_pesan
        enum status_pembayaran
        int_unsigned created_by FK
        timestamp created_at
        timestamp updated_at
    }

    message_templates {
        enum module_key PK
        mediumtext body
        int_unsigned updated_by FK
        timestamp updated_at
    }

    message_log {
        bigint_unsigned id PK
        bigint_unsigned participant_id FK
        enum module_key
        enum channel
        int_unsigned officer_id FK
        int_unsigned sent_by FK
        timestamp created_at
    }

    master_badan_usaha {
        int_unsigned id_bu PK
        varchar nama_badan_usaha
        varchar nib
        varchar npwp
        text alamat
        varchar nama_pimpinan
        varchar email
        varchar no_hp
        timestamp created_at
        timestamp updated_at
    }

    master_sub_unit {
        int_unsigned id_sub PK
        int_unsigned id_bu FK
        varchar nama_sub_unit
        varchar kabupaten_kota
        text alamat
        timestamp created_at
        timestamp updated_at
    }

    rekap_pdtt_bu {
        int_unsigned id_rekap PK
        int_unsigned id_bu FK
        varchar nama_badan_usaha
        varchar bulan
        smallint_unsigned tahun
        int_unsigned jml_pekerja_bpjs
        decimal tagihan_iuran_bpjs
        decimal iuran_dibayar_bpjs
        int_unsigned jml_pekerja_bu
        decimal tagihan_iuran_bu
        decimal iuran_dibayar_bu
        int_unsigned jml_pekerja_rekonsiliasi
        decimal tagihan_iuran_rekonsiliasi
        decimal koreksi_tagihan
        decimal selisih_kurang_lebih
        int_unsigned disimpan_oleh FK
        timestamp waktu_simpan
    }

    rk_faskes {
        int_unsigned id PK
        varchar kode
        varchar nama
        varchar kab_kota
        varchar kecamatan
        varchar kelurahan
        varchar alamat
        varchar tipe
        int_unsigned jumlah_peserta
        enum status_berkas
        varchar pengiriman
        varchar jadwal
        varchar pic
        enum jenis
        smallint_unsigned tahun
        text catatan_rekred
        timestamp created_at
        timestamp diubah_pada
    }

    rk_item {
        int_unsigned id PK
        smallint kolom_no UK
        enum kelompok
        varchar nama
        text header_asli
        tinyint wajib
    }

    rk_faskes_item {
        int_unsigned faskes_id PK,FK
        int_unsigned item_id PK,FK
        varchar nilai
    }

    rk_fkrtl_item {
        int_unsigned id PK
        smallint urut UK
        char bagian
        varchar sub
        varchar grup
        varchar nomor
        tinyint level
        enum tipe
        text teks
    }

    rk_fkrtl_nilai {
        int_unsigned faskes_id PK,FK
        int_unsigned item_id PK,FK
        enum nilai
    }

    rk_fkrtl_layanan {
        int_unsigned faskes_id PK,FK
        char bagian PK
    }

    rk_fkrtl_profil {
        int_unsigned faskes_id PK,FK
        decimal skor_kepatuhan
        date tgl_jadwal
        varchar waktu_jadwal
        varchar tim_ketua
        varchar tim_telp
        varchar tim_anggota
        timestamp diubah_pada
    }

    rk_berkas {
        int_unsigned id PK
        int_unsigned faskes_id FK
        enum jenis
        int_unsigned item_id
        varchar nama_asli
        varchar nama_file UK
        varchar mime_type
        int_unsigned ukuran
        int_unsigned diunggah_oleh FK
        timestamp diunggah_pada
    }

    rk_penunjang {
        int_unsigned id PK
        enum jenis
        smallint_unsigned tahun
        varchar kode_faskes
        varchar nama_faskes
        varchar kab_kota
        varchar alamat
        varchar kecamatan
        varchar kelurahan
        enum berkas_status
        varchar self_assessment
        date tgl_rekredensialing
        enum rekred_berkas_status
        timestamp created_at
        timestamp updated_at
    }

    rk_penunjang_nilai {
        int_unsigned id PK
        int_unsigned penunjang_id FK
        varchar item_key
        enum status
        date tanggal
        varchar catatan
    }

    rk_penunjang_berkas {
        int_unsigned id PK
        int_unsigned penunjang_id FK
        enum jenis
        varchar item_key
        varchar nama_asli
        varchar nama_simpan UK
        varchar mime_type
        bigint_unsigned ukuran
        int_unsigned uploaded_by FK
        timestamp created_at
    }

    users ||--o{ pengaturan : "diubah_oleh_id"
    users ||--o{ participants : "created_by"
    users ||--o{ message_templates : "updated_by"
    users ||--o{ message_log : "sent_by"
    users ||--o{ rekap_pdtt_bu : "disimpan_oleh"
    users ||--o{ rk_berkas : "diunggah_oleh"
    users ||--o{ rk_penunjang_berkas : "uploaded_by"

    officers ||--o{ pkp_rekap_bu : "officer_id"
    officers ||--o{ message_log : "officer_id"
    participants ||--o{ message_log : "participant_id"

    master_badan_usaha ||--o{ master_sub_unit : "id_bu"
    master_badan_usaha ||--o{ rekap_pdtt_bu : "id_bu (opsional)"

    rk_faskes ||--o{ rk_faskes_item : "faskes_id"
    rk_item ||--o{ rk_faskes_item : "item_id"
    rk_faskes ||--o{ rk_fkrtl_nilai : "faskes_id"
    rk_fkrtl_item ||--o{ rk_fkrtl_nilai : "item_id"
    rk_faskes ||--o{ rk_fkrtl_layanan : "faskes_id"
    rk_faskes ||--o| rk_fkrtl_profil : "faskes_id"
    rk_faskes ||--o{ rk_berkas : "faskes_id"

    rk_penunjang ||--o{ rk_penunjang_nilai : "penunjang_id"
    rk_penunjang ||--o{ rk_penunjang_berkas : "penunjang_id"
```

---

### 2.3 Spesifikasi Lengkap Tiap Tabel Target (23 Tabel)

#### Kelompok A — Sistem & Inti Aplikasi (3 Tabel)

##### 1. `schema_migrations`
Tabel pelacak riwayat eksekusi migrasi database (pada beberapa rujukan awal `PRD.md` disebut generik sebagai tabel migrasi).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `version` | `VARCHAR(120)` | `NO` | — | `UNIQUE KEY uq_schema_migrations_version` (nama berkas tanpa `.php`, mis. `2026_01_01_000001_create_users_and_pengaturan_tables`) |
| `batch` | `INT UNSIGNED` | `NO` | — | Nomor gelombang eksekusi migrasi (`1, 2, ...`), dipakai saat rollback batch terakhir |
| `checksum` | `CHAR(64)` | `NO` | — | Hash SHA-256 isi berkas migrasi saat dijalankan (deteksi perubahan tak sengaja) |
| `execution_ms` | `INT UNSIGNED` | `NO` | `0` | Durasi eksekusi migrasi dalam milidetik |
| `executed_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | Waktu eksekusi migrasi; `KEY idx_schema_migrations_batch (batch)` |

##### 2. `users`
Tabel pengguna tunggal lintas divisi beserta status penguncian *brute-force* dan atribut kepegawaian opsional divisi Kepesertaan.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `username` | `VARCHAR(40)` | `NO` | — | `UNIQUE KEY uq_users_username` |
| `nama` | `VARCHAR(100)` | `NO` | — | Nama lengkap pegawai/admin |
| `id_petugas` | `VARCHAR(30)` | `YES` | `NULL` | ID Petugas / NIK (dipakai di divisi `kepesertaan`) |
| `unit_kerja` | `VARCHAR(100)` | `YES` | `NULL` | Unit kerja (dipakai di divisi `kepesertaan`) |
| `password_hash` | `VARCHAR(255)` | `NO` | — | Hash `password_hash(..., PASSWORD_DEFAULT)` (bcrypt/argon2) |
| `divisi` | `ENUM('admin','pkp','kepesertaan','yanfaskes')` | `NO` | — | Role utama sesuai matriks RBAC |
| `aktif` | `TINYINT(1)` | `NO` | `1` | `1` = aktif, `0` = nonaktif (divalidasi real-time di setiap request) |
| `gagal` | `INT UNSIGNED` | `NO` | `0` | Penghitung gagal login beruntun |
| `terkunci_sampai` | `DATETIME` | `YES` | `NULL` | Waktu berakhirnya kunci 10 menit setelah 5x gagal |
| `login_terakhir` | `DATETIME` | `YES` | `NULL` | Waktu login berhasil terakhir |
| `created_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |
| `updated_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

- **Indeks**: `UNIQUE KEY uq_users_username (username)`, `KEY idx_users_divisi_aktif (divisi, aktif)`, `KEY idx_users_login_terakhir (login_terakhir)`.

##### 3. `pengaturan`
Konfigurasi dinamis aplikasi (UMK, batas atas upah, tarif iuran, judul dan pejabat penandatangan Excel BAR).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `kunci` | `VARCHAR(60)` | `NO` | — | `PRIMARY KEY` (`umk`, `batas_atas`, `tarif_persen`, `judul_1`..`3`, `kota_ttd`, `jabatan_1`..`2`, `pejabat_bpjs`) |
| `nilai` | `TEXT` | `NO` | — | Nilai konfigurasi |
| `diubah_oleh_id` | `INT UNSIGNED` | `YES` | `NULL` | `FOREIGN KEY fk_pengaturan_user` -> `users(id)` `ON DELETE SET NULL ON UPDATE CASCADE` |
| `diubah_oleh` | `VARCHAR(100)` | `YES` | `NULL` | Snapshot nama pengubah terakhir agar tetap tampil meski akun user dihapus |
| `diubah_pada` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | `KEY idx_pengaturan_diubah_pada (diubah_pada)` |

---

#### Kelompok B — Modul PKP / SiBlast (6 Tabel)

##### 4. `officers`
Master daftar Petugas Telekolekting PKP (dipisahkan dari angka capaian periodik agar riwayat bulanan/tahunan tidak saling menimpa).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `nama` | `VARCHAR(120)` | `NO` | — | `UNIQUE KEY uq_officers_nama` |
| `jabatan` | `VARCHAR(120)` | `NO` | `''` | Jabatan petugas |
| `target` | `VARCHAR(60)` | `NO` | `''` | Target harian (mis. `Target: 50/Hr`) |
| `sort_order` | `INT` | `NO` | `0` | Urutan tampilan; `KEY idx_officers_aktif_sort (aktif, sort_order, id)` |
| `aktif` | `TINYINT(1)` | `NO` | `1` | Status aktif petugas |
| `created_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |
| `updated_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

##### 5. `pkp_rekap_bu` *(Tabel Baru Hasil Normalisasi Periode PKP)*
Menyimpan angka capaian Rekap Alihsegmen PPU BU per petugas per `(tahun, bulan)` sehingga filter Bulan & Tahun di UI PKP menyimpan data historis secara nyata.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `BIGINT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `officer_id` | `INT UNSIGNED` | `NO` | — | `FOREIGN KEY fk_pkp_rekap_bu_officer` -> `officers(id)` `ON DELETE RESTRICT ON UPDATE CASCADE` |
| `tahun` | `SMALLINT UNSIGNED` | `NO` | — | Tahun rekap (`2020..2100`) |
| `bulan` | `TINYINT UNSIGNED` | `NO` | — | Bulan (`1..12`) |
| `iuran_bu` | `DECIMAL(16,2)` | `NO` | `0.00` | Nominal iuran terkumpul BU |
| `m1` | `INT UNSIGNED` | `NO` | `0` | Capaian minggu ke-1 (inkremen otomatis saat `mark_sent`) |
| `m2` | `INT UNSIGNED` | `NO` | `0` | Capaian minggu ke-2 |
| `m3` | `INT UNSIGNED` | `NO` | `0` | Capaian minggu ke-3 |
| `m4` | `INT UNSIGNED` | `NO` | `0` | Capaian minggu ke-4 |
| `m5` | `INT UNSIGNED` | `NO` | `0` | Capaian minggu ke-5 |
| `updated_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

- **Indeks & Aturan**: `UNIQUE KEY uq_pkp_rekap_bu_periode (officer_id, tahun, bulan)`, `KEY idx_pkp_rekap_bu_ym (tahun, bulan)`. Memakai `ON DELETE RESTRICT` pada `officer_id` agar petugas yang sudah memiliki riwayat rekap tidak terhapus tidak sengaja (nonaktifkan melalui `officers.aktif = 0`).

##### 6. `rekap_pn`
Rekap Alihsegmen PPU PN per periode `(tahun, bulan)`.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `tahun` | `SMALLINT UNSIGNED` | `NO` | — | Tahun rekap |
| `bulan` | `TINYINT UNSIGNED` | `NO` | — | Bulan (`1..12`) |
| `penerimaan_lalu` | `DECIMAL(16,2)` | `NO` | `0.00` | Penerimaan s/d bulan lalu |
| `data_peserta` | `INT UNSIGNED` | `NO` | `0` | Jumlah target data peserta |
| `m1` | `INT UNSIGNED` | `NO` | `0` | Realisasi minggu 1 |
| `m2` | `INT UNSIGNED` | `NO` | `0` | Realisasi minggu 2 |
| `m3` | `INT UNSIGNED` | `NO` | `0` | Realisasi minggu 3 |
| `m4` | `INT UNSIGNED` | `NO` | `0` | Realisasi minggu 4 |
| `m5` | `INT UNSIGNED` | `NO` | `0` | Realisasi minggu 5 |
| `penerimaan_ini` | `DECIMAL(16,2)` | `NO` | `0.00` | Penerimaan bulan berjalan |
| `updated_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

- **Indeks**: `UNIQUE KEY uq_rekap_pn_periode (tahun, bulan)`.

##### 7. `participants`
Data peserta menunggak pada 3 sub-modul PKP (`siblast`, `autodebit`, `rehab`).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `BIGINT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `module_key` | `ENUM('siblast','autodebit','rehab')` | `NO` | — | Sub-modul PKP |
| `import_key` | `CHAR(64)` | `NO` | — | SHA-256 `lowercase(noka|kode_va|nama_peserta|nohp)` untuk deduplikasi *upsert* |
| `nama_bu` | `VARCHAR(190)` | `NO` | `''` | Nama Badan Usaha |
| `noka` | `VARCHAR(50)` | `NO` | `''` | Nomor Kartu JKN |
| `nama_peserta` | `VARCHAR(190)` | `NO` | `''` | Nama peserta |
| `kode_va` | `VARCHAR(80)` | `NO` | `''` | Kode Virtual Account |
| `nohp` | `VARCHAR(40)` | `NO` | `''` | Nomor HP / WhatsApp |
| `email` | `VARCHAR(190)` | `NO` | `''` | Alamat email peserta |
| `nilai_tagihan` | `DECIMAL(16,2)` | `NO` | `0.00` | Nominal tunggakan (Rp) |
| `status_pesan` | `ENUM('Belum Dikirim','Terkirim')` | `NO` | `'Belum Dikirim'` | Status pengiriman blast |
| `status_pembayaran` | `ENUM('Belum Lunas','Lunas')` | `NO` | `'Belum Lunas'` | Status pelunasan |
| `created_by` | `INT UNSIGNED` | `YES` | `NULL` | `FOREIGN KEY fk_participants_user` -> `users(id)` `ON DELETE SET NULL ON UPDATE CASCADE` |
| `created_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |
| `updated_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

- **Indeks**: `UNIQUE KEY uq_module_import (module_key, import_key)`, `KEY idx_module_status (module_key, status_pesan, status_pembayaran)`, `KEY idx_lunas_module (status_pembayaran, module_key, updated_at)` (mendukung Menu LUNAS lintas 3 sub-modul), `KEY idx_nama (nama_peserta)`, `KEY idx_noka (noka)`.

##### 8. `message_templates`
Template pesan blast per sub-modul PKP.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `module_key` | `ENUM('siblast','autodebit','rehab')` | `NO` | — | `PRIMARY KEY` |
| `body` | `MEDIUMTEXT` | `NO` | — | Teks template dengan placeholder `[nama peserta]`, `[nomor kartu]`, `[jumlah tagihan]` |
| `updated_by` | `INT UNSIGNED` | `YES` | `NULL` | `FOREIGN KEY fk_msg_tpl_user` -> `users(id)` `ON DELETE SET NULL ON UPDATE CASCADE` |
| `updated_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

##### 9. `message_log`
Riwayat pengiriman pesan WhatsApp dan Email per peserta.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `BIGINT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `participant_id` | `BIGINT UNSIGNED` | `NO` | — | `FOREIGN KEY fk_log_participant` -> `participants(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `module_key` | `ENUM('siblast','autodebit','rehab')` | `NO` | — | Sub-modul PKP |
| `channel` | `ENUM('whatsapp','email')` | `NO` | — | Kanal pengiriman |
| `officer_id` | `INT UNSIGNED` | `YES` | `NULL` | `FOREIGN KEY fk_log_officer` -> `officers(id)` `ON DELETE SET NULL ON UPDATE CASCADE` |
| `sent_by` | `INT UNSIGNED` | `YES` | `NULL` | `FOREIGN KEY fk_log_sent_by` -> `users(id)` `ON DELETE SET NULL ON UPDATE CASCADE` |
| `created_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |

- **Indeks**: `KEY idx_log_module_date (module_key, created_at)`, `KEY idx_log_participant (participant_id)`, `KEY idx_log_officer (officer_id)`.

---

#### Kelompok C — Modul Kepesertaan / PDTT (3 Tabel)

##### 10. `master_badan_usaha`
Data induk Badan Usaha peserta dan objek rekonsiliasi PDTT.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id_bu` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `nama_badan_usaha` | `VARCHAR(150)` | `NO` | — | `KEY idx_bu_nama (nama_badan_usaha)` |
| `nib` | `VARCHAR(13)` | `YES` | `NULL` | NIB 13 digit (opsional); `KEY idx_bu_nib (nib)` |
| `npwp` | `VARCHAR(16)` | `YES` | `NULL` | NPWP 15/16 digit angka tanpa tanda baca (opsional); `KEY idx_bu_npwp (npwp)` |
| `alamat` | `TEXT` | `NO` | — | Alamat lengkap perusahaan |
| `nama_pimpinan` | `VARCHAR(100)` | `NO` | — | Nama pimpinan/direktur |
| `email` | `VARCHAR(100)` | `NO` | — | Email HRD/perusahaan |
| `no_hp` | `VARCHAR(20)` | `NO` | — | Telepon/HP |
| `created_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |
| `updated_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

##### 11. `master_sub_unit`
Daftar sub unit / cabang milik Badan Usaha (maksimal 50 per BU divalidasi di aplikasi).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id_sub` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `id_bu` | `INT UNSIGNED` | `NO` | — | `FOREIGN KEY fk_sub_unit_bu` -> `master_badan_usaha(id_bu)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `nama_sub_unit` | `VARCHAR(150)` | `NO` | — | Nama sub unit / anak perusahaan |
| `kabupaten_kota` | `VARCHAR(100)` | `YES` | `NULL` | Kabupaten/Kota lokasi sub unit |
| `alamat` | `TEXT` | `YES` | `NULL` | Alamat sub unit |
| `created_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |
| `updated_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

- **Indeks**: `KEY idx_sub_bu (id_bu)`.

##### 12. `rekap_pdtt_bu`
Hasil ringkasan Berita Acara Rekonsiliasi (BAR) bulanan per badan usaha dan tahun.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id_rekap` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `id_bu` | `INT UNSIGNED` | `YES` | `NULL` | `FOREIGN KEY fk_pdtt_bu` -> `master_badan_usaha(id_bu)` `ON DELETE SET NULL ON UPDATE CASCADE` (opsional, terisi jika nama cocok di master) |
| `nama_badan_usaha` | `VARCHAR(150)` | `NO` | — | Nama perusahaan dari Excel/input |
| `bulan` | `ENUM('Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember')` | `NO` | — | Bulan rekonsiliasi |
| `tahun` | `SMALLINT UNSIGNED` | `NO` | — | Tahun rekonsiliasi (`2000..2100`) |
| `jml_pekerja_bpjs` | `INT UNSIGNED` | `NO` | `0` | Jumlah pekerja tercatat di BPJS |
| `tagihan_iuran_bpjs` | `DECIMAL(16,2)` | `NO` | `0.00` | Tagihan iuran BPJS |
| `iuran_dibayar_bpjs` | `DECIMAL(16,2)` | `NO` | `0.00` | Iuran dibayar BPJS |
| `jml_pekerja_bu` | `INT UNSIGNED` | `NO` | `0` | Jumlah pekerja versi BU |
| `tagihan_iuran_bu` | `DECIMAL(16,2)` | `NO` | `0.00` | Tagihan iuran versi BU |
| `iuran_dibayar_bu` | `DECIMAL(16,2)` | `NO` | `0.00` | Iuran dibayar versi BU |
| `jml_pekerja_rekonsiliasi` | `INT UNSIGNED` | `NO` | `0` | Jumlah pekerja hasil rekon |
| `tagihan_iuran_rekonsiliasi` | `DECIMAL(16,2)` | `NO` | `0.00` | Tagihan iuran hasil rekon |
| `koreksi_tagihan` | `DECIMAL(16,2)` | `NO` | `0.00` | Koreksi tagihan (`tag_bu - dib_bu` / rumus BAR) |
| `selisih_kurang_lebih` | `DECIMAL(16,2)` | `NO` | `0.00` | Selisih kurang/lebih bayar |
| `disimpan_oleh` | `INT UNSIGNED` | `YES` | `NULL` | `FOREIGN KEY fk_pdtt_user` -> `users(id)` `ON DELETE SET NULL ON UPDATE CASCADE` |
| `waktu_simpan` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

- **Indeks & Constraint**:
  - `UNIQUE KEY uq_rekap_pdtt_periode (nama_badan_usaha, bulan, tahun)` — menjamin *upsert* per perusahaan-bulan-tahun aman dari duplikasi.
  - `KEY idx_rekap_pdtt_tahun_bu (tahun, nama_badan_usaha)`
  - `KEY idx_rekap_pdtt_id_bu (id_bu)`

---

#### Kelompok D — Modul Yanfaskes / Rekredensialing (11 Tabel)

##### 13. `rk_faskes`
Master fasilitas kesehatan tingkat pertama (**FKTP**) dan tingkat lanjut (**FKRTL**) per periode tahun.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `kode` | `VARCHAR(20)` | `NO` | — | Kode faskes BPJS |
| `nama` | `VARCHAR(150)` | `NO` | — | Nama fasilitas kesehatan |
| `kab_kota` | `VARCHAR(60)` | `YES` | `NULL` | Kabupaten/Kota |
| `kecamatan` | `VARCHAR(60)` | `YES` | `NULL` | Kecamatan |
| `kelurahan` | `VARCHAR(60)` | `YES` | `NULL` | Kelurahan/Desa |
| `alamat` | `VARCHAR(255)` | `YES` | `NULL` | Alamat lengkap |
| `tipe` | `VARCHAR(40)` | `YES` | `NULL` | Tipe faskes (Puskesmas, Klinik Pratama, RS Umum, RS Khusus, dll.) |
| `jumlah_peserta` | `INT UNSIGNED` | `YES` | `NULL` | Jumlah peserta terdaftar |
| `status_berkas` | `ENUM('LENGKAP','TIDAK LENGKAP','BELUM')` | `NO` | `'BELUM'` | Status berkas manual |
| `pengiriman` | `VARCHAR(60)` | `YES` | `NULL` | Status pengiriman berkas |
| `jadwal` | `VARCHAR(60)` | `YES` | `NULL` | Jadwal rekredensialing |
| `pic` | `VARCHAR(100)` | `YES` | `NULL` | Nama PIC pemeriksa |
| `jenis` | `ENUM('FKTP','FKRTL')` | `NO` | `'FKTP'` | Kategori fasilitas |
| `tahun` | `SMALLINT UNSIGNED` | `NO` | — | Tahun periode rekredensialing (diisi eksplisit) |
| `catatan_rekred` | `TEXT` | `YES` | `NULL` | Catatan hasil rekredensialing |
| `created_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |
| `diubah_pada` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

- **Indeks**:
  - `UNIQUE KEY uq_rk_faskes_kode_tahun (kode, tahun)`
  - `KEY idx_rk_faskes_tahun_jenis_status (tahun, jenis, status_berkas)`
  - `KEY idx_rk_faskes_tahun_jenis_kab (tahun, jenis, kab_kota)`
  - `KEY idx_rk_faskes_tipe (tipe)`

##### 14. `rk_item`
Master butir pemeriksaan FKTP (kolom Excel 13..104).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `kolom_no` | `SMALLINT UNSIGNED` | `NO` | — | `UNIQUE KEY uq_rk_item_kolom (kolom_no)` |
| `kelompok` | `ENUM('DOKUMEN','USG','ALAT','OBAT','KOMITMEN')` | `NO` | — | Kelompok butir |
| `nama` | `VARCHAR(255)` | `NO` | — | Nama butir bersih (tanpa awalan `[A01]`) |
| `header_asli` | `TEXT` | `YES` | `NULL` | Nama kolom asli untuk ekspor CSV 105 kolom |
| `wajib` | `TINYINT(1)` | `NO` | `1` | `1` = dihitung pada kelengkapan wajib; `0` = dikecualikan (`KEY idx_rk_item_kel_wajib (kelompok, wajib)`) |

##### 15. `rk_faskes_item`
Nilai butir checklist FKTP per faskes (pola EAV).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `faskes_id` | `INT UNSIGNED` | `NO` | — | `PRIMARY KEY` bagian 1; `FOREIGN KEY fk_rk_fi_f` -> `rk_faskes(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `item_id` | `INT UNSIGNED` | `NO` | — | `PRIMARY KEY` bagian 2; `FOREIGN KEY fk_rk_fi_i` -> `rk_item(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `nilai` | `VARCHAR(255)` | `NO` | — | Nilai isian (`ADA`, `TIDAK`, `1`, `0`, atau teks/tanggal) |

- **Indeks**: `KEY idx_rk_fi_item_nilai (item_id, nilai(20))` untuk mempercepat agregasi *Top Butir Tidak Ada*.

##### 16. `rk_fkrtl_item`
Master 114 butir checklist FKRTL (Bagian A–E, tipe `INPUT`/`JUDUL`/`CATATAN`).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `urut` | `SMALLINT UNSIGNED` | `NO` | — | `UNIQUE KEY uq_rk_fkrtl_item_urut (urut)` |
| `bagian` | `CHAR(1)` | `NO` | — | `'A'`..`'E'` (`KEY idx_rk_fkrtl_bagian_tipe (bagian, tipe)`) |
| `sub` | `VARCHAR(4)` | `NO` | `''` | `'I'` (administrasi) / `'II'` (teknis) / `''` |
| `grup` | `VARCHAR(80)` | `NO` | `''` | Sub-judul grup |
| `nomor` | `VARCHAR(10)` | `NO` | `''` | Nomor butir |
| `level` | `TINYINT UNSIGNED` | `NO` | `1` | Tingkat indentasi (`1..3`) |
| `tipe` | `ENUM('INPUT','JUDUL','CATATAN')` | `NO` | — | Jenis baris |
| `teks` | `TEXT` | `NO` | — | Teks persyaratan |

##### 17. `rk_fkrtl_nilai`
Nilai checklist FKRTL per rumah sakit dan butir `INPUT`.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `faskes_id` | `INT UNSIGNED` | `NO` | — | `PRIMARY KEY` bagian 1; `FOREIGN KEY fk_rk_fn_f` -> `rk_faskes(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `item_id` | `INT UNSIGNED` | `NO` | — | `PRIMARY KEY` bagian 2; `FOREIGN KEY fk_rk_fn_i` -> `rk_fkrtl_item(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `nilai` | `ENUM('ADA','TIDAK')` | `NO` | — | Status pemenuhan butir |

- **Indeks**: `KEY idx_rk_fn_item_nilai (item_id, nilai)`.

##### 18. `rk_fkrtl_layanan`
Menandai layanan tambahan (`B` Hemodialisa, `C` Cathlab, `D` Kemoterapi, `E` Radioterapi) yang diselenggarakan FKRTL.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `faskes_id` | `INT UNSIGNED` | `NO` | — | `PRIMARY KEY` bagian 1; `FOREIGN KEY fk_rk_fl_f` -> `rk_faskes(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `bagian` | `ENUM('B','C','D','E')` | `NO` | — | `PRIMARY KEY` bagian 2 |

##### 19. `rk_fkrtl_profil`
Profil tim rekredensialing dan skor kepatuhan FKRTL (relasi 1-to-1 dengan `rk_faskes`).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `faskes_id` | `INT UNSIGNED` | `NO` | — | `PRIMARY KEY`; `FOREIGN KEY fk_rk_fp_f` -> `rk_faskes(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `skor_kepatuhan` | `DECIMAL(4,1)` | `YES` | `NULL` | Skor kepatuhan `0.0..100.0` |
| `tgl_jadwal` | `DATE` | `YES` | `NULL` | Tanggal jadwal kunjungan |
| `waktu_jadwal` | `VARCHAR(40)` | `YES` | `NULL` | Jam jadwal kunjungan |
| `tim_ketua` | `VARCHAR(60)` | `YES` | `NULL` | Ketua tim |
| `tim_telp` | `VARCHAR(30)` | `YES` | `NULL` | Telepon tim |
| `tim_anggota` | `VARCHAR(200)` | `YES` | `NULL` | Daftar anggota tim |
| `diubah_pada` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

##### 20. `rk_berkas`
Metadata berkas lampiran per butir dokumen FKTP dan FKRTL (file fisik disimpan di luar `public/`).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `faskes_id` | `INT UNSIGNED` | `NO` | — | `FOREIGN KEY fk_rk_berkas_f` -> `rk_faskes(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `jenis` | `ENUM('FKTP','FKRTL')` | `NO` | — | Penentu tabel sumber `item_id` (`FKTP` -> `rk_item.id`; `FKRTL` -> `rk_fkrtl_item.id`) |
| `item_id` | `INT UNSIGNED` | `NO` | — | ID butir dokumen (divalidasi terhadap tabel target di lapisan Service sebelum insert) |
| `nama_asli` | `VARCHAR(255)` | `NO` | — | Nama berkas asli saat diunggah |
| `nama_file` | `VARCHAR(255)` | `NO` | — | `UNIQUE KEY uq_rk_berkas_file (nama_file)` — nama acak unik di `storage/uploads/berkas/` |
| `mime_type` | `VARCHAR(100)` | `NO` | `'application/octet-stream'` | MIME nyata hasil deteksi `finfo_file()` |
| `ukuran` | `INT UNSIGNED` | `NO` | `0` | Ukuran berkas dalam byte |
| `diunggah_oleh` | `INT UNSIGNED` | `YES` | `NULL` | `FOREIGN KEY fk_rk_berkas_user` -> `users(id)` `ON DELETE SET NULL ON UPDATE CASCADE` |
| `diunggah_pada` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |

- **Indeks**: `KEY idx_rk_berkas_item (faskes_id, jenis, item_id)`, `KEY idx_rk_berkas_user (diunggah_oleh)`.
- **Catatan Penghapusan File Fisik**: Karena `ON DELETE CASCADE` di database menghapus baris `rk_berkas` saat `rk_faskes` dihapus, Service penghapusan faskes wajib mengambil daftar `nama_file` terkait *sebelum* mengeksekusi `DELETE FROM rk_faskes`, lalu menghapus file fisiknya di disk setelah `commit()`.

##### 21. `rk_penunjang`
Master faskes penunjang/jejaring (**APOTEK**, **LAB**, **OPTIK**) per tahun.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `jenis` | `ENUM('APOTEK','LAB','OPTIK')` | `NO` | — | Kategori penunjang |
| `tahun` | `SMALLINT UNSIGNED` | `NO` | — | Tahun periode (diisi eksplisit) |
| `kode_faskes` | `VARCHAR(40)` | `NO` | — | Kode faskes penunjang |
| `nama_faskes` | `VARCHAR(200)` | `NO` | — | Nama faskes penunjang |
| `kab_kota` | `VARCHAR(120)` | `NO` | `''` | Kabupaten/Kota |
| `alamat` | `VARCHAR(255)` | `YES` | `NULL` | Alamat (terutama untuk `LAB`) |
| `kecamatan` | `VARCHAR(120)` | `YES` | `NULL` | Kecamatan |
| `kelurahan` | `VARCHAR(120)` | `YES` | `NULL` | Kelurahan |
| `berkas_status` | `ENUM('BELUM','LENGKAP','TIDAK_LENGKAP')` | `NO` | `'BELUM'` | Status berkas awal (menggantikan `''` dengan `'BELUM'`) |
| `self_assessment` | `VARCHAR(60)` | `NO` | `''` | Nilai self assessment (`APOTEK`) |
| `tgl_rekredensialing` | `DATE` | `YES` | `NULL` | Tanggal rekredensialing (`APOTEK`) |
| `rekred_berkas_status` | `ENUM('BELUM','LENGKAP','TIDAK_LENGKAP')` | `NO` | `'BELUM'` | Status berkas rekredensialing (`APOTEK`) |
| `created_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |
| `updated_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | — |

- **Indeks**: `UNIQUE KEY uq_rk_penunjang_jkt (jenis, kode_faskes, tahun)`, `KEY idx_rk_penunjang_tahun_jenis (tahun, jenis, kab_kota)`, `KEY idx_rk_penunjang_status (tahun, jenis, berkas_status)`.

##### 22. `rk_penunjang_nilai`
Nilai per item dokumen penunjang (`k_1..k_9` atau `k_1..k_6`).

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `penunjang_id` | `INT UNSIGNED` | `NO` | — | `FOREIGN KEY fk_rpn_p` -> `rk_penunjang(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `item_key` | `VARCHAR(40)` | `NO` | — | Kode item (`k_1` s.d. `k_9`) |
| `status` | `ENUM('ADA','TIDAK_ADA')` | `YES` | `NULL` | `NULL` = belum diperiksa (menggantikan `''`) |
| `tanggal` | `DATE` | `YES` | `NULL` | Tanggal masa berlaku/dokumen |
| `catatan` | `VARCHAR(255)` | `YES` | `NULL` | Catatan per butir |

- **Indeks**: `UNIQUE KEY uq_rpn_pi (penunjang_id, item_key)`.

##### 23. `rk_penunjang_berkas`
Metadata berkas lampiran per item faskes penunjang.

| Kolom | Tipe Data | Null | Default | Kunci / Keterangan |
| --- | --- | :---: | --- | --- |
| `id` | `INT UNSIGNED` | `NO` | `AUTO_INCREMENT` | `PRIMARY KEY` |
| `penunjang_id` | `INT UNSIGNED` | `NO` | — | `FOREIGN KEY fk_rpb_p` -> `rk_penunjang(id)` `ON DELETE CASCADE ON UPDATE CASCADE` |
| `jenis` | `ENUM('APOTEK','LAB','OPTIK')` | `NO` | — | Jenis penunjang |
| `item_key` | `VARCHAR(40)` | `NO` | — | Kode item (`k_1`..`k_9`) |
| `nama_asli` | `VARCHAR(255)` | `NO` | — | Nama berkas asli |
| `nama_simpan` | `VARCHAR(255)` | `NO` | — | `UNIQUE KEY uq_rpb_simpan (nama_simpan)` — nama acak di `storage/uploads/penunjang/` |
| `mime_type` | `VARCHAR(120)` | `NO` | — | MIME nyata hasil `finfo_file()` |
| `ukuran` | `BIGINT UNSIGNED` | `NO` | `0` | Ukuran berkas (byte) |
| `uploaded_by` | `INT UNSIGNED` | `YES` | `NULL` | `FOREIGN KEY fk_rpb_user` -> `users(id)` `ON DELETE SET NULL ON UPDATE CASCADE` (diseragamkan ke `INT UNSIGNED`) |
| `created_at` | `TIMESTAMP` | `NO` | `CURRENT_TIMESTAMP` | — |

- **Indeks**: `KEY idx_rpb_p (penunjang_id, item_key)`, `KEY idx_rpb_user (uploaded_by)`.

---

### 2.4 Matriks Kebijakan Aturan Hapus (*Referential Integrity Actions*)

| Hubungan (Induk -> Anak) | Aturan `ON DELETE` | Aturan `ON UPDATE` | Rasional Bisnis |
| --- | :---: | :---: | --- |
| `users` -> `pengaturan`, `participants`, `message_templates`, `message_log`, `rekap_pdtt_bu`, `rk_berkas`, `rk_penunjang_berkas` | `SET NULL` | `CASCADE` | Histori transaksi, BAR, peserta, log blast, dan lampiran **tidak boleh hilang** hanya karena akun staf dihapus. |
| `participants` -> `message_log` | `CASCADE` | `CASCADE` | Log pengiriman milik peserta ikut bersih saat data peserta direset/dihapus. |
| `officers` -> `message_log` | `SET NULL` | `CASCADE` | Log pengiriman masa lalu tetap tersimpan meski master officer dihapus (disarankan nonaktif saja). |
| `officers` -> `pkp_rekap_bu` | `RESTRICT` | `CASCADE` | Melindungi histori rekap bulanan PPU BU agar tidak terhapus tidak sengaja bersama master petugas. |
| `master_badan_usaha` -> `master_sub_unit` | `CASCADE` | `CASCADE` | Sub unit adalah bagian tak terpisahkan dari entitas Badan Usaha induk. |
| `master_badan_usaha` -> `rekap_pdtt_bu` | `SET NULL` | `CASCADE` | Menghapus BU dari master tidak boleh menghapus histori resmi Berita Acara Rekonsiliasi (BAR) yang sudah terbentuk. |
| `rk_faskes` -> `rk_faskes_item`, `rk_fkrtl_nilai`, `rk_fkrtl_layanan`, `rk_fkrtl_profil`, `rk_berkas` | `CASCADE` | `CASCADE` | Seluruh checklist, layanan, profil, dan metadata berkas milik faskes terhapus otomatis saat faskes dihapus (file fisik dibersihkan Service). |
| `rk_item` -> `rk_faskes_item` | `CASCADE` | `CASCADE` | Menghapus butir master membersihkan nilai anak terkait. |
| `rk_fkrtl_item` -> `rk_fkrtl_nilai` | `CASCADE` | `CASCADE` | Menghapus butir master membersihkan nilai anak terkait. |
| `rk_penunjang` -> `rk_penunjang_nilai`, `rk_penunjang_berkas` | `CASCADE` | `CASCADE` | Seluruh nilai dan metadata lampiran terhapus otomatis saat faskes penunjang dihapus (file fisik dibersihkan Service). |

---

## 3. Desain Sistem Auto Migrasi, Seeder & Rollback (PHP >= 8.1 MVC Kustom)

### 3.1 Struktur Direktori Database & Utilitas CLI

```text
database/
├── migrations/
│   ├── 2026_01_01_000001_create_users_and_pengaturan_tables.php
│   ├── 2026_01_01_000002_create_pkp_tables.php
│   ├── 2026_01_01_000003_create_kepesertaan_tables.php
│   ├── 2026_01_01_000004_create_yanfaskes_fktp_fkrtl_tables.php
│   └── 2026_01_01_000005_create_yanfaskes_penunjang_tables.php
├── seeders/
│   ├── CoreSeeder.php
│   ├── FkrtlItemSeeder.php
│   ├── FktpItemSeeder.php
│   ├── MessageTemplateSeeder.php
│   └── DemoSeeder.php
└── legacy/                     # Arsip referensi database.sql lama (di luar public/)
bin/
└── console                     # Skrip CLI PHP >= 8.1 (migrate, seed, rollback, status, make:admin)
```

---

### 3.2 Tabel Pelacak Migrasi (`schema_migrations`) & Kontrak Kelas

#### A. Konvensi Penamaan File & Kelas Migrasi
- **Penamaan Berkas**: `YYYY_MM_DD_NNNNNN_deskripsi_aksi_snake_case.php`
  - Contoh: `2026_01_01_000001_create_users_and_pengaturan_tables.php`.
  - Diurutkan secara leksikografis (`sort($files, SORT_STRING)`), sehingga urutan eksekusi 100% deterministik: tabel induk (`users`, `officers`, `master_badan_usaha`, `rk_faskes`, `rk_item`, `rk_fkrtl_item`, `rk_penunjang`) selalu dibuat sebelum tabel anak yang memiliki Foreign Key.
- **Kontrak Interface PHP 8.1+**: Setiap berkas migrasi mengembalikan **anonymous class** yang mengimplementasikan `App\Database\MigrationInterface` (menghindari benturan nama kelas global saat memuat banyak berkas migrasi):

```php
<?php
declare(strict_types=1);

namespace App\Database;

use PDO;

interface MigrationInterface
{
    public function up(PDO $pdo): void;
    public function down(PDO $pdo): void;
}
```

Contoh struktur berkas `2026_01_01_000003_create_kepesertaan_tables.php`:

```php
<?php
declare(strict_types=1);

use App\Database\MigrationInterface;

return new class implements MigrationInterface {
    public function up(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS master_badan_usaha (
                id_bu INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nama_badan_usaha VARCHAR(150) NOT NULL,
                nib VARCHAR(13) NULL,
                npwp VARCHAR(16) NULL,
                alamat TEXT NOT NULL,
                nama_pimpinan VARCHAR(100) NOT NULL,
                email VARCHAR(100) NOT NULL,
                no_hp VARCHAR(20) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bu_nama (nama_badan_usaha),
                KEY idx_bu_nib (nib),
                KEY idx_bu_npwp (npwp)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
        // ... diikuti master_sub_unit dan rekap_pdtt_bu
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE IF EXISTS rekap_pdtt_bu');
        $pdo->exec('DROP TABLE IF EXISTS master_sub_unit');
        $pdo->exec('DROP TABLE IF EXISTS master_badan_usaha');
    }
};
```

#### B. Urutan Eksekusi Idempoten & Pencegahan Konflik
1. **Pastikan Database & Tabel Pelacak Ada**:
   - Jika dijalankan lewat CLI `migrate` atau wizard setup pertama, sistem dapat memeriksa koneksi server terlebih dahulu dan membuat database (`CREATE DATABASE IF NOT EXISTS ... CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`) bila user DB memiliki izin, atau memberi panduan 1 baris jika izin terbatas.
   - Jalankan `CREATE TABLE IF NOT EXISTS schema_migrations (...)` terlebih dahulu.
2. **Advisory Lock (Pencegahan *Race Condition*)**:
   - Sebelum membaca dan menjalankan migrasi tertunda, `MigrationRunner` memanggil:
     `SELECT GET_LOCK('simonev_bpjs_migrate_lock', 10)`
   - Jika mengembalikan `0`, proses menunggu/berhenti dengan pesan aman *"Migrasi sedang dijalankan oleh proses lain"*. Lock selalu dilepas di blok `finally` dengan `RELEASE_LOCK('simonev_bpjs_migrate_lock')`.
3. **Deteksi Migrasi Tertunda & Validasi Checksum**:
   - Baca daftar `version, checksum` dari `schema_migrations`.
   - Bandingkan dengan daftar berkas di `database/migrations/*.php` yang sudah diurutkan.
   - Untuk berkas yang sudah tercatat di `schema_migrations`: hitung `hash_file('sha256', $file)`; jika berbeda dari `checksum` tersimpan, tampilkan peringatan integritas (tidak langsung mengeksekusi ulang).
   - Untuk berkas yang belum tercatat: hitung `batch = MAX(batch) + 1`, jalankan `up($pdo)`, catat waktu eksekusi (`execution_ms`), lalu simpan ke `schema_migrations`.
4. **Aturan Isolasi DDL MySQL/MariaDB**:
   - Karena MySQL/MariaDB melakukan *implicit commit* pada pernyataan DDL (`CREATE TABLE`, `ALTER TABLE`, `DROP TABLE`), jangan membungkus DDL di dalam transaksi PDO yang diasumsikan dapat di-`rollBack()` otomatis saat error.
   - Sebaliknya, setiap berkas migrasi harus **ringkas dan atomik per domain** (atau satu perubahan `ALTER` per berkas) serta menggunakan klausa defensif (`CREATE TABLE IF NOT EXISTS`, `DROP TABLE IF EXISTS`) dan mencatat ke `schema_migrations` hanya setelah `up()` selesai tanpa exception.

#### C. Mekanisme Auto-Migrate yang Aman untuk Pemula (XAMPP / Laragon)
Untuk menjembatani kenyamanan programmer pemula sekaligus keamanan operasional:
1. **Jalur CLI (Utama & Direkomendasikan)**:
   - Tersedia skrip `php bin/console migrate` dan shortcut `composer db:migrate` (plus `composer setup` yang menjalankan `migrate` + `CoreSeeder`).
2. **Jalur Auto-Migrate Terkontrol untuk Pemula (`AUTO_MIGRATE`)**:
   - Di `.env`: `AUTO_MIGRATE=true` hanya berlaku bila `APP_ENV=local` (di `APP_ENV=production`, `AUTO_MIGRATE` **wajib diabaikan / ditolak**).
   - **Efisiensi tanpa overhead tiap request**: Saat `AUTO_MIGRATE=true` di lingkungan lokal, *boot check* cukup menjalankan query ringan `SELECT COUNT(*) FROM schema_migrations` (atau mengecek berkas penanda versi lokal ter-cache di `storage/framework/migrations.cache` yang diinvalidasi otomatis bila daftar file `database/migrations/` berubah). Hanya jika ada migrasi baru yang belum tereksekusi barulah `MigrationRunner` mengambil `GET_LOCK(...)`, menjalankan migrasi tertunda, dan otomatis menjalankan `CoreSeeder` yang idempoten.
   - **Halaman Setup Pemula (`/setup`)**: Jika tabel `users` masih kosong (instalasi baru di XAMPP/Laragon) dan `SETUP_KEY` valid, halaman `/setup` menampilkan *Preflight Check* (versi PHP >= 8.1, ekstensi `pdo_mysql`/`mbstring`/`fileinfo`/`zip`, status koneksi DB, tombol **"Jalankan Migrasi & Seeder Inti"** bila belum bermigrasi, lalu form pembuatan akun Admin pertama).

---

### 3.3 Desain Seeder Terpisah: `CoreSeeder` vs `DemoSeeder`

Pemisahan seeder mencegah kebocoran data pegawai/faskes asli ke repositori maupun demo laporan kampus, sekaligus menjamin sistem selalu memiliki data master referensi untuk bekerja.

| Aspek | `CoreSeeder` (Wajib untuk Semua Lingkungan) | `DemoSeeder` (Opsional / Khusus Demo & Laporan) |
| --- | --- | --- |
| **Tujuan** | Menyiapkan data referensi sistem agar aplikasi 100% fungsional setelah instalasi kosong. | Mengisi data fiktif yang realistis untuk demonstrasi, pengujian fitur, dan tangkapan layar laporan kampus. |
| **Kapan Dijalankan** | Otomatis saat `composer setup` / `php bin/console db:seed` / setup awal; aman dijalankan di `local` maupun `production`. | **Hanya** saat dipanggil eksplisit (`php bin/console db:seed --class=DemoSeeder` atau `php bin/console db:seed --demo`), dan **diblokir di `APP_ENV=production`** kecuali dengan `--force`. |
| **Isi Data** | 1. **`FkrtlItemSeeder`**: 114 baris master `rk_fkrtl_item` (Bagian A–E).<br>2. **`FktpItemSeeder`**: Master butir `rk_item` (kolom 13..104 lengkap dengan `kelompok`, `nama` bersih, `header_asli`, dan flag `wajib`).<br>3. **`MessageTemplateSeeder`**: 3 template pesan default PKP (`siblast`, `autodebit`, `rehab`).<br>4. **`pengaturan` (opsional / fallback)**: Mengisi parameter default perhitungan iuran & label BAR generik jika tabel `pengaturan` kosong (tanpa nama pejabat riil hardcoded; diisi nama jabatan generik atau `Kepala Cabang` yang dapat diubah Admin). | 1. **`officers` & `pkp_rekap_bu` dummy**: 5 petugas fiktif (`Petugas Telekolekting A..E`) beserta target & angka capaian simulasi.<br>2. **`rekap_pn` dummy**: Rekap PPU PN periode tahun/bulan berjalan fiktif.<br>3. **`participants` dummy**: 10–15 peserta contoh di `siblast`, `autodebit`, `rehab` (nomor kartu/HP/email fiktif pola `0800...` / `@contoh.test`).<br>4. **`master_badan_usaha`, `master_sub_unit`, `rekap_pdtt_bu` dummy**: 3–5 perusahaan contoh (mis. `PT Contoh Sejahtera`, `CV Maju Bersama`, NIB/NPWP pola uji, sub unit, dan BAR simulasi).<br>5. **`rk_faskes`, `rk_fkrtl_profil`, `rk_fkrtl_nilai`, `rk_fkrtl_layanan`, `rk_faskes_item` dummy**: Contoh FKTP (`PKM CONTOH 01..05`) dan 12 RS contoh (`RS CONTOH 01..12` setara `data_contoh_fkrtl.sql`).<br>6. **`rk_penunjang` & `rk_penunjang_nilai` dummy**: Contoh Apotek, Lab, dan Optik fiktif (menggantikan data faskes nyata di `penunjang_lib.php`). |
| **Akun Pengguna Awal** | **TIDAK membuat akun admin dengan password hardcoded!** Akun Admin pertama dibuat melalui:<br>1) Wizard Web `/setup` dengan verifikasi `SETUP_KEY` dari `.env` (otomatis terkunci `403` begitu 1 user ada), **atau**<br>2) Perintah CLI interaktif `php bin/console make:admin` (meminta username, nama, dan password min. 8 karakter dengan input tersembunyi). | Hanya di `APP_ENV=local` (jika diminta lewat opsi `--with-users`), dapat membuat akun contoh per divisi (`pkp_demo`, `kepesertaan_demo`, `yanfaskes_demo`) dengan **password acak kriptografis** (`bin2hex(random_bytes(8))`) yang dicetak **sekali** ke layar terminal saat eksekusi CLI (tidak pernah disimpan plaintext di kode sumber). |
| **Idempotensi** | Wajib 100% idempoten (`INSERT INTO ... ON DUPLICATE KEY UPDATE` berdasarkan `urut`, `kolom_no`, `module_key`, `kunci`). | Idempoten berbasis kunci unik (`nama`, `import_key`, `(kode, tahun)`, `(jenis, kode_faskes, tahun)`). |

---

### 3.4 Strategi & Aturan Keamanan Rollback

Mendukung perintah CLI terstruktur di `bin/console` (dan alias skrip Composer):

| Perintah CLI | Alias Composer | Perilaku Teknis |
| --- | --- | --- |
| `php bin/console migrate:status` | `composer db:status` | Menampilkan tabel daftar migrasi: status (`Ran` / `Pending`), nomor `Batch`, waktu eksekusi, dan indikator jika checksum berkas berubah. |
| `php bin/console migrate` | `composer db:migrate` | Menjalankan seluruh migrasi berstatus `Pending` secara berurutan dan mencatatnya ke `schema_migrations` dalam satu nomor `batch` baru. |
| `php bin/console migrate:rollback` | `composer db:rollback` | Membatalkan seluruh migrasi pada **`batch` terakhir** (`SELECT MAX(batch) FROM schema_migrations`) secara urutan terbalik (`ORDER BY id DESC`), memanggil `down($pdo)`, lalu menghapus barisnya dari `schema_migrations`. |
| `php bin/console migrate:rollback --step=N` | `composer db:rollback -- --step=N` | Membatalkan tepat **N langkah migrasi terakhir** (lintas batch jika perlu) berdasarkan `ORDER BY id DESC LIMIT N`. |
| `php bin/console migrate:reset` | `composer db:reset` | Memanggil `down($pdo)` untuk **seluruh** migrasi yang tercatat (urutan terbalik sampai `schema_migrations` kosong). |
| `php bin/console migrate:fresh` | `composer db:fresh` | Menjatuhkan seluruh tabel di database (`SET FOREIGN_KEY_CHECKS = 0` -> drop semua tabel -> `SET FOREIGN_KEY_CHECKS = 1`), lalu menjalankan `migrate` dari awal. Dapat digabung dengan `--seed` atau `--demo`. |

#### Aturan Keamanan Rollback (Wajib Diterapkan di `MigrationRunner`)
1. **Blokir Eksekusi via HTTP/Browser**: Operasi `rollback`, `reset`, dan `fresh` **dilarang keras** diekspos sebagai endpoint web/HTTP; hanya boleh dijalankan lewat terminal CLI.
2. **Proteksi Lingkungan Produksi (`APP_ENV=production`)**:
   - `migrate:fresh` dan `migrate:reset` **ditolak mutlak** saat `APP_ENV=production` kecuali menyertakan `--force` **dan** pengguna mengetik ulang nama `DB_NAME` secara interaktif sebagai konfirmasi ganda.
   - `migrate:rollback` saat `APP_ENV=production` wajib menampilkan daftar migrasi yang akan dibatalkan beserta risiko kehilangan data kolom/tabel, serta meminta konfirmasi interaktif `[y/N]` dan flag `--force`.
3. **Backup Pra-Rollback Otomatis (Opsional/Direkomendasikan)**: Sebelum mengeksekusi `down()` pada `rollback` atau `reset` di non-testing, CLI mencetak pengingat atau menawarkan dump ke `storage/backups/pre-rollback-YYYYMMDD-HHMMSS.sql` jika `mysqldump` tersedia di sistem.
4. **Penanganan Kegagalan di Tengah Rollback**: Hanya menghapus catatan dari `schema_migrations` *setelah* metode `down($pdo)` pada berkas tersebut berhasil; jika gagal di langkah ke-2 dari 3, langkah ke-1 sudah bersih tercatat ter-rollback dan pesan error menunjukkan berkas mana yang perlu diperbaiki.

---

## 4. Rencana Migrasi Data dari Database Lama `simonev_bpjs` ke Skema Baru

Jika sudah terdapat database `simonev_bpjs` lama yang berisi data operasional (dari aplikasi prosedural saat ini), gunakan strategi **migrasi berdampingan (*side-by-side*)** agar database lama tetap utuh 100% selama proses transisi.

### 4.1 Langkah 1 — Backup Penuh & Pemeriksaan Pra-Migrasi
1. **Hentikan penulisan sementara** (aktifkan mode pemeliharaan / tutup akses aplikasi lama).
2. **Buat cadangan penuh** database lama dan berkas unggahan fisik:
   - Via CLI XAMPP/Laragon (Windows / Linux):
     ```bash
     mysqldump -h 127.0.0.1 -u root -p --single-transaction --routines --triggers simonev_bpjs > backup_simonev_bpjs_lama_$(date +%Y%m%d_%H%M%S).sql
     ```
   - Atau via **phpMyAdmin** -> pilih `simonev_bpjs` -> tab **Export** -> metode *Custom* -> pastikan struktur & data tercentang -> *Go*.
   - Salin folder `yanfaskes/uploads/` ke lokasi cadangan, lalu pindahkan ke `storage/uploads/` pada struktur MVC baru.
3. **Catat jumlah baris (*baseline*)** dari seluruh tabel lama sebelum migrasi untuk pembandingan akhir.

---

### 4.2 Langkah 2 — Persiapan Database Target & Skema Bersih
1. Buat database baru berdampingan, misalnya `simonev_bpjs_v2`:
   ```sql
   CREATE DATABASE simonev_bpjs_v2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Arahkan `.env` sementara ke `DB_NAME=simonev_bpjs_v2` dan jalankan seluruh migrasi baru:
   ```bash
   php bin/console migrate
   ```
   *(Catatan: Untuk migrasi data lama, **jangan** menjalankan `DemoSeeder` agar tidak mencemari data riil dengan data dummy. Cukup pastikan struktur kosong siap menerima data dari database lama).*

---

### 4.3 Langkah 3 — Peta Transformasi & Script Migrasi Data (ETL SQL)

Matikan sementara pemeriksaan FK hanya selama sesi transfer data massal (`SET FOREIGN_KEY_CHECKS = 0;`), lalu aktifkan kembali dan validasi integritas setelah selesai. Asumsikan `simonev_bpjs` adalah DB lama dan `simonev_bpjs_v2` adalah DB target:

| Tabel Sumber (`simonev_bpjs`) | Tabel Tujuan (`simonev_bpjs_v2`) | Aturan Transformasi Data |
| --- | --- | --- |
| `users` | `users` | Salin 1:1; jika DB lama belum memiliki kolom `id_petugas`/`unit_kerja`, isi `NULL`. Pastikan `gagal` negatif (jika ada) di-clamp `>= 0`. |
| `pengaturan` | `pengaturan` | Salin kunci aktif (`umk`, `batas_atas`, `tarif_persen`, `judul_1..3`, `kota_ttd`, `jabatan_1..2`, `pejabat_bpjs`). Petakan kunci lama (`batas_bawah_umk` -> `umk`, dll.) bila masih ada; **buang** kunci internal lama `rk_tahun_migrated_2026`. |
| `officers` | `officers` & `pkp_rekap_bu` | **Pecah 2 tabel**: (1) `officers` menerima `id, nama, jabatan, target, sort_order`; (2) `pkp_rekap_bu` menerima `officer_id = officers.id`, `tahun = YEAR(CURDATE())`, `bulan = MONTH(CURDATE())` (atau periode aktif saat cutover), `iuran_bu`, `m1..m5`. |
| `rekap_pn` | `rekap_pn` | Salin baris `id=1` dan tambahkan `tahun = YEAR(CURDATE())`, `bulan = MONTH(CURDATE())`. |
| `participants` | `participants` | Salin 1:1; `created_by` diset `NULL`. |
| `message_templates` | `message_templates` | Salin 1:1; `updated_by` diset `NULL`. |
| `message_log` | `message_log` | Salin hanya baris yang `participant_id` valid di `participants`; `officer_id` yang tidak ada di `officers` diubah ke `NULL`; `sent_by` diset `NULL`. |
| `master_badan_usaha` | `master_badan_usaha` | Salin 1:1; bersihkan `nib` & `npwp` menjadi angka saja (`NULL` jika kosong setelah dibersihkan). |
| `master_sub_unit` | `master_sub_unit` | Salin hanya baris yang `id_bu` masih ada di `master_badan_usaha` (membersihkan *orphan* akibat tidak adanya FK di skema lama). |
| `rekap_pdtt_bu` | `rekap_pdtt_bu` | 1) Konversi `DOUBLE` ke `DECIMAL(16,2)` (`ROUND(..., 2)`).<br>2) Isi `tahun = YEAR(waktu_simpan)` jika `tahun = 0` atau belum ada kolom `tahun`.<br>3) Jika ada duplikat `(nama_badan_usaha, bulan, tahun)`, ambil baris terbaru (`MAX(id_rekap)`).<br>4) Cocokkan opsional `id_bu` dengan `master_badan_usaha` berdasarkan `LOWER(TRIM(nama_badan_usaha))` (bila unik). |
| `rk_faskes` | `rk_faskes` | Salin 1:1; jika ada `tahun = 0`, set ke `2026`. |
| `rk_item` | `rk_item` | Salin 1:1; bersihkan awalan `[A01] ` pada `nama`; jika kolom `wajib` belum ada di DB lama, default `1`. |
| `rk_faskes_item` | `rk_faskes_item` | Salin baris dengan `faskes_id` & `item_id` valid. |
| `rk_fkrtl_item` | `rk_fkrtl_item` | Salin 1:1 (atau jalankan `FkrtlItemSeeder` terlebih dahulu, lalu sinkronkan ID bila identik). |
| `rk_fkrtl_nilai`, `rk_fkrtl_layanan`, `rk_fkrtl_profil` | `rk_fkrtl_nilai`, `rk_fkrtl_layanan`, `rk_fkrtl_profil` | Salin baris dengan `faskes_id` (dan `item_id`) valid. Jika tabel `rk_fkrtl_profil` tidak ada di DB lama, lewati langkah salin `rk_fkrtl_profil`. |
| `rk_berkas` | `rk_berkas` | Salin baris dengan `faskes_id` valid; jika `diunggah_oleh` tidak ditemukan di `users.id`, ubah ke `NULL` agar FK baru terpenuhi. |
| `rk_penunjang` | `rk_penunjang` | Salin baris; transformasi `berkas_status = ''` -> `'BELUM'` dan `rekred_berkas_status = ''` -> `'BELUM'`; konversi `created_at`/`updated_at` `DATETIME` ke `TIMESTAMP`. |
| `rk_penunjang_nilai` | `rk_penunjang_nilai` | Salin baris; transformasi `status = ''` -> `NULL`. |
| `rk_penunjang_berkas` | `rk_penunjang_berkas` | Salin baris dengan `penunjang_id` valid; cast `uploaded_by` ke `UNSIGNED` hanya jika ada di `users.id`, selainnya `NULL`. |
| `rk_penunjang_seed` | *(Dihapus)* | **Tidak dimigrasi** (digantikan oleh Seeder resmi). |

Contoh kerangka kueri pemindahan kunci (dijalankan oleh skrip migrasi data sekali jalan setelah pemeriksaan kolom sumber):

```sql
-- Contoh cuplikan transformasi tabel kritis ke simonev_bpjs_v2
INSERT INTO simonev_bpjs_v2.rekap_pdtt_bu (
    id_rekap, id_bu, nama_badan_usaha, bulan, tahun,
    jml_pekerja_bpjs, tagihan_iuran_bpjs, iuran_dibayar_bpjs,
    jml_pekerja_bu, tagihan_iuran_bu, iuran_dibayar_bu,
    jml_pekerja_rekonsiliasi, tagihan_iuran_rekonsiliasi,
    koreksi_tagihan, selisih_kurang_lebih, waktu_simpan
)
SELECT
    r.id_rekap,
    (SELECT MIN(b.id_bu) FROM simonev_bpjs_v2.master_badan_usaha b
     WHERE LOWER(TRIM(b.nama_badan_usaha)) = LOWER(TRIM(r.nama_badan_usaha))),
    TRIM(r.nama_badan_usaha),
    r.bulan,
    CASE WHEN r.tahun BETWEEN 2000 AND 2100 THEN r.tahun ELSE YEAR(r.waktu_simpan) END,
    GREATEST(0, r.jml_pekerja_bpjs),
    ROUND(r.tagihan_iuran_bpjs, 2), ROUND(r.iuran_dibayar_bpjs, 2),
    GREATEST(0, r.jml_pekerja_bu),
    ROUND(r.tagihan_iuran_bu, 2), ROUND(r.iuran_dibayar_bu, 2),
    GREATEST(0, r.jml_pekerja_rekonsiliasi),
    ROUND(r.tagihan_iuran_rekonsiliasi, 2),
    ROUND(r.koreksi_tagihan, 2),
    ROUND(r.selisih_kurang_lebih, 2),
    r.waktu_simpan
FROM simonev_bpjs.rekap_pdtt_bu r
INNER JOIN (
    SELECT MAX(id_rekap) AS max_id
    FROM simonev_bpjs.rekap_pdtt_bu
    GROUP BY LOWER(TRIM(nama_badan_usaha)), bulan,
             CASE WHEN tahun BETWEEN 2000 AND 2100 THEN tahun ELSE YEAR(waktu_simpan) END
) dedup ON dedup.max_id = r.id_rekap;

INSERT INTO simonev_bpjs_v2.rk_penunjang (
    id, jenis, tahun, kode_faskes, nama_faskes, kab_kota,
    alamat, kecamatan, kelurahan, berkas_status,
    self_assessment, tgl_rekredensialing, rekred_berkas_status,
    created_at, updated_at
)
SELECT
    id, jenis, tahun, kode_faskes, nama_faskes, COALESCE(kab_kota, ''),
    alamat, kecamatan, kelurahan,
    IF(berkas_status = '', 'BELUM', berkas_status),
    COALESCE(self_assessment, ''), tgl_rekredensialing,
    IF(rekred_berkas_status = '', 'BELUM', rekred_berkas_status),
    created_at, updated_at
FROM simonev_bpjs.rk_penunjang;
```

---

### 4.4 Langkah 4 — Validasi Jumlah Baris (*Row Count Parity*) & Integritas

Setelah transfer selesai, jalankan kueri audit berikut untuk memastikan tidak ada data valid yang hilang dan tidak ada perbedaan agregat finansial:

```sql
SELECT 'users' AS tabel,
       (SELECT COUNT(*) FROM simonev_bpjs.users) AS lama,
       (SELECT COUNT(*) FROM simonev_bpjs_v2.users) AS baru
UNION ALL
SELECT 'participants',
       (SELECT COUNT(*) FROM simonev_bpjs.participants),
       (SELECT COUNT(*) FROM simonev_bpjs_v2.participants)
UNION ALL
SELECT 'officers_vs_rekap_bu',
       (SELECT COUNT(*) FROM simonev_bpjs.officers),
       (SELECT COUNT(*) FROM simonev_bpjs_v2.pkp_rekap_bu)
UNION ALL
SELECT 'master_badan_usaha',
       (SELECT COUNT(*) FROM simonev_bpjs.master_badan_usaha),
       (SELECT COUNT(*) FROM simonev_bpjs_v2.master_badan_usaha)
UNION ALL
SELECT 'master_sub_unit',
       (SELECT COUNT(*) FROM simonev_bpjs.master_sub_unit s
        INNER JOIN simonev_bpjs.master_badan_usaha b ON b.id_bu = s.id_bu),
       (SELECT COUNT(*) FROM simonev_bpjs_v2.master_sub_unit)
UNION ALL
SELECT 'rekap_pdtt_bu',
       (SELECT COUNT(DISTINCT LOWER(TRIM(nama_badan_usaha)), bulan,
               CASE WHEN tahun BETWEEN 2000 AND 2100 THEN tahun ELSE YEAR(waktu_simpan) END)
        FROM simonev_bpjs.rekap_pdtt_bu),
       (SELECT COUNT(*) FROM simonev_bpjs_v2.rekap_pdtt_bu)
UNION ALL
SELECT 'rk_faskes',
       (SELECT COUNT(*) FROM simonev_bpjs.rk_faskes),
       (SELECT COUNT(*) FROM simonev_bpjs_v2.rk_faskes)
UNION ALL
SELECT 'rk_berkas',
       (SELECT COUNT(*) FROM simonev_bpjs.rk_berkas),
       (SELECT COUNT(*) FROM simonev_bpjs_v2.rk_berkas)
UNION ALL
SELECT 'rk_penunjang',
       (SELECT COUNT(*) FROM simonev_bpjs.rk_penunjang),
       (SELECT COUNT(*) FROM simonev_bpjs_v2.rk_penunjang)
UNION ALL
SELECT 'rk_penunjang_berkas',
       (SELECT COUNT(*) FROM simonev_bpjs.rk_penunjang_berkas),
       (SELECT COUNT(*) FROM simonev_bpjs_v2.rk_penunjang_berkas);
```

Validasi tambahan:
1. **Paritas Total Selisih PDTT & Tagihan PKP**: Bandingkan `SUM(nilai_tagihan)` di `participants` dan `SUM(selisih_kurang_lebih)` di `rekap_pdtt_bu` antara `simonev_bpjs` dan `simonev_bpjs_v2`.
2. **Validasi Berkas Fisik**: Jalankan skrip verifikasi yang memeriksa setiap `rk_berkas.nama_file` dan `rk_penunjang_berkas.nama_simpan` benar-benar ada di `storage/uploads/berkas/` dan `storage/uploads/penunjang/`.

---

### 4.5 Langkah 5 — *Cutover* & Rencana *Fallback*
- **Cutover**: Setelah validasi 100% lulus dan pengujian *smoke test* login serta baca/tulis pada setiap modul berhasil di `simonev_bpjs_v2`, arahkan `.env` produksi ke `DB_NAME=simonev_bpjs_v2` (atau rename `simonev_bpjs` -> `simonev_bpjs_archive` dan `simonev_bpjs_v2` -> `simonev_bpjs` bila diperlukan). Pertahankan `simonev_bpjs` lama dalam status *read-only* selama minimal 7–14 hari pasca-cutover.
- **Fallback (Jika Terjadi Kegagalan Kritis Pasca-Cutover)**:
  1. Kembalikan kode/virtual host ke aplikasi lama (atau arahkan kembali konfigurasi DB ke `simonev_bpjs` lama).
  2. Jika aplikasi lama masih tidak dipakai dan hanya ingin mengulang migrasi data: drop `simonev_bpjs_v2`, buat ulang dari `php bin/console migrate`, atau pulihkan penuh dari `backup_simonev_bpjs_lama_*.sql`.
  3. Karena skema lama tidak pernah disentuh/ditimpa secara *in-place*, **waktu pemulihan (*RTO*) di bawah 5 menit** dengan **kehilangan data pra-cutover nol (*RPO = 0*)**.
