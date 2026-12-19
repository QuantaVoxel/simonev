# SIMONEV BPJS Kesehatan — Cabang Makassar

Sistem Informasi Monitoring dan Evaluasi terpadu untuk tiga divisi operasional **BPJS Kesehatan Kantor Cabang Makassar** dalam satu aplikasi **PHP >= 8.1 MVC Kustom + Composer (PSR-4)** dengan lapisan database tunggal **PDO MySQL/MariaDB**.

- **Administrasi & Inti Sistem**: Setup admin awal (`/setup`), autentikasi tunggal lintas divisi (`/login`, `POST /logout`), Portal Admin (`/portal`), Kelola Pengguna RBAC (`/pengguna`), Pengaturan Iuran & BAR (`/pengaturan`), dan Ganti Password Pribadi (`/akun`).
- **PKP (SiBlast)**: Penagihan peserta menunggak (`SiBlast-WE`, `AutoDebit`, `REHAB`), pengiriman WA/Email, Menu LUNAS, serta rekap PPU BU (`pkp_rekap_bu`) dan PPU PN (`rekap_pn`).
- **Kepesertaan (PDTT)**: Master Badan Usaha & Sub Unit, rekonsiliasi PDTT (VLOOKUP Excel multi-bulan), dan cetak Excel Berita Acara Rekonsiliasi (BAR) via `PhpSpreadsheet`.
- **Yanfaskes (Rekredensialing)**: Monitoring berkas & checklist FKTP, FKRTL (Bagian A–E + profil tim), dan Faskes Penunjang (Apotek, Lab, Optik), unggah berkas aman, serta import/export CSV & ZIP.

> **Keamanan Akun**: Aplikasi ini **tidak menyediakan akun atau password bawaan (*hardcoded*)**. Akun administrator pertama dibuat sendiri melalui halaman `/setup` (dengan `SETUP_KEY`) atau perintah CLI `composer make:admin`.

---

## Status Migrasi Saat Ini

| Area | Status | Keterangan |
| :--- | :---: | :--- |
| **Fondasi Core MVC, Composer PSR-4 & Keamanan** | Selesai | Front Controller `public/index.php`, Router, Middleware (`auth`, `session_validator`, `role`, `csrf`, `guest`, `setup_guard`, `security_headers`), PDO 100%, `.htaccess` berlapis. |
| **Database: 23 Tabel, Auto Migrasi, Seeder & Rollback** | Selesai | 5 file migrasi (`schema_migrations` + 22 tabel domain), `CoreSeeder`, `DemoSeeder`, CLI `bin/console`, advisory lock `GET_LOCK`, dan auto-migrasi khusus `APP_ENV=local`. |
| **Design System BPJS & App Shell Offline** | Selesai | `layouts/app.php` & `layouts/auth.php`, `public/assets/css/app.css` (`.smv-*`, WCAG 2.1 AA), `public/assets/js/app.js` (`SMV.toast`, `SMV.confirm`), Bootstrap 5.3.3 & Font Awesome 6 lokal. |
| **Auth, Setup, Portal Admin, Pengguna, Pengaturan & Akun** | Selesai | Terverifikasi melalui pengujian PHPUnit dan uji jalan MySQL/HTTP. |
| **Modul PKP, Kepesertaan & Yanfaskes** | Selesai | Seluruh modul divisi (SiBlast, PDTT & Ekspor Excel BAR, Yanfaskes FKTP/FKRTL/Penunjang, Import/Export CSV & ZIP, serta ETL data lama) aktif dan terproteksi RBAC + CSRF. Arsip skrip SQL lama berada di `database/legacy/` (dan snapshot kode lama pada git tag `legacy-baseline`). |

---

## 1. Prasyarat Sistem

Pastikan perangkat Anda sudah memasang:

1. **PHP >= 8.1** (kompatibel PHP 8.1, 8.2, 8.3+) dengan ekstensi aktif di `php.ini`:
   - `pdo` dan `pdo_mysql`
   - `mbstring`
   - `fileinfo`
   - `zip`
   - `json`
   - `xml` dan `gd` *(dibutuhkan `phpoffice/phpspreadsheet` untuk fitur ekspor Excel)*
2. **Composer** (pengelola paket PHP).
3. **MySQL 8.0+ atau MariaDB 10.4+** (dapat memakai **Laragon**, **XAMPP**, atau MySQL standalone).

---

## 2. Panduan Instalasi Cepat (Ramah Pemula — Windows Laragon / XAMPP)

Ikuti 5 langkah berikut secara berurutan tanpa perlu mengedit kode PHP inti:

### Langkah 1: Siapkan Folder Proyek & Layanan Database

- **Laragon (Direkomendasikan di Windows)**:
  1. Salin/klon folder proyek ke `C:\laragon\www\simonev-bpjs`.
  2. Buka Laragon lalu klik **Start All** (Apache & MySQL aktif).
- **XAMPP (Windows)**:
  1. Salin/klon folder proyek ke `C:\xampp\htdocs\simonev-bpjs`.
  2. Buka **XAMPP Control Panel** lalu klik **Start** pada **Apache** dan **MySQL**.

> **Catatan Pembuatan Database**: Pada mode lokal (`APP_ENV=local`), perintah `composer setup` / `composer migrate` akan **membuat database `simonev_bpjs` secara otomatis** bila user database (misalnya `root`) memiliki hak `CREATE`. Jika memakai user terbatas, buat database kosong `simonev_bpjs` (charset `utf8mb4_unicode_ci`) terlebih dahulu lewat phpMyAdmin/HeidiSQL.

### Langkah 2: Pasang Dependensi Composer

Buka terminal (Command Prompt / PowerShell / Terminal Laragon) di folder proyek, lalu jalankan:

```bash
composer install
```

### Langkah 3: Salin & Sesuaikan File `.env`

Salin `.env.example` menjadi `.env`:

- **Windows (Command Prompt)**:
  ```cmd
  copy .env.example .env
  ```
- **PowerShell / Git Bash / Linux / macOS**:
  ```bash
  cp .env.example .env
  ```

Buka `.env` dan sesuaikan pengaturan lokal Anda:

```ini
APP_NAME="SIMONEV BPJS"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
APP_TIMEZONE=Asia/Makassar
AUTO_MIGRATE=true

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=simonev_bpjs
DB_USER=root
DB_PASS=

# Isi minimal 8 karakter untuk mengaktifkan wizard /setup
SETUP_KEY=ganti-kunci-setup-min-8-karakter
```

> Untuk XAMPP/Laragon standar, `DB_USER=root` dan `DB_PASS=` kosong sudah sesuai. Jika menjalankan lewat Virtual Host Apache (bukan `composer serve`), ubah `APP_URL` mengikuti alamat browser Anda (mis. `http://simonev-bpjs.test` atau `http://localhost/simonev-bpjs/public`).

### Langkah 4: Jalankan Preflight, Migrasi & Seeder Inti

Jalankan satu perintah ringkas berikut untuk mengecek prasyarat, membangun 23 tabel, dan mengisi data referensi inti (`CoreSeeder`):

```bash
composer setup
```

*(Setara dengan menjalankan `composer preflight`, `composer migrate`, dan `composer seed` secara berurutan.)*

Opsional — jika ingin mengisi **data contoh (dummy fiktif)** untuk demo atau pengujian lokal:

```bash
composer seed:demo
```

### Langkah 5: Jalankan Server & Buat Akun Administrator Pertama

Jalankan server pengembangan lokal:

```bash
composer serve
```

Aplikasi aktif di **`http://127.0.0.1:8000`**.

> **Opsi Apache (Laragon / XAMPP)**: Arahkan **DocumentRoot** Virtual Host ke folder **`public/`** (bukan folder root proyek) agar `app/`, `config/`, `database/`, `storage/`, dan `.env` terlindungi dari akses publik.

Buat akun administrator pertama melalui salah satu cara berikut:

1. **Lewat Browser (`/setup`)**:
   - Buka **`http://127.0.0.1:8000/setup`**.
   - Periksa status *Preflight Check*, masukkan `SETUP_KEY` yang sesuai dengan `.env`, lalu isi username, nama lengkap, dan password (minimal 8 karakter).
   - Setelah berhasil, halaman `/setup` otomatis terkunci (`403 Forbidden`). Kosongkan kembali `SETUP_KEY=` di `.env` sebagai pengamanan tambahan.
2. **Lewat Terminal (CLI)**:
   ```bash
   composer make:admin
   ```

Setelah itu masuk melalui **`/login`** sebagai **Admin** untuk mengelola pengguna dan pengaturan aplikasi.

---

## 3. Daftar Perintah CLI & Skrip Composer

Seluruh utilitas database dan pengembangan tersedia lewat `php bin/console` dan alias Composer:

| Perintah Composer | Perintah Langsung `bin/console` | Kegunaan |
| :--- | :--- | :--- |
| `composer setup` | `preflight` + `migrate` + `db:seed` | Setup awal lengkap dalam 1 perintah |
| `composer preflight` | `php bin/console preflight` | Cek versi PHP, ekstensi, `.env`, folder `storage/`, & koneksi DB |
| `composer migrate` (`db:migrate`) | `php bin/console migrate` | Jalankan seluruh migrasi database yang tertunda |
| `composer db:status` | `php bin/console migrate:status` | Lihat status migrasi (`Ran`/`Pending`), batch, & checksum |
| `composer seed` (`db:seed`) | `php bin/console db:seed` | Jalankan `CoreSeeder` (referensi wajib, idempoten) |
| `composer seed:demo` (`db:seed-demo`) | `php bin/console db:seed --demo` | Jalankan `DemoSeeder` (data contoh fiktif, diblokir di produksi) |
| `composer rollback` (`db:rollback`) | `php bin/console migrate:rollback` | Batalkan batch migrasi terakhir (mendukung `--steps=N`) |
| `composer reset` | `php bin/console migrate:reset` | Batalkan seluruh migrasi dari terbaru hingga terlama |
| `composer fresh` (`db:fresh`) | `php bin/console migrate:fresh --seed` | Hapus seluruh tabel lalu migrasi ulang + `CoreSeeder` |
| `composer db:migrate-legacy` | `php bin/console db:migrate-legacy` | ETL migrasi data DB lama *side-by-side* ke skema v2 (`--dry-run` didukung) |
| `composer db:verify-legacy` | `php bin/console db:verify-legacy` | Audit *Row Count Parity*, agregat moneter, dan berkas fisik pasca-ETL |
| `composer make:admin` | `php bin/console make:admin` | Buat akun administrator pertama via terminal |
| `composer serve` | `php -S 127.0.0.1:8000 -t public` | Jalankan server lokal PHP built-in |
| `composer test` | `vendor/bin/phpunit` | Jalankan seluruh unit & integration test PHPUnit |

---

## 4. Struktur Direktori Proyek

```text
simonev-bpjs/
├── public/                 # Satu-satunya DocumentRoot publik (index.php, .htaccess, assets/)
├── app/
│   ├── Core/               # Fondasi MVC (Application, Router, Request, Response, Database, View, Session, Csrf, Flash)
│   ├── Enums/              # Enum PHP 8.1+ (Divisi)
│   ├── Middleware/         # Auth, SessionValidator, Role, Csrf, Guest, SetupGuard, SecurityHeaders
│   ├── Controllers/        # Controller inti & subfolder modul (Admin, Pkp, Kepesertaan, Yanfaskes)
│   ├── Models/             # Model akses data 100% PDO prepared statement
│   ├── Services/           # Logika bisnis (AuthService, PreflightService, dst.)
│   └── Views/              # Template PHP (layouts/, partials/, auth/, portal/, users/, settings/, account/, errors/)
├── config/                 # Konfigurasi berbasis .env (app, database, divisions, security, upload)
├── routes/web.php          # Definisi seluruh rute HTTP & middleware
├── database/               # MigrationRunner, SeederRunner, AutoMigrator, etl/, migrations/ (5 file, 23 tabel), seeders/
├── storage/                # logs/, uploads/{berkas,penunjang}, framework/, backups/ (terlindungi di luar public/)
├── bin/console             # Antarmuka CLI manajemen database & setup
└── tests/                  # Suite pengujian PHPUnit
```

---

## 5. Rute Aktif, Hak Akses (RBAC) & Keamanan

| Divisi | Rute Utama | Keterangan |
| :--- | :--- | :--- |
| `admin` | `/portal` (alias `/admin/portal`), `/pengguna` (`/admin/pengguna`), `/pengaturan` (`/admin/pengaturan`), `/pkp`, `/kepesertaan`, `/yanfaskes` | Akses penuh lintas divisi |
| `pkp` | `/pkp` | Khusus modul PKP (SiBlast) |
| `kepesertaan` | `/kepesertaan` | Khusus modul Kepesertaan (PDTT) |
| `yanfaskes` | `/yanfaskes` | Khusus modul Yanfaskes (Rekredensialing) |
| Semua terautentikasi | `/akun`, `POST /logout` | Ganti password pribadi & keluar aman |
| Publik / Sistem | `/`, `/login`, `/setup`, `/health` | Pengalih awal, login, setup pertama, dan health check JSON |

Ringkasan pengamanan bawaan:
- **Validasi Sesi Real-Time (`SessionValidatorMiddleware`)**: Jika admin menonaktifkan atau menghapus akun yang sedang login, sesi akun tersebut langsung terputus pada permintaan berikutnya.
- **Proteksi Brute-Force**: 5 kali gagal password berturut-turut mengunci akun selama 10 menit (otomatis terbuka saat admin mereset password).
- **CSRF & Security Headers**: Seluruh permintaan pengubah data (`POST`/`PUT`/`DELETE`, termasuk `POST /logout`) wajib menyertakan token CSRF; setiap respon dilengkapi `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, dan `Referrer-Policy`.
- **Isolasi File Sensitif**: `.htaccess` di root, `public/`, dan `storage/` memblokir akses langsung ke `.env`, `database/`, `storage/`, `vendor/`, `*.sql`, `*.md`, dan `*.csv`.

---

## 6. Migrasi Data Lama Side-by-Side (`simonev_bpjs` -> `simonev_bpjs_v2`) & Cutover

Untuk memindahkan data operasional dari aplikasi prosedural lama (`simonev_bpjs`) ke skema v2 (`simonev_bpjs_v2`) tanpa mengubah atau merusak database lama (*read-only* di DB sumber, target **RPO = 0**, **RTO < 5 menit**):

### Langkah 1: Backup & Salin Lampiran Fisik
1. Hentikan penulisan pada aplikasi lama selama jendela migrasi, lalu buat cadangan SQL:
   ```bash
   mysqldump -h 127.0.0.1 -u root -p --single-transaction --routines --triggers simonev_bpjs > backup_simonev_bpjs_lama.sql
   ```
2. Salin seluruh berkas unggahan lama dari `yanfaskes/uploads/berkas/` dan `yanfaskes/uploads/penunjang/` ke `storage/uploads/berkas/` dan `storage/uploads/penunjang/`.

### Langkah 2: Siapkan Skema Target Bersih (`simonev_bpjs_v2`)
Buat database baru `simonev_bpjs_v2` (charset `utf8mb4_unicode_ci`), arahkan `DB_NAME=simonev_bpjs_v2` di `.env`, lalu bangun 23 tabel bersih (tanpa `DemoSeeder`):
```bash
php bin/console migrate
```

### Langkah 3: Pratinjau (`--dry-run`) & Eksekusi ETL
1. Jalankan pratinjau tanpa menulis ke target untuk memeriksa transformasi, pembersihan *orphan*, deduplikasi BAR, dan berkas fisik:
   ```bash
   php bin/console db:migrate-legacy --source=simonev_bpjs --target=simonev_bpjs_v2 --year=2026 --month=12 --dry-run
   ```
2. Jalankan transfer penuh (otomatis menjalankan audit verifikasi di akhir proses):
   ```bash
   php bin/console db:migrate-legacy --source=simonev_bpjs --target=simonev_bpjs_v2 --year=2026 --month=12
   ```
   *(Jika mengulang uji ETL ke DB target yang sudah terisi, tambahkan `--truncate-target`. Untuk menjalankan audit ulang secara terpisah, gunakan `php bin/console db:verify-legacy --source=simonev_bpjs --target=simonev_bpjs_v2`.)*

### Langkah 4: Cutover & Rencana Fallback (`RTO < 5 menit`, `RPO = 0`)
- **Cutover**: Setelah `db:verify-legacy` lulus 100% (*Row Count Parity*, `SUM(nilai_tagihan)`, `SUM(selisih_kurang_lebih)`, dan berkas fisik `storage/uploads/`) serta *smoke test* login/modul berhasil, arahkan `.env` produksi ke `DB_NAME=simonev_bpjs_v2`. Pertahankan database `simonev_bpjs` lama dalam kondisi *read-only* selama 7–14 hari.
- **Fallback**: Jika terjadi kendala kritis pasca-cutover, arahkan kembali aplikasi/konfigurasi DB ke `simonev_bpjs` lama (atau pulihkan dari `backup_simonev_bpjs_lama.sql`). Karena database lama tidak pernah dimodifikasi oleh proses ETL, pemulihan memakan waktu **< 5 menit (RTO)** dengan kehilangan data pra-cutover **nol (RPO = 0)**.

---

## 7. Pengujian Otomatis

Jalankan seluruh suite pengujian PHPUnit dengan:

```bash
composer test
```

> Pengujian migrasi dan seeder secara otomatis menggunakan database pengujian terpisah **`simonev_bpjs_test`** agar data pengembangan di `simonev_bpjs` tetap aman. Pastikan layanan MySQL/MariaDB aktif sebelum menjalankan `composer test`.

---

## 8. Dokumentasi Proyek

| Dokumen | Isi & Kegunaan |
| :--- | :--- |
| [`PRD.md`](PRD.md) | Spesifikasi kebutuhan produk, audit sistem lama, matriks RBAC, ruang lingkup v1 vs Fase 2, dan kriteria penerimaan (`AC-*`). |
| [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md) | ERD & spesifikasi 23 tabel target, desain migrasi/seeder/rollback, serta rencana ETL migrasi data lama *side-by-side*. |
| [`ARCHITECTURE.md`](ARCHITECTURE.md) | Blueprint PHP MVC kustom, daftar paket Composer, mitigasi keamanan (`SEC-01` s.d. `SEC-07`), dan panduan setup Windows. |
| [`DESIGN.md`](DESIGN.md) | Design System BPJS terpadu (WCAG 2.1 AA), katalog komponen `.smv-*`, wireframe layar, dan standar View/JS anti-XSS. |
| [`AGENTS.md`](AGENTS.md) | Panduan kerja, arsitektur aktual, konvensi kode, dan pagar pengaman untuk kontributor & AI coding agents. |

---

## 9. Troubleshooting Error Umum

1. **`vendor/autoload.php` tidak ditemukan saat menjalankan `php bin/console`**
   - Jalankan `composer install` di folder proyek.
2. **Error `could not find driver` atau ekstensi (`pdo_mysql`, `zip`, `fileinfo`) belum aktif**
   - Buka `php.ini` (Laragon: *Menu -> PHP -> php.ini*; XAMPP: *Config -> PHP (php.ini)*), hapus tanda `;` di depan `extension=pdo_mysql`, `extension=mbstring`, `extension=fileinfo`, `extension=zip`, `extension=gd`, simpan, lalu restart Apache/terminal.
3. **Error `SQLSTATE[HY000] [2002]` atau `[1045] Access denied`**
   - Pastikan layanan **MySQL/MariaDB** sudah menyala dan cek `DB_HOST`, `DB_PORT`, `DB_USER`, serta `DB_PASS` di `.env`.
4. **Error `SQLSTATE[HY000] [1049] Unknown database 'simonev_bpjs'`**
   - Buat database `simonev_bpjs` (charset `utf8mb4_unicode_ci`) di phpMyAdmin/HeidiSQL, lalu ulangi `composer setup`.
5. **Port `8000` sudah digunakan saat `composer serve`**
   - Jalankan pada port lain: `php -S 127.0.0.1:8080 -t public` dan sesuaikan `APP_URL=http://127.0.0.1:8080` di `.env`.
6. **Halaman `404 Not Found` di Apache/XAMPP**
   - Pastikan `DocumentRoot` Virtual Host menunjuk ke `.../simonev-bpjs/public`, `AllowOverride All` aktif, dan modul `mod_rewrite` menyala.
7. **Halaman `/setup` mengembalikan `403 Forbidden`**
   - Normal terjadi jika sudah ada minimal 1 akun di tabel `users` atau `SETUP_KEY` di `.env` kurang dari 8 karakter. Langsung masuk via `/login`, atau pada lingkungan lokal jalankan `composer fresh` diikuti `composer make:admin`.
