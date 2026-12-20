# SIMONEV BPJS Kesehatan — Cabang Makassar

Sistem Informasi Monitoring dan Evaluasi terpadu untuk **3 divisi operasional** dan **Administrasi Terpusat** di **BPJS Kesehatan Kantor Cabang Makassar**, dibangun dengan arsitektur **PHP >= 8.1 MVC Kustom + Composer (PSR-4)**, **100% PDO MySQL/MariaDB**, serta berjalan **100% offline tanpa ketergantungan CDN wajib**.

- **Administrasi & Inti Sistem**: Setup admin awal (`/setup`), autentikasi tunggal lintas divisi (`/login`, `POST /logout`), Portal Admin (`/portal`), Kelola Pengguna RBAC (`/pengguna`), Pengaturan Iuran & BAR (`/pengaturan`), Ganti Password Pribadi (`/akun`), dan **Backup Database & Lampiran ZIP** (`/admin/backup`).
- **PKP (SiBlast)**: Penagihan peserta menunggak (`SiBlast-WE`, `AutoDebit`, `REHAB`), impor massal Excel hingga 10.000 baris (deduplikasi SHA-256), kirim WA (`wa.me`) & Email (`mailto:` + opsi **SMTP otomatis `PHPMailer`**), **Menu LUNAS lintas 3 sub-modul** (`/pkp/lunas`), serta Rekap PPU BU (`/pkp/rekap-bu`) & PPU PN (`/pkp/rekap-pn`) berperiode `(Tahun, Bulan)`.
- **Kepesertaan (PDTT)**: Dashboard multi-tahun, Master Badan Usaha (NIB/NPWP) + hingga 50 Sub Unit, rekonsiliasi PDTT (VLOOKUP Excel multi-bulan, `DECIMAL(16,2)`), dan **Cetak Excel Berita Acara Rekonsiliasi (BAR)** multi-sheet di server via `PhpSpreadsheet`.
- **Yanfaskes (Rekredensialing)**: Dashboard & Rekap 4 status kelengkapan otomatis (+ grafik Chart.js lokal), Daftar & Detail **FKTP** (5 accordion + kolom `wajib`), Daftar & Checklist **FKRTL** (114 baris Bagian A–E + profil tim), **Faskes Penunjang** (Apotek, Lab, Optik), unggah/unduh berkas aman maks 15 MB (`finfo_file()` + `nosniff`), Import/Export CSV & paket ZIP anti formula injection, serta **Pengelola Master Butir FKTP & Toggle Wajib** (`/yanfaskes/master-item`).

> **Keamanan Akun**: Aplikasi ini **tidak menyediakan akun atau password bawaan (*hardcoded*)**. Akun administrator pertama dibuat sendiri melalui `/setup` (dengan `SETUP_KEY`) atau perintah CLI `composer make:admin`.

---

## Status Proyek Saat Ini

| Area | Status | Ringkasan Implementasi |
| :--- | :---: | :--- |
| **Core MVC, Composer PSR-4 & Keamanan** | Selesai | Front Controller `public/index.php`, Router, 8 Middleware (`auth`, `session_validator`, `role`, `csrf`, `guest`, `setup_guard`, `security_headers` + CSP), 100% PDO, `.htaccess` 3 lapis, Monolog rotating log. |
| **Database 23 Tabel, Auto Migrasi, Seeder & Rollback** | Selesai | 5 file migrasi (`schema_migrations` + 22 tabel domain), `CoreSeeder`, `DemoSeeder`, CLI `bin/console`, advisory lock `GET_LOCK`, dan auto-migrasi khusus `APP_ENV=local`. |
| **Design System BPJS & Aset Lokal Offline** | Selesai | `layouts/app.php` & `layouts/auth.php`, `public/assets/css/app.css` (`.smv-*`, WCAG 2.1 AA), `public/assets/js/app.js` (`SMV.toast`, `SMV.confirm`), Bootstrap 5.3.3, Font Awesome 6, Chart.js, & SheetJS lokal. |
| **Modul Inti, PKP, Kepesertaan & Yanfaskes** | Selesai | 100% fitur v1 aktif & lolos audit keamanan (`SEC-01` s.d. `SEC-07`) serta verifikasi QA. |
| **Fitur Fase 2 & ETL Migrasi Data Lama** | Selesai | Backup Web Admin (`/admin/backup`), Email SMTP PKP (`PHPMailer`), UI Master Butir & Toggle Wajib (`/yanfaskes/master-item`), serta CLI ETL *side-by-side* (`db:migrate-legacy` & `db:verify-legacy`). |
| **Pengujian Otomatis (PHPUnit)** | Lulus 100% | **24 file uji — 113 tests, 3.993 assertions** (`failOnWarning=true`, `failOnDeprecation=true`). |

---

## 1. Prasyarat Sistem

1. **PHP >= 8.1** (kompatibel PHP 8.1, 8.2, 8.3+) dengan ekstensi aktif di `php.ini`:
   - `pdo`, `pdo_mysql`, `mbstring`, `fileinfo`, `zip`, `json`, `xml`, `gd`, `openssl`
2. **Composer** (pengelola paket PHP).
3. **MySQL 8.0+ atau MariaDB 10.4+** (Laragon, XAMPP, atau MySQL/MariaDB server).

---

## 2. Instalasi Cepat Lokal (5 Langkah — Windows Laragon / XAMPP)

> Untuk panduan deploy lengkap ke **Laragon**, **XAMPP (VirtualHost & subdirektori)**, **Niagahoster (hPanel/cPanel)**, dan **VPS Linux (Nginx/Apache + SSL)**, baca **[docs/PANDUAN-DEPLOY-DAN-PUBLISH.md](docs/PANDUAN-DEPLOY-DAN-PUBLISH.md)**.

### Langkah 1: Siapkan Folder Proyek & Layanan Database
- **Laragon**: Letakkan proyek di `C:\laragon\www\simonev-bpjs` lalu klik **Start All**.
- **XAMPP**: Letakkan proyek di `C:\xampp\htdocs\simonev-bpjs` lalu klik **Start** pada **Apache** dan **MySQL**.

> Pada mode lokal (`APP_ENV=local`), `composer setup` otomatis membuat database `simonev_bpjs` jika user DB (`root`) memiliki hak `CREATE`. Jika memakai user terbatas, buat database kosong `simonev_bpjs` (`utf8mb4_unicode_ci`) terlebih dahulu.

### Langkah 2: Pasang Dependensi Composer
```bash
composer install
```

### Langkah 3: Salin & Sesuaikan `.env`
```bash
# Windows CMD: copy .env.example .env
# PowerShell / Git Bash / Linux / macOS:
cp .env.example .env
```

Isi konfigurasi utama di `.env`:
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

# Minimal 8 karakter untuk mengaktifkan /setup (kosongkan setelah admin dibuat)
SETUP_KEY=ganti-kunci-setup-min-8-karakter

# Opsional: path mysqldump untuk Backup Admin (kosong = pakai eksportir PDO PHP murni)
MYSQLDUMP_BIN=

# Opsional: aktifkan MAIL_ENABLED=true bila ingin mengirim email PKP via SMTP (false = mailto:)
MAIL_ENABLED=false
```

### Langkah 4: Jalankan Preflight, Migrasi 23 Tabel & Seeder Inti
```bash
composer setup
```
*(Opsional untuk mengisi data contoh fiktif saat demo/pengujian lokal: `composer seed:demo`.)*

### Langkah 5: Jalankan Server & Buat Akun Admin Pertama
```bash
composer serve
```
Buka **`http://127.0.0.1:8000/setup`** untuk membuat akun Admin pertama (atau jalankan `composer make:admin` di terminal), kosongkan kembali `SETUP_KEY=` di `.env`, lalu masuk melalui **`/login`**.

> **Opsi Laragon / XAMPP tanpa `composer serve`**: Arahkan **DocumentRoot** Virtual Host ke folder **`public/`** (bukan root proyek) agar `.env`, `app/`, `config/`, `database/`, dan `storage/` tetap terlindungi.

---

## 3. Daftar Perintah CLI (`bin/console`) & Skrip Composer

| Perintah Composer | Perintah Langsung `bin/console` | Kegunaan |
| :--- | :--- | :--- |
| `composer setup` | `preflight` + `migrate` + `db:seed` | Setup awal lengkap dalam 1 perintah |
| `composer preflight` | `php bin/console preflight` | Cek versi PHP, ekstensi, `.env`, `storage/`, & koneksi DB |
| `composer migrate` (`db:migrate`) | `php bin/console migrate` | Jalankan seluruh migrasi database yang tertunda |
| `composer db:status` | `php bin/console migrate:status` | Lihat status migrasi (`Ran`/`Pending`), batch, & checksum |
| `composer seed` (`db:seed`) | `php bin/console db:seed` | Jalankan `CoreSeeder` (referensi wajib, 100% idempoten) |
| `composer seed:demo` (`db:seed-demo`) | `php bin/console db:seed --demo` | Jalankan `DemoSeeder` (data fiktif, diblokir di produksi) |
| `composer rollback` (`db:rollback`) | `php bin/console migrate:rollback` | Batalkan batch migrasi terakhir (mendukung `--steps=N`) |
| `composer reset` | `php bin/console migrate:reset` | Batalkan seluruh migrasi dari terbaru hingga terlama |
| `composer fresh` (`db:fresh`) | `php bin/console migrate:fresh --seed` | Hapus semua tabel lalu bangun ulang + `CoreSeeder` |
| `composer db:migrate-legacy` | `php bin/console db:migrate-legacy` | ETL migrasi data DB lama *side-by-side* ke skema v2 (`--dry-run`) |
| `composer db:verify-legacy` | `php bin/console db:verify-legacy` | Audit *Row Count Parity*, agregat moneter, & berkas fisik pasca-ETL |
| `composer make:admin` | `php bin/console make:admin` | Buat akun administrator pertama via CLI |
| `composer serve` | `php -S 127.0.0.1:8000 -t public` | Jalankan server lokal PHP built-in |
| `composer test` | `vendor/bin/phpunit` | Jalankan seluruh 113 test PHPUnit (target DB `simonev_bpjs_test`) |

---

## 4. Struktur Direktori Proyek

```text
simonev-bpjs/
├── public/                 # Satu-satunya DocumentRoot publik (index.php, .htaccess, assets/)
│   └── assets/             # css/app.css, js/*.js, img/, templates/, vendor/ (Bootstrap, FA, Chart.js, SheetJS lokal)
├── app/
│   ├── Core/               # Fondasi MVC (Application, Router, Request, Response, Database, View, Session, Csrf, Flash, Url)
│   ├── Enums/              # Enum PHP 8.1+ (Divisi, PkpModule)
│   ├── Middleware/         # Auth, SessionValidator, Role, Csrf, Guest, SetupGuard, SecurityHeaders
│   ├── Controllers/        # 23 Controller (Inti, Admin/Backup, Pkp, Kepesertaan, Yanfaskes)
│   ├── Models/             # 19 Model 100% PDO prepared statement
│   ├── Services/           # 15 Service (Auth, Backup, PKP Import/Blast/Mail, PDTT/Excel, Yanfaskes, Upload, CSV)
│   └── Views/              # 39 Template PHP (layouts/, partials/, auth/, portal/, users/, settings/, admin/, pkp/, kepesertaan/, yanfaskes/, errors/)
├── config/                 # Konfigurasi berbasis .env (app, database, divisions, mail, security, upload)
├── routes/web.php          # Definisi seluruh rute HTTP & middleware
├── database/               # MigrationRunner, SeederRunner, AutoMigrator, migrations/ (23 tabel), seeders/, etl/, legacy/
├── storage/                # logs/, uploads/{berkas,penunjang}, framework/, backups/ (terlindungi di luar public/)
├── bin/console             # Antarmuka CLI manajemen database, ETL & setup
├── docs/                   # Panduan deploy/publish, materi presentasi, dan arsip proyek lama
└── tests/                  # 24 file pengujian PHPUnit (113 tests, 3.993 assertions)
```

---

## 5. Rute Utama, Hak Akses (RBAC) & Keamanan

| Divisi | Rute Utama | Keterangan |
| :--- | :--- | :--- |
| `admin` | `/portal`, `/pengguna`, `/pengaturan`, `/admin/backup` | Khusus administrasi sistem: Portal Admin, Kelola Pengguna, Pengaturan Aplikasi, dan Backup Database (alias `/admin/portal`, `/admin/pengguna`, `/admin/pengaturan`, `/backup`). Akses ke modul divisi lain (`pkp`, `kepesertaan`, `yanfaskes`) ditolak dengan HTTP 403. |
| `pkp` | `/pkp`, `/pkp/rekap-bu`, `/pkp/rekap-pn`, `/pkp/lunas`, `/pkp/api/*` | Khusus modul PKP (SiBlast) |
| `kepesertaan` | `/kepesertaan`, `/kepesertaan/badan-usaha`, `/kepesertaan/rekonsiliasi`, `/kepesertaan/rekonsiliasi/cetak-excel`, `/kepesertaan/panduan` | Khusus modul Kepesertaan (PDTT) |
| `yanfaskes` | `/yanfaskes`, `/yanfaskes/rekap`, `/yanfaskes/daftar`, `/yanfaskes/penunjang`, `/yanfaskes/import`, `/yanfaskes/export`, `/yanfaskes/master-item` | Khusus modul Yanfaskes (Rekredensialing) |
| Semua terautentikasi | `/akun`, `POST /logout` | Ganti password pribadi & keluar aman |
| Publik / Sistem | `/`, `/login`, `/setup`, `/health` | Pengalih awal, login, setup pertama, dan health check JSON |

Ringkasan pengamanan bawaan (`SEC-01` s.d. `SEC-07`):
- **Anti-XSS (`SEC-01`)**: 100% output HTML via `$e()` dan DOM JS via `textContent`.
- **Validasi Sesi Real-Time (`SEC-02`)**: `SessionValidatorMiddleware` mengecek status `aktif = 1` di database pada setiap request (akun nonaktif/dihapus langsung terputus).
- **Anti CSV Formula Injection (`SEC-03`)**: Seluruh ekspor CSV & isi ZIP Yanfaskes melewati `CsvSecurityService::sanitizeCell()`.
- **Unggahan Berkas Aman (`SEC-04`)**: Batas 15 MB seragam, validasi ganda ekstensi + MIME nyata `finfo_file()`, disimpan di `storage/uploads/` (di luar `public/`), dilayani via controller terautentikasi dengan header `X-Content-Type-Options: nosniff`.
- **Isolasi & Security Headers (`SEC-05`)**: `.env` di luar Git, `.htaccess` 3 lapis (root, `public/`, `storage/`), serta header **Content-Security-Policy (CSP)**, `X-Frame-Options: SAMEORIGIN`, `nosniff`, dan `Referrer-Policy`.
- **100% PDO (`SEC-06`)**: Nol `mysqli`, seluruh mutasi multi-tabel dibungkus transaksi PDO.
- **CSRF, Lockout & Setup Guard (`SEC-07`)**: CSRF di seluruh `POST`/`PUT`/`DELETE` (termasuk `POST /logout`), lockout 5x gagal -> 10 menit, dan `/setup` otomatis terkunci (`403`) begitu 1 user ada.

---

## 6. Pengujian Otomatis

```bash
composer test
```

> Suite pengujian otomatis (`24 file`, `113 tests`, `3.993 assertions`) menargetkan database uji terpisah **`simonev_bpjs_test`** agar database kerja `simonev_bpjs` tetap aman. Pastikan layanan MySQL/MariaDB menyala sebelum menjalankan `composer test`.

---

## 7. Dokumentasi Lengkap Proyek

| Dokumen | Isi & Kegunaan |
| :--- | :--- |
| [`docs/PANDUAN-DEPLOY-DAN-PUBLISH.md`](docs/PANDUAN-DEPLOY-DAN-PUBLISH.md) | **Panduan deploy & publish lengkap** untuk **Laragon**, **XAMPP**, **Niagahoster (hPanel/cPanel)**, dan **VPS Linux (Nginx/Apache + SSL + ETL)**. |
| [`docs/PRESENTASI-DAN-PERBANDINGAN-SIMONEV-BPJS.md`](docs/PRESENTASI-DAN-PERBANDINGAN-SIMONEV-BPJS.md) | **Materi presentasi & dokumentasi fitur lengkap** beserta perbandingan detail (diubah, dikurangi, ditambah) terhadap proyek lama. |
| [`PRD.md`](PRD.md) | Spesifikasi kebutuhan produk, audit sistem lama, matriks RBAC, dan kriteria penerimaan (`AC-*`). |
| [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md) | ERD & spesifikasi 23 tabel target, desain migrasi/seeder/rollback, dan peta ETL migrasi data lama. |
| [`ARCHITECTURE.md`](ARCHITECTURE.md) | Blueprint PHP MVC kustom, daftar paket Composer, mitigasi keamanan (`SEC-01` s.d. `SEC-07`), dan desain layanan. |
| [`DESIGN.md`](DESIGN.md) | Design System BPJS terpadu (WCAG 2.1 AA), katalog komponen `.smv-*`, wireframe, dan standar View/JS. |
| [`AGENTS.md`](AGENTS.md) | Panduan kerja, konvensi kode aktual, dan pagar pengaman untuk kontributor & AI coding agents. |

---

## 8. Troubleshooting Cepat

1. **`vendor/autoload.php` tidak ditemukan**: Jalankan `composer install`.
2. **Ekstensi PHP (`pdo_mysql`, `zip`, `fileinfo`, `gd`, `xml`) belum aktif**: Aktifkan di `php.ini` (hapus tanda `;`), lalu restart Apache/PHP-FPM.
3. **`SQLSTATE[HY000] [2002]` / `[1045]`**: Pastikan MySQL/MariaDB menyala dan cek `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS` di `.env`.
4. **`404 Not Found` di Apache / Nginx**: Pastikan DocumentRoot mengarah ke folder `public/` dan aturan rewrite (`mod_rewrite` / `try_files`) aktif.
5. **`/setup` mengembalikan `403 Forbidden`**: Normal jika akun sudah ada atau `SETUP_KEY` < 8 karakter. Masuk via `/login` atau pada lingkungan lokal jalankan `composer fresh` lalu `composer make:admin`.
