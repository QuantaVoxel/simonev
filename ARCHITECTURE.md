# Blueprint Arsitektur Sistem, Keamanan & Panduan Setup — SIMONEV BPJS

| Atribut | Keterangan |
| --- | --- |
| **Nama Dokumen** | `ARCHITECTURE.md` |
| **Proyek** | **SIMONEV BPJS** (*Sistem Informasi Monitoring dan Evaluasi BPJS Kesehatan — Cabang Makassar*) |
| **Target Runtime** | **PHP >= 8.1** (kompatibel penuh PHP 8.1, 8.2, dan 8.3), MySQL `8.0+` / MariaDB `10.4+` |
| **Gaya Arsitektur** | **PHP MVC Kustom + Composer (PSR-4)**, 100% **PDO Prepared Statements** |
| **Dokumen Acuan** | [`PRD.md`](PRD.md), [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md), [`CATATAN-PENGGABUNGAN.txt`](CATATAN-PENGGABUNGAN.txt), [`README.md`](README.md) |
| **Dokumen Terkait** | `DESIGN.md` (standar antarmuka & pengalaman pengguna terpadu) |
| **Status Dokumen** | Final — Blueprint Acuan Pengembangan Migrasi v1 |

---

## 1. Visi Arsitektur PHP MVC Kustom + Composer (PHP >= 8.1)

### 1.1 Mengapa PHP MVC Kustom + Composer (Tanpa Framework Berat)?
**SIMONEV BPJS** menggabungkan tiga modul operasional (**PKP**, **Kepesertaan**, **Yanfaskes**) serta **Administrasi Inti** yang sebelumnya dibangun secara prosedural dalam konteks proyek magang/kerja praktik. Agar sistem siap dipakai operasional jangka panjang sekaligus **mudah dipelajari, dijalankan, dan dilanjutkan oleh programmer pemula maupun tim penerus**, arsitektur migrasi menetapkan pendekatan **PHP MVC Kustom + Composer**:

1. **Transparansi Alur Eksekusi (Minim *Magic*)**: Tidak ada *service container* kompleks, *reflection* tersembunyi, atau puluhan file konfigurasi seperti pada framework besar (Laravel/Symfony penuh). Seorang programmer pemula dapat menelusuri alur permintaan dari `public/index.php` -> `Router` -> `Middleware` -> `Controller` -> `Service/Model` -> `View` hanya dengan membaca beberapa berkas inti di `app/Core/`.
2. **Standar PHP Modern (>= 8.1)**:
   - Seluruh berkas PHP wajib mendeklarasikan `declare(strict_types=1);` untuk mencegah konversi tipe diam-diam yang sering memicu bug pada perhitungan nominal iuran/tagihan.
   - Memanfaatkan fitur PHP 8.1+: *typed properties*, *constructor property promotion*, *union types*, *readonly properties*, `enum` (mis. `Divisi`, `SubModulePkp`), dan `match` expression.
   - Bebas *deprecation warning* di PHP 8.1, 8.2, dan 8.3 (yang umum terpasang pada XAMPP/Laragon versi baru).
3. **Autoloading PSR-4 via Composer**:
   - Menghilangkan rantai `require_once dirname(__DIR__) . '/inc/bootstrap.php'` yang rapuh dan tersebar di setiap halaman.
   - Kelas di `app/` (`namespace App\...`) dan `database/` (`namespace Database\...`) dimuat otomatis oleh `vendor/autoload.php`.
4. **Lapisan Akses Basis Data Tunggal (100% PDO)**:
   - Menghapus koneksi ganda `mysqli` di modul Kepesertaan (`kepesertaan/koneksi.php`).
   - Seluruh kueri wajib melewati `PDO` dengan `PDO::ATTR_EMULATE_PREPARES => false` dan *prepared statement* penuh, serta pembungkus transaksi atomik untuk proses multi-tabel (impor massal, simpan sub unit, simpan BAR, hapus faskes).
5. **Isolasi Publik vs Internal**:
   - Satu-satunya folder yang boleh diakses web server adalah `public/`. Berkas kode, konfigurasi `.env`, skema `database/`, dan unggahan sensitif `storage/` berada di luar jangkauan URL publik.

### 1.2 Prinsip Desain Sistem

| Prinsip | Penerapan Konkret di SIMONEV BPJS |
| --- | --- |
| **Skinny Controller, Fat Service** | `Controller` hanya mengurai input `Request`, memanggil `Service` atau `Model`, lalu mengembalikan `Response` (View/JSON/Redirect). Logika bisnis seperti kalkulasi kelengkapan Yanfaskes, impor PKP, dan rekonsiliasi PDTT berada di `app/Services/`. |
| **Single Source of Truth Skema** | Tidak boleh ada `CREATE TABLE` atau `ALTER TABLE` di controller/model runtime. Seluruh DDL terpusat di `database/migrations/` (selaras [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md)). |
| **Fail-Closed Security** | Autentikasi, validasi status `aktif=1` di DB, pengecekan role divisi, dan token CSRF dijalankan melalui `Middleware` sebelum controller menyentuh data. |
| **Ramah Lingkungan Lokal & Produksi** | Mendukung virtual host (`http://simonev-bpjs.test`) maupun subdirektori (`http://localhost/simonev-bpjs/public`), serta dilengkapi *Preflight Check* berbahasa Indonesia untuk kesalahan konfigurasi pemula. |

---

## 2. Struktur Direktori & Tanggung Jawab Tiap Lapisan

Berikut struktur direktori target pada folder utama proyek `simonev-bpjs/`:

```text
simonev-bpjs/
├── .env                         # Konfigurasi lokal aktif (DIABAIKAN Git via .gitignore)
├── .env.example                 # Contoh konfigurasi berdokumentasi Bahasa Indonesia
├── .gitignore                   # Mengabaikan .env, vendor/, storage/logs/*, storage/uploads/*
├── .htaccess                    # Pengaman lapis kedua jika Apache menunjuk ke folder root
├── composer.json                # Definisi PSR-4, dependensi Composer, dan skrip CLI
├── composer.lock                # Pengunci versi paket agar konsisten antar laptop/server
│
├── public/                      # SATU-SATUNYA DOCUMENT ROOT PUBLIK
│   ├── .htaccess                # Rewrite semua request non-aset ke public/index.php + blokir file
│   ├── index.php                # Front Controller (titik masuk tunggal HTTP)
│   └── assets/                  # Aset statis publik (CSS terpadu, JS modular, gambar/logo, vendor JS lokal)
│       ├── css/
│       │   └── app.css          # Design System tunggal sesuai DESIGN.md
│       ├── js/
│       │   ├── app.js           # Helper UI global (toast, modal konfirmasi, sidebar, CSRF fetch)
│       │   ├── pkp.js           # Logika UI modul PKP (bebas XSS, DOM API aman)
│       │   ├── kepesertaan.js   # Logika VLOOKUP Excel & detail pekerja Kepesertaan
│       │   └── yanfaskes.js     # Upload async berkas, checklist & grafik Yanfaskes
│       ├── img/                 # logo-bpjs-horizontal.webp, logo-bpjs.png, hero-bpjs.jpg
│       ├── templates/           # Template Excel publik Kepesertaan (Template_Master_BPJS.xlsx, Template_Data_BU.xlsx)
│       └── vendor/              # Aset vendor lokal (Bootstrap 5.3.3, Font Awesome 6, Chart.js, SheetJS) agar jalan offline
│
├── app/                         # Kode sumber aplikasi (PSR-4 namespace: App\)
│   ├── Core/                    # Fondasi mini-framework MVC kustom
│   │   ├── Application.php      # Bootstrapper: env, timezone, error handler, router dispatch
│   │   ├── Config.php           # Pembaca konfigurasi ter-cache dari folder config/
│   │   ├── Controller.php       # Base Controller (view, json, redirect, flash, validate)
│   │   ├── Database.php         # Singleton PDO + helper transaction() & query()
│   │   ├── ExceptionHandler.php # Penanganan exception ramah user (prod) vs debug (local)
│   │   ├── Logger.php           # Wrapper logging ke storage/logs/ (Monolog / PSR-3)
│   │   ├── Model.php            # Base Model PDO (helper find, all, insert, update, delete)
│   │   ├── Request.php          # Representasi HTTP request (GET, POST, JSON, FILES, headers)
│   │   ├── Response.php         # Pembentuk HTTP response (HTML, JSON, Redirect, Stream File)
│   │   ├── Router.php           # Pencocokan route GET/POST/PUT/DELETE + group divisi + middleware
│   │   ├── Session.php          # Pengelola sesi aman & flash messages
│   │   └── View.php             # Template renderer + helper e(), csrf_field(), url(), asset()
│   │
│   ├── Enums/                   # Enum PHP 8.1+ untuk domain tetap
│   │   ├── Divisi.php           # admin | pkp | kepesertaan | yanfaskes
│   │   ├── PkpModule.php        # siblast | autodebit | rehab
│   │   └── StatusBerkas.php     # BELUM | LENGKAP | TIDAK_LENGKAP (dgn mapper 'TIDAK LENGKAP' ke rk_faskes)
│   │
│   ├── Middleware/              # Filter eksekusi sebelum/sesudah Controller
│   │   ├── AuthMiddleware.php   # Cek login + SessionValidator real-time terhadap tabel users
│   │   ├── CsrfMiddleware.php   # Verifikasi CSRF pada POST/PUT/PATCH/DELETE (form & header JSON)
│   │   ├── DivisionMiddleware.php # RBAC: izinkan admin atau divisi tertentu (web redirect vs JSON 403)
│   │   ├── GuestMiddleware.php  # Mencegah user sudah login membuka /login
│   │   └── SetupGuardMiddleware.php # Mengunci /setup begitu tabel users >= 1 atau SETUP_KEY kosong
│   │
│   ├── Controllers/             # Pengendali alur permintaan per modul
│   │   ├── AuthController.php   # Login, Logout (POST), pengalih root /
│   │   ├── SetupController.php  # Preflight check, auto-migrate awal & buat admin pertama
│   │   ├── AccountController.php# Ganti password pribadi (/akun)
│   │   ├── Admin/
│   │   │   ├── PortalController.php     # Beranda Admin (/portal)
│   │   │   ├── UserController.php       # CRUD pengguna, reset password, toggle aktif (/pengguna)
│   │   │   └── SettingController.php    # Pengaturan iuran & BAR (/pengaturan)
│   │   ├── Pkp/
│   │   │   ├── PkpController.php        # Halaman beranda (/pkp), workspace, rekap BU/PN, Menu LUNAS
│   │   │   └── PkpApiController.php     # Endpoint JSON terstruktur (/pkp/api/*)
│   │   ├── Kepesertaan/
│   │   │   ├── DashboardController.php  # Dashboard multi-tahun & identitas petugas
│   │   │   ├── BadanUsahaController.php # CRUD Master BU + Sub Unit
│   │   │   ├── RekapPdttController.php  # VLOOKUP, simpan BAR, hapus bulan BAR
│   │   │   ├── ExportBarController.php  # Cetak Excel BAR (.xlsx)
│   │   │   └── PanduanController.php    # Panduan PDTT & unduh template
│   │   └── Yanfaskes/
│   │       ├── DashboardController.php  # Dashboard FKTP, FKRTL & Penunjang
│   │       ├── RekapController.php      # Rekapitulasi tabular
│   │       ├── FaskesController.php     # Daftar, tambah/edit, detail FKTP, checklist FKRTL, salin tahun
│   │       ├── BerkasController.php     # Upload, lihat/unduh & hapus berkas FKTP/FKRTL
│   │       ├── PenunjangController.php  # CRUD & checklist Apotek, Lab, Optik
│   │       ├── PenunjangBerkasController.php # Upload, lihat/unduh & hapus berkas Penunjang
│   │       ├── ImportController.php     # Import CSV FKTP & FKRTL
│   │       └── ExportController.php     # Pusat Export CSV & paket ZIP
│   │
│   ├── Models/                  # Representasi tabel & kueri PDO terparameterisasi
│   │   ├── User.php
│   │   ├── Setting.php
│   │   ├── Officer.php
│   │   ├── PkpRekapBu.php
│   │   ├── RekapPn.php
│   │   ├── Participant.php
│   │   ├── MessageTemplate.php
│   │   ├── MessageLog.php
│   │   ├── BadanUsaha.php
│   │   ├── SubUnit.php
│   │   ├── RekapPdtt.php
│   │   ├── Faskes.php
│   │   ├── FktpItem.php
│   │   ├── FkrtlItem.php
│   │   ├── FkrtlProfil.php
│   │   ├── Berkas.php
│   │   ├── Penunjang.php
│   │   └── PenunjangBerkas.php
│   │
│   ├── Services/                # Logika bisnis kompleks & utilitas domain
│   │   ├── AuthService.php              # Verifikasi login, brute-force lock 10 menit, regenerasi sesi
│   │   ├── PreflightService.php         # Pemeriksaan versi PHP, ekstensi, folder writable & DB
│   │   ├── PkpImportService.php         # Validasi & upsert 10.000 baris peserta + deduplikasi SHA-256
│   │   ├── PkpBlastService.php          # Catat kirim WA/Email, log pesan & inkremen m1 periode aktif
│   │   ├── PdttService.php              # Validasi batas upah UMK/maks, upsert rekap_pdtt_bu atomik
│   │   ├── PdttExcelService.php         # Generator Excel BAR multi-sheet server-side (PhpSpreadsheet)
│   │   ├── YanfaskesKelengkapanService.php # Kalkulasi status kelengkapan 4 level (FKTP, FKRTL, Penunjang)
│   │   ├── YanfaskesImportService.php   # Parser CSV delimiter ;/, + normalisasi "Ada/Tidak Ada"
│   │   ├── YanfaskesExportService.php   # Ekspor CSV + ZipArchive dengan anti CSV Injection
│   │   ├── UploadService.php            # Validasi ekstensi + finfo MIME + simpan aman ke storage/
│   │   └── CsvSecurityService.php       # Sanitasi sel formula (=, +, -, @, \t, \r)
│   │
│   └── Views/                   # Template tampilan PHP murni (semua output memakai $e())
│       ├── layouts/             # Kerangka layout terpadu (app.php, auth.php, embed.php opsional)
│       ├── partials/            # sidebar.php, topbar.php, flash.php, confirm_modal.php, pagination.php
│       ├── auth/                # login.php, setup.php
│       ├── admin/               # portal.php, pengguna.php, pengaturan.php, akun.php
│       ├── pkp/                 # index.php (beranda), workspace.php, rekap_bu.php, rekap_pn.php, lunas.php
│       ├── kepesertaan/         # dashboard.php, master_bu.php, form_bu.php, rekap_pdtt.php, panduan.php
│       ├── yanfaskes/           # dashboard.php, rekap.php, daftar.php, detail_fktp.php, checklist_fkrtl.php, form_faskes.php, penunjang.php (daftar & detail penuh), import.php, export.php
│       └── errors/              # 403.php, 404.php, 500.php
│
├── config/                      # Berkas konfigurasi berbasis array (membaca dari $_ENV)
│   ├── app.php                  # Nama app, APP_ENV, APP_DEBUG, APP_URL, AUTO_MIGRATE, SETUP_KEY
│   ├── database.php             # DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, charset utf8mb4
│   ├── divisions.php            # Metadata divisi (label, rute home, warna aksen)
│   ├── security.php             # Pengaturan sesi, brute-force (5x / 10 menit), CSP & header HTTP
│   └── upload.php               # Batas ukuran seragam (15 MB), whitelist ekstensi -> MIME, path storage
│
├── routes/
│   └── web.php                  # Registrasi seluruh rute web & JSON internal per grup divisi
│
├── database/                    # PSR-4 namespace: Database\
│   ├── MigrationInterface.php   # Kontrak up(PDO) dan down(PDO)
│   ├── MigrationRunner.php      # Mesin migrasi, GET_LOCK, checksum, rollback, auto-migrate
│   ├── SeederInterface.php      # Kontrak run(PDO)
│   ├── SeederRunner.php         # Eksekutor CoreSeeder vs DemoSeeder
│   ├── migrations/              # Skrip migrasi berurutan (2026_01_01_000001_*.php, ...)
│   ├── seeders/                 # CoreSeeder, FkrtlItemSeeder, FktpItemSeeder, MessageTemplateSeeder, DemoSeeder
│   └── legacy/                  # Arsip referensi SQL lama (tidak dieksekusi oleh aplikasi baru)
│
├── storage/                     # Data dinamis & file unggahan (TERLINDUNGI di luar public/)
│   ├── .htaccess                # Require all denied (lapis pertahanan tambahan)
│   ├── backups/                 # Cadangan SQL pra-rollback (CLI) & arsip backup Fase 2
│   ├── framework/               # Penanda versi cache migrasi lokal (auto-migrate check ringan)
│   ├── logs/                    # Berkas log harian (app-YYYY-MM-DD.log)
│   └── uploads/
│       ├── berkas/              # Lampiran dokumen FKTP & FKRTL (nama acak random_bytes)
│       └── penunjang/           # Lampiran dokumen Apotek, Lab & Optik (nama acak random_bytes)
│
└── bin/
    └── console                  # Antarmuka CLI PHP 8.1+ (migrate, seed, rollback, status, make:admin)
```

### 2.1 Ringkasan Tanggung Jawab Tiap Lapisan

| Lapisan / Folder | Tanggung Jawab Utama | Aturan Ketat (Boleh vs Dilarang) |
| --- | --- | --- |
| `public/` | Menyajikan aset statis publik dan meneruskan seluruh request dinamis ke `public/index.php`. | **Dilarang** menyimpan file `.sql`, log, upload berkas user, atau kredensial di dalam `public/`. |
| `app/Core/` | Menyediakan infrastruktur HTTP, routing, koneksi PDO, template rendering, sesi, dan error handling. | Bebas dari logika bisnis spesifik divisi (PKP/Kepesertaan/Yanfaskes). |
| `app/Middleware/` | Menjalankan pengamanan lintas modul sebelum masuk ke Controller (auth, validasi DB aktif, RBAC, CSRF). | Harus mengembalikan `Response` penolakan (`401`/`403`/`419` atau redirect) dan tidak melanjutkan eksekusi ke controller bila gagal. |
| `app/Controllers/` | Menerima `Request`, memvalidasi bentuk parameter dasar, memanggil `Service`/`Model`, mengembalikan `Response`. | **Dilarang** menulis SQL mentah di Controller atau mencetak `echo`/`exit` HTML langsung. |
| `app/Models/` | Enkapsulasi kueri SQL PDO terparameterisasi per entitas tabel. | Wajib menggunakan *prepared statement*; tidak merender HTML atau mengakses `$_SESSION`/`$_POST`. |
| `app/Services/` | Mengorkestrasi aturan bisnis lintas tabel, transaksi PDO, kalkulasi matematis, olah berkas/Excel/CSV. | Dapat dipanggil dari Controller maupun CLI `bin/console` tanpa bergantung pada variabel global HTTP. |
| `app/Views/` | Menampilkan HTML dengan helper `$e(...)` untuk setiap data dinamis. | **Dilarang** menjalankan kueri DB atau `ALTER TABLE` di dalam View. |
| `config/` & `routes/` | Menyimpan konfigurasi terstruktur dari `.env` dan peta URL -> Controller + Middleware. | Tidak menyimpan secret secara *hardcoded* (selalu membaca `$_ENV`). |
| `database/` | Menyimpan kontrak, runner, daftar migrasi versi, dan seeder terpisah (`Core` vs `Demo`). | Semua skema tabel & indeks harus terdefinisi di `migrations/`; migrasi bersifat idempoten. |
| `storage/` | Menyimpan log error, berkas lampiran terunggah, cache ringan, dan dump backup pra-rollback. | Harus dapat ditulis (*writable*) oleh web server/PHP, dan wajib diblokir dari akses URL langsung. |
| `bin/` | Menjalankan utilitas CLI untuk setup, migrasi, seeder, rollback, dan pembuatan admin pertama. | Hanya boleh dijalankan melalui PHP CLI (`PHP_SAPI === 'cli'`), tidak pernah lewat web. |

---

## 3. Desain Komponen Inti MVC & Kontrak Alur Permintaan

### 3.1 Diagram Alur *Request-Response Lifecycle*

```mermaid
flowchart TD
    A["HTTP Request dari Browser"] --> B["Web Server (Apache/Laragon/PHP Built-in)<br/>DocumentRoot: public/"]
    B --> C{"File statis di public/assets/?"}
    C -- "Ya" --> D["Sajikan langsung oleh Web Server"]
    C -- "Tidak" --> E["public/index.php (Front Controller)"]
    E --> F["Bootstrap: Composer Autoload + Load .env + Config"]
    F --> G["ExceptionHandler & Security Headers (nosniff, X-Frame-Options)"]
    G --> H{"APP_ENV=local & AUTO_MIGRATE=true?"}
    H -- "Ya (ada migrasi pending)" --> I["MigrationRunner (GET_LOCK) + CoreSeeder"]
    H -- "Tidak / Sudah terbaru" --> J["Router::dispatch(Request)"]
    I --> J
    J --> K{"Rute cocok?"}
    K -- "Tidak (404)" --> L["Error View 404 / JSON 404"]
    K -- "Ya" --> M["Middleware Pipeline"]
    M --> M1["1. CsrfMiddleware (jika POST/PUT/DELETE)"]
    M1 --> M2["2. AuthMiddleware + SessionValidator<br/>(Re-query users WHERE id=? AND aktif=1)"]
    M2 --> M3["3. DivisionMiddleware (RBAC admin / divisi)"]
    M3 -- "Gagal" --> N["Redirect /login atau JSON 401/403/419"]
    M3 -- "Lolos" --> O["Controller Action"]
    O --> P["Service Layer + Model (100% PDO Prepared + Transaction)"]
    P --> Q["Response Builder<br/>(View Renderer + e() | JSON | Download/Inline Storage)"]
    Q --> R["Kirim HTTP Response ke Browser"]
```

### 3.2 Kontrak Komponen Inti (PHP 8.1+)

#### A. Front Controller (`public/index.php`)
Titik masuk tunggal untuk seluruh permintaan non-statis. Mengatur `strict_types`, memuat autoload Composer, menyerahkan penanganan eksekusi ke `App\Core\Application`, lalu memancarkan `Response`.

```php
<?php
declare(strict_types=1);

use App\Core\Application;
use App\Core\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = new Application(dirname(__DIR__));
$response = $app->handle(Request::capture());
$response->send();
```

#### B. Router (`app/Core/Router.php`)
Mendukung metode HTTP standar (`GET`, `POST`, `PUT`, `DELETE`), *method spoofing* pada form HTML (`<input type="hidden" name="_method" value="PUT|DELETE">`), parameter rute dinamis (`{id}`, `{jenis}`), serta **route grouping per divisi** agar deklarasi hak akses terbaca jelas dan bebas pengulangan.

```php
<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: array{0: class-string, 1: string}, middleware: array<int, string>}> */
    private array $routes = [];

    /** @var array<int, array{prefix: string, middleware: array<int, string>}> */
    private array $groupStack = [];

    public function get(string $path, array $handler, array $middleware = []): void { /* ... */ }
    public function post(string $path, array $handler, array $middleware = []): void { /* ... */ }
    public function put(string $path, array $handler, array $middleware = []): void { /* ... */ }
    public function delete(string $path, array $handler, array $middleware = []): void { /* ... */ }

    /** Mengelompokkan rute (mis. prefix '/pkp' dengan middleware ['auth', 'divisi:pkp']) */
    public function group(string $prefix, array $middleware, callable $callback): void
    {
        $this->groupStack[] = ['prefix' => trim($prefix, '/'), 'middleware' => $middleware];
        try {
            $callback($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    public function dispatch(Request $request): Response { /* Cocokkan method + path -> jalankan middleware -> panggil Controller */ }
}
```

Contoh pemetaan rute bersih di `routes/web.php`:

```php
$router->get('/', [AuthController::class, 'home']);
$router->get('/setup', [SetupController::class, 'index'], ['setup_guard']);
$router->post('/setup', [SetupController::class, 'store'], ['setup_guard', 'csrf']);
$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest', 'csrf']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth', 'csrf']);

$router->get('/akun', [AccountController::class, 'index'], ['auth']);
$router->post('/akun', [AccountController::class, 'updatePassword'], ['auth', 'csrf']);

$router->group('/admin', ['auth', 'divisi:admin'], function (Router $r): void {
    $r->get('/portal', [PortalController::class, 'index']);
    $r->get('/pengguna', [UserController::class, 'index']);
    $r->post('/pengguna', [UserController::class, 'store'], ['csrf']);
    $r->put('/pengguna/{id}', [UserController::class, 'update'], ['csrf']);
    $r->delete('/pengguna/{id}', [UserController::class, 'destroy'], ['csrf']);
    $r->get('/pengaturan', [SettingController::class, 'index']);
    $r->post('/pengaturan', [SettingController::class, 'update'], ['csrf']);
});

$router->group('/pkp', ['auth', 'divisi:pkp'], function (Router $r): void {
    $r->get('/', [PkpController::class, 'index']);             // Beranda / ?modul=siblast|autodebit|rehab
    $r->get('/rekap-bu', [PkpController::class, 'rekapBu']);
    $r->get('/rekap-pn', [PkpController::class, 'rekapPn']);
    $r->get('/lunas', [PkpController::class, 'lunas']);
    $r->get('/api/{action}', [PkpApiController::class, 'handle']);
    $r->post('/api/{action}', [PkpApiController::class, 'handle'], ['csrf']);
});
$router->group('/kepesertaan', ['auth', 'divisi:kepesertaan'], function (Router $r): void { /* ... */ });
$router->group('/yanfaskes', ['auth', 'divisi:yanfaskes'], function (Router $r): void { /* ... */ });
```

#### C. Request & Response (`app/Core/Request.php`, `app/Core/Response.php`)
- **`Request`**:
  - Menghitung `path()` relatif terhadap `basePath` (sehingga `http://localhost/simonev-bpjs/public/login` dan `http://simonev-bpjs.test/login` sama-sama menghasilkan path `/login`).
  - Mendukung `method()` (membaca `$_POST['_method']` untuk `PUT`/`DELETE` dari form HTML), `input(string $key, mixed $default = null)`, `json(): array`, `file(string $key): ?array`, `header(string $name)`, serta `expectsJson(): bool` (true untuk path `*/api/*` atau header `Accept: application/json`).
- **`Response`**:
  - Konstruktor factory statis: `Response::html(string $body, int $status = 200)`, `Response::json(array $data, int $status = 200)`, `Response::redirect(string $path)`, `Response::streamFile(string $absPath, string $downloadName, string $mime, bool $inline)`.
  - Selalu menyertakan header keamanan default (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin`) sebelum mengirim isi.

#### D. Middleware Pipeline (`app/Middleware/`)
Setiap middleware mengimplementasikan kontrak:

```php
<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

interface MiddlewareInterface
{
    /** @param callable(Request): Response $next */
    public function handle(Request $request, callable $next): Response;
}
```

Empat middleware inti yang menutup celah keamanan:
1. **`AuthMiddleware` + `SessionValidator`**:
   - Mengecek `$_SESSION['user_id']`.
   - **Wajib melakukan validasi ulang langsung ke tabel `users`** (`SELECT id, username, nama, divisi, aktif FROM users WHERE id = ? LIMIT 1`) pada setiap request terautentikasi.
   - Jika baris tidak ditemukan atau `(int)$user['aktif'] !== 1`, middleware segera memanggil `Session::destroy()`, menghapus cookie sesi, lalu mengembalikan `Response::json(['ok' => false, 'error' => 'Sesi tidak aktif.'], 401)` (jika `expectsJson()`) atau `Response::redirect('/login?reason=inactive')`.
   - Juga memperbarui `$_SESSION['divisi_key']` dan `$_SESSION['nama']` bila admin mengubah data akun tersebut.
2. **`DivisionMiddleware` (`divisi:pkp`, `divisi:kepesertaan`, `divisi:yanfaskes`, `divisi:admin`)**:
   - Memeriksa apakah `$_SESSION['divisi_key'] === 'admin'` atau cocok dengan parameter divisi rute.
   - Jika ditolak, mengembalikan HTTP `403` (JSON `403` untuk API, atau View `errors/403` yang rapi untuk halaman web).
3. **`CsrfMiddleware`**:
   - Aktif pada `POST`, `PUT`, `PATCH`, `DELETE`.
   - Memvalidasi kesamaan `hash_equals($_SESSION['csrf'], $token)` di mana `$token` diambil dari input `_csrf` / `csrf` atau header `X-CSRF-Token`. Gagal -> HTTP `419`.
4. **`SetupGuardMiddleware`**:
   - Memblokir akses `/setup` dengan HTTP `403` jika `SELECT COUNT(*) FROM users` sudah `> 0` atau `strlen(SETUP_KEY) < 8`.

#### E. Base Controller (`app/Core/Controller.php`)
Menyediakan helper konsisten agar controller modul tetap ramping dan mudah dibaca pemula:

```php
abstract class Controller
{
    public function __construct(
        protected readonly View $view,
        protected readonly Session $session,
    ) {}

    protected function view(string $template, array $data = [], string $layout = 'layouts/app', int $status = 200): Response
    {
        return Response::html($this->view->render($template, $data, $layout), $status);
    }

    protected function json(array $payload, int $status = 200): Response
    {
        return Response::json($payload, $status);
    }

    protected function redirect(string $path, ?string $flashKey = null, ?string $flashMessage = null): Response
    {
        if ($flashKey !== null && $flashMessage !== null) {
            $this->session->flash($flashKey, $flashMessage);
        }
        return Response::redirect($path);
    }
}
```

#### F. Base Model & Database PDO (`app/Core/Database.php`, `app/Core/Model.php`)
- `Database::connection(): PDO` membuat satu koneksi PDO per siklus eksekusi dengan opsi wajib:
  - `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`
  - `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`
  - `PDO::ATTR_EMULATE_PREPARES => false` (memaksa *native prepared statements* di MySQL/MariaDB).
- `Database::transaction(callable $fn): mixed` menangani `beginTransaction()`, `commit()`, dan `rollBack()` otomatis saat terjadi `Throwable`, termasuk proteksi *nested call* via `inTransaction()`.
- `Base Model` menyediakan wrapper ringan (`findById`, `query`, `execute`, `lastInsertId`) sehingga seluruh kode di `app/Models/` tetap memakai SQL eksplisit yang mudah dipahami mahasiswa tanpa ORM rumit yang menyembunyikan performa kueri.

#### G. Template / View Renderer (`app/Core/View.php`)
Menggunakan PHP native templating dengan ekstraksi variabel terisolasi (`EXTR_SKIP`) dan menyuntikkan helper global aman ke setiap template:
- `$e(mixed $val): string` -> alias `htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` (wajib dipakai untuk semua data dinamis di HTML).
- `$js(mixed $val): string` -> `json_encode($val, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)` untuk menyisipkan data PHP ke `<script>` tanpa risiko XSS.
- `$csrfField(): string` -> `<input type="hidden" name="_csrf" value="...">`.
- `$url(string $path): string` & `$asset(string $path): string` -> otomatis menghormati subdirektori instalasi (`APP_URL` / deteksi `basePath`).

#### H. Penanganan Error & Logging (`app/Core/ExceptionHandler.php`, `app/Core/Logger.php`)
- Mengubah seluruh `ErrorException` (termasuk notice/warning/deprecated di PHP 8.1+) menjadi exception terkelola saat pengembangan agar bug tidak tersembunyi.
- Mencatat detail pengecualian (`message`, `file`, `line`, `user_id`, `uri`) ke `storage/logs/app-YYYY-MM-DD.log` (dengan rotasi file harian).
- **Di `APP_ENV=local` & `APP_DEBUG=true`**: Menampilkan rincian error yang membantu programmer pemula mendiagnosis masalah.
- **Di `APP_ENV=production` & `APP_DEBUG=false`**: Tidak pernah mencetak *stack trace*, SQL, atau kredensial ke browser; menampilkan halaman `errors/500.php` atau JSON `{"ok":false,"error":"Terjadi kesalahan sistem. Hubungi administrator."}` dengan HTTP `500`.

---

## 4. Paket Composer yang Direkomendasikan & Draf `composer.json`

### 4.1 Pilihan Paket Composer (Ringan, Aktif, Mendukung PHP >= 8.1)

Sesuai visi "tanpa framework berat", proyek hanya memasang **3 paket inti** di `require` dan **1 paket pengujian** di `require-dev`:

| Paket Composer | Versi | Dukungan PHP | Fungsi di SIMONEV BPJS | Alasan Pemilihan |
| --- | :---: | :---: | --- | --- |
| **`vlucas/phpdotenv`** | `^5.6` | PHP >= 7.4 / 8.1+ | Memuat variabel konfigurasi dari `.env` (`DB_*`, `APP_ENV`, `SETUP_KEY`, `AUTO_MIGRATE`). | Standar industri PHP, sangat ringan, nol konfigurasi rumit, mengamankan kredensial dari Git. |
| **`phpoffice/phpspreadsheet`** | `^2.1` | PHP >= 8.1 | Membaca & menulis berkas `.xlsx`/`.xls` di server, khususnya untuk **Cetak Excel BAR multi-sheet Kepesertaan** (rumus aktif `SUM`/`J-D`, *pageSetup* landscape, styling sel) serta unduh template Excel PKP/Kepesertaan. | Mengurangi ketergantungan penuh pada CDN ExcelJS di sisi browser (tetap bekerja walau jaringan kantor/intranet offline) dan mendukung rumus + layout cetak resmi BPJS. *(Catatan: untuk VLOOKUP interaktif pratinjau di browser, UI tetap dapat memakai SheetJS lokal atau endpoint parsing server).* |
| **`monolog/monolog`** | `^3.6` | PHP >= 8.1 | Mencatat log error aplikasi, kegagalan DB, dan jejak migrasi ke `storage/logs/` secara terstruktur (*RotatingFileHandler*). | Ringan, implementasi resmi PSR-3, memisahkan log harian otomatis agar tidak menumpuk satu file raksasa. |
| **`phpunit/phpunit`** *(dev)* | `^10.5` | PHP >= 8.1 | Pengujian unit & integrasi untuk `CsvSecurityService`, `UploadService`, kalkulasi `PdttService`, `YanfaskesKelengkapanService`, serta `MigrationRunner`. | Menjamin regresi nol pada logika perhitungan iuran/kelengkapan dan aturan keamanan selama migrasi bertahap. |

> **Catatan tentang Ekstensi PHP untuk `phpoffice/phpspreadsheet`**: Paket ini membutuhkan ekstensi `ext-zip`, `ext-xml`, `ext-mbstring`, dan `ext-gd` (atau `ext-iconv`) yang seluruhnya sudah tersedia di paket standar XAMPP/Laragon Windows — cukup dipastikan aktif di `php.ini` (dijelaskan di Bagian 7).

### 4.2 Draf Lengkap `composer.json`

```json
{
    "name": "bpjs-makassar/simonev-bpjs",
    "description": "SIMONEV BPJS Kesehatan Cabang Makassar - PHP >= 8.1 Custom MVC",
    "type": "project",
    "license": "proprietary",
    "require": {
        "php": ">=8.1",
        "ext-pdo": "*",
        "ext-pdo_mysql": "*",
        "ext-mbstring": "*",
        "ext-fileinfo": "*",
        "ext-zip": "*",
        "ext-json": "*",
        "vlucas/phpdotenv": "^5.6",
        "phpoffice/phpspreadsheet": "^2.1",
        "monolog/monolog": "^3.6"
    },
    "require-dev": {
        "phpunit/phpunit": "^10.5"
    },
    "autoload": {
        "psr-4": {
            "App\\": "app/",
            "Database\\": "database/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "Tests\\": "tests/"
        }
    },
    "scripts": {
        "setup": [
            "@php bin/console preflight",
            "@php bin/console migrate",
            "@php bin/console db:seed"
        ],
        "preflight": "@php bin/console preflight",
        "db:migrate": "@php bin/console migrate",
        "db:status": "@php bin/console migrate:status",
        "db:seed": "@php bin/console db:seed",
        "db:seed-demo": "@php bin/console db:seed --demo",
        "db:rollback": "@php bin/console migrate:rollback",
        "db:fresh": "@php bin/console migrate:fresh --seed",
        "make:admin": "@php bin/console make:admin",
        "serve": "@php -S 127.0.0.1:8000 -t public",
        "test": "@php vendor/bin/phpunit"
    },
    "config": {
        "optimize-autoloader": true,
        "sort-packages": true
    }
}
```

---

## 5. Arsitektur Auto Migrasi, Seeder & Rollback

Bagian ini menyelaraskan kebutuhan kemudahan setup pemula dengan spesifikasi skema **23 tabel** di [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md) (termasuk tabel baru `schema_migrations`, `pkp_rekap_bu`, kolom periode di `rekap_pn`, dan penghapusan DDL *ad-hoc* dari kode halaman).

### 5.1 Alur Kerja CLI (`bin/console`) & Perintah Composer

Seluruh tugas manajemen database dieksekusi melalui satu skrip CLI `bin/console` yang juga dipetakan ke skrip Composer agar mudah diingat:

| Tujuan | Perintah Composer | Perintah Langsung `bin/console` |
| --- | --- | --- |
| Cek kesiapan PHP, ekstensi, `.env`, folder `storage/`, koneksi DB | `composer preflight` | `php bin/console preflight` |
| Jalankan setup awal penuh (preflight + migrate + CoreSeeder) | `composer setup` | — |
| Jalankan migrasi yang belum tereksekusi (`Pending`) | `composer db:migrate` | `php bin/console migrate` |
| Lihat status migrasi (`Ran`/`Pending`, batch, checksum) | `composer db:status` | `php bin/console migrate:status` |
| Isi data master wajib (`CoreSeeder`: FKRTL 114 butir, FKTP items, template PKP) | `composer db:seed` | `php bin/console db:seed` |
| Isi data dummy contoh untuk demo/laporan kampus (`DemoSeeder`) | `composer db:seed-demo` | `php bin/console db:seed --demo` |
| Batalkan batch migrasi terakhir | `composer db:rollback` | `php bin/console migrate:rollback [--step=N]` |
| Reset & bangun ulang skema bersih + CoreSeeder (khusus lokal) | `composer db:fresh` | `php bin/console migrate:fresh --seed` |
| Buat akun Admin pertama secara interaktif lewat terminal | `composer make:admin` | `php bin/console make:admin` |

### 5.2 Mekanisme Auto-Migrasi Aman Saat Setup Awal
Programmer awam sering terhambat pada langkah impor SQL manual di phpMyAdmin. Arsitektur ini menggabungkan dua mekanisme pengaman:

1. **Auto-Create Database Saat `migrate` / `/setup`**:
   - Jika `.env` sudah diisi dengan `DB_USER` yang memiliki hak `CREATE` (seperti `root` di XAMPP/Laragon lokal), `MigrationRunner` terlebih dahulu terhubung ke DSN server tanpa `dbname`, lalu menjalankan `CREATE DATABASE IF NOT EXISTS \`{DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`.
2. **Mode `AUTO_MIGRATE=true` Khusus `APP_ENV=local`**:
   - Hanya berjalan ketika **`APP_ENV=local`** dan **`AUTO_MIGRATE=true`** di `.env`. Jika `APP_ENV=production`, flag `AUTO_MIGRATE` **selalu diabaikan** agar perubahan skema produksi tetap terkendali lewat CLI/maintenance window.
   - **Cache Ringan Tanpa Beban Tiap Request**: Pada saat boot HTTP lokal, sistem memeriksa kecocokan hash daftar file `database/migrations/*.php` terhadap berkas penanda `storage/framework/migrations.cache`. Jika sama, tidak ada proses migrasi yang dijalankan (nol kueri DDL tambahan). Jika ada berkas migrasi baru atau DB masih kosong, `MigrationRunner` mengambil advisory lock `SELECT GET_LOCK('simonev_bpjs_migrate_lock', 10)`, menjalankan migrasi tertunda + `CoreSeeder` idempoten, memperbarui cache, lalu memanggil `RELEASE_LOCK(...)`.
3. **Wizard Setup Pemula di `/setup`**:
   - Jika pengguna membuka browser sebelum menjalankan terminal (`users` masih 0 baris atau `schema_migrations` belum ada), `/login` otomatis mengarahkan ke panduan `/setup` (selama `SETUP_KEY` terisi minimal 8 karakter).
   - Halaman `/setup` menjalankan `PreflightService`, menampilkan status hijau/merah tiap prasyarat (PHP >= 8.1, ekstensi, koneksi DB, folder `storage/`), menyediakan tombol **"Jalankan Migrasi & Data Awal"** (khusus kondisi tabel belum terbentuk), lalu menampilkan form pembuatan akun **Admin pertama**.
   - Begitu 1 akun admin tersimpan di tabel `users`, `SetupGuardMiddleware` otomatis mengunci `/setup` selamanya (`403 Forbidden`).

### 5.3 Ringkasan Kontrak Migrasi, Seeder & Rollback
- **Urutan Deterministik**: Berkas di `database/migrations/` dinamai `YYYY_MM_DD_NNNNNN_nama.php` dan mengembalikan *anonymous class* ber-interface `Database\MigrationInterface` (`up(PDO $pdo): void` dan `down(PDO $pdo): void`).
- **Pelacakan di `schema_migrations`**: Menyimpan `version`, `batch`, `checksum` (SHA-256), `execution_ms`, dan `executed_at`.
- **Pemisahan Seeder**:
  - `CoreSeeder`: Selalu aman di lokal & produksi, 100% idempoten (`ON DUPLICATE KEY UPDATE`), berisi 114 baris `rk_fkrtl_item`, master `rk_item`, template PKP default, dan fallback nilai generik `pengaturan` **tanpa password admin hardcoded** dan **tanpa nama pejabat/faskes riil**.
  - `DemoSeeder`: Diblokir di `APP_ENV=production` kecuali `--force`; mengisi data dummy aman untuk simulasi PKP, Kepesertaan, dan Yanfaskes.
- **Keamanan Rollback**: Operasi `migrate:rollback`, `migrate:reset`, dan `migrate:fresh` **tidak pernah diekspos ke rute web**, mewajibkan konfirmasi interaktif + ketik ulang `DB_NAME` bila `APP_ENV=production`, dan mencadangkan dump ke `storage/backups/` sebelum rollback bila `mysqldump` tersedia.

---

## 6. Desain Keamanan Menyeluruh (Penutupan 100% Temuan Audit)

Seluruh celah keamanan yang tercatat pada [`CATATAN-PENGGABUNGAN.txt`](CATATAN-PENGGABUNGAN.txt) dan hasil audit kode di [`PRD.md`](PRD.md) ditutup secara sistematis pada arsitektur MVC baru:

### 6.1 Matriks Penutupan Temuan Keamanan (`SEC-01` s.d. `SEC-07`)

| Kode | Celah pada Sistem Lama | Solusi Arsitektural pada Sistem MVC Baru | Komponen Penanggung Jawab |
| :---: | --- | --- | --- |
| **`SEC-01`** | **XSS di `pkp/index.php`**: `renderLunasTable()`, `renderRekapBuTable()`, dan `populateOfficerDropdown()` menyisipkan data peserta/petugas ke `innerHTML` tanpa escape; plus bug regex nominal Excel & kode mati `#authScreen`/`handleLogin()`. | 1) Seluruh output HTML sisi server memakai `$e()`.<br>2) Di `public/assets/js/pkp.js`, **dilarang** menyisipkan data user mentah ke `innerHTML` tanpa fungsi `escapeHtml()` **atau** wajib membangun node tabel memakai `document.createElement()` + `el.textContent = ...`.<br>3) Hapus `#authScreen` & `handleLogin()` mati.<br>4) Perbaiki parser angka Excel pada `handleFileUpload` dengan *escape backslash* yang benar (`.replace(/\.(?=\d{3}(?:\D|$))/g, '')`) dan dukungan format angka Indonesia/internasional.<br>5) Menu LUNAS mengambil data lunas lintas 3 sub-modul dari API server dengan kolom identitas modul. | `View.php`, `public/assets/js/pkp.js`, `PkpApiController.php` |
| **`SEC-02`** | **Sesi akun nonaktif/dihapus tetap berlaku**: `require_divisi()` lama hanya membaca `$_SESSION['user_id']` dan `$_SESSION['divisi_key']` tanpa cek ulang database. | `AuthMiddleware` memanggil `SessionValidator` pada **setiap request terautentikasi** (halaman web maupun API JSON) untuk menjalankan kueri ringan `SELECT id, username, nama, divisi, aktif FROM users WHERE id = ? LIMIT 1`. Jika akun dihapus atau `aktif = 0`, sesi dan cookie segera dihancurkan dan akses ditolak (`302 /login` atau `401 JSON`). | `AuthMiddleware.php`, `Session.php` |
| **`SEC-03`** | **CSV Formula Injection di Yanfaskes**: `export.php`, `export_fkrtl.php`, dan `penunjang_lib.php` menulis nilai langsung ke `fputcsv()` sehingga sel berawalan `=`, `+`, `-`, `@` dapat dieksekusi Excel sebagai rumus berbahaya. | Semua ekspor CSV (FKTP, FKRTL, Apotek, Lab, Optik, Penunjang Gabungan, termasuk isi paket ZIP) wajib melewati `CsvSecurityService::sanitizeRow(array $row)`. Setiap sel teks yang diawali `=`, `+`, `-`, `@`, `\t`, atau `\r` (termasuk setelah *leading whitespace*) otomatis diberi awalan tanda petik tunggal `'` sebelum masuk `fputcsv()`. | `CsvSecurityService.php`, `YanfaskesExportService.php` |
| **`SEC-04`** | **Validasi unggahan berkas lemah, header `nosniff` tidak konsisten, bug `uploaded_by` NULL, dan `.htaccess` penunjang longgar**. | 1) **Validasi Ganda**: Cek ekstensi terhadap whitelist **dan** verifikasi MIME nyata file dengan `finfo_file(FILEINFO_MIME_TYPE)` harus cocok dengan peta MIME ekstensi yang diizinkan (menolak `.php` yang diubah jadi `.jpg` atau `.pdf`).<br>2) **Batas Ukuran Seragam**: Satu konstanta di `config/upload.php` (`15 MB` untuk FKTP, FKRTL, dan Penunjang).<br>3) **Penyimpanan Terisolasi**: Simpan file di `storage/uploads/berkas/` & `storage/uploads/penunjang/` (di luar `public/`) dengan nama acak `bin2hex(random_bytes(16)) . '.' . $ext`.<br>4) **Pengiriman Aman**: File hanya dapat dibuka lewat `BerkasController` / `PenunjangBerkasController` (terproteksi `AuthMiddleware` + `DivisionMiddleware('yanfaskes')`) dengan header wajib `X-Content-Type-Options: nosniff`, sanitasi `Content-Disposition`, dan pratinjau `inline` khusus PDF/gambar yang terverifikasi.<br>5) **Perbaikan `uploaded_by`**: Ambil dari `$_SESSION['user_id']` (bukan `$_SESSION['user']['id']`). | `UploadService.php`, `BerkasController.php`, `PenunjangBerkasController.php`, `config/upload.php` |
| **`SEC-05`** | **Kredensial `root` kosong di `config.php`, paparan publik file `.sql`/`.md`/`.csv`, belum ada `.htaccess` utama & panduan HTTPS**. | 1) Pisahkan seluruh rahasia dan kredensial DB ke `.env` (masuk `.gitignore`).<br>2) Jadikan `public/` satu-satunya *DocumentRoot*.<br>3) Pasang `.htaccess` di `public/` dan `.htaccess` pengaman berlapis di folder root yang memblokir `.env`, `app/`, `config/`, `database/`, `storage/`, `vendor/`, `bin/`, serta ekstensi `*.sql`, `*.md`, `*.txt`, `*.csv`, `*.log`, `composer.*`.<br>4) Terapkan header keamanan HTTP (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin`, `Content-Security-Policy` dasar) & flag cookie `Secure` otomatis saat HTTPS aktif. | `.env`, `.gitignore`, `.htaccess`, `public/.htaccess`, `Response.php` |
| **`SEC-06`** | **Kueri `mysqli` non-prepared di Kepesertaan**: interpolasi variabel langsung di `master_badan_usaha.php`, `tambah_badan_usaha.php`, `rekap_pdtt.php`, `cetak_excel_pdtt.php`. | Hapus `mysqli` sepenuhnya. Konversi 100% akses data Kepesertaan ke **PDO** dengan `ATTR_EMULATE_PREPARES => false`, *parameter binding* `?`/`:name`, dan transaksi DB atomik untuk simpan BU + Sub Unit serta simpan BAR multi-bulan. | `Database.php`, `BadanUsaha.php`, `SubUnit.php`, `RekapPdtt.php`, `PdttService.php` |
| **`SEC-07`** | **Integritas CSRF, Brute-Force & Setup Awal**. | Pertahankan validasi CSRF token pada seluruh `POST`/`PUT`/`DELETE` (termasuk Logout & API PKP/Berkas), kunci brute-force 5x gagal -> 10 menit dengan *timing-safe* `password_verify` dummy, serta kunci otomatis `/setup` saat admin pertama terbentuk. | `CsrfMiddleware.php`, `AuthService.php`, `SetupGuardMiddleware.php` |

### 6.2 Detail Implementasi Keamanan Kritis

#### A. Kontrak `UploadService::store()` (Anti File Palsu & *Path Traversal*)
Peta MIME resmi pada `config/upload.php`:

```php
return [
    'max_bytes' => 15 * 1024 * 1024, // 15 MB seragam untuk FKTP, FKRTL, Penunjang
    'allowed_mime_map' => [
        'pdf'  => ['application/pdf'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'doc'  => ['application/msword', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls'  => ['application/vnd.ms-excel', 'application/CDFV2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ],
    'inline_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
];
```
Alur validasi di `UploadService`:
1. Periksa `$_FILES['berkas']['error'] === UPLOAD_ERR_OK` dan ukuran `1 <= size <= max_bytes`.
2. Ambil ekstensi huruf kecil dari `pathinfo($origName, PATHINFO_EXTENSION)` dan pastikan ada di `allowed_mime_map`.
3. Deteksi MIME sesungguhnya dari isi file sementara (`$finfo->file($tmpName)`). Tolak unggahan jika MIME terdeteksi tidak termasuk daftar yang sah untuk ekstensi tersebut.
4. Pastikan direktori tujuan (`storage/uploads/berkas` atau `storage/uploads/penunjang`) berada di luar `public/` dan buat nama simpan acak `bin2hex(random_bytes(16)) . '.' . $ext`.
5. Saat mengunduh/melihat di `Response::streamFile()`, gunakan `basename($storedName)` untuk mencegah *path traversal*, kirim `X-Content-Type-Options: nosniff`, dan bersihkan karakter `"` / `\r` / `\n` pada `Content-Disposition`.

#### B. Kontrak `CsvSecurityService::sanitizeCell()` (Anti CSV Formula Injection)

```php
public static function sanitizeCell(mixed $value): string
{
    $text = (string) ($value ?? '');
    if ($text === '') {
        return '';
    }
    // Netralkan karakter pemicu formula Excel/Calc (=, +, -, @, Tab, CR)
    if (preg_match('/^[\s]*[=+\-@\t\r]/u', $text) === 1) {
        return "'" . $text;
    }
    return $text;
}
```
Setiap sel baris pada `YanfaskesExportService` dilewatkan ke fungsi ini sebelum dipanggil oleh `fputcsv($out, $sanitizedRow, ';', '"', '')`.

#### C. Proteksi `.htaccess` Berlapis (`public/.htaccess` dan `.htaccess` Root)

1. **`public/.htaccess`** (Front Controller + Perlindungan File):
   ```apache
   Options -Indexes -MultiViews

   <IfModule mod_rewrite.c>
       RewriteEngine On
       # Jangan tulis ulang jika berkas atau direktori statis di public/ memang ada
       RewriteCond %{REQUEST_FILENAME} !-f
       RewriteCond %{REQUEST_FILENAME} !-d
       RewriteRule ^ index.php [L]
   </IfModule>

   # Blokir file tersembunyi & ekstensi berbahaya jika ada yang tersasar di public/
   <FilesMatch "^\.|\.(env|sql|md|txt|csv|log|ini|lock|json|bak)$">
       <IfModule mod_authz_core.c>
           Require all denied
       </IfModule>
   </FilesMatch>
   ```
2. **`.htaccess` di Root Proyek** (jaring pengaman bila pemula membuka `http://localhost/simonev-bpjs/` di XAMPP tanpa mengatur DocumentRoot ke `public/`):
   ```apache
   Options -Indexes

   # Blokir akses langsung ke folder sensitif & file konfigurasi/dokumentasi/SQL
   <IfModule mod_rewrite.c>
       RewriteEngine On
       RewriteRule ^(app|bin|config|database|routes|storage|tests|vendor)(/|$) - [F,L]
       RewriteRule ^(\.env.*|composer\.(json|lock)|.*\.sql|.*\.md|.*\.txt|.*\.csv)$ - [F,L]
   </IfModule>
   ```
   *(Ditambah `storage/.htaccess` dengan `Require all denied` sebagai lapis pertahanan ketiga).*

#### D. Keputusan Arsitektural Modul `backup.php` (`PRD.md` Bagian 3.5 Poin 1)
Sesuai [`CATATAN-PENGGABUNGAN.txt`](CATATAN-PENGGABUNGAN.txt) dan [`PRD.md`](PRD.md) Bagian 3.5:
- **Pada Migrasi v1**: Tautan yatim `backup.php` di menu sidebar/portal Admin **dihapus sepenuhnya** agar tidak membingungkan pengguna dengan fitur setengah jadi. Kebutuhan backup & pemulihan saat pengembangan/migrasi ditangani secara aman lewat CLI (`mysqldump` dan arsip folder `storage/uploads/` sesuai Bagian 4 [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md)).
- **Rencana Fase 2 (`BackupController` & `BackupService`)**: Jika fitur backup lewat web ditambahkan pada Fase 2, rancangannya wajib memenuhi syarat berikut:
  1. Hanya dapat diakses role `admin` + wajib konfirmasi ulang password admin + token CSRF.
  2. Menggunakan abstraksi eksportir PDO/streaming PHP murni (atau binary `mysqldump` yang dikonfigurasi lewat path `.env` `MYSQLDUMP_BIN` agar aman di Windows XAMPP/Laragon tanpa *shell injection* `escapeshellarg`).
  3. Paket ZIP (SQL + `storage/uploads/`) **tidak boleh** disimpan di `public/`, melainkan di-stream langsung ke browser lewat `Response` terautentikasi dengan header `Cache-Control: no-store` dan `X-Content-Type-Options: nosniff`, atau disimpan sementara di `storage/backups/` lalu langsung dihapus setelah diunduh.

---

## 7. Panduan Setup Langkah demi Langkah bagi Programmer Awam (Windows)

Panduan ini dirancang agar mahasiswa magang, pembimbing, atau programmer pemula di Windows dapat menjalankan aplikasi baru tanpa mengedit kode PHP inti.

### 7.1 Prasyarat Wajib
1. **PHP versi 8.1 atau lebih baru** (termasuk dalam **Laragon Full** modern atau **XAMPP PHP 8.1/8.2**).
   - Cek lewat Command Prompt / PowerShell:
     ```bat
     php -v
     ```
   - Pastikan tampil `PHP 8.1.x`, `8.2.x`, atau `8.3.x`. Jika masih PHP 7.4/8.0, pasang versi XAMPP/Laragon dengan PHP >= 8.1.
2. **Ekstensi PHP Wajib Aktif di `php.ini`**:
   Buka `php.ini` (di XAMPP: tombol *Config -> PHP (php.ini)*; di Laragon: *Menu -> PHP -> php.ini*), pastikan baris berikut **tidak** diawali tanda titik koma `;`:
   - `extension=pdo_mysql`
   - `extension=mbstring`
   - `extension=fileinfo`
   - `extension=zip`
   - `extension=gd`
   - `extension=openssl`
   - *(Pastikan juga ekstensi `xml` aktif—biasanya sudah aktif secara bawaan di XAMPP/Laragon—karena dibutuhkan `phpoffice/phpspreadsheet` untuk ekspor Excel).*
   - *(Setelah mengubah `php.ini`, wajib **Restart Apache**).*
3. **Composer** (manajer paket PHP):
   - Jika belum terpasang, unduh **`Composer-Setup.exe`** dari `https://getcomposer.org/download/`, jalankan installer, dan arahkan ke `php.exe` milik XAMPP (`C:\xampp\php\php.exe`) atau Laragon (`C:\laragon\bin\php\php-8.x\php.exe`).
   - Tutup lalu buka kembali CMD/PowerShell, uji dengan `composer -V`.

---

### 7.2 Opsi A — Setup Menggunakan Laragon (Paling Disarankan di Windows)

Laragon secara otomatis membuat *Pretty URL* (`http://simonev-bpjs.test`) dan mengarahkan *DocumentRoot* ke folder `public/` bila terdeteksi.

1. **Letakkan Folder Proyek**:
   Salin/ekstrak proyek ke `C:\laragon\www\simonev-bpjs\`.
2. **Jalankan Layanan**:
   Buka Laragon -> klik **Start All** (Apache & MySQL menyala).
3. **Pasang Paket & Siapkan `.env`**:
   Buka **Terminal Laragon** (atau CMD di folder `C:\laragon\www\simonev-bpjs`), lalu jalankan:
   ```bat
   composer install
   copy .env.example .env
   ```
   Buka `.env` dengan Notepad/VS Code, lalu sesuaikan (untuk Laragon default, `DB_USER=root` dan `DB_PASS=` kosong sudah cocok), serta isi **`SETUP_KEY`** minimal 8 karakter (misal `SETUP_KEY=BpjsMks2026!`):
   ```ini
   APP_ENV=local
   APP_DEBUG=true
   APP_URL=http://simonev-bpjs.test
   AUTO_MIGRATE=true

   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=simonev_bpjs
   DB_USER=root
   DB_PASS=

   SETUP_KEY=BpjsMks2026!
   ```
4. **Jalankan Setup Database (Otomatis Buat DB, Migrasi & Data Wajib)**:
   ```bat
   composer setup
   ```
   *(Opsional untuk demo/laporan kampus dengan data fiktif, jalankan juga `composer db:seed-demo`)*.
5. **Konfigurasi Document Root ke `public/` & Reload Apache**:
   - Di Laragon: klik kanan ikon tray Laragon -> **Apache -> sites-enabled -> auto.simonev-bpjs.test.conf** -> pastikan `DocumentRoot` menunjuk ke `C:/laragon/www/simonev-bpjs/public` (umumnya Laragon otomatis mendeteksi folder `public/`), lalu klik **Reload**.
6. **Buat Akun Admin Pertama & Login**:
   - Buka `http://simonev-bpjs.test/setup` di browser (atau jalankan `composer make:admin` di terminal).
   - Isi form pembuatan Admin -> setelah selesai, halaman `/setup` terkunci otomatis -> masuk di `http://simonev-bpjs.test/login` sebagai **Admin** dan buat akun untuk divisi PKP, Kepesertaan, dan Yanfaskes di menu **Kelola Pengguna**.

---

### 7.3 Opsi B — Setup Menggunakan XAMPP (Windows)

XAMPP secara default menunjuk ke `C:\xampp\htdocs`. Ada **2 cara** mengakses folder `public/`:

#### Langkah Persiapan (Sama untuk Sub-Opsi B1 & B2)
1. Salin folder proyek ke `C:\xampp\htdocs\simonev-bpjs\`.
2. Buka **XAMPP Control Panel** -> klik **Start** pada **Apache** dan **MySQL**.
3. Buka CMD/PowerShell di `C:\xampp\htdocs\simonev-bpjs\`, jalankan:
   ```bat
   composer install
   copy .env.example .env
   ```
4. Edit `.env` (atur `DB_NAME=simonev_bpjs`, `DB_USER=root`, `DB_PASS=`, serta isi `SETUP_KEY` min. 8 karakter).
5. Jalankan:
   ```bat
   composer setup
   ```
   *(Opsional data dummy: `composer db:seed-demo`)*.

#### Pilih Salah Satu Cara Akses Browser:
- **Cara B1 (Direkomendasikan): VirtualHost agar alamat rapi `http://simonev-bpjs.local`**
  1. Buka `C:\xampp\apache\conf\extra\httpd-vhosts.conf`, tambahkan di bagian paling bawah:
     ```apache
     <VirtualHost *:80>
         ServerName simonev-bpjs.local
         DocumentRoot "C:/xampp/htdocs/simonev-bpjs/public"
         <Directory "C:/xampp/htdocs/simonev-bpjs/public">
             AllowOverride All
             Require all granted
         </Directory>
     </VirtualHost>
     ```
  2. Buka Notepad **Run as Administrator** -> buka `C:\Windows\System32\drivers\etc\hosts` -> tambahkan baris:
     `127.0.0.1    simonev-bpjs.local`
  3. Set `APP_URL=http://simonev-bpjs.local` di `.env`, lalu **Stop -> Start Apache** di XAMPP.
  4. Akses `http://simonev-bpjs.local/setup` untuk membuat akun Admin pertama, lalu login di `http://simonev-bpjs.local/login`.

- **Cara B2 (Tanpa Edit VirtualHost): Akses Subdirektori**
  1. Set `APP_URL=http://localhost/simonev-bpjs/public` di `.env`.
  2. Pastikan `AllowOverride All` aktif untuk `C:/xampp/htdocs` di `httpd.conf` (default XAMPP sudah aktif).
  3. Akses `http://localhost/simonev-bpjs/public/setup` untuk membuat Admin pertama, lalu masuk lewat `http://localhost/simonev-bpjs/public/login`.

---

### 7.4 Opsi C — PHP Built-in Server (Pengembangan Cepat Tanpa Konfigurasi Apache)

Jika MySQL di XAMPP atau Laragon sudah menyala, programmer cukup menjalankan satu perintah dari folder proyek:
```bat
composer serve
```
*(Perintah ini menjalankan `php -S 127.0.0.1:8000 -t public`)*.
Kemudian set `APP_URL=http://127.0.0.1:8000` di `.env` dan buka `http://127.0.0.1:8000/setup`. *(Catatan: PHP Built-in Server hanya untuk pengembangan lokal, bukan untuk server produksi multi-pengguna).*

---

### 7.5 Daftar Troubleshooting Error Umum Pemula

| Gejala / Pesan Error | Penyebab Umum | Solusi Konkret |
| --- | --- | --- |
| `composer: command not found` atau `'composer' is not recognized` | Composer belum terpasang atau terminal belum dibuka ulang setelah instalasi. | Pasang `Composer-Setup.exe`, lalu tutup dan buka ulang CMD/PowerShell/Terminal Laragon. |
| `Your PHP version (7.4.x / 8.0.x) does not satisfy requirements` | PHP yang terdaftar di PATH Windows masih versi lama. | Di XAMPP/Laragon, gunakan versi PHP >= 8.1 atau jalankan `C:\xampp\php\php.exe` / perbarui PATH Environment Variables Windows ke folder PHP 8.1+. |
| `ext-zip is missing` / `ext-fileinfo is missing` saat `composer install` | Ekstensi `zip` atau `fileinfo` masih dikomentari (`;`) di `php.ini`. | Buka `php.ini`, hapus tanda `;` di depan `extension=zip` dan `extension=fileinfo` (serta `pdo_mysql`, `mbstring`, `gd`), simpan, lalu ulangi `composer install` dan restart Apache. |
| `SQLSTATE[HY000] [2002] No connection could be made` | Layanan **MySQL/MariaDB** belum dinyalakan atau port bukan `3306`. | Klik **Start** pada MySQL di XAMPP/Laragon; cek port di `.env` (`DB_PORT=3306` atau `3307` jika diubah). |
| `SQLSTATE[HY000] [1045] Access denied for user 'root'@'localhost'` | Password root MySQL tidak cocok dengan `.env`. | Periksa `DB_PASS` di `.env` (kosongkan untuk default XAMPP/Laragon, atau isi sesuai password MySQL Anda). |
| **404 Not Found** saat membuka `/login` atau `/pkp` di Apache | `mod_rewrite` mati atau `AllowOverride None` di konfigurasi Apache, atau mengakses URL tanpa `/public`. | Pastikan `LoadModule rewrite_module modules/mod_rewrite.so` aktif di `httpd.conf`, `AllowOverride All` di blok `<Directory>`, serta `APP_URL` di `.env` persis sama dengan URL browser. |
| **Gagal Upload Berkas** / `Failed to write to storage/logs` | Folder `storage/` belum memiliki izin tulis atau belum dibuat. | Pastikan folder `storage/logs`, `storage/uploads/berkas`, `storage/uploads/penunjang`, dan `storage/framework` ada dan tidak bertanda *Read-Only*. |
| Halaman `/setup` menolak dengan `403 Forbidden` | Akun pengguna sudah ada di tabel `users` (setup sudah pernah dilakukan) atau `SETUP_KEY` belum diisi minimal 8 karakter. | Cek tabel `users`; jika sudah ada admin, langsung login ke `/login`. Untuk reset lokal bersih gunakan `composer db:fresh` lalu `composer make:admin`. |

---

## 8. Roadmap Migrasi Bertahap & Pemetaan File Lama ke Komponen MVC

Migrasi dilakukan secara bertahap agar fungsi operasional selalu terverifikasi per fase dan risiko regresi tetap rendah.

### 8.1 Urutan Fase Migrasi & Strategi Pengujian

| Fase | Ruang Lingkup & Target Pekerjaan | Strategi Pengujian & Kriteria Lulus |
| --- | --- | --- |
| **Fase 0 — Fondasi MVC, Composer & Engine Database** | - Buat struktur folder MVC, `.env.example`, `.gitignore`, `.htaccess`, `composer.json`.<br>- Implementasi `app/Core/*`, `config/*`, `bin/console`, `MigrationRunner`, `SeederRunner`, serta 5 file migrasi (23 tabel) + `CoreSeeder` & `DemoSeeder` sesuai [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md). | - `composer preflight` lulus 100%.<br>- `composer setup` membangun 23 tabel + `CoreSeeder` idempoten.<br>- Uji `migrate:rollback` dan `migrate:fresh --seed` berhasil bersih.<br>- PHPUnit dasar pada `Router`, `CsvSecurityService`, `MigrationRunner`. |
| **Fase 1 — Autentikasi, RBAC, Admin & Setup** | - Implementasi `SetupController`, `AuthController`, `PortalController`, `UserController`, `SettingController`, `AccountController`.<br>- Implementasi `AuthMiddleware` + `SessionValidator` (`SEC-02`), `DivisionMiddleware`, `CsrfMiddleware`, brute-force lock.<br>- Hapus tautan yatim `backup.php` (`PRD.md` 3.5 #1). | - Lulus seluruh `AC-CORE-01` s.d. `AC-CORE-07`.<br>- Uji langsung `SEC-02`: nonaktifkan/hapus akun yang sedang login di browser lain -> request berikutnya langsung gugur (`302`/`401`).<br>- Uji akses `/portal` oleh user `pkp`/`kepesertaan`/`yanfaskes` -> `403`. |
| **Fase 2 — Migrasi Modul PKP (SiBlast)** | - Implementasi `PkpController`, `PkpApiController`, `PkpImportService`, `PkpBlastService`, dan Model PKP (`Participant`, `Officer`, `PkpRekapBu`, `RekapPn`, `MessageTemplate`, `MessageLog`).<br>- Perbaiki bug XSS `pkp.js` (`SEC-01`), regex parsing Excel, dukungan periode `(tahun, bulan)` pada Rekap PPU BU/PN (`pkp_rekap_bu` & `rekap_pn`), Menu LUNAS lintas 3 sub-modul, dan hapus kode mati `#authScreen`. | - Lulus seluruh `AC-PKP-01` s.d. `AC-PKP-05`.<br>- Uji injeksi payload XSS `<img src=x onerror=alert(1)>` pada nama peserta & nama BU -> tampil sebagai teks biasa di tabel utama, Menu LUNAS, dan Rekap BU.<br>- Uji impor 1.000+ baris Excel & deduplikasi SHA-256. |
| **Fase 3 — Migrasi Modul Kepesertaan (PDTT)** | - Hapus `mysqli` (`SEC-06`), implementasi 100% PDO di `BadanUsaha`, `SubUnit`, `RekapPdtt`, `PdttService`, `PdttExcelService` (PhpSpreadsheet).<br>- Implementasi `DashboardController`, `BadanUsahaController`, `RekapPdttController`, `ExportBarController`, `PanduanController`.<br>- Terapkan validasi `DECIMAL(16,2)` & transaksi atomik simpan BU + Sub Unit serta simpan BAR. | - Lulus seluruh `AC-KEP-01` s.d. `AC-KEP-06`.<br>- Uji SQL Injection pada pencarian BU, hapus BU, dan filter tahun BAR -> aman 100%.<br>- Uji VLOOKUP multi-bulan dengan nilai UMK/batas atas/tarif dinamis dari menu Pengaturan -> hasil cocok dengan `PdttExcelService` (BAR `.xlsx` terbuka rapi di Excel dengan rumus `SUM` aktif). |
| **Fase 4 — Migrasi Modul Yanfaskes (FKTP, FKRTL & Penunjang)** | - Implementasi seluruh Controller & Model Yanfaskes (`FaskesController`, `DashboardController`, `RekapController`, `PenunjangController`, `ImportController`, `ExportController`, `BerkasController`, `PenunjangBerkasController`).<br>- Implementasi `YanfaskesKelengkapanService`, `UploadService` (`SEC-04`, batas 15 MB seragam, perbaikan `uploaded_by`), dan `CsvSecurityService` (`SEC-03`). | - Lulus seluruh `AC-YAN-01` s.d. `AC-YAN-07`.<br>- Uji upload file `.php` yang diubah ekstensi ke `.jpg` -> ditolak oleh `finfo_file()`.<br>- Uji buka file di `storage/uploads/` -> akses URL langsung diblokir, unduhan via controller mengirim `X-Content-Type-Options: nosniff`.<br>- Uji ekspor CSV sel berisi `=CMD|...` -> terawalan `'` di file CSV & ZIP. |
| **Fase 5 — Penyatuan UI/UX (`DESIGN.md`), Hardening & Cutover** | - Terapkan Design System tunggal (`DESIGN.md`) ke seluruh view (sidebar/topbar seragam, modal konfirmasi pengganti `alert()`/`confirm()`, loading state, responsif mobile, print CSS).<br>- Jalankan uji migrasi data dari DB lama ke DB baru (Bagian 4 [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md)).<br>- Uji penetrasi lokal terhadap akses `.env`, `*.sql`, `*.md`, `*.csv`. | - Lulus seluruh `AC-NFR-01` s.d. `AC-NFR-05`.<br>- Verifikasi *row count parity* & total nominal antara DB lama dan DB baru.<br>- Uji instalasi bersih dari nol oleh penguji di XAMPP dan Laragon Windows mengikuti Bagian 7 (<= 5 langkah). |

---

### 8.2 Pemetaan Lengkap File Lama -> Komponen MVC Baru

#### A. Inti Aplikasi & Root
| File / Folder Lama | Status / Arah Migrasi | Komponen MVC Baru |
| --- | --- | --- |
| `config.php` | Dihapus / diganti | `.env` + `config/app.php` + `config/database.php` |
| `inc/bootstrap.php` | Dipecah berdasarkan tanggung jawab | `app/Core/Application.php`, `Database.php`, `Session.php`, `View.php`, `Middleware/AuthMiddleware.php`, `DivisionMiddleware.php`, `CsrfMiddleware.php` |
| `inc/pengaturan.php` | Dipindah ke Model/Service + migrasi tabel | `app/Models/Setting.php`, `app/Services/SettingService.php`, `config/app.php` |
| `inc/ui.php` | Dipindah ke View Layout terpadu | `app/Views/layouts/app.php` + `app/Views/partials/{sidebar,topbar,flash,confirm_modal,pagination}.php` |
| `index.php` | Diganti Front Controller + AuthController | `public/index.php` -> `AuthController::home()` |
| `setup.php` | Dimigrasikan ke controller ber-guard | `SetupController` + `SetupGuardMiddleware` + `app/Views/auth/setup.php` |
| `login.php` | Dimigrasikan ke MVC + AuthService | `AuthController::showLogin()`, `login()` + `AuthService` + `app/Views/auth/login.php` |
| `logout.php` | Dimigrasikan ke metode controller POST+CSRF | `AuthController::logout()` |
| `portal.php` | Dimigrasikan ke Admin Portal | `Admin\PortalController` + `app/Views/admin/portal.php` |
| `pengguna.php` | Dimigrasikan ke CRUD User Admin | `Admin\UserController` + `Models\User` + `app/Views/admin/pengguna.php` |
| `pengaturan.php` | Dimigrasikan ke Setting Admin | `Admin\SettingController` + `app/Views/admin/pengaturan.php` |
| `akun.php` | Dimigrasikan ke AccountController | `AccountController` + `app/Views/admin/akun.php` |
| `hero-bpjs.jpg`, `logo-bpjs-horizontal.webp`, `LOGO-BPJS-Kesehatan.jpg` | Dipindah ke aset publik | `public/assets/img/` |
| `database.sql`, `database/*.sql`, `database/*.csv` | Digantikan migrasi & seeder; file lama diarsipkan | `database/migrations/*.php`, `database/seeders/*.php`, arsip di `database/legacy/` |

#### B. Modul PKP (`pkp/`)
| File Lama | Komponen MVC Baru | Catatan Perubahan Penting |
| --- | --- | --- |
| `pkp/index.php` | `Controllers\Pkp\PkpController` + `Views\pkp\{index,workspace,rekap_bu,rekap_pn,lunas}.php` + `public/assets/js/pkp.js` | Dipisah dari HTML/JS monolitik 1.127 baris; hapus `#authScreen`/`handleLogin()`; tutup XSS `SEC-01`; perbaiki regex parsing tagihan Excel; halaman terstruktur (`/pkp`, `/pkp/rekap-bu`, `/pkp/rekap-pn`, `/pkp/lunas`) dengan Menu LUNAS lintas 3 sub-modul. |
| `pkp/api.php` | `Controllers\Pkp\PkpApiController` + `Services\PkpImportService`, `PkpBlastService` + `Models\Participant`, `Officer`, `PkpRekapBu`, `RekapPn`, `MessageTemplate`, `MessageLog` | Tetap mendukung kontrak aksi API PKP, ditambah dukungan periode `(tahun, bulan)` pada `pkp_rekap_bu` dan `rekap_pn` serta cek `AuthMiddleware` (`SEC-02`). |
| `pkp/logo-*.webp`, `*.jpg` | Dihapus duplikatnya, pakai aset bersama | `public/assets/img/` |

#### C. Modul Kepesertaan (`kepesertaan/`)
| File Lama | Komponen MVC Baru | Catatan Perubahan Penting |
| --- | --- | --- |
| `kepesertaan/koneksi.php` | **Dihapus** | Diganti `Core\Database` (100% PDO) + `Middleware\DivisionMiddleware('kepesertaan')` + `CsrfMiddleware`. |
| `kepesertaan/layout.php` | **Digabung** ke layout tunggal | `app/Views/layouts/app.php` + `partials/sidebar.php` (sesuai `DESIGN.md`). |
| `kepesertaan/logout.php` | **Dihapus** (duplikat) | Pakai rute tunggal `POST /logout`. |
| `kepesertaan/dashboard_kepesertaan.php` | `Controllers\Kepesertaan\DashboardController` + `Views\kepesertaan\dashboard.php` | Kueri statistik & ringkasan multi-tahun lewat `Models\RekapPdtt` (PDO). |
| `kepesertaan/master_badan_usaha.php` | `Controllers\Kepesertaan\BadanUsahaController` (`index`, `destroy`) + `Models\BadanUsaha`, `SubUnit` + `Views\kepesertaan\master_bu.php` | Hapus DDL runtime `pastikan_tabel_master_bu()`; hapus BU memakai transaksi PDO + FK `ON DELETE CASCADE`. |
| `kepesertaan/tambah_badan_usaha.php` | `Controllers\Kepesertaan\BadanUsahaController` (`create`, `store`, `edit`, `update`) + `Views\kepesertaan\form_bu.php` | Konversi penuh `mysqli_real_escape_string` ke PDO prepared statement dalam transaksi atomik. |
| `kepesertaan/rekap_pdtt.php` | `Controllers\Kepesertaan\RekapPdttController` + `Services\PdttService` + `public/assets/js/kepesertaan.js` + `Views\kepesertaan\rekap_pdtt.php` | Upsert BAR PDO dengan `DECIMAL(16,2)` & relasi opsional `id_bu`. |
| `kepesertaan/cetak_excel_pdtt.php` | `Controllers\Kepesertaan\ExportBarController` + `Services\PdttExcelService` (PhpSpreadsheet) | Menghasilkan `.xlsx` multi-sheet di server dengan rumus aktif & konfigurasi BAR dari `Setting` (tidak bergantung CDN saat offline). |
| `kepesertaan/panduan.php` | `Controllers\Kepesertaan\PanduanController` + `Views\kepesertaan\panduan.php` | Menampilkan aturan iuran dinamis & tautan unduh template. |
| `kepesertaan/assets/kepesertaan.css` | Digabung ke Design System tunggal | `public/assets/css/app.css` |
| `kepesertaan/assets/template/*.xlsx` | Dipindah ke aset publik terpusat | `public/assets/templates/` |

#### D. Modul Yanfaskes (`yanfaskes/`)
| File / Folder Lama | Komponen MVC Baru | Catatan Perubahan Penting |
| --- | --- | --- |
| `yanfaskes/config.php` | `config/divisions.php` + `Models\Faskes` + `Services\YanfaskesService` | Hapus DDL runtime `rk_tahun_ensure()`; pindahkan konstanta `FKRTL_BAGIAN`, `STATIC_HEADERS`, `norm_ada` ke Service/Enum terstruktur. |
| `yanfaskes/header.php`, `footer.php`, `tema.css` | Digabung ke layout & CSS tunggal | `app/Views/layouts/app.php`, `embed.php`, `public/assets/css/app.css` |
| `yanfaskes/dashboard.php` | `Controllers\Yanfaskes\DashboardController` + `Views\yanfaskes\dashboard.php` | Grafik Chart.js (dengan fallback lokal/pesan offline). |
| `yanfaskes/rekap.php` | `Controllers\Yanfaskes\RekapController` + `Views\yanfaskes\rekap.php` | Agregasi PDO lintas FKTP, FKRTL, Penunjang. |
| `yanfaskes/index.php` & `fkrtl_rekap.php` | `Controllers\Yanfaskes\FaskesController::index()` + `Views\yanfaskes\daftar.php` | `fkrtl_rekap.php` cukup diarahkan ke rute daftar FKRTL. |
| `yanfaskes/faskes_form.php` | `Controllers\Yanfaskes\FaskesController` (`create`, `store`, `edit`, `update`, `copyYear`) | Tabel `rk_fkrtl_profil` dijamin ada oleh migrasi inti. |
| `yanfaskes/detail.php` | `Controllers\Yanfaskes\FaskesController::detailFktp()` + `Views\yanfaskes\detail_fktp.php` | Ditampilkan sebagai halaman penuh di `layouts/app.php` (menggantikan modal `<iframe>` agar bebas *double scrollbar* sesuai `DESIGN.md`; `layouts/embed.php` hanya opsional untuk tampilan cetak/ringkas). |
| `yanfaskes/checklist.php` | `Controllers\Yanfaskes\FaskesController::checklistFkrtl()` + `Views\yanfaskes\checklist_fkrtl.php` | Memproses Bagian A–E, layanan tambahan & profil tim. |
| `yanfaskes/kelengkapan.php` | `Services\YanfaskesKelengkapanService` | Menghitung 4 status kelengkapan (FKTP `wajib=1`, FKRTL A+layanan aktif, Penunjang); hapus cek `SHOW COLUMNS` runtime. |
| `yanfaskes/berkas.php` & `berkas_lib.php` | `Controllers\Yanfaskes\BerkasController` + `Services\UploadService` + `Models\Berkas` | Validasi MIME nyata `finfo_file()`, wajib `nosniff`, simpan di `storage/uploads/berkas/`. |
| `yanfaskes/penunjang.php` & `penunjang_lib.php` | `Controllers\Yanfaskes\PenunjangController` + `Services\PenunjangService` + `Models\Penunjang` | Hapus *auto-seed data nyata* & `rk_penunjang_seed`; standarisasi status `'BELUM'` / `NULL`. |
| `yanfaskes/penunjang_berkas.php` | `Controllers\Yanfaskes\PenunjangBerkasController` + `Services\UploadService` + `Models\PenunjangBerkas` | Perbaiki bug `uploaded_by` (`$_SESSION['user_id']`), samakan batas 15 MB & validasi MIME `finfo_file()`. |
| `yanfaskes/import.php` | `Controllers\Yanfaskes\ImportController` + `Services\YanfaskesImportService` | Impor CSV FKTP & FKRTL dalam transaksi PDO atomik. |
| `yanfaskes/export.php` & `export_fkrtl.php` | `Controllers\Yanfaskes\ExportController` + `Services\YanfaskesExportService` + `CsvSecurityService` | Pusat Export CSV & paket ZIP dengan netralisasi formula injection (`SEC-03`). |
| `yanfaskes/uploads/berkas/` & `penunjang/` | Dipindahkan ke luar `public/` | `storage/uploads/berkas/` & `storage/uploads/penunjang/` |
