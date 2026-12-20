# AGENTS.md — Panduan Kerja Kontributor & AI Agents (`simonev-bpjs`)

Dokumen ini menjadi panduan utama bagi setiap AI coding agent maupun pengembang yang bekerja pada repositori **SIMONEV BPJS Kesehatan — Cabang Makassar** (migrasi ke **PHP >= 8.1 MVC Kustom + Composer + PDO**).

---

## 1. Gambaran Umum & Status Proyek Saat Ini

- **Stack Teknis**: PHP >= 8.1 (`declare(strict_types=1);`), Composer (PSR-4), MySQL `8.0+` / MariaDB `10.4+` (`InnoDB`, `utf8mb4_unicode_ci`), **100% PDO** (`PDO::ATTR_EMULATE_PREPARES => false`), tanpa framework berat (Laravel/Symfony penuh) dan tanpa `mysqli`.
- **Target Lingkungan**: Ramah programmer pemula di **Windows (Laragon / XAMPP)** dan Linux/macOS, dapat berjalan **offline tanpa ketergantungan CDN wajib**.
- **Paket Composer**:
  - `require`: `vlucas/phpdotenv` (`^5.6`), `phpoffice/phpspreadsheet` (`^2.1`), `monolog/monolog` (`^3.6`).
  - `require-dev`: `phpunit/phpunit` (`^10.5`).
- **Status Implementasi Saat Ini**:
  - **Sudah Selesai & Terverifikasi**: Fondasi Core MVC (`app/Core/*`), engine Auto Migrasi + Seeder + Rollback + CLI (`bin/console`, `database/`), 5 file migrasi untuk **23 tabel**, `CoreSeeder` & `DemoSeeder`, Design System BPJS offline (`public/assets/`), App Shell (`app/Views/layouts/` & `partials/`), Middleware keamanan, Setup Admin (`/setup`), Login + Lockout (`/login`), Akun (`/akun`), Portal Admin (`/portal`), Kelola Pengguna (`/pengguna`), Pengaturan (`/pengaturan`), serta 23 pengujian PHPUnit (`composer test`).
  - **Fase Lanjutan (Belum Dimigrasikan Penuh)**: Modul **PKP (SiBlast)** (`/pkp`), **Kepesertaan (PDTT)** (`/kepesertaan`), dan **Yanfaskes (Rekredensialing)** (`/yanfaskes`) saat ini masih memakai halaman placeholder di `App\Controllers\PortalController`.
  - **Referensi Kode Lama**: Snapshot lengkap aplikasi prosedural lama tersimpan aman di git tag **`legacy-baseline`**. Gunakan `git show legacy-baseline:<path>` (mis. `git show legacy-baseline:pkp/api.php`) untuk memeriksa detail perilaku lama. **Jangan** mengembalikan file PHP prosedural lama ke folder root proyek.

---

## 2. Peta Dokumen Acuan (Source of Truth)

Sebelum mengimplementasikan modul atau perubahan besar, baca bagian relevan pada dokumen rencana berikut:

| Dokumen | Kapan Wajib Dibaca |
| :--- | :--- |
| [`PRD.md`](PRD.md) | Memastikan paritas fitur (`CORE-*`, `PKP-*`, `KEP-*`, `YAN-*`), matriks RBAC, batasan v1 vs Fase 2 Opsional (Bagian 3.5 & 5.2), dan kriteria penerimaan (`AC-*`). |
| [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md) | Memeriksa definisi 23 tabel target, FK/indeks, konvensi tipe data (`DECIMAL(16,2)`, `SMALLINT UNSIGNED`, `INT UNSIGNED`), aturan seeder/rollback, dan peta ETL migrasi data lama (Bagian 4). |
| [`ARCHITECTURE.md`](ARCHITECTURE.md) | Memeriksa struktur folder, pola MVC, implementasi keamanan `SEC-01` s.d. `SEC-07` (`UploadService`, `CsvSecurityService`, `.htaccess`), dan pemetaan file lama ke komponen MVC (Bagian 8.2). |
| [`DESIGN.md`](DESIGN.md) | Memeriksa token warna WCAG 2.1 AA, prefix kelas `.smv-*`, komponen UI standar, helper `SMV.*`, wireframe per modul, dan checklist UI/UX (Bagian 6.4). |

---

## 3. Arsitektur Aktual & Konvensi Kode

### 3.1 Struktur Namespace (PSR-4 di `composer.json`)
- `App\` -> `app/`
- `Database\Seeders\` -> `database/seeders/`
- `Database\` -> `database/`
- `Tests\` -> `tests/`

### 3.2 Siklus Permintaan (*Request Lifecycle*)
1. Semua permintaan HTTP masuk melalui `public/index.php` -> `Database\AutoMigrator::boot()` -> `App\Core\Application::handle(Request::capture())`.
2. `SecurityHeadersMiddleware` selalu membungkus setiap respon (termasuk respon error dari `ExceptionHandler`).
3. Rute didaftarkan pada `routes/web.php` dan diproses oleh `App\Core\Router`.

### 3.3 Alias Middleware Terdaftar (`App\Core\Application::registerMiddleware()`)
Gunakan alias middleware aktual berikut di `routes/web.php`:
- `auth` -> `App\Middleware\AuthMiddleware` (memastikan sesi login ada).
- `session_validator` -> `App\Middleware\SessionValidatorMiddleware` (**wajib** dipasang bersama `auth` pada setiap rute terautentikasi agar akun nonaktif/dihapus langsung gugur di DB — `SEC-02`).
- `role:<divisi>` atau `divisi:<divisi>` -> `App\Middleware\RoleMiddleware` (`admin`, `pkp`, `kepesertaan`, `yanfaskes`; role `admin` **tidak** otomatis diizinkan masuk ke divisi lain — hanya diizinkan pada rute `admin` dan ditolak HTTP 403 pada rute `pkp`, `kepesertaan`, maupun `yanfaskes`).
- `csrf` -> `App\Middleware\CsrfMiddleware` (**wajib** pada seluruh `POST`/`PUT`/`DELETE`, mendukung form `_csrf` maupun header `X-CSRF-Token` untuk API JSON).
- `guest` -> `App\Middleware\GuestMiddleware`.
- `setup_guard` -> `App\Middleware\SetupGuardMiddleware`.
- `security_headers` -> `App\Middleware\SecurityHeadersMiddleware`.

### 3.4 Aturan Layer MVC (Skinny Controller, Fat Service)
- **Wajib `declare(strict_types=1);`** di baris pertama setiap berkas PHP.
- **Controller (`app/Controllers/`)**: Turunkan dari `App\Core\Controller` (`$this->view(...)`, `$this->json(...)`, `$this->redirect(...)`). Jangan menulis SQL mentah atau `echo`/`exit` langsung di Controller.
- **Model (`app/Models/`)**: Turunkan dari `App\Core\Model`, gunakan `App\Core\Database::connection()` dengan **PDO *prepared statement*** penuh.
- **Service (`app/Services/`)**: Tempatkan logika bisnis lintas tabel, transaksi `Database::transaction()`, kalkulasi PDTT/kelengkapan Yanfaskes, olah Excel (`PhpSpreadsheet`), CSV, dan unggahan berkas.
- **Database & Skema**:
  - **Dilarang** menggunakan `mysqli` di mana pun (`SEC-06`).
  - **Dilarang** menulis DDL *runtime* (`CREATE TABLE`, `ALTER TABLE`, `SHOW COLUMNS`) di Controller/Model/Service. Seluruh perubahan skema wajib lewat file migrasi baru di `database/migrations/` (anonymous class implementing `Database\MigrationInterface`).
  - Seluruh kolom moneter wajib memakai `DECIMAL(16,2)` (jangan gunakan `DOUBLE` atau float biner untuk uang).
  - Seluruh referensi ke `users.id` memakai `INT UNSIGNED NULL` dengan `ON DELETE SET NULL`.

---

## 4. Standar View, CSS & JavaScript (`DESIGN.md`)

- **Layout Bersama**: Gunakan `layouts/app` (untuk halaman internal) atau `layouts/auth` (untuk login/setup) melalui `$this->view('...', $data, 'layouts/app')`.
- **Helper View Otomatis** (`App\Core\View::render()`):
  - `$e($val)` — escape HTML aman (`htmlspecialchars` UTF-8). **Wajib** untuk semua data dinamis di template PHP.
  - `$js($val)` — `json_encode` aman terhadap XSS untuk injeksi data ke skrip.
  - `$csrfField()` / `$csrfToken()` — input tersembunyi / nilai token CSRF.
  - `$url('/path')` & `$asset('css/app.css')` — pembentuk URL yang menghormati `APP_URL` & instalasi subdirektori.
  - `$flash('ok' | 'err')` — membaca flash message sesi.
- **Anti-XSS di JavaScript (`SEC-01`)**:
  - **Dilarang** menyisipkan data pengguna mentah ke `innerHTML`. Bangun node DOM secara aman memakai `document.createElement()` dan `textContent`.
- **Gaya & Aset Offline**:
  - Gunakan prefix kelas `.smv-*` di `public/assets/css/app.css` + Bootstrap 5.3.3 & Font Awesome 6 lokal di `public/assets/vendor/`.
  - **Dilarang** menambah ketergantungan CDN eksternal (Tailwind CDN, ExcelJS CDN, dll.) agar aplikasi berjalan 100% offline di intranet/XAMPP/Laragon.
- **Interaksi & Aksesibilitas (WCAG 2.1 AA)**:
  - **Dilarang** memakai `window.alert()` atau `window.confirm()`. Gunakan helper global di `public/assets/js/app.js`: `SMV.toast(type, msg)`, `SMV.confirm(...)` / atribut `data-confirm-message="..."` (modal `#smvConfirmModal`), `SMV.setLoading(btn, true/false)`, dan `SMV.getCsrfToken()`.
  - Jangan gunakan modal `<iframe>` bertumpuk (mis. untuk Detail FKTP, Checklist FKRTL, atau Detail Penunjang); gunakan halaman penuh dalam `layouts/app.php`.
  - Patuhi kontras warna minimum `4.5:1` (`--color-primary: #007A3D`, `--status-warning` `#FEF3C7`/`#92400E`), pasangan `<label for="id">`, `:focus-visible`, `tabular-nums` untuk angka/rupiah, dan `@media print`.

---

## 5. Daftar Periksa Keamanan Wajib (`SEC-01` s.d. `SEC-07`)

1. **`SEC-01` (XSS)**: 100% output HTML via `$e()` dan DOM JS via `textContent`.
2. **`SEC-02` (Session Invalidation)**: Setiap rute terautentikasi (web & JSON) memakai `['auth', 'session_validator']`.
3. **`SEC-03` (CSV Formula Injection)**: Setiap sel ekspor CSV & isi ZIP Yanfaskes wajib melewati `CsvSecurityService::sanitizeCell()` (awali `'` bila diawali `=`, `+`, `-`, `@`, `\t`, `\r` termasuk setelah spasi awal).
4. **`SEC-04` (Secure File Upload)**: Batas ukuran seragam **15 MB** (`config/upload.php`), validasi ganda ekstensi + MIME nyata `finfo_file()`, nama simpan acak `random_bytes()`, lokasi di `storage/uploads/` (di luar `public/`), disajikan hanya via controller terautentikasi dengan `X-Content-Type-Options: nosniff`, dan kolom `diunggah_oleh`/`uploaded_by` selalu dari `$_SESSION['user_id']`.
5. **`SEC-05` (Secrets & Exposure)**: Tidak ada kredensial/secret di kode; `.env` tidak boleh di-commit; jaga `.htaccess` di root, `public/`, dan `storage/`.
6. **`SEC-06` (SQL Injection)**: 100% PDO *prepared statement*, nol `mysqli`, gunakan `Database::transaction()` untuk mutasi multi-tabel.
7. **`SEC-07` (CSRF, Lockout & Setup)**: CSRF di seluruh aksi mutasi (termasuk `POST /logout`), brute-force lock 5x gagal -> 10 menit, `/setup` terkunci otomatis begitu 1 user ada, dan **nol akun/password default hardcoded** pada migrasi maupun `CoreSeeder`.

---

## 6. Perintah Verifikasi & Pengujian

Jalankan perintah berikut sebelum menyelesaikan setiap perubahan kode:

```bash
# Cek kesiapan PHP, ekstensi, storage/, dan DB
composer preflight

# Cek status migrasi
composer db:status

# Jalankan seluruh suite PHPUnit (wajib 100% lulus, failOnWarning=true & failOnDeprecation=true)
composer test

# Cek sintaks PHP cepat untuk file yang diubah
php -l app/Controllers/ContohController.php
```

Catatan penting pengujian:
- `phpunit.xml.dist` mengaktifkan `failOnWarning="true"` dan `failOnDeprecation="true"`. Pastikan kode bersih dari warning dan deprecation pada PHP 8.1+.
- Test database (`tests/ProjectMigrationsAndSeedersTest.php`) otomatis menargetkan database **`simonev_bpjs_test`** agar database kerja `simonev_bpjs` tidak terganggu.
- Setiap penambahan Service atau logika kritikal baru (PKP import/blast, PDTT kalkulasi/Excel, UploadService, CsvSecurityService, kelengkapan Yanfaskes, ETL) wajib disertai unit/integration test PHPUnit di folder `tests/`.

---

## 7. Batasan & Pagar Pengaman untuk Agen

- **Jangan ubah atau commit file plumbing/lokal**: `.agentsroom/`, `.agents/`, `.claude/`, `.mcp.json`, `.env`, `vendor/`, `storage/logs/*.log`, `storage/backups/*.sql`, `storage/uploads/*`.
- **Jangan lakukan operasi git destruktif massal** (`git reset --hard`, `git checkout -- .`, `git clean -fd`) di worktree bersama tanpa izin eksplisit pengguna.
- **Jangan jalankan `migrate:fresh` atau `migrate:reset`** terhadap database operasional/produksi (`APP_ENV=production`).
- **Pemisahan Data Seeder**: Jangan masukkan data nama pegawai, pejabat, atau faskes riil ke migrasi maupun `CoreSeeder`. Data contoh fiktif hanya boleh berada di `DemoSeeder`.
- **Disiplin Ruang Lingkup v1 vs Fase 2**: Fitur yang ditetapkan sebagai **Fase 2 Opsional** di `PRD.md` (`backup.php`, pengiriman email otomatis SMTP PKP, UI toggle master `rk_item.wajib`) jangan disisipkan ke tiket migrasi v1; kerjakan hanya pada tiket Fase 2 masing-masing.
- **Konvensi Bahasa**: Teks UI, pesan validasi/error user-facing, pesan CLI, dan dokumentasi proyek menggunakan **Bahasa Indonesia** yang jelas dan ramah bagi programmer pemula.
