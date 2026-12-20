# Product Requirements Document (PRD) — Migrasi SIMONEV BPJS ke PHP MVC Kustom

| Atribut | Keterangan |
| --- | --- |
| **Nama Produk** | **SIMONEV BPJS** (*Sistem Informasi Monitoring dan Evaluasi BPJS Kesehatan — Cabang Makassar*) |
| **Versi Dokumen** | 1.0 (Rencana Migrasi v1) |
| **Status** | Final — Acuan Utama Dokumen Teknis & Desain |
| **Ruang Lingkup Dokumen** | Audit 100% aplikasi eksisting + spesifikasi kebutuhan migrasi ke **PHP >= 8.1 (MVC Kustom + Composer)** |
| **Dokumen Turunan yang Mengacu PRD Ini** | `DATABASE-SCHEME.md`, `ARCHITECTURE.md`, `DESIGN.md` |

---

## 1. Ringkasan Produk, Latar Belakang Migrasi & Tujuan

### 1.1 Ringkasan Produk
**SIMONEV BPJS** adalah aplikasi web internal terpadu yang mengonsolidasikan operasional monitoring dan evaluasi tiga divisi utama di **BPJS Kesehatan Kantor Cabang Makassar** dalam satu basis data (`simonev_bpjs`) dan satu pintu autentikasi terpusat:
1. **Administrasi & Inti Sistem** — Autentikasi tunggal berbasis divisi, setup admin awal, portal admin, manajemen pengguna & hak akses, pengaturan parameter perhitungan iuran/dokumen BAR, serta manajemen password pribadi.
2. **Divisi PKP (Perencanaan, Keuangan, dan Pemeriksaan)** — Aplikasi **SiPinter-PKP / SiBlast** untuk pengelolaan data peserta menunggak, pengiriman pesan pengingat penagihan massal berbasis WhatsApp (dan email `mailto:`), pemantauan pelunasan, serta rekapitulasi kinerja telekolekting (PPU BU dan PPU PN).
3. **Divisi Kepesertaan** — Aplikasi **Rekonsiliasi PDTT (Pemeriksaan Dengan Tujuan Tertentu)** untuk pengelolaan master badan usaha (beserta NIB, NPWP, dan sub unit), pencocokan massal (VLOOKUP Excel) data iuran BPJS vs upah riil badan usaha lintas bulan/tahun, pencatatan Berita Acara Rekonsiliasi (BAR), serta pencetakan BAR resmi ke format Excel (`.xlsx`).
4. **Divisi Yanfaskes (Pelayanan Fasilitas Kesehatan)** — Aplikasi **Rekredensialing Fasilitas Kesehatan** untuk pemantauan kelengkapan dokumen dan persyaratan teknis **FKTP**, **FKRTL** (Bagian A–E), serta **Faskes Penunjang** (**Apotek**, **Lab**, **Optik**), lengkap dengan kalkulasi status kelengkapan otomatis, unggah berkas lampiran per butir, manajemen multi-tahun, serta import/export CSV dan arsip ZIP.

### 1.2 Latar Belakang Migrasi & Hasil Audit Sistem Saat Ini (*As-Is*)
SIMONEV BPJS awalnya dikembangkan dalam konteks **proyek magang / kerja praktik / tugas kampus** dengan menggabungkan tiga proyek independen (`simonev_siblast`, `db_kepesertaan`, dan `monitor/db_simontor`) ke dalam satu folder aplikasi. Berdasarkan audit langsung terhadap seluruh kode sumber (`README.md`, `CATATAN-PENGGABUNGAN.txt`, file inti, seluruh file di `pkp/`, `kepesertaan/`, `yanfaskes/`, `database.sql`, dan folder `database/`), ditemukan kendala struktural berikut yang mendorong migrasi:

1. **Arsitektur Prosedural & Campur Aduk**:
   - Logika bisnis, kueri SQL, validasi input, dan markup HTML/JS bercampur di file yang sama tanpa pemisahan *Model-View-Controller* (MVC) dan tanpa Composer/PSR-4 autoloading.
   - Koneksi basis data terbelah: inti sistem, PKP, dan Yanfaskes memakai **PDO** (`inc/bootstrap.php`), sedangkan modul Kepesertaan masih memakai **`mysqli`** (`kepesertaan/koneksi.php`) dengan sebagian kueri belum menggunakan *prepared statement* (masih `mysqli_real_escape_string` dan `intval`).
2. **Manajemen Skema Basis Data Ad-Hoc (Rawan Rusak)**:
   - Perubahan tabel dan kolom disebar secara *runtime DDL* di dalam file halaman, seperti penambahan `id_petugas`/`unit_kerja` di `pengguna.php`, kolom `tahun` di `kepesertaan/koneksi.php`, kolom `nib`/`npwp` serta tabel `master_sub_unit` di `kepesertaan/master_badan_usaha.php` & `tambah_badan_usaha.php`, tabel `pengaturan` di `inc/pengaturan.php`, kolom `tahun` di `yanfaskes/config.php`, serta skema + auto-seed penunjang di `yanfaskes/penunjang_lib.php`.
   - Ketidakkonsistenan file SQL: tabel `rk_fkrtl_profil` hanya ada di `database/data_contoh_fkrtl.sql` (tidak ada di `database.sql`), sehingga penambahan FKRTL gagal jika file contoh tersebut belum diimpor; selain itu terdapat skrip migrasi manual terpisah (`database/migrasi_wajib.sql`).
   - Tidak tersedia mekanisme **auto migrasi terversi, seeder terpisah (wajib vs dummy), dan rollback**.
3. **Temuan Keamanan & Celah Koding yang Masih Terbuka**:
   - Seluruh temuan keamanan yang tercatat pada `CATATAN-PENGGABUNGAN.txt` (XSS di `pkp/index.php`, sesi akun nonaktif/dihapus tidak segera gugur, CSV Formula Injection di ekspor Yanfaskes, validasi konten file unggahan belum ketat & header `nosniff`, paparan file sensitif seperti `database.sql`/`README.md`/`*.csv` di web root, kredensial `root` kosong di `config.php`, belum ada `.htaccess` utama/pemisahan `public/`).
   - Temuan tambahan hasil audit langsung:
     - `yanfaskes/penunjang_berkas.php` membaca `$_SESSION['user']['id']` alih-alih `$_SESSION['user_id']`, menyebabkan kolom `uploaded_by` selalu `NULL`.
     - `yanfaskes/uploads/penunjang/.htaccess` hanya memblokir eksekusi skrip (tidak `Require all denied` seperti `uploads/berkas/.htaccess`), sehingga berkas lampiran penunjang dapat diunduh langsung jika nama file diketahui.
     - `pkp/index.php` juga belum melakukan *escaping* (`esc()`) pada `renderRekapBuTable()` dan `populateOfficerDropdown()` selain `renderLunasTable()`, masih menyisakan elemen mati `#authScreen` / `handleLogin()`, serta mengandung bug ekspresi reguler saat parsing angka tagihan Excel pada `handleFileUpload()`.
4. **Fragmentasi UI/UX Antar Modul**:
   - Empat area tampilan menggunakan pustaka dan gaya yang berbeda: Admin (`Bootstrap 5.3.3` + `Font Awesome 6.0` + CSS inline `inc/ui.php`), PKP (`Tailwind CSS CDN` + `Font Awesome 6.4` + tanpa sidebar), Kepesertaan (`Bootstrap 5.3.0` + `Font Awesome 6.0` + `kepesertaan.css`), dan Yanfaskes (`Bootstrap 5.3.3` + SVG inline + `tema.css` + modal `<iframe>`).
5. **Hambatan Pemasangan bagi Programmer Pemula**:
   - Pemasangan masih menuntut impor manual beberapa file SQL di phpMyAdmin, penyuntingan manual `config.php` (termasuk mengisi dan mengosongkan kembali `SETUP_KEY`), serta berpotensi membingungkan mahasiswa/tim penerus yang memakai **XAMPP** atau **Laragon** di Windows.

### 1.3 Tujuan Bisnis & Tujuan Teknis

| Dimensi | Tujuan Utama | Indikator Keberhasilan |
| --- | --- | --- |
| **Bisnis** | Mempertahankan **100% paritas fitur operasional** ketiga divisi (PKP, Kepesertaan, Yanfaskes) dan Admin tanpa gangguan alur kerja harian. | Seluruh alur kerja terdata pada Bagian 3 berfungsi penuh dan lolos kriteria penerimaan pada Bagian 6. |
| **Bisnis** | Memudahkan serah terima proyek ke pembimbing, tim operasional BPJS, dan mahasiswa/programmer penerus. | Programmer pemula dapat menjalankan aplikasi di XAMPP/Laragon dalam <= 5 langkah jelas tanpa menyentuh kode inti. |
| **Teknis (Arsitektur)** | Memigrasikan aplikasi ke **PHP >= 8.1 MVC kustom berbasis Composer (PSR-4)** tanpa ketergantungan framework berat. | Struktur direktori terpisah tegas (`public/`, `app/Controllers`, `app/Models`, `app/Views`, `app/Services`, `database/`), 100% koneksi memakai **PDO + prepared statement**. |
| **Teknis (Database)** | Menghadirkan sistem **auto migrasi, seeder terstruktur, dan rollback** database yang deterministik. | Skema penuh (termasuk semua tabel & kolom yang sebelumnya dibuat *ad-hoc*) dapat dibangun, diisi data awal/dummy, dan di-rollback dengan aman dan idempoten. |
| **Teknis (Keamanan)** | Menutup **100% temuan keamanan** dari `CATATAN-PENGGABUNGAN.txt` dan hasil audit kode langsung. | Nol kerentanan XSS, SQLi, CSRF, CSV Injection, paparan file sensitif, unggahan file palsu, atau sesi akun nonaktif yang masih aktif. |
| **Teknis (UI/UX)** | Menyatukan antarmuka di bawah satu **Design System** standar BPJS Kesehatan yang modern, konsisten, dan responsif. | Seluruh modul menggunakan satu kerangka gaya & navigasi seragam sesuai `DESIGN.md`. |

---

## 2. Profil Pengguna & Matriks Hak Akses (RBAC)

### 2.1 Profil Pengguna & Pemangku Kepentingan

| Peran / Persona | Kode `divisi` | Deskripsi & Tanggung Jawab Utama | Halaman Awal (*Home*) |
| --- | --- | --- | --- |
| **Administrator** | `admin` | Pengelola administrasi sistem. Mengakses Portal Admin, mengelola seluruh akun pengguna (tambah, ubah, reset password, aktif/nonaktifkan, hapus), mengubah pengaturan iuran & template judul/penandatangan BAR, serta mengelola Backup Database. Tidak memiliki akses masuk ke modul divisi lain (PKP, Kepesertaan, Yanfaskes; ditolak HTTP 403). | Portal Admin (`/portal`) |
| **Petugas PKP** | `pkp` | Staf/PIC telekolekting divisi PKP. Mengimpor atau menambah data peserta menunggak pada 3 sub-modul (SiBlast-WE, AutoDebit, REHAB), menyunting template pesan, mengirim pengingat via WhatsApp/Email, mencatat status pembayaran (Lunas/Belum Lunas), dan memperbarui rekap capaian PPU BU & PPU PN. | Beranda PKP (`/pkp`) |
| **Petugas Kepesertaan** | `kepesertaan` | Staf divisi Kepesertaan (memiliki atribut kepegawaian opsional `id_petugas` dan `unit_kerja`). Mengelola Master Data Badan Usaha (termasuk NIB, NPWP, dan Sub Unit), menjalankan pencocokan NIK massal (VLOOKUP Excel) lintas bulan, mengelola Berita Acara Rekonsiliasi (BAR) per tahun, dan mencetak Excel BAR. | Dashboard Kepesertaan (`/kepesertaan`) |
| **Petugas Yanfaskes** | `yanfaskes` | Staf divisi Yanfaskes. Memantau rekredensialing FKTP, FKRTL (Bagian A–E), dan Faskes Penunjang (Apotek, Lab, Optik) per tahun, mengisi checklist kelengkapan, mengunggah/mengelola berkas lampiran per butir, menyalin daftar faskes antar tahun, serta melakukan import/export CSV dan paket ZIP. | Dashboard Yanfaskes (`/yanfaskes`) |
| **Pengembang Pemula / Pembimbing** | *(non-aplikasi / operator setup)* | Mahasiswa penerus proyek atau dosen/pembimbing magang. Memasang aplikasi di XAMPP/Laragon (Windows), menjalankan migrasi/seeder/rollback, membuat akun admin pertama, serta meninjau dokumentasi dan kode MVC. | Setup Awal / CLI / README |

### 2.2 Matriks Hak Akses (RBAC)

Keterangan: **Penuh** = Lihat, Tambah, Ubah, Hapus/Eksekusi; **Baca** = Lihat/Unduh saja; **Pribadi** = Hanya data milik akun sendiri; **Tolak (403)** = Ditolak dengan HTTP 403 (atau JSON `403` pada endpoint API); **Publik*** = Hanya aktif sebelum admin pertama dibuat atau sebelum login.

| Area / Fitur | Tamu (Belum Login) | `admin` | `pkp` | `kepesertaan` | `yanfaskes` |
| --- | :---: | :---: | :---: | :---: | :---: |
| **Setup Admin Pertama** (saat tabel `users` kosong + `SETUP_KEY` valid) | Publik* | Tolak (403) | Tolak (403) | Tolak (403) | Tolak (403) |
| **Login & Logout** (`POST` + CSRF) | Publik | Penuh | Penuh | Penuh | Penuh |
| **Ganti Password Pribadi** (`/akun`) | Redirect Login | Pribadi | Pribadi | Pribadi | Pribadi |
| **Portal Admin** (ringkasan akun, login terakhir, akses cepat admin) | Redirect Login | Penuh | Tolak (403) | Tolak (403) | Tolak (403) |
| **Kelola Pengguna** (CRUD akun, `id_petugas`/`unit_kerja`, reset password, toggle aktif) | Redirect Login | Penuh* | Tolak (403) | Tolak (403) | Tolak (403) |
| **Pengaturan Aplikasi** (UMK, batas atas upah, tarif iuran, judul & pejabat Excel BAR) | Redirect Login | Penuh | Tolak (403) | Tolak (403) | Tolak (403) |
| **Modul PKP — UI & API** (SiBlast-WE, AutoDebit, REHAB, Rekap PPU BU/PN, Menu LUNAS, Template, Export) | Redirect / 401 | Tolak (403) | Penuh | Tolak (403) | Tolak (403) |
| **Modul Kepesertaan** (Dashboard, Master BU + Sub Unit, VLOOKUP PDTT, BAR, Cetak Excel BAR, Panduan) | Redirect Login | Tolak (403) | Tolak (403) | Penuh | Tolak (403) |
| **Modul Yanfaskes — FKTP, FKRTL & Penunjang** (Dashboard, Rekap, Daftar, Form, Checklist, Salin Tahun, Import/Export) | Redirect Login | Tolak (403) | Tolak (403) | Tolak (403) | Penuh |
| **Modul Yanfaskes — Endpoint Berkas Lampiran** (Upload, Lihat/Unduh, Hapus) | Redirect / 401 | Tolak (403) | Tolak (403) | Tolak (403) | Penuh |

*\*Catatan batasan khusus Admin*: Admin tidak diperbolehkan menonaktifkan atau menghapus akun yang sedang ia gunakan sendiri saat ini.

### 2.3 Aturan Bisnis Autentikasi & Otorisasi
1. **Validasi Level Divisi Saat Login**: Pengguna memilih level akses (`PKP`, `Kepesertaan`, `Yanfaskes`, atau `Admin`) saat masuk. Setiap akun (termasuk `admin`) wajib cocok dengan divisi yang dipilih saat login dan hanya dapat mengakses rute divisinya masing-masing.
2. **Proteksi Brute-Force**: Setelah **5 kali** gagal password berturut-turut, akun terkunci otomatis selama **10 menit** (`terkunci_sampai`). Reset password oleh admin otomatis membuka kunci dan mereset penghitung gagal. Verifikasi password tetap dieksekusi dengan hash dummy saat username tidak ditemukan untuk mencegah *timing enumeration*.
3. **Validasi Sesi Real-Time (Perbaikan Temuan Keamanan)**: Pada setiap permintaan terautentikasi (baik halaman web maupun endpoint JSON), middleware autentikasi **wajib memverifikasi ulang** keberadaan akun dan status `aktif = 1` (serta kecocokan divisi) di database. Jika admin menonaktifkan atau menghapus akun, sesi pengguna tersebut langsung digugurkan pada permintaan berikutnya.
4. **Proteksi CSRF & Sesi**: Setiap aksi pengubah state (`POST`/`PUT`/`PATCH`/`DELETE`, termasuk **Logout**) wajib memvalidasi token CSRF. Regenerasi session ID (`session_regenerate_id(true)`) wajib dilakukan saat login berhasil; cookie sesi menggunakan `HttpOnly`, `SameSite=Lax`, dan `Secure` otomatis saat HTTPS.

---

## 3. Inventaris Fitur Saat Ini, User Stories & Alur Utama per Modul

### 3.1 Modul Inti: Autentikasi, Setup, Portal Admin, Pengguna, Akun & Pengaturan
Sumber kode teraudit: `index.php`, `config.php`, `setup.php`, `login.php`, `logout.php`, `portal.php`, `pengguna.php`, `akun.php`, `pengaturan.php`, `inc/bootstrap.php`, `inc/pengaturan.php`, `inc/ui.php`.

#### Inventaris Fitur
| ID | Fitur | Ringkasan Perilaku Saat Ini |
| --- | --- | --- |
| `CORE-01` | Pengalih Utama (`index.php`) | Mengarahkan tamu ke halaman login, admin ke Portal Admin, dan pegawai ke beranda divisinya masing-masing. |
| `CORE-02` | Setup Admin Pertama (`setup.php`) | Aktif hanya jika tabel `users` masih kosong (0 baris) dan `SETUP_KEY` minimal 8 karakter sudah diatur. Validasi username (`3–30` karakter alfanumerik & simbol terbatas tanpa spasi), nama, password minimal 8 karakter + konfirmasi. |
| `CORE-03` | Halaman Masuk Tunggal (`login.php`) | Form username, password (dengan toggle lihat/sembunyikan), pilihan level akses dinamis (warna aksen berubah sesuai divisi), proteksi brute-force (5x gagal -> kunci 10 menit), peringatan jika database belum siap atau belum ada pengguna. |
| `CORE-04` | Keluar Aman (`logout.php`) | Menghancurkan sesi dan menghapus cookie sesi hanya melalui permintaan `POST` ber-token CSRF. |
| `CORE-05` | Portal Admin (`portal.php`) | Kartu statistik pengguna (Total, Aktif, Nonaktif), kartu pintasan 3 modul divisi dengan jumlah akun aktif tiap divisi, tabel 6 riwayat login terakhir, dan panel akses cepat. |
| `CORE-06` | Kelola Pengguna (`pengguna.php`) | Tambah pengguna baru (dengan generator password acak 12 karakter via Web Crypto API), filter divisi & pencarian live, edit nama + atribut khusus divisi Kepesertaan (`id_petugas` maks 30 karakter & `unit_kerja` maks 100 karakter), reset password (otomatis buka kunci), toggle aktif/nonaktif, dan hapus permanen (blokir aksi pada akun sendiri). |
| `CORE-07` | Ganti Password Pribadi (`akun.php`) | Kartu profil + panduan keamanan password, form verifikasi password lama + password baru (min. 8 karakter) + konfirmasi, indikator kekuatan password (*strength meter*) dan kecocokan real-time. |
| `CORE-08` | Pengaturan Iuran & BAR (`pengaturan.php`, `inc/pengaturan.php`) | Pengaturan tersimpan di tabel `pengaturan` dengan fallback ke konstanta nilai bawaan (UMK `Rp 4.148.179`, batas atas `Rp 12.000.000`, tarif `5%`, 3 baris judul BAR, kota tanda tangan, 2 baris jabatan penandatangan, nama pejabat BPJS). Dilengkapi validasi rentang (UMK `100.000–100.000.000`, batas atas >= UMK maks `1.000.000.000`, tarif `> 0–100%` maks 2 desimal), pratinjau live dampak perhitungan iuran pada 3 contoh upah (`3,5 jt`, `7 jt`, `15 jt`), pratinjau judul & tanda tangan Excel, tombol kembalikan ke bawaan, serta riwayat pengubah terakhir (`diubah_oleh`, `diubah_pada`). |

#### User Stories & Alur Utama
- **US-CORE-01**: *Sebagai operator/programmer pemula*, saya ingin membuat akun admin pertama dengan aman melalui mekanisme setup awal yang terkunci otomatis setelah admin terbentuk, agar tidak ada kredensial default yang bisa ditebak.
- **US-CORE-02**: *Sebagai admin*, saya ingin membuat, menyunting (termasuk ID Petugas & Unit Kerja untuk Kepesertaan), menonaktifkan, mereset password, dan menghapus akun pegawai per divisi agar akses sistem selalu sesuai struktur organisasi.
- **US-CORE-03**: *Sebagai admin*, saya ingin mengubah nilai UMK, batas atas upah, tarif iuran, serta judul dan penandatangan Berita Acara Rekonsiliasi dari antarmuka web sambil melihat pratinjau dampaknya secara langsung tanpa mengedit kode PHP.
- **US-CORE-04**: *Sebagai pegawai*, saya ingin masuk sesuai divisi saya dan dapat mengganti password sendiri kapan saja dengan indikator kekuatan password.

---

### 3.2 Modul PKP — SiPinter-PKP / SiBlast (Penagihan & WA-Blast)
Sumber kode teraudit: `pkp/index.php`, `pkp/api.php`, tabel `participants`, `officers`, `rekap_pn`, `message_templates`, `message_log`.

#### Inventaris Fitur
| ID | Fitur | Ringkasan Perilaku Saat Ini |
| --- | --- | --- |
| `PKP-01` | Beranda & 3 Sub-Modul Blast | Pemilihan 3 modul layanan dengan data peserta dan template terpisah: **SiBlast-WE (Alihsegment)** (`siblast`), **SiBlast-AutoDebit** (`autodebit`), dan **SiBlast-REHAB** (`rehab`). |
| `PKP-02` | Impor Massal Excel & Input Manual Peserta | Upload `.xlsx`/`.xls` (diparsing di browser via SheetJS, batas server 10.000 baris/impor) serta modal **Tambah BU / Peserta** manual. Deduplikasi otomatis berbasis `import_key = sha256(lowercase(noka|kode_va|nama_peserta|nohp))` per `module_key` (*upsert*). Tersedia tombol **Unduh Template Contoh (.xlsx)**. |
| `PKP-03` | Editor Template Pesan Dinamis | Editor per sub-modul (maks 20.000 karakter) tersimpan di `message_templates` dengan dukungan placeholder `[nama peserta]`, `[nomor kartu]`, `[jumlah tagihan]` / `[tagihan]`, serta tombol **Reset Default**. |
| `PKP-04` | Pengiriman Blast (WhatsApp & Email) & Log | Pemilihan **Petugas Pengirim (Telekolekting)** dari daftar `officers`. Aksi **WA** menormalisasi nomor (`0...` -> `62...`) dan membuka `https://wa.me/{phone}?text=...`; aksi **Email** membuka `mailto:{email}?subject=...&body=...`. Setiap klik menandai `status_pesan = 'Terkirim'`, mencatat ke `message_log`, dan menambah penghitung `m1` petugas terpilih (+1). |
| `PKP-05` | Pelacakan Pelunasan & Menu LUNAS | Toggle status pembayaran (`Belum Lunas` <-> `Lunas`) per peserta. 3 kartu metrik otomatis (Total Nominal Piutang, Sisa Tagihan Belum Lunas, Total Pembayaran Masuk). Filter pencarian teks (Nama/BU/VA/No HP), status pesan, dan status bayar. Halaman **Menu LUNAS** menampilkan daftar peserta lunas beserta total akumulasi rupiah dan tombol batalkan lunas. *(Catatan audit: saat ini Menu LUNAS hanya memfilter `dataStore` sub-modul terakhir dibuka; pada v1 migrasi perlu jelas apakah per modul aktif atau agregat lintas 3 modul dengan filter modul).* |
| `PKP-06` | Rekap Alihsegmen PPU BU | Tabel monitoring capaian per petugas telekolekting (`officers`): nama, jabatan, target WA/hari, jumlah pengiriman mingguan `M1–M5`, total otomatis, persentase & keterangan capaian, dan nominal Iuran Terkumpul. Nilai dapat disunting langsung (*inline edit*) dan disimpan via API `officer_update`, serta tombol reset `M1–M5` ke 0. |
| `PKP-07` | Rekap Alihsegmen PPU PN | Tabel monitoring 1 baris (`rekap_pn` id=1): Penerimaan s/d Bulan Lalu, Data Peserta, pengiriman mingguan `M1–M5`, Total otomatis, Sisa Data Peserta (`data_peserta - total`), Penerimaan Bulan Ini, dan Penerimaan Akumulasi Total otomatis. Dapat disunting inline via `pn_update` dan direset. |
| `PKP-08` | Ekspor Rekap & Reset Modul | **Export Rekap (.xlsx)** menghasilkan file Excel berisi seluruh daftar peserta sub-modul aktif beserta status pesan & pembayaran. **Reset** menghapus seluruh baris `participants` untuk sub-modul aktif. |
| `PKP-09` | API JSON Terproteksi (`pkp/api.php`) | Endpoint JSON dengan verifikasi sesi divisi `pkp`/admin dan header `X-CSRF-Token` untuk aksi: `session`, `logout`, `load`, `import`, `payment`, `mark_sent`, `officer_update`, `pn_update`, `template_save`, `password_change`, `reset`. |

#### User Stories & Alur Utama
- **US-PKP-01**: *Sebagai petugas PKP*, saya ingin mengunggah file Excel daftar peserta menunggak (atau menambah satuan secara manual) ke modul SiBlast-WE, AutoDebit, atau REHAB tanpa menciptakan data ganda jika peserta yang sama diimpor ulang.
- **US-PKP-02**: *Sebagai petugas PKP*, saya ingin menyesuaikan teks template pesan per modul, memilih nama saya sebagai petugas telekolekting, lalu mengirim pesan WhatsApp atau email ke peserta sekaligus menandai status terkirim dan mencatat log pengiriman.
- **US-PKP-03**: *Sebagai petugas PKP*, saya ingin menandai peserta yang telah melunasi iuran agar metrik sisa tagihan dan Menu LUNAS langsung terbarui, lalu mengekspor hasilnya ke Excel.
- **US-PKP-04**: *Sebagai petugas PKP*, saya ingin mengisi dan memantau tabel Rekap PPU BU (per petugas) dan Rekap PPU PN (akumulasi cabang) secara langsung di aplikasi.

---

### 3.3 Modul Kepesertaan — Rekonsiliasi PDTT & Master Badan Usaha
Sumber kode teraudit: `kepesertaan/index.php`, `koneksi.php`, `layout.php`, `logout.php`, `dashboard_kepesertaan.php`, `master_badan_usaha.php`, `tambah_badan_usaha.php`, `rekap_pdtt.php`, `cetak_excel_pdtt.php`, `panduan.php`, `assets/template/*.xlsx`.

#### Inventaris Fitur
| ID | Fitur | Ringkasan Perilaku Saat Ini |
| --- | --- | --- |
| `KEP-01` | Dashboard Kepesertaan Multi-Tahun | Filter dropdown **Tahun** (default tahun berjalan + tahun yang tersedia di BAR). Menampilkan kartu **Total Badan Usaha (REKON)** dan **Akumulasi Selisih** pada tahun terpilih, tabel **Ringkasan per Tahun** (perbandingan lintas tahun yang dapat diklik), pintasan cepat ke Master & Rekonsiliasi, serta kartu **Identitas Petugas Kepesertaan** (menampilkan `id_petugas` dan `unit_kerja` dari tabel `users`). |
| `KEP-02` | Master Data Badan Usaha + NIB/NPWP + Sub Unit | CRUD perusahaan di `master_badan_usaha` (Nama BU, NIB 13 digit opsional, NPWP 15/16 digit opsional dengan format tampil `99.999.999.9-999.999`, Nama Pimpinan, No HP, Email, Alamat). Mendukung pengelolaan **Sub Unit** (tabel `master_sub_unit`, maks 50 baris per BU: nama sub unit, kabupaten/kota, alamat) baik dengan memilih dari daftar perusahaan terdaftar maupun tambah manual. Pencarian live mencakup nama BU, NIB, NPWP, kontak, alamat, dan seluruh sub unit. Sub unit ditampilkan dalam baris *expandable* di tabel master. Hapus BU lewat `POST` + CSRF + modal konfirmasi (turut menghapus sub unitnya). |
| `KEP-03` | Pencocokan NIK Massal (VLOOKUP Excel Multi-Bulan) | Unggah 2 file Excel: **File Master BPJS** (baris per pekerja per bulan: NIK/No Kartu, Nama, Bulan, Total Iuran) dan **File Data BU** (format baru menyamping: kolom Upah Sebenarnya per bulan; tetap kompatibel dengan format lama Gaji Pokok + Tunjangan Tetap + kolom Bulan). Sistem otomatis mendeteksi baris header, menormalisasi berbagai format nama/tanggal bulan, mencocokkan berdasarkan **NIK terlebih dahulu lalu Nomor Kartu** (tidak pernah mencocokkan berdasarkan nama), memproses seluruh bulan yang beririsan, dan melewati bulan yang hanya ada di satu file dengan notifikasi. |
| `KEP-04` | Kalkulasi Iuran & Validasi Batas Upah | Menggunakan parameter dinamis dari **Pengaturan Admin** (`umk`, `batas_atas`, `tarif`):<br>• `Upah Dilaporkan = Iuran Tercatat ÷ Tarif`<br>• `Upah Validasi = clamp(Upah Sebenarnya, UMK, Batas Atas)`<br>• `Iuran Seharusnya = Upah Validasi × Tarif`<br>• `Selisih Iuran = Iuran Seharusnya − Iuran Tercatat`<br>• Catatan otomatis per pekerja: *"Dilaporkan sebesar UMK"*, *"Upah dilaporkan lebih rendah/tinggi"*, *"Sesuai"*, dan *"NIK tidak lengkap"* (bukan 16 digit). |
| `KEP-05` | Panel Detail Hasil VLOOKUP & Ekspor Detail Pekerja | Menyimpan hasil VLOOKUP sementara di `sessionStorage` browser selama sesi. Menampilkan tabel ringkasan per bulan (Cocok, Gagal, Iuran Tercatat) dengan filter klik per bulan, tab **Cocok** dan tab **Gagal** (menandai posisi Kepesertaan BPJS vs BU: *Belum didaftarkan di BPJS* vs perlu konfirmasi perusahaan; maksimal 500 baris di layar agar ringan), serta tombol **Unduh Detail Orang per Orang** (`Laporan_Detail_Pekerja.xlsx` berisi hingga 3 sheet: Ringkasan Bulan, Hasil Rekonsiliasi, Gagal Dicocokkan). |
| `KEP-06` | Penyimpanan & Manajemen Berita Acara Rekonsiliasi (BAR) | Setelah VLOOKUP selesai dan ada kecocokan, sistem otomatis mengirim ringkasan per bulan ke server (`simpan_pdtt_banyak`) untuk tahun terpilih: satu baris BAR per `(nama_badan_usaha, bulan, tahun)` dengan logika *upsert* (bulan baru ditambah, bulan yang sudah ada diperbarui, batas upah tetap divalidasi di sisi server). Tabel BAR mengelompokkan total tahunan per badan usaha dengan tombol **Lihat Bulan** (modal rincian Januari–Desember) dan hapus satu baris bulan lewat `POST` + CSRF. |
| `KEP-07` | Cetak Berita Acara Rekonsiliasi ke Excel (`cetak_excel_pdtt.php`) | Mengekspor seluruh data BAR pada tahun terpilih menjadi file `Berita_Acara_Rekonsiliasi_{TAHUN}.xlsx` menggunakan ExcelJS: **1 sheet per perusahaan** (nama sheet otomatis disanitasi maks 31 karakter dan unik), tata letak cetak *landscape fit-to-width*, judul 3 baris + kota + jabatan + pejabat penandatangan dari **Pengaturan Admin**, rumus Excel aktif (`J-D`, `J-H`, `SUM(...)`), keterangan otomatis (*Rekon kurang / lebih / sesuai, hasil PDTT*), dan blok tanda tangan Pihak Pertama & Pihak Kedua. |
| `KEP-08` | Panduan & Unduh Template Excel (`panduan.php`) | Halaman dokumentasi alur kerja PDTT, spesifikasi kolom wajib File BPJS & File BU, rumus perhitungan (mengikuti angka Pengaturan aktif secara dinamis), penjelasan data gagal, tips format teks NIK, serta tautan unduh file template siap pakai (`Template_Master_BPJS.xlsx` dan `Template_Data_BU.xlsx`). |

#### User Stories & Alur Utama
- **US-KEP-01**: *Sebagai petugas Kepesertaan*, saya ingin mengelola Master Data Badan Usaha lengkap dengan NIB, NPWP, dan daftar Sub Unit agar identitas perusahaan peserta terdata rapi dan mudah dicari.
- **US-KEP-02**: *Sebagai petugas Kepesertaan*, saya ingin mengunggah File Master BPJS dan File Data BU lalu menjalankan VLOOKUP multi-bulan untuk tahun tertentu, melihat rincian pekerja yang cocok maupun gagal, mengunduh detail per pekerja, dan menyimpan ringkasannya otomatis ke tabel BAR.
- **US-KEP-03**: *Sebagai petugas Kepesertaan*, saya ingin meninjau rekap BAR per perusahaan dan per bulan, menghapus baris bulan yang keliru, serta mencetak Berita Acara Rekonsiliasi resmi dalam format Excel multi-sheet siap tanda tangan.
- **US-KEP-04**: *Sebagai petugas Kepesertaan*, saya ingin melihat ringkasan kinerja rekonsiliasi per tahun di dashboard serta mengakses panduan dan template Excel resmi kapan saja.

---

### 3.4 Modul Yanfaskes — Rekredensialing FKTP, FKRTL & Faskes Penunjang
Sumber kode teraudit: `yanfaskes/config.php`, `header.php`, `footer.php`, `dashboard.php`, `rekap.php`, `index.php`, `detail.php`, `faskes_form.php`, `checklist.php`, `kelengkapan.php`, `fkrtl_rekap.php`, `import.php`, `export.php`, `export_fkrtl.php`, `berkas.php`, `berkas_lib.php`, `penunjang.php`, `penunjang_lib.php`, `penunjang_berkas.php`.

#### Inventaris Fitur
| ID | Fitur | Ringkasan Perilaku Saat Ini |
| --- | --- | --- |
| `YAN-01` | Manajemen Periode Tahun & Salin Data Antar Tahun | Pemilih **Tahun** global di topbar (default `2026`, rentang `2020–2100`, disimpan di sesi) yang memfilter seluruh data FKTP, FKRTL, dan Penunjang. Fitur **Salin dari Tahun Lain** menyalin identitas master faskes ke tahun aktif dengan status awal `BELUM` tanpa menimpa kode faskes yang sudah ada di tahun tujuan. |
| `YAN-02` | Dashboard Analitik (FKTP, FKRTL & Penunjang) | Filter Kab/Kota (dan jenis penunjang pada tab Penunjang). Kartu ringkasan total faskes, status berkas manual, progres pengecekan, total peserta terdata (FKTP/FKRTL) atau jumlah lampiran file (Penunjang). Progress bar bertumpuk 4 status kelengkapan otomatis, daftar prioritas faskes yang perlu tindak lanjut (maks 10 FKTP/FKRTL atau 12 Penunjang), grafik **Chart.js** (Donut komposisi status, Stacked Bar per Kab/Kota & per Tipe/Jenis), daftar butir paling sering "Tidak Ada", tabel beban kerja per PIC, serta kartu ringkasan lintas kategori. Mendukung cetak halaman (`window.print()`). |
| `YAN-03` | Rekapitulasi Tabular (`rekap.php`) | Rekap jumlah & persentase status berkas manual maupun status kelengkapan data otomatis per Kab/Kota, per Tipe Faskes, per Jenis Penunjang, serta 10 butir paling sering tidak ada/belum lengkap. Menyediakan pintasan cetak dan ekspor CSV/ZIP. |
| `YAN-04` | Daftar & Detail FKTP (`index.php?jenis=FKTP`, `detail.php`, `faskes_form.php`) | Pencarian nama/kode, filter Kab/Kota, Tipe, Status Kelengkapan, dan Status Berkas dengan paginasi 25 baris/halaman. Tambah/ubah identitas faskes (`faskes_form.php`) dengan validasi unik `(kode, tahun)` dan `datalist` saran Kab/Kota & Tipe. Halaman **Detail FKTP** (juga bisa dibuka sebagai modal popup `?embed=1`) menampilkan kartu skor kelengkapan, identitas, catatan rekredensialing, dan **5 kelompok accordion** butir (`DOKUMEN`, `USG`, `ALAT`, `OBAT`, `KOMITMEN` — total kolom 13..104) dengan tipe input otomatis (`Ada/Tidak Ada`, `Ada/Tidak Ada/Lainnya`, atau teks bebas), serta kotak upload berkas lampiran di setiap butir `DOKUMEN`. Hapus faskes turut menghapus berkas fisiknya. |
| `YAN-05` | Daftar & Checklist FKRTL (`index.php?jenis=FKRTL`, `checklist.php`, `fkrtl_rekap.php`) | Tampilan Daftar FKRTL menampilkan skor kepatuhan, status berkas, kelengkapan data, ringkasan capaian per bagian (**A. Persyaratan Utama**, **B. Hemodialisa**, **C. Cathlab**, **D. Kemoterapi**, **E. Radioterapi**), jumlah "Tidak Ada", serta tabel **Top 10 Butir Paling Sering Tidak Ada**. Halaman **Checklist FKRTL** memuat 114 baris terstruktur (`rk_fkrtl_item` tipe `INPUT`/`JUDUL`/`CATATAN`), checkbox aktivasi layanan tambahan B–E (`rk_fkrtl_layanan`), dropdown `Ada/Tidak Ada` per butir input, kotak upload berkas lampiran per butir, catatan rekredensialing, serta identitas profil tim & skor kepatuhan (`rk_fkrtl_profil`). (`fkrtl_rekap.php` hanya pengalih ke `index.php?jenis=FKRTL`). |
| `YAN-06` | Mesin Status Kelengkapan Data Otomatis (`kelengkapan.php`) | Menghitung kelengkapan per faskes secara independen (bukan rata-rata global) ke dalam 4 status baku: **Belum Dicek** (0%), **Sedang dalam Proses** (sebagian terisi, persentase `terisi/total`), **Belum Lengkap** (semua terisi tetapi ada yang tidak terpenuhi, persentase `terpenuhi/total`), dan **Lengkap** (100%). Pada FKTP mengecualikan USG, kolom non-syarat, dan butir `wajib=0`; pada FKRTL hanya menghitung Bagian A + layanan B–E yang aktif; pada Penunjang menghitung berdasarkan 9 butir Apotek / 6 butir Lab / 9 butir Optik. |
| `YAN-07` | Manajemen Berkas Lampiran (`berkas.php`, `penunjang_berkas.php`) | Unggah multi-file per butir dokumen secara asinkron/modal (format PDF, JPG, JPEG, PNG, WEBP, DOC, DOCX, XLS, XLSX; batas saat ini 15 MB untuk FKTP/FKRTL dan 10 MB untuk Penunjang — akan distandardisasi di v1), penamaan file acak di server, pratinjau inline untuk PDF/gambar, unduh attachment, dan hapus berkas fisik + rekaman DB. |
| `YAN-08` | Modul Faskes Penunjang (`penunjang.php`, `penunjang_lib.php`) | Mengelola 3 sub-jenis: **Apotek** (9 item dokumen + kolom self assessment, tgl rekredensialing, status berkas rekredensialing), **Lab** (6 item dokumen + alamat/kecamatan/kelurahan), dan **Optik** (9 item dokumen). Dilengkapi filter pencarian/Kab/Kota/kelengkapan/status, paginasi 25 baris, tambah data (opsi simpan saja atau langsung buka checklist modal), detail checklist (status Ada/Tidak Ada, tanggal dokumen, catatan, dan lampiran file per item), salin tahun, dan ekspor CSV. |
| `YAN-09` | Import CSV FKTP & FKRTL (`import.php`) | Deteksi otomatis pemisah (`;` atau `,`), pembersihan UTF-8 BOM, dan deteksi otomatis sheet **FKRTL** (berdasarkan kolom `Kode FKRTL`) vs **FKTP** (104/105 kolom dengan pemetaan berdasarkan judul agar kolom tambahan Excel tidak menggeser urutan). Menormalisasi variasi penulisan *"Ada"/"Tidak Ada"* (mis. `A`, `Ad`, `da`, `tdk ada`), melaporkan jumlah baru, diperbarui, dilewati, kode beda jenis, kode RS sementara yang diganti, jumlah dikoreksi otomatis, serta daftar hingga 50 nilai tidak dikenali. |
| `YAN-10` | Pusat Export CSV & Paket ZIP (`export.php`, `export_fkrtl.php`) | Halaman **Pusat Export** (`export.php?pilih=1`) dengan filter Kab/Kota untuk mengunduh CSV ber-BOM UTF-8 (pemisah `;`) per kategori: **FKTP** (105 kolom sesuai tata letak Excel asli), **FKRTL** (satu baris per RS, seluruh butir A–E sebagai kolom), **Apotek**, **Lab**, **Optik**, **Penunjang Gabungan**, serta **Paket Lengkap Semua Faskes (.zip)** menggunakan `ZipArchive` (dengan fallback CSV gabungan jika ekstensi zip tidak tersedia). |

#### User Stories & Alur Utama
- **US-YAN-01**: *Sebagai petugas Yanfaskes*, saya ingin mengimpor data CSV dari Excel FKTP/FKRTL atau menyalin daftar faskes dari tahun sebelumnya ke tahun rekredensialing baru, agar tidak perlu mengetik ulang identitas ratusan faskes.
- **US-YAN-02**: *Sebagai petugas Yanfaskes*, saya ingin memeriksa dan memperbarui checklist persyaratan FKTP, FKRTL (termasuk memilih layanan khusus B–E yang relevan), serta Faskes Penunjang (Apotek, Lab, Optik), lengkap dengan mengunggah bukti lampiran per butir dokumen.
- **US-YAN-03**: *Sebagai petugas Yanfaskes*, saya ingin melihat dashboard progres kelengkapan data otomatis, grafik per wilayah/tipe, daftar faskes prioritas tindak lanjut, dan butir kekurangan terbanyak.
- **US-YAN-04**: *Sebagai petugas Yanfaskes*, saya ingin mengekspor seluruh hasil rekredensialing (per jenis maupun paket ZIP gabungan semua jenis) dalam format CSV yang aman dibuka di Microsoft Excel.

---

### 3.5 Keputusan Status Celah, Fitur Tertunda & Bug Teraudit

Setiap celah dari `CATATAN-PENGGABUNGAN.txt` maupun temuan audit kode langsung ditetapkan statusnya secara tegas agar tidak menimbulkan ambiguitas pada tahap perancangan teknis:

| No | Temuan / Fitur Tertunda | Sumber | Keputusan Status | Rasional & Arahan Implementasi |
| :---: | --- | --- | :---: | --- |
| 1 | **`backup.php`** (tautan menu Backup Database & Lampiran yang belum ada filenya) | `CATATAN-PENGGABUNGAN.txt` #1, `portal.php`, `inc/ui.php` | **Opsional / Fase Lanjut (Fase 2)** | Pada v1 migrasi, kebutuhan skema & data dijawab melalui sistem migrasi/seeder/rollback. Fitur backup/restore dari UI web berisiko tinggi terhadap kebocoran data dan ketergantungan binary `mysqldump` yang bervariasi di Windows (XAMPP/Laragon). Hapus tautan yatim di v1 agar UI bersih; jadwalkan sebagai fitur tersendiri di Fase 2. |
| 2 | **Pengiriman Email PKP — `mailto:` vs Integrasi EmailJS/SMTP Otomatis** | `CATATAN-PENGGABUNGAN.txt` #2, `pkp/index.php` | **`mailto:` + Log = Wajib v1**;<br>**EmailJS / SMTP Massal = Opsional Fase Lanjut (Fase 2)** | Mekanisme tombol Email (`mailto:`) beserta pencatatan ke `message_log` sudah berjalan di kode saat ini dan tidak memerlukan akun pihak ketiga. Integrasi EmailJS/SMTP otomatis ditunda ke Fase 2 agar setup lokal pemula tetap bebas konfigurasi API eksternal. |
| 3 | **Dukungan kolom `wajib` pada `rk_item` (`migrasi_wajib.sql`)** | `CATATAN-PENGGABUNGAN.txt` #3, `database/migrasi_wajib.sql` | **Kolom & Logika = Wajib v1**;<br>**UI Pengaturan Toggle `wajib` = Opsional Fase Lanjut (Fase 2)** | Kolom `wajib` masuk langsung ke migrasi baku v1 sehingga pengguna tidak perlu menjalankan file SQL terpisah. Logika perhitungan kelengkapan menghormati `wajib=1`. Antarmuka khusus pengelolaan master butir `rk_item` dijadwalkan di Fase 2. |
| 4 | **Tabel `rk_fkrtl_profil` hilang dari `database.sql`** | Audit `database.sql` vs `faskes_form.php` & `data_contoh_fkrtl.sql` | **Wajib v1 (Perbaikan)** | Wajib masuk ke file migrasi skema inti v1 (bukan hanya di file dummy) agar form tambah/edit FKRTL selalu berjalan tanpa error. |
| 5 | **Bug `uploaded_by` selalu `NULL` di `yanfaskes/penunjang_berkas.php`** | Audit `penunjang_berkas.php` L57 | **Wajib v1 (Perbaikan)** | Perbaiki pembacaan ID pengguna dari sesi standar aplikasi sehingga jejak pengunggah lampiran penunjang terekam akurat. |
| 6 | **Bug Regex parsing nominal tagihan Excel di `pkp/index.php`** | Audit `pkp/index.php` (`handleFileUpload`) | **Wajib v1 (Perbaikan)** | Perbaiki fungsi parser angka rupiah/desimal saat impor Excel PKP (sebelumnya `.replace(/.(?=d{3}(?:D|$))/g,'')` kehilangan backslash escape) agar nominal tagihan tidak rusak. |
| 7 | **Filter Bulan/Tahun pada Rekap PPU BU & PPU PN di PKP** | Audit `pkp/index.php` & `database.sql` | **Wajib v1 (Normalisasi Periode)** | Pada sistem saat ini, dropdown Bulan/Tahun di Rekap PPU BU & PN hanya mengganti teks judul tampilan (data di `officers` dan `rekap_pn` tidak menyimpan periode). Di v1 migrasi, `DATABASE-SCHEME.md` dan `ARCHITECTURE.md` menetapkan penyimpanan periode `(tahun, bulan)` secara nyata melalui tabel `pkp_rekap_bu` dan penambahan kolom `(tahun, bulan)` pada `rekap_pn`. |
| 8 | **Cakupan Menu LUNAS PKP lintas 3 sub-modul** | Audit `pkp/index.php` (`renderLunasTable`) | **Wajib v1 (Perbaikan)** | Menu LUNAS harus mengambil data langsung dari server/API (menampilkan peserta lunas lintas modul dengan kolom/filter Modul `SiBlast-WE` / `AutoDebit` / `REHAB`), tidak bergantung pada memori `dataStore` modul yang terakhir dibuka. |
| 9 | **Data PIC & Faskes Riil Bercampur di Skema (`database.sql` & `penunjang_lib.php`)** | Audit `README.md`, `database.sql`, `penunjang_lib.php` | **Wajib v1 (Pemisahan)** | Pisahkan 100% DDL skema (migrasi) dari data contoh/operasional (seeder). Sediakan **Seeder Wajib** (master butir FKRTL `rk_fkrtl_item`, template pesan bawaan PKP, nilai bawaan `pengaturan`) terpisah dari **Seeder Demo/Dummy** (data fiktif aman untuk keperluan demo & laporan kampus). |

---

## 4. Kebutuhan Non-Fungsional (NFR) Wajib

### 4.1 Teknologi, Bahasa & Arsitektur MVC Kustom (`NFR-ARCH`)
1. **Versi PHP**: Wajib kompatibel penuh dengan **PHP >= 8.1** (mendukung *typed properties*, *union types*, `readonly`, *enums*, dan bebas *deprecation warnings* pada PHP 8.1, 8.2, dan 8.3 yang umum di XAMPP/Laragon terbaru).
2. **Pola PHP MVC Kustom + Composer**:
   - Menggunakan arsitektur **MVC kustom ringan** (tanpa framework berat seperti Laravel/Symfony penuh) agar mudah dipelajari mahasiswa dan programmer pemula.
   - Menggunakan **Composer** untuk autoloading standar **PSR-4** (`composer.json`) dan paket utilitas esensial terkurasi (mis. pemuat `.env` ringan atau komponen terstandar sesuai `ARCHITECTURE.md`).
   - Pemisahan tanggung jawab yang jelas: `public/` (satu titik masuk *front controller* `index.php` + aset statis), `app/Controllers`, `app/Models`, `app/Services`, `app/Middleware`, `app/Views` (template + layout bersama), `config/`, `database/` (migrasi & seeder), `storage/` (upload terlindungi & log).
3. **Lapisan Basis Data Tunggal**: 100% akses database menggunakan **PDO dengan *prepared statement*** (`PDO::ATTR_EMULATE_PREPARES => false`, `PDO::ERRMODE_EXCEPTION`). Penggunaan `mysqli` di modul Kepesertaan dihapus sepenuhnya.

### 4.2 Auto Migrasi, Seeder & Rollback Basis Data (`NFR-DB`)
1. **Migrasi Terversi**: Seluruh tabel dan perubahan struktur didefinisikan sebagai berkas migrasi terurut (memiliki metode `up()` dan `down()`) yang riwayat eksekusinya dicatat dalam tabel pelacak migrasi (`schema_migrations`). Tidak boleh lagi ada `CREATE TABLE` atau `ALTER TABLE` *ad-hoc* di dalam controller/halaman bisnis.
2. **Auto Migrasi & Perintah CLI/Web**:
   - Tersedia mekanisme **CLI sederhana** (mis. `php bin/migrate.php` atau skrip Composer `composer db:migrate`, `composer db:seed`, `composer db:rollback`, `composer db:status`) **dan/atau** antarmuka setup ramah pemula saat instalasi awal sehingga programmer pemula tidak perlu mengimpor manual berkas SQL satu per satu.
   - Eksekusi migrasi bersifat **idempoten** (aman dijalankan berulang kali; hanya menjalankan migrasi yang belum tercatat).
3. **Seeder Terpisah**:
   - **Seeder Inti / Wajib** (*Core Seeder*): Mengisi data referensi wajib sistem agar aplikasi siap dipakai (114 baris `rk_fkrtl_item`, template pesan default PKP, dan pengaturan default bila diperlukan).
   - **Seeder Contoh / Demo** (*Demo Seeder*): Mengisi data dummy fiktif yang aman (BU contoh, peserta PKP contoh, faskes FKTP/FKRTL/Penunjang contoh, opsional akun demo untuk lingkungan lokal) agar demo & laporan kampus tidak mengekspos data pribadi/operasional nyata.
4. **Rollback Aman**: Mendukung pembatalan migrasi per langkah terakhir (`rollback --step=1`), per batch, atau reset terkontrol di lingkungan pengembangan (`APP_ENV=local`), dengan proteksi agar tidak terpicu tidak sengaja di produksi.

### 4.3 Kemudahan Setup bagi Programmer Awam di XAMPP / Laragon Windows (`NFR-SETUP`)
1. **Target Lingkungan Utama**: Berjalan mulus di **XAMPP** dan **Laragon** pada **Windows** (Apache + MySQL/MariaDB + PHP >= 8.1), baik pada virtual host (mis. `http://simonev-bpjs.test`) maupun subdirektori (`http://localhost/simonev-bpjs/public` atau konfigurasi DocumentRoot `.htaccess` yang terdokumentasi jelas).
2. **Konfigurasi Tunggal Berbasis `.env`**: Tersedia berkas `.env.example` berkomentar Bahasa Indonesia jelas (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_URL`, `APP_ENV`, `SETUP_KEY`). Berkas `.env` masuk `.gitignore` agar kredensial tidak pernah ikut terunggah ke repositori.
3. **Alur Instalasi <= 5 Langkah**:
   1. Salin/ekstrak proyek ke folder `htdocs` (XAMPP) atau `www` (Laragon).
   2. Jalankan `composer install` (atau panduan jelas jika Composer baru dipasang).
   3. Salin `.env.example` menjadi `.env` dan sesuaikan nama/akses database lokal.
   4. Jalankan perintah setup/migrasi otomatis (otomatis membuat database bila belum ada atau memberi instruksi 1 baris jelas, menjalankan migrasi & seeder inti).
   5. Buka halaman setup awal untuk membuat akun Admin pertama (atau lewat perintah CLI pembuat admin), lalu login.
4. **Pemeriksaan Prasyarat Ramah Pemula (*Health Check*)**: Jika ekstensi PHP penting belum aktif (`pdo_mysql`, `mbstring`, `fileinfo`, `zip`) atau folder `storage/` belum dapat ditulis atau `.env` belum dibuat, aplikasi/CLI menampilkan pesan berbahasa Indonesia yang konkret tentang cara mengaktifkannya di `php.ini` XAMPP/Laragon (bukan *fatal error* mentah).

### 4.4 Kebutuhan Keamanan — Menutup 100% Temuan (`NFR-SEC`)

| Kode | Temuan Keamanan (Audit & `CATATAN-PENGGABUNGAN.txt`) | Kebutuhan Wajib pada v1 Migrasi |
| :---: | --- | --- |
| `SEC-01` | **XSS di `pkp/index.php`** (`renderLunasTable()`, `renderRekapBuTable()`, `populateOfficerDropdown()` menulis data tanpa escape). | Seluruh output HTML di sisi server (`e()`) maupun sisi klien (DOM API `textContent` / fungsi escape konsisten) wajib disanitasi 100%; tidak ada interpolasi data pengguna mentah ke `innerHTML`. |
| `SEC-02` | **Sesi akun nonaktif/dihapus tetap berlaku** sampai sesi habis. | Middleware autentikasi wajib memvalidasi ulang status akun (`id`, `aktif=1`, `divisi`) terhadap tabel `users` pada setiap request; sesi yang tidak valid langsung dihancurkan dan dialihkan ke login (atau HTTP `401` untuk JSON). |
| `SEC-03` | **CSV Formula Injection** pada ekspor CSV Yanfaskes (`export.php`, `export_fkrtl.php`, `penunjang_lib.php`). | Setiap sel teks pada seluruh ekspor CSV yang diawali karakter formula (`=`, `+`, `-`, `@`, `\t`, `\r`) wajib dinetralkan (mis. diawali tanda petik tunggal `'`) sebelum ditulis ke `fputcsv()`. |
| `SEC-04` | **Validasi unggahan berkas Yanfaskes & header `nosniff`** (hanya cek ekstensi, tidak memverifikasi kecocokan konten MIME; `berkas.php` belum eksplisit `nosniff`; `.htaccess` penunjang tidak `Require all denied`). | 1) Validasi ganda: whitelist ekstensi **dan** verifikasi MIME nyata menggunakan `finfo_file()` yang cocok dengan ekstensi yang diizinkan.<br>2) Standardisasi batas ukuran unggahan (maks **15 MB** konsisten di seluruh Yanfaskes, dikonfigurasi di satu tempat).<br>3) Simpan file fisik di luar `public/` (mis. `storage/uploads/`) dan layani **hanya** melalui controller terautentikasi dengan header `X-Content-Type-Options: nosniff`, sanitasi nama file *Content-Disposition*, dan *inline preview* hanya untuk PDF/gambar tervalidasi. |
| `SEC-05` | **Kredensial DB `root` kosong di `config.php`, file sensitif (`database.sql`, `README.md`, `*.csv`) bisa diakses publik, belum ada `.htaccess` utama & HTTPS**. | 1) Pindahkan seluruh kredensial ke `.env` (`.gitignore`).<br>2) Gunakan folder `public/` sebagai *DocumentRoot* + `.htaccess` pengaman di root & `public/` yang memblokir akses langsung ke `.env`, `database/`, `storage/`, `vendor/`, `*.sql`, `*.md`, `*.txt`, `*.csv`, dan menonaktifkan *directory listing* (`Options -Indexes`).<br>3) Terapkan header keamanan HTTP (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin`, dan kebijakan CSP dasar), serta cookie `Secure` otomatis dan panduan aktivasi HTTPS untuk lingkungan produksi/hosting. |
| `SEC-06` | **Kueri `mysqli` non-prepared di Kepesertaan** (`master_badan_usaha.php`, `tambah_badan_usaha.php`, `rekap_pdtt.php`, `cetak_excel_pdtt.php`). | Konversi 100% kueri menjadi PDO *prepared statement* dengan parameter terikat (*parameter binding*). |
| `SEC-07` | **Integritas CSRF & Akses Setup Awal**. | Pertahankan validasi CSRF token pada seluruh `POST`/mutasi (termasuk logout & API), kunci otomatis route setup begitu admin pertama ada, dan pastikan error server tidak membocorkan *stack trace* / kredensial saat `APP_ENV=production`. |

### 4.5 Kepatuhan Standar UI/UX (`NFR-UIUX`)
Detail komponen, warna, tipografi, dan tata letak dirinci pada `DESIGN.md`, dengan syarat minimum yang wajib dipenuhi produk:
1. **Satu Design System Terpadu**: Menghilangkan inkonsistensi 3 kerangka tampilan berbeda (Bootstrap 5.3.0, Bootstrap 5.3.3, Tailwind CDN). Seluruh modul (Login, Admin, PKP, Kepesertaan, Yanfaskes) berbagi satu kerangka layout responsif (sidebar + topbar + identitas visual BPJS Kesehatan), satu sistem tipografi, palet warna, komponen tombol/badge/tabel/modal, dan pola notifikasi (*flash/toast*).
2. **Pengalaman Pengguna & Umpan Balik Jelas**:
   - Setiap aksi destruktif (hapus pengguna, hapus BU, hapus baris BAR, hapus faskes, hapus lampiran, reset data PKP) wajib menggunakan modal konfirmasi jelas (menggantikan `confirm()`/`alert()` mentah browser yang kini masih dipakai di PKP dan beberapa bagian Yanfaskes).
   - Setiap proses berat (VLOOKUP Excel, impor CSV, upload berkas, cetak Excel) wajib menampilkan *loading state* dan pesan status berhasil/gagal yang informatif dalam Bahasa Indonesia.
   - Keadaan kosong (*empty state*) pada tabel dan grafik memiliki panduan tindakan berikutnya.
3. **Responsivitas & Aksesibilitas Dasar**:
   - Dapat digunakan nyaman di layar desktop (1280px–1920px), laptop (1024px), dan tablet/mobile (sidebar dapat dibuka-tutup via drawer, tabel lebar memiliki *horizontal scroll*).
   - Memenuhi kontras warna standar **WCAG 2.1 Level AA**, setiap input memiliki `<label>` terkait, navigasi fokus keyboard terlihat (`:focus-visible`), angka finansial/statistik menggunakan `font-variant-numeric: tabular-nums`, dan dukungan mode cetak (`@media print`) untuk halaman rekap/dashboard/checklist.

### 4.6 Performa, Keandalan & Pemeliharaan (`NFR-OPS`)
1. **Stabilitas Pemrosesan Data Massal**: Impor Excel PKP (hingga 10.000 baris), VLOOKUP Kepesertaan (ratusan–ribuan baris pekerja per bulan), dan Import/Export CSV Yanfaskes berjalan dalam transaksi database atomik (*all-or-nothing*) sehingga kegagalan di tengah proses tidak meninggalkan data korup.
2. **Logging Terpusat**: Kesalahan tak terduga dan kegagalan database dicatat ke berkas log di `storage/logs/` tanpa menampilkan detail sensitif kepada pengguna akhir.
3. **Keterbacaan Kode**: Penamaan kelas, metode, rute, dan komentar konsisten, dengan konvensi sederhana sehingga programmer pemula dapat melacak alur `Route -> Middleware -> Controller -> Service/Model -> View` dengan cepat.

---

## 5. Batasan Ruang Lingkup (In-Scope vs Out-of-Scope)

### 5.1 Dalam Ruang Lingkup (*In-Scope* — v1 Migrasi)
- Migrasi penuh **100% fitur berjalan** pada 4 area: **Inti/Admin**, **PKP (SiBlast)**, **Kepesertaan (PDTT)**, dan **Yanfaskes (FKTP, FKRTL, Penunjang)**.
- Penyusunan arsitektur **PHP >= 8.1 MVC kustom + Composer (PSR-4)** dengan **PDO 100%** (menggantikan seluruh file PHP prosedural dan `mysqli`).
- Sistem **auto migrasi, seeder inti & dummy, serta rollback** basis data yang menggantikan seluruh DDL *ad-hoc* di runtime dan menyertakan tabel yang sebelumnya terlewat (`rk_fkrtl_profil`, kolom `wajib`, `id_petugas`, `unit_kerja`, `nib`, `npwp`, `master_sub_unit`, `tahun`).
- Penutupan **100% temuan keamanan** (`SEC-01` s.d. `SEC-07`) dan perbaikan bug teraudit (`uploaded_by`, parser angka Excel PKP, Menu LUNAS lintas sub-modul, penghapusan kode mati `#authScreen`).
- Penyatuan tampilan di bawah **satu Design System** standar UI/UX sesuai `DESIGN.md`.
- Paket setup ramah pemula untuk **XAMPP / Laragon (Windows)** lengkap dengan `.env.example`, pengecekan prasyarat, dan panduan instalasi ringkas.
- *Khusus misi dokumentasi saat ini*: Penyusunan 4 dokumen rencana (`PRD.md`, `DATABASE-SCHEME.md`, `ARCHITECTURE.md`, `DESIGN.md`) **tanpa mengubah kode aplikasi berjalan**.

### 5.2 Di Luar Ruang Lingkup (*Out-of-Scope* — v1 Migrasi)
- **Integrasi API Eksternal Resmi**: Tidak ada integrasi langsung dengan WhatsApp Business API (WABA) berbayar, EmailJS/SMTP massal otomatis (Fase 2), atau integrasi API internal BPJS Kesehatan (VClaim, PCare, Mobile JKN, OSS, Dukcapil).
- **Fitur `backup.php` via Antarmuka Web**: Ditunda ke **Fase 2** (lihat Bagian 3.5).
- **UI Pengelola Master Butir Checklist FKTP/FKRTL (`rk_item` / `rk_fkrtl_item`) & Toggle `wajib`**: Ditunda ke **Fase 2**; di v1 dikelola via migrasi/seeder.
- **Audit Trail Aktivitas Lengkap Seluruh Modul**: Di v1 cukup mempertahankan log yang sudah ada (`login_terakhir`, `message_log`, `pengaturan.diubah_oleh/diubah_pada`, `diunggah_oleh`/`uploaded_by`). Audit log menyeluruh di semua tabel ditunda ke Fase 2.
- **Multi-Cabang / Multi-Tenant**: Aplikasi tetap berfokus pada lingkup satu kantor cabang (BPJS Kesehatan Cabang Makassar, dengan nama cabang/pejabat dapat dikonfigurasi via menu Pengaturan).
- **Aplikasi Mobile Native / PWA Offline**: Fokus pada aplikasi web responsif.

---

## 6. Kriteria Penerimaan (Acceptance Criteria) & Peta Acuan Dokumen

### 6.1 Kriteria Penerimaan per Modul

#### A. Modul Inti, Autentikasi, Pengguna & Pengaturan (`AC-CORE`)
- **`AC-CORE-01`**: Saat database kosong (0 user) dan `SETUP_KEY` valid di `.env`, halaman setup dapat membuat akun `admin` pertama; setelah minimal 1 akun ada, halaman setup mengembalikan HTTP `403`.
- **`AC-CORE-02`**: Login memvalidasi username, password hash, status `aktif=1`, dan kesesuaian level divisi; 5 kali salah password mengunci akun 10 menit; admin dapat masuk ke Portal Admin maupun langsung ke salah satu divisi.
- **`AC-CORE-03`**: Akses lintas divisi oleh akun non-admin (baik halaman HTML maupun endpoint JSON/berkas) ditolak dengan HTTP `403`; permintaan tanpa sesi ditolak dengan redirect ke login (web) atau HTTP `401` (JSON).
- **`AC-CORE-04`**: Jika admin menonaktifkan atau menghapus akun yang sedang login di browser lain, permintaan berikutnya dari akun tersebut langsung ditolak dan sesinya dihancurkan (`SEC-02`).
- **`AC-CORE-05`**: Admin dapat menambah, menyunting (termasuk `id_petugas` & `unit_kerja` khusus divisi Kepesertaan), mereset password (sekaligus membuka kunci), menonaktifkan, dan menghapus pengguna, namun dicegah menonaktifkan/menghapus akunnya sendiri.
- **`AC-CORE-06`**: Semua pengguna terautentikasi dapat mengganti password sendiri dengan verifikasi password lama dan panjang minimal 8 karakter; logout hanya diproses via `POST` ber-token CSRF.
- **`AC-CORE-07`**: Admin dapat menyimpan dan mengembalikan nilai bawaan Pengaturan (UMK, batas atas upah, tarif iuran, 3 baris judul BAR, kota, 2 baris jabatan, pejabat penandatangan) dengan pratinjau live; perubahan langsung berlaku pada proses VLOOKUP dan Cetak Excel BAR berikutnya.

#### B. Modul PKP — SiBlast (`AC-PKP`)
- **`AC-PKP-01`**: Petugas PKP dan Admin dapat membuka 3 sub-modul (`siblast`, `autodebit`, `rehab`), mengunduh template contoh `.xlsx`, mengunggah data Excel (hingga 10.000 baris), serta menambah peserta manual dengan deduplikasi otomatis berbasis `import_key` per modul; nominal tagihan ter-parse akurat untuk format angka Indonesia maupun standar.
- **`AC-PKP-02`**: Editor template pesan menyimpan dan mereset teks per sub-modul di database, serta mengganti placeholder `[nama peserta]`, `[nomor kartu]`, dan `[jumlah tagihan]`/`[tagihan]` dengan benar saat pengiriman.
- **`AC-PKP-03`**: Klik tombol WA membuka tautan `wa.me` dengan format nomor `62...` dan pesan terisi; klik Email membuka `mailto:` dengan subjek & isi sesuai modul; keduanya menandai status `Terkirim`, mencatat ke `message_log`, dan menambah capaian petugas telekolekting terpilih.
- **`AC-PKP-04`**: Toggle status pembayaran (`Belum Lunas` <-> `Lunas`) memperbarui kartu metrik piutang secara instan dan tersinkronisasi dengan **Menu LUNAS** (dengan output aman anti-XSS, `SEC-01`).
- **`AC-PKP-05`**: Tabel Rekap PPU BU (`officers`) dan Rekap PPU PN (`rekap_pn`) dapat diperbarui inline, menghitung total/capaian/sisa/akumulasi secara akurat, dapat direset, serta fitur Export Rekap `.xlsx` dan Reset Data per modul berfungsi penuh dengan proteksi CSRF.

#### C. Modul Kepesertaan — PDTT (`AC-KEP`)
- **`AC-KEP-01`**: Dashboard menampilkan metrik Total BU dan Akumulasi Selisih sesuai tahun terpilih, tabel perbandingan lintas tahun, serta Identitas Petugas (`id_petugas`, `unit_kerja`).
- **`AC-KEP-02`**: CRUD Master Badan Usaha berjalan 100% via PDO *prepared statement*, memvalidasi NIB (13 digit) dan NPWP (15/16 digit), mengelola hingga 50 Sub Unit (pilih dari BU terdaftar atau tambah manual), mendukung pencarian lintas kolom + sub unit, serta menghapus BU beserta sub unitnya via `POST` + CSRF.
- **`AC-KEP-03`**: VLOOKUP Excel membaca File Master BPJS dan File Data BU (format menyamping maupun format lama), mencocokkan berdasarkan NIK lalu Nomor Kartu pada semua bulan yang beririsan, menerapkan batas UMK, batas atas upah, dan tarif dari Pengaturan Admin, menampilkan tab Cocok & Gagal per bulan, dan menghasilkan file unduhan `Laporan_Detail_Pekerja.xlsx`.
- **`AC-KEP-04`**: Hasil VLOOKUP tersimpan atomik ke tabel BAR (`rekap_pdtt_bu`) per `(nama_badan_usaha, bulan, tahun)` secara *upsert* (tanpa duplikasi bulan yang sama), dapat dilihat rincian bulannya di modal, dan dapat dihapus per baris bulan via `POST` + CSRF.
- **`AC-KEP-05`**: Cetak Excel BAR menghasilkan file `.xlsx` dengan 1 sheet per badan usaha pada tahun terpilih, lengkap dengan rumus Excel aktif, judul & penandatangan dinamis dari Pengaturan Admin, dan keterangan hasil rekonsiliasi.
- **`AC-KEP-06`**: Halaman Panduan menampilkan aturan perhitungan yang tersinkronisasi dengan Pengaturan Admin dan menyediakan unduhan kedua template Excel yang valid.

#### D. Modul Yanfaskes — Rekredensialing (`AC-YAN`)
- **`AC-YAN-01`**: Pemilih periode **Tahun** memfilter seluruh data FKTP, FKRTL, dan Penunjang secara konsisten; fitur **Salin dari Tahun Lain** menyalin identitas master ke tahun aktif dengan status `BELUM` tanpa menimpa kode yang sudah ada.
- **`AC-YAN-02`**: Dashboard dan Rekap menyajikan ringkasan status berkas manual, status kelengkapan otomatis (4 level), grafik Chart.js (dengan fallback informatif jika offline), daftar prioritas tindak lanjut, top kekurangan butir, dan beban PIC untuk FKTP, FKRTL, maupun tab Penunjang.
- **`AC-YAN-03`**: CRUD identitas & checklist **FKTP** (5 kelompok butir) dan **FKRTL** (Bagian A wajib + layanan tambahan B–E opsional + profil kepatuhan/tim di `rk_fkrtl_profil`) berjalan penuh baik di halaman penuh maupun modal, serta memperbarui status kelengkapan otomatis secara akurat.
- **`AC-YAN-04`**: Modul **Faskes Penunjang** (Apotek 9 butir + rekredensialing, Lab 6 butir + alamat, Optik 9 butir) mendukung tambah, ubah identitas & checklist (status, tanggal, catatan), hapus beserta file fisiknya, filter, paginasi, dan salin tahun; `uploaded_by` terekam dari ID pengguna aktif.
- **`AC-YAN-05`**: Fitur **Berkas Lampiran** (FKTP, FKRTL, dan Penunjang) memvalidasi ekstensi + MIME nyata (`finfo`), menolak file palsu/berbahaya, menyimpan di luar `public/`, melayani lewat endpoint terautentikasi dengan header `X-Content-Type-Options: nosniff`, dan menghapus file fisik saat rekaman/faskes dihapus (`SEC-04`).
- **`AC-YAN-06`**: **Import CSV** mendeteksi delimiter & jenis sheet (FKTP 104/105 kolom vs FKRTL), menormalisasi penulisan `Ada/Tidak Ada`, mengeksekusi dalam transaksi DB, dan menampilkan laporan hasil impor.
- **`AC-YAN-07`**: **Pusat Export** menghasilkan CSV UTF-8 BOM (FKTP, FKRTL, Apotek, Lab, Optik, Penunjang Gabungan) dan paket **ZIP SEMUA** dengan seluruh sel berawalan karakter formula (`=`, `+`, `-`, `@`) telah dinetralkan (`SEC-03`).

#### E. Kebutuhan Non-Fungsional & Setup (`AC-NFR`)
- **`AC-NFR-01`**: Aplikasi berjalan tanpa error atau deprecation warning pada **PHP 8.1, 8.2, dan 8.3** menggunakan arsitektur MVC kustom + Composer PSR-4 + PDO 100%.
- **`AC-NFR-02`**: Perintah migrasi membangun seluruh skema dari database kosong secara idempoten; seeder inti mengisi referensi wajib; seeder dummy mengisi data contoh fiktif; rollback membatalkan migrasi dengan bersih.
- **`AC-NFR-03`**: File sensitif (`.env`, `database/`, `storage/`, `vendor/`, `*.sql`, `*.md`, `*.csv`) tidak dapat diakses lewat HTTP; seluruh temuan `SEC-01` s.d. `SEC-07` terverifikasi tertutup.
- **`AC-NFR-04`**: Programmer pemula dapat menyelesaikan pemasangan di XAMPP/Laragon (Windows) dalam <= 5 langkah mengikuti panduan tanpa menyunting file kode PHP.
- **`AC-NFR-05`**: Seluruh halaman mematuhi standar UI/UX terpadu di `DESIGN.md`, responsif di desktop & mobile, dan bebas dialog `alert()`/`confirm()` mentah pada alur utama.

---

### 6.2 Peta Acuan ke Dokumen Turunan

| Dokumen Turunan | Bagian PRD yang Wajib Diacu | Fokus Keluaran yang Diharapkan |
| --- | --- | --- |
| **`DATABASE-SCHEME.md`** | Bagian 1.2, 3.1–3.5, 4.2, `AC-NFR-02` | ERD lengkap seluruh 23 tabel target (`schema_migrations`, `users`, `pengaturan`, `officers`, `pkp_rekap_bu`, `rekap_pn`, `participants`, `message_templates`, `message_log`, `master_badan_usaha`, `master_sub_unit`, `rekap_pdtt_bu`, `rk_faskes`, `rk_item`, `rk_faskes_item`, `rk_fkrtl_item`, `rk_fkrtl_nilai`, `rk_fkrtl_layanan`, `rk_fkrtl_profil`, `rk_berkas`, `rk_penunjang`, `rk_penunjang_nilai`, `rk_penunjang_berkas`), relasi FK & indeks, normalisasi periode PKP (`pkp_rekap_bu` dan kolom periode `rekap_pn`), urutan file migrasi (`up`/`down`), pemisahan Core Seeder vs Demo Seeder, dan mekanisme rollback. |
| **`ARCHITECTURE.md`** | Bagian 1.2–1.3, 2.2–2.3, 3.1–3.5, 4.1–4.4, 4.6, `AC-NFR-01`–`04` | Struktur folder MVC kustom + `composer.json` (PSR-4), siklus *request-response* (Router, Middleware Auth/RBAC/CSRF/Session-Recheck, Controller, Service, Repository/Model PDO, View Engine), desain endpoint API PKP & Berkas, arsitektur upload aman di `storage/`, mitigasi teknis `SEC-01` s.d. `SEC-07`, mekanisme CLI/auto-migrasi, serta panduan setup langkah demi langkah di XAMPP/Laragon Windows. |
| **`DESIGN.md`** | Bagian 1.2, 2.1, 3.1–3.4, 4.5, `AC-NFR-05` | Design System tunggal BPJS Kesehatan (pemilihan 1 kerangka CSS konsisten, palet warna, tipografi, grid, sidebar/topbar terpadu, komponen kartu statistik, tabel data, modal konfirmasi/form/checklist, feedback toast/loading/empty state, standar aksesibilitas WCAG AA, responsivitas, dan *print stylesheet*). |
