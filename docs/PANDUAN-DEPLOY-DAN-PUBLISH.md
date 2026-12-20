# Panduan Lengkap Deploy & Publish — SIMONEV BPJS Kesehatan

Panduan langkah demi langkah untuk menjalankan dan mempublikasikan aplikasi **SIMONEV BPJS** (**PHP >= 8.1 MVC Kustom + Composer + MySQL/MariaDB**) pada 4 lingkungan utama:

1. **Lokal Windows — Laragon** *(paling cepat & direkomendasikan untuk pengembangan)*
2. **Lokal Windows — XAMPP** *(VirtualHost, subdirektori, atau `composer serve`)*
3. **Shared Hosting — Niagahoster** *(hPanel / cPanel, dengan SSH maupun tanpa SSH)*
4. **VPS Linux — Ubuntu 22.04 / 24.04 LTS** *(Nginx + PHP-FPM atau Apache2 + SSL Let's Encrypt)*

---

## 1. Persiapan & Checklist Umum (Wajib Dibaca Sebelum Publish)

### 1.1 Spesifikasi Minimum Server
- **PHP**: `8.1`, `8.2`, atau `8.3` (disarankan **PHP 8.2 / 8.3**).
- **Ekstensi PHP Wajib**: `pdo`, `pdo_mysql`, `mbstring`, `fileinfo`, `zip`, `json`, `xml`, `gd`, `openssl`.
- **Database**: MySQL `8.0+` atau MariaDB `10.4+` (charset `utf8mb4`, collation `utf8mb4_unicode_ci`).
- **Pengaturan `php.ini` yang Disarankan** (untuk mendukung unggahan Yanfaskes maks 15 MB & impor 10.000 baris PKP):
  ```ini
  upload_max_filesize = 20M
  post_max_size = 25M
  memory_limit = 256M
  max_execution_time = 120
  expose_php = Off
  ```

### 1.2 Perbedaan Konfigurasi `.env` Lokal vs Produksi

| Variabel `.env` | Nilai Lokal (Laragon/XAMPP) | Nilai Produksi (Niagahoster/VPS) | Keterangan |
| :--- | :--- | :--- | :--- |
| `APP_ENV` | `local` | **`production`** | Memblokir `DemoSeeder`, memblokir `AUTO_MIGRATE`, dan mengaktifkan proteksi rollback. |
| `APP_DEBUG` | `true` | **`false`** | **Wajib `false`** di produksi agar error tidak menampilkan *stack trace* / path server. |
| `APP_URL` | `http://simonev-bpjs.test` atau `http://127.0.0.1:8000` | **`https://domain-anda.id`** | Tanpa garis miring `/` di akhir; pastikan memakai `https://` di produksi. |
| `AUTO_MIGRATE` | `true` | **`false`** | Migrasi di produksi dijalankan terkontrol lewat CLI / maintenance window. |
| `DB_USER` / `DB_PASS` | `root` / *(kosong)* | **User DB khusus + password kuat** | Jangan gunakan `root` tanpa password di server publik. |
| `SETUP_KEY` | Minimal 8 karakter saat setup | Acak kuat (`openssl rand -base64 32`) lalu **dikosongkan** setelah admin pertama dibuat | Mengunci akses `/setup` secara permanen. |
| `MYSQLDUMP_BIN` | Opsional (mis. `C:/xampp/mysql/bin/mysqldump.exe`) | `/usr/bin/mysqldump` atau kosong | Jika kosong, fitur Backup Admin otomatis memakai eksportir PDO PHP murni. |
| `MAIL_ENABLED` | `false` | `false` (`mailto:`) atau `true` (SMTP) | Isi `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` bila `true`. |

### 1.3 Prinsip Keamanan Utama Saat Publish
> **Satu-satunya folder yang boleh diakses dari internet adalah `public/`.**
> Folder `app/`, `bin/`, `config/`, `database/`, `routes/`, `storage/`, `vendor/`, dan berkas `.env` **wajib berada di luar DocumentRoot publik** agar tidak pernah bisa diunduh lewat browser.

---

## 2. Deploy Lokal di Windows — Laragon (Direkomendasikan)

Laragon otomatis mengenali folder `public/` dan membuat *Pretty URL* (`http://simonev-bpjs.test`).

### Langkah 1: Siapkan Folder & Versi PHP
1. Salin/ekstrak proyek ke `C:\laragon\www\simonev-bpjs\`.
2. Buka Laragon → klik **Menu → PHP → Version** → pastikan memilih **PHP 8.1 / 8.2 / 8.3**.
3. Pastikan ekstensi aktif lewat **Menu → PHP → Extensions**: centang `pdo_mysql`, `mbstring`, `fileinfo`, `zip`, `gd`, `openssl`.
4. Klik **Start All** (Apache & MySQL menyala).

### Langkah 2: Pasang Paket & Konfigurasi `.env`
Buka **Terminal Laragon** di folder `C:\laragon\www\simonev-bpjs`, lalu jalankan:
```bat
composer install
copy .env.example .env
```
Buka `.env` dan sesuaikan:
```ini
APP_ENV=local
APP_DEBUG=true
APP_URL=http://simonev-bpjs.test
APP_TIMEZONE=Asia/Makassar
AUTO_MIGRATE=true

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=simonev_bpjs
DB_USER=root
DB_PASS=

SETUP_KEY=BpjsMks2026!
```

### Langkah 3: Setup Database & Seeder
```bat
composer setup
```
*(Perintah ini menjalankan `preflight`, membuat database `simonev_bpjs` otomatis, membangun 23 tabel, dan mengisi data referensi wajib `CoreSeeder`.)*

Opsional — untuk demo/pengujian dengan data contoh fiktif:
```bat
composer seed:demo
```

### Langkah 4: Verifikasi DocumentRoot & Buat Akun Admin
1. Di tray Laragon, klik kanan → **Apache → sites-enabled → auto.simonev-bpjs.test.conf**, pastikan `DocumentRoot` menunjuk ke `C:/laragon/www/simonev-bpjs/public`, lalu klik **Reload**.
2. Buka **`http://simonev-bpjs.test/setup`** di browser (atau jalankan `composer make:admin` di terminal).
3. Isi data admin pertama, kosongkan `SETUP_KEY=` di `.env`, lalu masuk lewat **`http://simonev-bpjs.test/login`**.

---

## 3. Deploy Lokal di Windows — XAMPP

### Langkah 1: Persiapan Folder & Ekstensi `php.ini`
1. Pasang XAMPP dengan **PHP >= 8.1** (cek lewat CMD: `php -v`).
2. Salin proyek ke `C:\xampp\htdocs\simonev-bpjs\`.
3. Di **XAMPP Control Panel**, klik **Config → PHP (php.ini)** pada baris Apache, pastikan baris berikut **tidak** diawali tanda `;`:
   ```ini
   extension=fileinfo
   extension=gd
   extension=mbstring
   extension=openssl
   extension=pdo_mysql
   extension=zip
   ```
   Simpan `php.ini`, lalu klik **Start** pada **Apache** dan **MySQL**.

### Langkah 2: Pasang Paket, `.env` & Database
Buka Command Prompt / PowerShell di `C:\xampp\htdocs\simonev-bpjs\`:
```bat
composer install
copy .env.example .env
```
Sesuaikan `.env` (`DB_USER=root`, `DB_PASS=`, `SETUP_KEY=BpjsMks2026!`), lalu jalankan:
```bat
composer setup
```
*(Opsional data dummy: `composer seed:demo`.)*

### Langkah 3: Pilih Salah Satu Cara Akses Browser

#### Opsi A — VirtualHost Rapi (`http://simonev-bpjs.local`) *(Direkomendasikan)*
1. Buka `C:\xampp\apache\conf\extra\httpd-vhosts.conf`, tambahkan di paling bawah:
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
2. Buka Notepad **Run as Administrator** → buka `C:\Windows\System32\drivers\etc\hosts` → tambahkan baris:
   ```text
   127.0.0.1    simonev-bpjs.local
   ```
3. Atur `APP_URL=http://simonev-bpjs.local` di `.env`, lalu **Stop → Start Apache** di XAMPP.
4. Buka **`http://simonev-bpjs.local/setup`**, buat admin, lalu login di **`http://simonev-bpjs.local/login`**.

#### Opsi B — Akses Subdirektori Tanpa VirtualHost
1. Atur `APP_URL=http://localhost/simonev-bpjs/public` di `.env`.
2. Buka **`http://localhost/simonev-bpjs/public/setup`**, buat admin, lalu login di **`http://localhost/simonev-bpjs/public/login`**.

#### Opsi C — PHP Built-in Server (Tercepat untuk Testing Lokal)
Pastikan MySQL XAMPP menyala, atur `APP_URL=http://127.0.0.1:8000` di `.env`, lalu jalankan:
```bat
composer serve
```
Buka **`http://127.0.0.1:8000/setup`**. *(Khusus lokal, bukan untuk produksi).*

---

## 4. Publish di Niagahoster (Shared Hosting — hPanel / cPanel)

Di shared hosting seperti **Niagahoster**, web root domain utama adalah folder **`public_html/`**. Jangan langsung menaruh seluruh folder proyek ke dalam `public_html/` — pisahkan kode inti ke folder di luar `public_html/` agar `.env`, `storage/`, dan `app/` aman 100%.

### 4.1 Tata Letak Folder yang Aman di Niagahoster

```text
/home/u123456789/
├── domains/domainanda.id/
│   ├── simonev-app/              <-- Kode inti (DI LUAR public_html: app/, bin/, config/, database/, routes/, storage/, vendor/, .env, composer.json)
│   └── public_html/              <-- HANYA isi folder public/ (index.php, .htaccess, assets/)
```

> **Tip Subdomain (Lebih Praktis di hPanel)**: Jika Anda menaruh aplikasi di subdomain (mis. `simonev.domainanda.id`), pada menu **Domain → Subdomain** di hPanel Niagahoster centang **Folder khusus untuk subdomain** dan arahkan langsung ke `simonev-bpjs/public` — Anda tidak perlu memindahkan isi `public/` maupun mengedit `index.php`!

### 4.2 Langkah Publish di Niagahoster (Domain Utama / `public_html`)

#### Langkah 1: Konfigurasi PHP di hPanel Niagahoster
1. Masuk ke **hPanel Niagahoster** → pilih paket hosting → menu **Tingkat Lanjut → Konfigurasi PHP**.
2. Pilih versi **PHP 8.2** atau **PHP 8.3** → klik **Simpan**.
3. Di tab **Ekstensi PHP**, pastikan tercentang: `pdo_mysql`, `mbstring`, `fileinfo`, `zip`, `gd`, `xml`, `openssl`.
4. Di tab **Opsi PHP**, sesuaikan:
   - `upload_max_filesize` = `20M` (atau lebih)
   - `post_max_size` = `25M` (atau lebih)
   - `memory_limit` = `256M`
   - `max_execution_time` = `120`

#### Langkah 2: Buat Database MySQL di hPanel
1. Buka menu **Database → Manajemen**.
2. Buat database baru (contoh: `u123456789_simonev`), user baru (`u123456789_simonev_usr`), dan password acak yang kuat.
3. Catat seluruh kredensial tersebut (`DB_HOST` di Niagahoster biasanya `127.0.0.1` atau `localhost`).

#### Langkah 3: Siapkan Paket File Produksi di Laptop (Jika Tanpa SSH)
Di komputer lokal (dalam folder proyek):
```bash
# Pasang hanya dependensi produksi (tanpa phpunit)
composer install --no-dev --optimize-autoloader
```
Buat arsip ZIP proyek **tanpa** menyertakan `.git/`, `.env`, `tests/`, `docs/simonev-bpjs-old/`, dan file log lama di `storage/logs/*.log`.

*(Jika paket Niagahoster Anda sudah memiliki **Akses SSH** di menu Tingkat Lanjut → Akses SSH, Anda cukup `git clone` atau upload kode tanpa `vendor/`, lalu jalankan `composer install --no-dev --optimize-autoloader` langsung di server.)*

#### Langkah 4: Upload & Pisahkan `public/` ke `public_html/`
1. Buka **File Manager** di hPanel → masuk ke `domains/domainanda.id/`.
2. Buat folder `simonev-app/`, lalu ekstrak seluruh proyek ke dalamnya (`app/`, `bin/`, `config/`, `database/`, `routes/`, `storage/`, `vendor/`, `composer.json`, `.env.example`, dll.).
3. Pindahkan **seluruh isi** `simonev-app/public/` (`index.php`, `.htaccess`, dan folder `assets/`) ke dalam `domains/domainanda.id/public_html/`.
4. Edit berkas **`public_html/index.php`** agar menunjuk ke folder `simonev-app/` di atasnya:
   ```php
   <?php

   declare(strict_types=1);

   use App\Core\Application;
   use App\Core\ExceptionHandler;
   use App\Core\Request;
   use Database\AutoMigrator;

   $appBasePath = dirname(__DIR__) . '/simonev-app';

   require $appBasePath . '/vendor/autoload.php';

   $app = new Application($appBasePath);
   $request = Request::capture();

   try {
       AutoMigrator::boot($app->basePath());
       $response = $app->handle($request);
   } catch (Throwable $e) {
       $response = ExceptionHandler::handle($e, $request);
   }

   $response->send();
   ```
5. Pastikan izin folder `simonev-app/storage/` (beserta subfolder `logs/`, `uploads/berkas/`, `uploads/penunjang/`, `framework/`, `backups/`) adalah **`755`** (writable oleh PHP).

#### Langkah 5: Buat File `.env` Produksi di `simonev-app/.env`
Salin `.env.example` menjadi `simonev-app/.env`, lalu isi sesuai data hosting:
```ini
APP_NAME="SIMONEV BPJS"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domainanda.id
APP_TIMEZONE=Asia/Makassar
AUTO_MIGRATE=false

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=u123456789_simonev
DB_USER=u123456789_simonev_usr
DB_PASS=PasswordDatabaseKuatAnda

# Isi kunci acak kuat sementara untuk membuka /setup pertama kali
SETUP_KEY=GantiDenganStringAcakMinimal32Karakter

# Kosongkan di shared hosting agar Backup Admin memakai eksportir PDO PHP murni
MYSQLDUMP_BIN=

# Opsional SMTP (set true bila ingin email PKP dikirim otomatis dari server)
MAIL_ENABLED=false
```

#### Langkah 6: Jalankan Migrasi & Buat Akun Admin Pertama
- **Jika paket Niagahoster memiliki SSH** *(paling rapi)*:
  ```bash
  cd ~/domains/domainanda.id/simonev-app
  php bin/console preflight
  php bin/console migrate
  php bin/console db:seed
  php bin/console make:admin
  ```
- **Jika paket Niagahoster TIDAK memiliki SSH**:
  1. Di komputer lokal, bangun database bersih berisi 23 tabel + `CoreSeeder` saja (tanpa `DemoSeeder`):
     ```bash
     composer fresh
     mysqldump -h 127.0.0.1 -u root -p --single-transaction simonev_bpjs > simonev_bpjs_core_clean.sql
     ```
  2. Di hPanel Niagahoster → buka **phpMyAdmin** pada database `u123456789_simonev` → tab **Import** → unggah `simonev_bpjs_core_clean.sql` → klik **Go**.
  3. Buka **`https://domainanda.id/setup`** di browser, masukkan `SETUP_KEY`, lalu buat akun **Admin pertama**.
  4. Segera edit `simonev-app/.env` dan **kosongkan `SETUP_KEY=`**!

#### Langkah 7: Aktifkan SSL (HTTPS) & Paksa Redirect HTTPS
1. Di hPanel → menu **Keamanan → SSL** → pasang **SSL Gratis (Let's Encrypt)** untuk domain Anda dan aktifkan **Paksa HTTPS**.
2. *(Opsional)* Tambahkan aturan redirect HTTPS di bagian atas `public_html/.htaccess` setelah `RewriteEngine On`:
   ```apache
   RewriteCond %{HTTPS} !=on
   RewriteCond %{HTTP:X-Forwarded-Proto} !https
   RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
   ```

---

## 5. Publish di VPS Linux (Ubuntu 22.04 / 24.04 LTS)

Panduan ini menggunakan **Ubuntu 22.04 / 24.04 LTS** dengan domain contoh `simonev.bpjs-cabang.id`. Anda dapat memilih **Nginx + PHP-FPM** (disarankan, hemat RAM) atau **Apache2**.

### Langkah 1: Update Server & Instalasi Paket
Login SSH ke VPS (`ssh root@IP_VPS` atau user `sudo`), lalu jalankan:
```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y git unzip curl software-properties-common \
    mariadb-server \
    php8.2-cli php8.2-fpm php8.2-mysql php8.2-mbstring \
    php8.2-xml php8.2-zip php8.2-gd php8.2-curl php8.2-intl
```
*(Pada Ubuntu 24.04, paket bawaan adalah `php8.3-*` — cukup ganti `8.2` menjadi `8.3` pada semua perintah di bawah.)*

Pasang **Composer** secara global:
```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
composer --version
```

### Langkah 2: Amankan MariaDB & Buat Database + User Khusus
```bash
sudo mysql_secure_installation
```
Lalu buat database dan user dengan hak terbatas (jangan memakai `root` untuk aplikasi):
```bash
sudo mysql <<'SQL'
CREATE DATABASE IF NOT EXISTS simonev_bpjs
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'simonev_user'@'127.0.0.1'
  IDENTIFIED BY 'GantiDenganPasswordSangatKuat!2026';

GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES
  ON simonev_bpjs.* TO 'simonev_user'@'127.0.0.1';

FLUSH PRIVILEGES;
SQL
```

### Langkah 3: Letakkan Aplikasi di `/var/www/simonev-bpjs`
```bash
sudo mkdir -p /var/www/simonev-bpjs
sudo chown -R $USER:www-data /var/www/simonev-bpjs

# Klon repositori (atau unggah via scp/rsync)
git clone <URL_REPO_ANDA> /var/www/simonev-bpjs
cd /var/www/simonev-bpjs

# Pasang dependensi produksi
composer install --no-dev --optimize-autoloader
```

### Langkah 4: Konfigurasi `.env` Produksi & Izin Direktori
```bash
cp .env.example .env
nano .env
```
Isi `.env` produksi:
```ini
APP_NAME="SIMONEV BPJS"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://simonev.bpjs-cabang.id
APP_TIMEZONE=Asia/Makassar
AUTO_MIGRATE=false

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=simonev_bpjs
DB_USER=simonev_user
DB_PASS=GantiDenganPasswordSangatKuat!2026

SETUP_KEY=
MYSQLDUMP_BIN=/usr/bin/mysqldump

MAIL_ENABLED=false
```

Atur kepemilikan dan izin aman:
```bash
sudo chown -R www-data:www-data /var/www/simonev-bpjs/storage
sudo chmod -R 775 /var/www/simonev-bpjs/storage
sudo chown root:www-data /var/www/simonev-bpjs/.env
sudo chmod 640 /var/www/simonev-bpjs/.env
```

### Langkah 5: Tuning PHP-FPM & Jalankan Migrasi + Buat Admin
Edit `/etc/php/8.2/fpm/php.ini` (sesuaikan versi PHP):
```ini
upload_max_filesize = 20M
post_max_size = 25M
memory_limit = 256M
max_execution_time = 120
expose_php = Off
```
Restart PHP-FPM lalu inisialisasi database & akun Admin pertama:
```bash
sudo systemctl restart php8.2-fpm

cd /var/www/simonev-bpjs
sudo -u www-data php bin/console preflight
sudo -u www-data php bin/console migrate
sudo -u www-data php bin/console db:seed
sudo -u www-data php bin/console make:admin
```

### Langkah 6: Konfigurasi Web Server (Pilih Nginx ATAU Apache2)

#### Opsi 6A — Nginx + PHP-FPM *(Direkomendasikan)*
```bash
sudo apt install -y nginx
sudo tee /etc/nginx/sites-available/simonev-bpjs <<'NGINX'
server {
    listen 80;
    server_name simonev.bpjs-cabang.id;

    root /var/www/simonev-bpjs/public;
    index index.php;

    client_max_body_size 20M;
    server_tokens off;

    # Blokir file tersembunyi (.env, .htaccess, .git) & file sensitif
    location ~ /\.(?!well-known) {
        deny all;
    }
    location ~* \.(env|sql|md|txt|csv|log|ini|lock|bak)$ {
        deny all;
    }

    # Aset statis di public/assets/
    location /assets/ {
        expires 30d;
        add_header Cache-Control "public, immutable";
        try_files $uri =404;
    }

    # Front Controller MVC
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }
}
NGINX

sudo ln -s /etc/nginx/sites-available/simonev-bpjs /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

#### Opsi 6B — Apache2 (Alternatif Nginx)
```bash
sudo apt install -y apache2 libapache2-mod-php8.2
sudo a2enmod rewrite headers ssl

sudo tee /etc/apache2/sites-available/simonev-bpjs.conf <<'APACHE'
<VirtualHost *:80>
    ServerName simonev.bpjs-cabang.id
    DocumentRoot /var/www/simonev-bpjs/public

    <Directory /var/www/simonev-bpjs/public>
        Options -Indexes -MultiViews
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/simonev-bpjs-error.log
    CustomLog ${APACHE_LOG_DIR}/simonev-bpjs-access.log combined
</VirtualHost>
APACHE

sudo a2ensite simonev-bpjs.conf
sudo a2dissite 000-default.conf
sudo apache2ctl configtest && sudo systemctl reload apache2
```

### Langkah 7: Pasang SSL Gratis (HTTPS via Let's Encrypt Certbot)
Pastikan DNS **A Record** domain `simonev.bpjs-cabang.id` sudah mengarah ke IP publik VPS, lalu jalankan:
```bash
# Jika memakai Nginx:
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d simonev.bpjs-cabang.id --redirect

# Jika memakai Apache2:
# sudo apt install -y certbot python3-certbot-apache
# sudo certbot --apache -d simonev.bpjs-cabang.id --redirect

# Uji pembaruan otomatis sertifikat SSL
sudo certbot renew --dry-run
```

### Langkah 8: Firewall UFW & Cron Backup Harian Otomatis
Aktifkan firewall agar hanya SSH, HTTP, dan HTTPS yang terbuka (port MySQL 3306 tetap tertutup dari internet):
```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'   # atau 'Apache Full' bila memakai Apache2
sudo ufw enable
sudo ufw status
```

Tambahkan cron backup harian (pukul 02:00 WITA) ke `/var/backups/simonev-bpjs` dengan retensi 14 hari:
```bash
sudo mkdir -p /var/backups/simonev-bpjs
sudo crontab -e
```
Tambahkan baris berikut:
```cron
0 2 * * * mysqldump --single-transaction simonev_bpjs | gzip > /var/backups/simonev-bpjs/db-$(date +\%F).sql.gz && tar -czf /var/backups/simonev-bpjs/uploads-$(date +\%F).tar.gz -C /var/www/simonev-bpjs/storage uploads && find /var/backups/simonev-bpjs -type f -mtime +14 -delete
```

---

## 6. Migrasi Data dari Aplikasi Lama & Prosedur Update Kode

### 6.1 Migrasi Data Lama *Side-by-Side* (Jika Sudah Ada Data Operasional Lama)
1. Impor dump database lama ke database sementara `simonev_bpjs_lama` di server.
2. Salin lampiran lama (`yanfaskes/uploads/berkas/` & `penunjang/`) ke `storage/uploads/berkas/` & `storage/uploads/penunjang/`.
3. Jalankan pratinjau (`--dry-run`), eksekusi ETL, lalu verifikasi paritas:
   ```bash
   php bin/console db:migrate-legacy --source=simonev_bpjs_lama --target=simonev_bpjs --year=2026 --month=12 --dry-run
   php bin/console db:migrate-legacy --source=simonev_bpjs_lama --target=simonev_bpjs --year=2026 --month=12
   php bin/console db:verify-legacy --source=simonev_bpjs_lama --target=simonev_bpjs
   ```
4. Pertahankan `simonev_bpjs_lama` dalam kondisi *read-only* selama 7–14 hari sebagai cadangan *fallback* (`RTO < 5 menit`, `RPO = 0`).

### 6.2 Prosedur Update Rilis Berikutnya di VPS
```bash
cd /var/www/simonev-bpjs
git pull origin master
composer install --no-dev --optimize-autoloader
sudo -u www-data php bin/console migrate
curl -s https://simonev.bpjs-cabang.id/health
```

---

## 7. Checklist Verifikasi Pasca-Publish

Jalankan daftar periksa ini setiap selesai deploy ke Niagahoster atau VPS:

- [ ] **HTTPS aktif**: `https://domainanda.id/login` terbuka dengan gembok SSL valid, dan akses `http://` otomatis dialihkan ke `https://`.
- [ ] **Health Check lulus**: `https://domainanda.id/health` mengembalikan JSON `{"ok":true,"app":"SIMONEV BPJS",...}`.
- [ ] **File sensitif terblokir**: Mengakses `https://domainanda.id/.env`, `/composer.json`, `/database.sql`, atau `/storage/logs/` mengembalikan **`403`** atau **`404`**.
- [ ] **`/setup` terkunci**: Mengakses `https://domainanda.id/setup` mengembalikan **`403 Forbidden`** dan `SETUP_KEY=` di `.env` sudah dikosongkan.
- [ ] **Mode produksi bersih**: `APP_ENV=production`, `APP_DEBUG=false`, `AUTO_MIGRATE=false` — membuka URL sembarang menampilkan halaman 404 rapi tanpa *stack trace*.
- [ ] **Login & RBAC**: Login Admin → Portal Admin → buat akun uji tiap divisi → pastikan akun non-admin ditolak (`403`) saat membuka divisi lain dan langsung terputus saat dinonaktifkan.
- [ ] **Upload & Unduh Berkas Yanfaskes**: Unggah PDF/JPG di Detail FKTP/Penunjang berhasil tersimpan di `storage/uploads/`, pratinjau terbuka dengan header `X-Content-Type-Options: nosniff`.
- [ ] **Ekspor Excel BAR & ZIP**: Unduh Excel BAR (`PhpSpreadsheet`) di Kepesertaan dan Paket ZIP di Yanfaskes berhasil tanpa error memori/ekstensi.
- [ ] **Backup Admin**: Uji unduh arsip ZIP di `/admin/backup` dengan konfirmasi ulang password admin.
- [ ] **Log bersih**: Cek `storage/logs/app-YYYY-MM-DD.log` tidak mengandung error izin tulis atau error koneksi database.

---

## 8. Troubleshooting Khusus Hosting & VPS

| Gejala / Error | Penyebab Umum | Solusi |
| :--- | :--- | :--- |
| **Error 500 Blank** saat baru di-publish di Niagahoster | Versi PHP masih < 8.1, ekstensi belum aktif, atau path `$appBasePath` di `public_html/index.php` salah. | Cek versi PHP >= 8.1 di hPanel, cek path folder `simonev-app`, dan baca error detail di `simonev-app/storage/logs/app-*.log` (jangan menyalakan `APP_DEBUG=true` lama-lama di produksi). |
| **Gagal Upload Berkas / `Permission denied` di `storage/`** | Folder `storage/` belum dimiliki user web server (`www-data` di VPS). | Jalankan `sudo chown -R www-data:www-data /var/www/simonev-bpjs/storage && sudo chmod -R 775 /var/www/simonev-bpjs/storage`. |
| **Upload file 10–15 MB ditolak dengan HTTP `413 Request Entity Too Large`** | Batas `client_max_body_size` Nginx masih default `1M` atau `upload_max_filesize` PHP masih `2M`. | Set `client_max_body_size 20M;` di Nginx + `upload_max_filesize = 20M` & `post_max_size = 25M` di `php.ini`, lalu reload Nginx & PHP-FPM. |
| **Semua rute selain `/` mengembalikan `404 Not Found`** | `mod_rewrite` belum aktif di Apache, `AllowOverride None`, atau blok `try_files` Nginx keliru. | Pastikan `AllowOverride All` & `a2enmod rewrite` (Apache) atau `try_files $uri $uri/ /index.php?$query_string;` (Nginx). |
| **Sesi login selalu terputus / CSRF `419` di HTTPS** | `APP_URL` di `.env` masih memakai `http://` atau proxy Cloudflare/Nginx tidak meneruskan header HTTPS. | Samakan `APP_URL=https://domainanda.id`, pastikan cookie sesi berjalan di domain yang sama, dan periksa izin direktori `session.save_path` PHP. |
| **Cetak Excel BAR atau Backup ZIP gagal** | Ekstensi `ext-zip`, `ext-xml`, atau `ext-gd` belum terpasang/aktif. | Pasang `php8.2-zip php8.2-xml php8.2-gd` (VPS) atau centang di Konfigurasi PHP hPanel (Niagahoster), lalu restart PHP-FPM. |
