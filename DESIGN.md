# Panduan Desain Antarmuka & Pengalaman Pengguna (`DESIGN.md`) — SIMONEV BPJS

| Atribut | Keterangan |
| --- | --- |
| **Nama Dokumen** | `DESIGN.md` |
| **Proyek** | **SIMONEV BPJS** (*Sistem Informasi Monitoring dan Evaluasi BPJS Kesehatan — Cabang Makassar*) |
| **Versi Dokumen** | 1.0 (Standar UI/UX Migrasi PHP MVC v1) |
| **Dokumen Acuan** | [`PRD.md`](PRD.md), [`ARCHITECTURE.md`](ARCHITECTURE.md), [`DATABASE-SCHEME.md`](DATABASE-SCHEME.md) |
| **Standar Kepatuhan** | **WCAG 2.1 Level AA**, Responsif Desktop–Mobile, Mode Cetak (`@media print`) |
| **Status** | Final — Acuan Tunggal Desain & Implementasi View/CSS |

---

## 1. Audit UI & UX Sistem Saat Ini (*As-Is*)

Audit dilakukan langsung terhadap berkas tampilan dan aset proyek saat ini: `login.php`, `portal.php`, `inc/ui.php`, `pengguna.php`, `akun.php`, `pengaturan.php`, `pkp/index.php`, seluruh halaman di `kepesertaan/` (`layout.php`, `assets/kepesertaan.css`, `dashboard_kepesertaan.php`, `master_badan_usaha.php`, `tambah_badan_usaha.php`, `rekap_pdtt.php`, `panduan.php`), seluruh halaman di `yanfaskes/` (`header.php`, `footer.php`, `tema.css`, `dashboard.php`, `rekap.php`, `index.php`, `detail.php`, `checklist.php`, `faskes_form.php`, `kelengkapan.php`, `berkas_lib.php`, `penunjang.php`, `import.php`, `export.php`), serta aset visual (`logo-bpjs-horizontal.webp`, `hero-bpjs.jpg`, `kepesertaan/assets/logo-bpjs.png`).

### 1.1 Ringkasan Inkonsistensi Visual & Teknis Antar-Modul

| Area / Modul | Kerangka CSS & Ikonografi Saat Ini | Kerangka Tata Letak | Aset & Ketergantungan CDN |
| --- | --- | --- | --- |
| **Inti & Admin** (`inc/ui.php`, `login.php`, `portal.php`, `pengguna.php`, `akun.php`, `pengaturan.php`) | Bootstrap `5.3.3` + Font Awesome `6.0.0` (di `ui.php`) / `6.4.0` (di `login.php`) + CSS inline `ad-*` di `inc/ui.php` & `pengaturan.php`. | Sidebar tetap (`266px`) + Topbar (`66px`) + dropdown profil di kanan atas. | CDN jsDelivr, cdnjs, Google Fonts. Memakai `logo-bpjs-horizontal.webp`, `hero-bpjs.jpg`, `logo-bpjs.png`. |
| **PKP — SiBlast** (`pkp/index.php`) | **Tailwind CSS Play CDN** + Font Awesome `6.4.0` + CSS inline `.table-input`. | **Tanpa sidebar**; hanya navbar horizontal atas + tampilan SPA JS satu halaman (`#landingPage`, `#workspacePage`, `#rekapBuPage`, `#rekapPnPage`, `#lunasPage`). | CDN Tailwind, CDN SheetJS `0.18.5`, CDN Font Awesome, Google Fonts. Duplikat aset gambar lokal di `pkp/`. |
| **Kepesertaan — PDTT** (`kepesertaan/layout.php`, `kepesertaan.css`) | Bootstrap `5.3.0` + Font Awesome `6.0.0` + stylesheet terpisah `kepesertaan.css` (`kp-*`). | Sidebar hijau gelap solid (`264px`) yang **bisa di-collapse** (`localStorage`) + Topbar (`64px`) + dropdown profil. | CDN Bootstrap `5.3.0`, SheetJS `0.20.0`, ExcelJS `4.3.0`, FileSaver `2.0.5`, Google Fonts. |
| **Yanfaskes** (`yanfaskes/header.php`, `tema.css`) | Bootstrap `5.3.3` + **SVG inline** (`rk_ikon()`, tanpa Font Awesome) + `tema.css` (`rk-*`). | Sidebar (`262px`) + Topbar (`66px`) dengan segmented control (`FKTP \| FKRTL \| Penunjang`) + dropdown Tahun; **profil & tombol Keluar ada di footer sidebar**, bukan di topbar. | CDN Bootstrap `5.3.3`, Chart.js, Google Fonts. |

### 1.2 Temuan Masalah UI & UX Terperinci

#### A. Masalah Navigasi & Orientasi Pengguna
1. **Pola Navigasi Terbelah**: Tiga area memakai sidebar dengan lebar, warna, dan perilaku berbeda (`266px` di Admin, `264px` bisa *collapse* di Kepesertaan, `262px` *sticky* di Yanfaskes), sedangkan PKP tidak memiliki sidebar sama sekali sehingga pengguna yang berpindah antar modul mengalami disorientasi.
2. **Posisi Profil & Tombol Keluar Tidak Konsisten**: Admin dan Kepesertaan menempatkan identitas pengguna + menu *Ganti Password* + *Keluar* di kanan topbar, sedangkan Yanfaskes menaruhnya di bagian bawah sidebar (`.rk-user`), dan PKP menaruh tombol *Pass* serta *Keluar* langsung di bar atas.
3. **Hilangnya Breadcrumb di PKP & Halaman Tertentu Yanfaskes**: `inc/ui.php` dan `kepesertaan/layout.php` memiliki breadcrumb jelas, sedangkan `pkp/index.php` tidak memiliki breadcrumb, dan `yanfaskes/header.php` hanya menampilkan teks statis `Yanfaskes / {Judul}` tanpa tautan kembali ke tingkat induk.
4. **Elemen Mati & Tautan Yatim**: `pkp/index.php` masih menyimpan markup `#authScreen` yang disembunyikan paksa (`style="display:none!important"`), sementara `portal.php` dan `inc/ui.php` masih memuat blok kondisional tautan `backup.php` yang berkasnya tidak ada (ditunda ke Fase 2 pada `PRD.md`).

#### B. Masalah Formulir, Validasi & Pencegahan Kesalahan
1. **Campur Aduk Dialog Konfirmasi & Peringatan (`alert()` / `confirm()` vs Modal)**:
   - `pengguna.php` dan `master_badan_usaha.php` sudah menggunakan modal konfirmasi Bootstrap yang rapi untuk aksi hapus.
   - Sebaliknya, `pkp/index.php` (reset data, reset template, reset rekap BU/PN, validasi input, error server), `pengaturan.php` (tombol *Kembalikan ke bawaan*), `yanfaskes/index.php` (hapus faskes), `yanfaskes/berkas_lib.php` (hapus berkas & validasi ukuran), dan `yanfaskes/penunjang.php` (hapus faskes & berkas) masih menggunakan `window.confirm()` dan `window.alert()` bawaan browser yang memblokir UI dan tidak konsisten secara visual.
2. **Modal `<iframe>` Berlipat di Yanfaskes**: Di `yanfaskes/index.php` dan `yanfaskes/penunjang.php`, tombol *Edit* membuka `detail.php?embed=1` / `checklist.php?embed=1` di dalam `<iframe style="height:78vh">` di modal Bootstrap, lalu memicu `location.reload()` penuh setelah 250 ms. Pada layar laptop kecil (`1366x768`) atau tablet, ini menimbulkan *double scrollbar* dan memutus alur fokus keyboard.
3. **Kontrol Periode Bulan/Tahun yang Menyesatkan di PKP**: Pada `pkp/index.php` (Rekap PPU BU & PPU PN), dropdown *Bulan* dan *Tahun* hanya mengubah teks judul tabel di DOM tanpa menyimpan atau memuat ulang data per periode (diperbaiki di skema target `DATABASE-SCHEME.md` melalui `pkp_rekap_bu` dan kolom periode `rekap_pn`).
4. **Ketidakseragaman Batas Upload & Penjelasan Input**: Batas unggahan di `yanfaskes/berkas_lib.php` adalah 15 MB, sedangkan di `yanfaskes/penunjang_lib.php` sebelumnya 10 MB; di `ARCHITECTURE.md` diseragamkan menjadi **15 MB**. Selain itu, sejumlah `<label>` di `yanfaskes/faskes_form.php`, `yanfaskes/detail.php`, dan `pkp/index.php` belum terhubung ke input dengan atribut `for="..."` dan `id="..."`.
5. **Inline Edit Tanpa Umpan Balik Simpan**: Di Rekap PPU BU/PN (`pkp/index.php`), perubahan angka langsung mengirim `apiCall()` saat `onchange`, tetapi tidak menampilkan indikator *"Menyimpan..."* atau *"Tersimpan"* per baris/toast (hanya memunculkan `alert()` jika gagal).

#### C. Masalah Tabel Data & Paginasi
1. **Paginasi Tidak Merata**: Hanya Yanfaskes (`index.php` dan `penunjang.php`) yang menerapkan paginasi 25 baris per halaman. PKP (`renderTable()`) dan Kepesertaan (`master_badan_usaha.php`, `rekap_pdtt.php`) merender seluruh baris langsung ke DOM sekaligus.
2. **Kolom Tersembunyi Diam-Diam di Yanfaskes**: `yanfaskes/tema.css` menyembunyikan kolom catatan (`.rk-opsi { display: none }`) pada lebar layar `< 1500px` tanpa petunjuk kepada pengguna bahwa informasi tersebut dipindahkan ke halaman *Detail*.
3. **Menu LUNAS PKP Hanya Membaca Modul Terakhir**: `renderLunasTable()` di `pkp/index.php` hanya menyaring array `dataStore` di memori klien, bukan data gabungan lintas 3 sub-modul (`siblast`, `autodebit`, `rehab`).

#### D. Masalah Responsivitas & Ketergantungan Jaringan
1. **Ketergantungan Penuh pada CDN**: Seluruh modul memuat Bootstrap, Font Awesome, Google Fonts, SheetJS, ExcelJS, dan Chart.js dari internet. Jika jaringan kantor BPJS mengalami gangguan atau mode intranet offline aktif, seluruh tata letak PKP (Tailwind Play CDN) dan grafik/ekspor gagal total.
2. **Filter & Pencarian Terpotong di Tablet/Mobile**: `.ad-search` (`min-width: 260px`) dan `.kp-search` (`min-width: 340px`) baru di-reset ke `100%` di `< 992px`, sedangkan pada rentang `992px–1100px` di laptop kecil berpotensi mendesak judul kartu.
3. **Tabel Sangat Lebar di Mobile**: Tabel Rekap PPU PN (13 kolom), BAR Kepesertaan (13 kolom dengan 2 baris header), dan Checklist FKRTL masih sulit dipindai pada layar `< 768px` karena belum ada pola pembungkus scroll standar yang disertai petunjuk atau sticky kolom identitas.

#### E. Masalah Aksesibilitas (Audit Terhadap WCAG 2.1 Level AA)
1. **Kegagalan Rasio Kontras Warna Nyata di Kode Lama**:
   - **Badge `PROSES` di `yanfaskes/kelengkapan.php`**: Menggunakan kelas Bootstrap `text-bg-warning` (`#FFC107`) dengan teks putih (`#FFFFFF`) -> rasio kontras hanya **1.63:1** (sangat tidak terbaca bagi pengguna berpenglihatan rendah, jauh di bawah syarat minimum **4.5:1**).
   - **Teks muted pada tabel kosong PKP (`text-slate-400` / `#94A3B8` di atas putih)**: Rasio kontras **2.56:1** (gagal WCAG AA).
   - **Teks muted Kepesertaan (`--kp-muted: #6B7A73` di atas `#F3F6F5`)**: Rasio kontras **4.15:1** (gagal batas 4.5:1 untuk teks kecil).
   - **Tombol primer `#008B45` dengan teks putih**: Rasio kontras **4.39:1** (sedikit di bawah 4.5:1 untuk teks ukuran normal 13.5–14px).
2. **Kartu Klik Bukan Elemen Interaktif Semantik**: Pada `pkp/index.php` (`#landingPage`), ketiga kartu sub-modul memakai `<div onclick="openModule(...)">` tanpa `tabindex`, tanpa `role`, dan tanpa dukungan tombol `Enter`/`Space`—pengguna keyboard tidak dapat memilih modul sama sekali.
3. **Aksesibilitas Formulir & Live Region**: Beberapa input belum memiliki pasangan `<label for="...">`, pesan error validasi tidak dikaitkan dengan `aria-describedby` atau `role="alert"`, serta hasil pencarian/filter langsung tidak diumumkan ke pembaca layar (`aria-live="polite"`).

---

## 2. Standar & Aturan UI/UX Wajib Versi MVC

Seluruh tampilan di `app/Views/` pada aplikasi PHP MVC baru wajib mematuhi aturan berikut tanpa pengecualian.

### 2.1 Prinsip Kegunaan (*Usability*)

| Prinsip | Aturan Wajib di SIMONEV BPJS v1 |
| --- | --- |
| **1. Kejelasan Hierarki Visual** | Setiap halaman maksimal memiliki **1 judul utama (`<h1>`)**, 1 aksi utama (*primary CTA*) yang menonjol di kanan header halaman (`Page Header`), dan pengelompokan konten jelas dalam kartu putih di atas latar kanvas `#F2F6F7`. |
| **2. Konsistensi Lintas Modul** | Admin, PKP, Kepesertaan, dan Yanfaskes wajib memakai **App Shell tunggal**, posisi tombol profil/logout sama (kanan topbar), tata letak breadcrumb seragam, ukuran tombol/input seragam, dan kamus status/warna yang sama. |
| **3. Pencegahan Kesalahan & Konfirmasi Destruktif** | **Dilarang menggunakan `alert()` atau `confirm()` bawaan browser.** Seluruh aksi destruktif atau berisiko tinggi (hapus pengguna, hapus BU, hapus baris BAR, hapus faskes, hapus berkas lampiran, reset data modul PKP, reset template pesan, kembalikan pengaturan bawaan) wajib memunculkan **Modal Konfirmasi Standar** yang menyebut nama objek terdampak secara spesifik. |
| **4. Umpan Balik Sistem yang Jelas** | - Aksi simpan/hapus/ubah status menampilkan **Toast / Flash Alert** dalam Bahasa Indonesia aktif (mis. *"Data perusahaan berhasil disimpan."*).<br>- Proses berat (VLOOKUP Excel, Import CSV, Upload Berkas, Cetak Excel/ZIP) wajib menonaktifkan tombol pemicu + menampilkan spinner + teks proses (*"Memproses VLOOKUP..."*).<br>- Inline edit (Rekap PPU BU/PN) wajib menampilkan status *"Menyimpan..."* -> *"Tersimpan"* atau pesan error inline tanpa mengganggu pengetikan. |
| **5. Keadaan Kosong (*Empty State*) Informatif** | Tabel atau grafik tanpa data wajib menampilkan ikon netral, penjelasan singkat penyebab kosong (belum ada data vs hasil filter/pencarian tidak cocok), dan tombol tindak lanjut (mis. *"+ Tambah Perusahaan"* atau *"Reset Filter"*). |

### 2.2 Standar Aksesibilitas Minimal **WCAG 2.1 Level AA**

1. **Kontras Warna Terjamin**:
   - Teks normal (`< 18px` reguler / `< 14px` bold) wajib memiliki rasio kontras **minimal `4.5:1`** terhadap latarnya.
   - Teks besar (`>= 18px` reguler atau `>= 14px` bold), ikon bermakna, dan batas komponen input wajib memiliki rasio kontras **minimal `3.0:1`**.
   - Warna tidak boleh menjadi satu-satunya penanda status: setiap badge status wajib memuat **teks label jelas** (mis. `Lengkap`, `Belum Lengkap`, `Sedang dalam Proses`, `Belum Dicek`, `Lunas`) dan ikon/titik indikator.
2. **Label & Struktur Formulir**:
   - Setiap `<input>`, `<select>`, dan `<textarea>` wajib terikat dengan `<label for="id_unik">` (termasuk input pencarian dengan kelas `.visually-hidden` bila label disembunyikan secara visual).
   - Field wajib ditandai `<span class="smv-req" aria-hidden="true">*</span>` disertai keterangan `"* Wajib diisi"` di header form dan atribut `required`.
   - Pesan error validasi per field diletakkan tepat di bawah input (`<div id="err-field" class="smv-field-error">`) dan dihubungkan dengan `aria-invalid="true"` serta `aria-describedby="err-field"`.
3. **Navigasi & Fokus Keyboard**:
   - Wajib tersedia tautan **Skip to content** (`<a href="#main-content" class="smv-skip-link">Lewati ke konten utama</a>`) yang muncul saat difokus dengan `Tab`.
   - Semua elemen interaktif wajib memakai tag semantik `<a href>` atau `<button type="button|submit">` (dilarang `<div onclick>`).
   - Indikator `:focus-visible` wajib terlihat jelas di seluruh kontrol (`outline: 3px solid rgba(11, 86, 152, 0.45); outline-offset: 2px`).
   - Saat modal dibuka, fokus keyboard otomatis berpindah ke modal (tombol batal/input pertama), tombol `Esc` menutup modal, dan fokus kembali ke tombol pemicu setelah modal ditutup.
   - Dukungan `prefers-reduced-motion: reduce` wajib menonaktifkan animasi berulang (seperti `heroFloat` dan `orbFloat` di login).
4. **Ramah Pembaca Layar (*Screen Reader*)**:
   - Ikon dekoratif (`<i>` / `<svg>`) wajib diberi `aria-hidden="true"`.
   - Tombol ikon saja (seperti Edit, Hapus, Reset Password, Toggle Sidebar) wajib memiliki `aria-label` deskriptif (mis. `aria-label="Hapus PT Makmur Jaya"`).
   - Notifikasi error memakai `role="alert"`; toast informasi dan pembaruan jumlah baris tabel memakai `aria-live="polite"`.
   - Header tabel (`<th>`) wajib menggunakan `scope="col"` (atau `scope="colgroup"` pada header bertingkat BAR & FKRTL).

### 2.3 Aturan Responsivitas & Mode Cetak

| Breakpoint | Rentang Layar | Perilaku Tata Letak Wajib |
| --- | --- | --- |
| **Desktop Lebar** | `>= 1200px` | Sidebar tampil tetap di kiri (`260px`, bisa *collapse* opsional menjadi ikon atau tersembunyi), konten maksimal `1440px`, grid kartu 3–4 kolom, form 2–3 kolom. |
| **Laptop Layar Kecil** | `992px – 1199px` (mis. `1024px` / `1366x768`) | Sidebar tetap tampil (`260px`), padding konten diperkecil (`20px`), grid statistik 2–3 kolom adaptif, toolbar filter diizinkan membungkus (*flex-wrap*) agar tidak memotong input pencarian. |
| **Tablet** | `768px – 991px` | Sidebar berubah menjadi **off-canvas drawer** yang dibuka lewat tombol hamburger di topbar dengan *backdrop overlay*; topbar merentang `left: 0`; kartu statistik maksimal 2 kolom; tabel lebar memakai wrapper gulir horizontal (`.smv-table-wrap`). |
| **Mobile** | `< 768px` | Drawer penuh (`280px` maks `85vw`), nama user di topbar disembunyikan (hanya avatar + dropdown), `Page Header` menumpuk vertikal, tombol aksi penuh/fleksibel, kartu 1 kolom, form 1 kolom, modal menempati hampir lebar penuh (`margin: 12px`, `max-height: 90dvh`). |
| **Mode Cetak (`@media print`)** | Kertas A4 Portrait/Landscape | Menyembunyikan sidebar, topbar, breadcrumb, filter, paginasi, dan tombol `.no-print`; latar dipaksa `#FFFFFF`, bayangan dihapus, tabel dan badge diberi border hitam tipis agar hasil cetak rekap/checklist Yanfaskes dan BAR terbaca tajam. |

---

## 3. Design System Terpadu (Berbasis Identitas Visual BPJS Kesehatan)

Identitas visual diambil langsung dari aset resmi proyek:
- **Logo Horizontal (`public/assets/img/logo-bpjs-horizontal.webp`)** & **Ikon Simbol (`public/assets/img/logo-bpjs.png`)**: memadukan biru navy korporat (*BPJS*) dan hijau zamrud (*Kesehatan*).
- **Ilustrasi Utama (`public/assets/img/hero-bpjs.jpg`)**: petugas dengan jas navy/biru serta grafik dashboard bernuansa hijau–biru–navy di atas latar putih bersih.

### 3.1 Token Warna (*Color Tokens*) & Verifikasi Kontras WCAG AA

> **Catatan Audit Warna**: Warna hijau merek BPJS asli `#008B45` dengan teks putih memiliki rasio `4.39:1` (sedikit di bawah 4.5:1 untuk teks kecil). Oleh karena itu, token tombol & teks interaktif utama ditetapkan ke **`#007A3D` (`5.45:1`)** dengan hover **`#006934` (`6.84:1`)**, sementara **`#008B45`** dipertahankan sebagai aksen garis merek (*brand stripe*), ikon besar, dan elemen grafis (`>= 3:1`).

#### A. Warna Merek & Divisi

| Token CSS | Nilai Hex | Peran Penggunaan | Pasangan Kontras & Rasio |
| --- | :---: | --- | --- |
| `--bpjs-green-brand` | `#008B45` | Garis identitas (*brand stripe*), ikon besar, border aktif | Elemen grafis di atas `#FFFFFF`: `4.39:1` (>= 3:1 UI) |
| `--color-primary` | `#007A3D` | Tombol utama (`.smv-btn-primary`), tautan aktif, indikator progres utama | Teks `#FFFFFF` di atas `#007A3D`: **`5.45:1`** (Lulus AA) |
| `--color-primary-hover` | `#006934` | State hover/active tombol utama, teks di atas latar lembut hijau | Teks `#FFFFFF` di atas `#006934`: **`6.84:1`** (Lulus AA) |
| `--color-primary-soft` | `#E6F6EE` | Latar chip ikon, alert/badge sukses, highlight baris aktif | Teks `#006934` di atas `#E6F6EE`: **`6.12:1`** (Lulus AA) |
| `--color-secondary` | `#0B5698` | Aksi sekunder/analitik (VLOOKUP, Ekspor/Template), fokus ring, ikon info | Teks `#FFFFFF` di atas `#0B5698`: **`7.50:1`** (Lulus AAA) |
| `--color-secondary-dark` | `#084275` | Hover aksi sekunder, teks badge/hint info | Teks `#084275` di atas `#EAF3FB`: **`9.14:1`** (Lulus AAA) |
| `--color-secondary-soft` | `#EAF3FB` | Latar hint info, header grup BPJS di tabel BAR, file chip lampiran | Teks `#084275` di atas `#EAF3FB`: **`9.14:1`** (Lulus AAA) |
| `--color-navy` | `#162552` | Heading utama, banner gradien institusional, garis atas BPJS | Teks `#FFFFFF` di atas `#162552`: **`14.78:1`** (Lulus AAA) |
| `--div-admin` | `#1D2B64` | Penanda divisi Admin (badge & aksen login saat memilih Admin) | Teks `#FFFFFF` di atas `#1D2B64`: **`13.28:1`** (Lulus AAA) |
| `--div-pkp` | `#007A3D` | Penanda divisi PKP (`SiBlast-WE`, `AutoDebit`, `REHAB`) | Teks `#FFFFFF` di atas `#007A3D`: **`5.45:1`** (Lulus AA) |
| `--div-kepesertaan` | `#0D7A5F` | Penanda divisi Kepesertaan (PDTT & Master BU) | Teks `#FFFFFF` di atas `#0D7A5F`: **`5.29:1`** (Lulus AA) |
| `--div-yanfaskes` | `#0B5698` | Penanda divisi Yanfaskes (FKTP, FKRTL, Penunjang) | Teks `#FFFFFF` di atas `#0B5698`: **`7.50:1`** (Lulus AAA) |

#### B. Warna Netral & Sidebar

| Token CSS | Nilai Hex | Peran Penggunaan | Rasio Kontras Terukur |
| --- | :---: | --- | --- |
| `--color-bg` | `#F2F6F7` | Latar belakang kanvas halaman utama | Teks `#182622` di atas `#F2F6F7`: **`14.41:1`** |
| `--color-surface` | `#FFFFFF` | Latar kartu, tabel, modal, topbar, input | Teks `#182622` di atas `#FFFFFF`: **`15.68:1`** |
| `--color-surface-alt` | `#F6FAF9` | Header tabel (`thead`), latar hover baris tabel, header kartu | Teks `#11233B` di atas `#F6FAF9`: **`15.00:1`+** |
| `--color-border` | `#DCE6E3` | Garis kartu, pembatas topbar/sidebar, pemisah sel tabel | — |
| `--color-input-border` | `#8FA39C` | Garis tepi input & select agar tetap jelas dilihat pengguna *low-vision* di atas `#FFFFFF` | Di atas `#FFFFFF`: **`2.55:1`**, meningkat menjadi **`4.94:1`** (`#007A3D`) / **`7.50:1`** (`#0B5698`) saat fokus |
| `--color-text-heading` | `#11233B` | Judul halaman (`h1`), judul kartu (`h2`), nilai angka KPI | Di atas `#FFFFFF`: **`15.82:1`** |
| `--color-text` | `#182622` | Teks isi paragraf, sel tabel, label utama | Di atas `#FFFFFF`: **`15.68:1`** |
| `--color-text-muted` | `#475852` | Subjudul, breadcrumb, keterangan bantuan, placeholder | Di atas `#FFFFFF`: **`7.54:1`** · Di atas `#F2F6F7`: **`6.93:1`** |
| `--sb-bg-top` / `--sb-bg-mid` / `--sb-bg-bot` | `#0B2340` -> `#083834` -> `#072D28` | Gradien latar sidebar terpadu | — |
| `--sb-text` | `#E2F0EE` | Teks menu sidebar & nama pengguna | Di atas `#0B2340`: **`13.50:1`** |
| `--sb-text-muted` | `#A5C7CF` | Label grup menu (`Administrasi`, `Modul Divisi`) & footer sidebar | Di atas `#0B2340`: **`8.78:1`** · Di atas `#083834`: **`7.18:1`** |

> **Catatan Border Input**: Untuk kontrol input dengan batas tipis, kontras batas `#8FA39C` dipadukan dengan perubahan ketebalan/warna jelas ke `--color-primary` (`#007A3D`) atau `--color-secondary` (`#0B5698`) pada `:hover` dan `:focus`.

#### C. Warna Status Semantik

| Status | Token Latar | Token Teks | Token Border | Pemakaian | Rasio Kontras Teks/Latar |
| --- | :---: | :---: | :---: | --- | :---: |
| **Sukses** (`--status-success`) | `#E6F6EE` | `#006934` | `#A7DFC1` | `LENGKAP`, `LUNAS`, `Terkirim`, `Aktif`, `Ada` | **`6.12:1`** (Lulus AA) |
| **Peringatan** (`--status-warning`) | `#FEF3C7` | `#92400E` | `#F5D06F` | `Sedang dalam Proses` (menggantikan kuning `#FFC107`), `Belum Lunas`, `Cek Manual` | **`6.37:1`** (Lulus AA) |
| **Bahaya** (`--status-danger`) | `#FDECEE` | `#A61E2B` | `#F3B7BE` | `TIDAK LENGKAP`, `Belum Lengkap`, `Tidak Ada`, `Gagal`, `Terkunci` | **`6.48:1`** (Lulus AA) |
| **Bahaya Solid** (tombol hapus) | `#C62F3B` | `#FFFFFF` | `#A61E2B` | Tombol konfirmasi hapus permanen | **`5.43:1`** (Lulus AA) |
| **Info** (`--status-info`) | `#EAF3FB` | `#084275` | `#BDD8F2` | Hint info, status `Anda`, badge `Admin`, lampiran | **`9.14:1`** (Lulus AAA) |
| **Netral / Belum** (`--status-neutral`) | `#E8EEF0` | `#334155` | `#CBD5E1` | `BELUM DICEK`, `Belum Dikirim`, `Nonaktif` | **`8.84:1`** (Lulus AAA) |

### 3.2 Skala Tipografi

- **Keluarga Huruf**:
  - **Display / Heading**: `'Plus Jakarta Sans', 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif`
  - **Body / UI / Tabel**: `'Inter', 'Segoe UI', system-ui, -apple-system, Roboto, Arial, sans-serif`
  - **Monospace (Kode / NIK / NOKA / VA)**: `'JetBrains Mono', 'Consolas', 'Courier New', monospace`
  - *(Font Google dimuat opsional/lokal via `@font-face` di `public/assets/vendor/fonts/` agar tampilan tetap identik meski intranet offline).*
- **Aturan Angka**: Seluruh sel nominal rupiah, persentase, jumlah peserta, dan kartu KPI wajib memakai `font-variant-numeric: tabular-nums` agar kolom angka sejajar vertikal.

| Level | Ukuran (`rem` / `px`) | Bobot | Line-Height | Penggunaan |
| --- | :---: | :---: | :---: | --- |
| `kpi-lg` | `1.75rem` (`28px`) | `800` | `1.15` | Angka utama kartu statistik KPI |
| `h1` (Page Title) | `1.375rem` (`22px`) | `800` | `1.25` | Judul utama halaman di `Page Header` & Banner Portal |
| `h2` (Card Title) | `0.9375rem` (`15px`) | `700` | `1.35` | Judul di header kartu (`.smv-card-head`) |
| `h3` (Section / Modal) | `1.0625rem` (`17px`) | `700` | `1.30` | Judul modal konfirmasi, judul kartu modul |
| `body` | `0.875rem` (`14px`) | `400`–`500` | `1.55` | Teks standar, isi form, kontrol UI |
| `table` | `0.8125rem` (`13px`) | `400`–`600` | `1.45` | Sel tabel data & sub-label kartu |
| `caption / badge` | `0.75rem` (`12px`) | `600`–`700` | `1.30` | Label form (`12.5px`), badge status, teks bantuan, breadcrumb |
| `overline` | `0.6875rem` (`11px`) | `700` | `1.20` | Header kolom tabel uppercase & label grup sidebar (`letter-spacing: 0.06em`) |

### 3.3 Skala Spasi, Radius & Bayangan

- **Skala Spasi (Basis `4px`)**:
  - `--space-1: 4px` (jarak ikon-teks rapat, chip file)
  - `--space-2: 8px` (jarak antar tombol aksi, gap badge)
  - `--space-3: 12px` (padding sel tabel vertikal, gap input grid)
  - `--space-4: 16px` (padding kartu ringkas/filter, jarak antar blok kecil)
  - `--space-5: 20px` (padding body kartu standar, gap antar kartu)
  - `--space-6: 24px` (padding konten mobile/tablet, jarak antar section)
  - `--space-7: 28px` (padding area konten utama desktop)
- **Skala Radius**:
  - `--radius-sm: 6px` (tombol kecil/pagination/file chip)
  - `--radius-md: 10px` (tombol standar, input, select, link sidebar)
  - `--radius-lg: 14px` (kartu utama, panel filter, banner)
  - `--radius-xl: 18px` (modal dialog, kartu login)
  - `--radius-pill: 999px` (badge status, pill filter)
- **Bayangan (*Elevation*)**:
  - `--shadow-sm: 0 1px 2px rgba(11, 35, 64, 0.05), 0 4px 14px rgba(11, 35, 64, 0.04)` (kartu diam)
  - `--shadow-md: 0 10px 26px rgba(11, 35, 64, 0.11)` (kartu interaktif saat hover, dropdown)
  - `--shadow-lg: 0 24px 56px rgba(8, 24, 42, 0.28)` (modal dialog & kartu login)

### 3.4 Standar Ikonografi
- **Satu Pustaka Tunggal**: Seluruh aplikasi menggunakan **Font Awesome 6 Free** yang disimpan **lokal** di `public/assets/vendor/fontawesome/` (menggantikan campuran FA 6.0, FA 6.4, dan fungsi `rk_ikon()` SVG manual di Yanfaskes).
- **Ukuran Standar**:
  - Ikon menu sidebar & tombol utama: `14px–16px` (`fa-fw` untuk lebar tetap di sidebar).
  - Ikon chip judul kartu: `14px` di dalam kotak `32x32px`.
  - Ikon kartu statistik KPI: `22px` di dalam kotak `52x52px`.
  - Ikon *empty state*: `32px–36px`.

### 3.5 Kerangka Tata Letak (*App Shell* & *Auth Shell*)

#### A. App Shell Terpadu (`app/Views/layouts/app.php`)
Digunakan oleh **Admin**, **PKP**, **Kepesertaan**, dan **Yanfaskes**:

```text
+-----------------------------------------------------------------------------------+
| [Brand Stripe 3px: #1E255E -> #0B5698 -> #008B45]                                 |
+-----------------------+-----------------------------------------------------------+
| SIDEBAR (260px)       | TOPBAR (64px, sticky)                                     |
| [Logo] SIMONEV BPJS   | [=] [Badge Divisi / Tahun Aktif*]        [Nama v] [Avatar]|
|        Cabang Mks     +-----------------------------------------------------------+
| --------------------- | AREA KONTEN (max-width: 1440px, padding: 28px)            |
| Menu sesuai divisi    |                                                           |
| (lihat tabel di bawah)|   [Breadcrumb: Beranda / Seksi / Halaman Aktif]           |
|                       |   [Page Header: Judul H1 + Subjudul]     [Tombol Aksi]    |
|                       |                                                           |
|                       |   [Flash Banner / Alert jika ada]                         |
|                       |   [Isi Halaman: Kartu KPI / Filter / Tabel / Form]        |
| --------------------- |                                                           |
| Footer: Versi & Divisi|                                                           |
+-----------------------+-----------------------------------------------------------+
```
*\*Pada modul Yanfaskes, Topbar juga menampilkan pemilih cepat Jenis (`FKTP | FKRTL | Penunjang`) dan dropdown global `Tahun` agar pengguna tidak perlu berpindah halaman untuk mengganti tahun.*

#### B. Struktur Menu Sidebar Dinamis Berdasarkan `divisi`
Menu disusun di `app/Views/partials/sidebar.php` dari konfigurasi peran pengguna yang sedang login:

| Divisi Login | Grup Menu Sidebar | Item Menu & Rute |
| --- | --- | --- |
| **`admin`** | **Administrasi**<br>**Modul Divisi**<br>**Akun Saya** | • Portal Admin (`/admin/portal`)<br>• Kelola Pengguna (`/admin/pengguna`)<br>• Pengaturan (`/admin/pengaturan`)<br>• PKP — SiBlast (`/pkp`)<br>• Kepesertaan — PDTT (`/kepesertaan`)<br>• Yanfaskes — Rekredensialing (`/yanfaskes`)<br>• Ganti Password (`/akun`) |
| **`pkp`** | **Layanan Blast**<br>**Rekapitulasi**<br>**Akun Saya** | • Beranda Modul (`/pkp`)<br>• SiBlast-WE (`/pkp?modul=siblast`)<br>• SiBlast-AutoDebit (`/pkp?modul=autodebit`)<br>• SiBlast-REHAB (`/pkp?modul=rehab`)<br>• Rekap PPU BU (`/pkp/rekap-bu`)<br>• Rekap PPU PN (`/pkp/rekap-pn`)<br>• Menu LUNAS (`/pkp/lunas`)<br>• Ganti Password (`/akun`) |
| **`kepesertaan`** | **Menu Utama**<br>**Data Badan Usaha**<br>**Lainnya**<br>**Akun Saya** | • Dashboard (`/kepesertaan`)<br>• Data Perusahaan (`/kepesertaan/badan-usaha`)<br>• Form Rekonsiliasi PDTT (`/kepesertaan/rekonsiliasi`)<br>• Dokumen & Panduan (`/kepesertaan/panduan`)<br>• Ganti Password (`/akun`) |
| **`yanfaskes`** | **Ringkasan**<br>**Data Faskes**<br>**Faskes Penunjang**<br>**Data & Berkas**<br>**Akun Saya** | • Dashboard (`/yanfaskes`)<br>• Rekapitulasi (`/yanfaskes/rekap`)<br>• Daftar FKTP (`/yanfaskes/daftar?jenis=FKTP`)<br>• Daftar FKRTL (`/yanfaskes/daftar?jenis=FKRTL`)<br>• Dashboard Penunjang (`/yanfaskes?tab=penunjang`)<br>• Rekap Penunjang (`/yanfaskes/rekap?tab=penunjang`)<br>• Apotek / Lab / Optik (`/yanfaskes/penunjang?jenis=...`)<br>• Import CSV (`/yanfaskes/import`)<br>• Pusat Export CSV/ZIP (`/yanfaskes/export?pilih=1`)<br>• Ganti Password (`/akun`) |

> **Catatan Akses Admin ke Modul Divisi**: Ketika `admin` membuka modul PKP/Kepesertaan/Yanfaskes, sidebar menampilkan menu modul tersebut **ditambah** grup pintasan `"Administrasi"` (`Kembali ke Portal Admin`, `Kelola Pengguna`) sehingga admin tidak pernah terjebak.

---

## 4. Katalog Komponen UI Standar & Spesifikasi Seluruh State

Setiap komponen wajib mendukung hingga **8 state standar** (sesuai konteks komponen): `default`, `hover`, `focus`, `active`, `disabled`, `loading`, `empty`, dan `error`.

### 4.1 Tombol (`.smv-btn`)

| Varian | Kelas CSS | Penggunaan |
| --- | --- | --- |
| **Primary** | `.smv-btn .smv-btn-primary` | Aksi simpan, tambah utama, kirim WA, proses utama (`#007A3D`, teks `#FFFFFF`). |
| **Secondary / Accent** | `.smv-btn .smv-btn-secondary` | Aksi proses analisis/ekspor/import (`#0B5698`, teks `#FFFFFF`). |
| **Outline** | `.smv-btn .smv-btn-outline` | Aksi sekunder penting seperti *Unduh Template*, *Salin Tahun* (`#FFFFFF`, border `#9CC7B1`, teks `#006934`). |
| **Ghost** | `.smv-btn .smv-btn-ghost` | Batal, Kembali, Reset Filter (`#FFFFFF`, border `#DCE6E3`, teks `#182622`). |
| **Danger** | `.smv-btn .smv-btn-danger` | Hapus permanen di dalam modal konfirmasi (`#C62F3B`, teks `#FFFFFF`). |
| **Icon Action** | `.smv-btn-icon .is-edit\|is-info\|is-danger` | Aksi baris tabel berukuran `34x34px` (wajib punya `aria-label` & `title`). |

**Matriks State Tombol**:
- `default`: Warna dasar sesuai varian, kursor `pointer`, tinggi minimum `38px` (`32px` untuk `.smv-btn-sm`).
- `hover`: Latar sedikit lebih gelap (`#006934` untuk primary, `#084275` untuk secondary, `#E6F6EE` untuk outline, `#F2F6F7` untuk ghost).
- `focus`: Ring `:focus-visible` `3px solid rgba(11, 86, 152, 0.45)` dengan `outline-offset: 2px`.
- `active`: `transform: translateY(1px)` ringan atau latar aktif lebih gelap.
- `disabled`: `opacity: 0.55; cursor: not-allowed; pointer-events: none` (tetap terbaca labelnya).
- `loading`: Atribut `disabled` + `aria-busy="true"` + ikon diganti spinner (`fa-spinner fa-spin`) + teks aksi berjalan (mis. `"Menyimpan..."`).
- `empty` / `error`: Tidak berlaku langsung sebagai state tombol; tombol *error retry* memakai varian outline/secondary.

### 4.2 Input, Select, Textarea & Validasi Formulir

- **Anatomi Field Standar**:
  1. `<label class="smv-label" for="id">Nama Field <span class="smv-req" aria-hidden="true">*</span></label>`
  2. Kontrol `.form-control` / `.form-select` (tinggi min `40px`, radius `10px`, border `#8FA39C`, teks `#182622`) atau `.input-group` (prefix `Rp`, suffix `%`, tombol toggle mata `aria-pressed`, tombol dadu generator password).
  3. Teks bantuan `.smv-help` (`12px`, `#475852`) atau pesan error `.smv-field-error` (`12px`, `#A61E2B`).

**Matriks State Input**:
- `default`: Latar `#FFFFFF`, border `1px solid #8FA39C`.
- `hover`: Border `#5C736B`.
- `focus`: Border `#007A3D` + ring `0 0 0 3px rgba(0, 122, 61, 0.18)`.
- `active` (filled): Teks `#182622`, angka rupiah rata kanan/kiri konsisten.
- `disabled` / `readonly`: Latar `#EEF2F1`, border `#DCE6E3`, teks `#475852`, kursor `not-allowed`.
- `loading`: Untuk select/field yang menunggu AJAX, tampilkan spinner kecil di sebelah label + `disabled`.
- `empty`: Placeholder informatif contoh pengisian (`"Cth: PT Makmur Jaya"`), tidak menggantikan `<label>`.
- `error`: Kelas `.is-invalid` (border `#C62F3B`, ring merah tipis saat fokus `rgba(198, 47, 59, 0.18)`, `aria-invalid="true"`, dan pesan korektif spesifik di bawah input—mis. *"NIB harus 13 digit angka (saat ini 11 digit)."*).

### 4.3 Tabel Data Terpadu (`.smv-table`)

- **Komponen Pelengkap Wajib**:
  1. **Toolbar Atas**: Pencarian (`.smv-search`, lebar penuh di mobile, `min-width: 260px` di desktop) + Filter dropdown (`Tahun`, `Divisi`, `Kab/Kota`, `Status Kelengkapan`, `Status Berkas`).
  2. **Wrapper Gulir**: `.smv-table-wrap` (`overflow-x: auto`) dengan `thead` lengket (`position: sticky; top: 0; z-index: 2`) pada tabel panjang.
  3. **Paginasi Bawah**: Ringkasan `"Menampilkan 1–25 dari 142 data"` + kontrol halaman (maksimal 25 baris/halaman untuk Daftar FKTP, FKRTL, Penunjang, Master BU, dan Peserta PKP).
  4. **Aksi Baris**: Maksimal 3 tombol di kolom paling kanan (`Edit`/`Detail`, `Buka`/`Reset`, `Hapus`).

**Matriks State Tabel**:
- `default`: Header `#F6FAF9` teks `#11233B`, baris selang-seling halus `#FFFFFF` / `#FAFDFC`, garis bawah `#E8EFEC`.
- `hover`: Latar baris `#F1F8F4`.
- `focus`: Tombol/tautan aksi di dalam sel menampilkan ring `:focus-visible`.
- `active`: Baris yang baru saja disimpan/dipilih mendapat sorotan lembut `#E6F6EE` selama 2 detik; baris sub-unit terbuka (`aria-expanded="true"`).
- `disabled`: Baris milik akun sendiri pada tombol Nonaktifkan/Hapus diberi atribut `disabled` + tooltip penjelasan.
- `loading`: Saat memuat ulang data (PKP/VLOOKUP), tampilkan overlay lembut atau 5 baris *skeleton placeholder* beranimasi halus (mematuhi `prefers-reduced-motion`).
- `empty`: 2 varian wajib:
  - *Belum ada data sama sekali*: Ikon folder + ajakan tindakan pertama (*"Belum ada data perusahaan. Tambahkan perusahaan pertama atau unduh template."* + tombol CTA).
  - *Filter/pencarian tidak cocok*: Ikon kaca pembesar + pesan *"Tidak ada data yang cocok dengan filter saat ini."* + tombol *"Reset Filter"*.
- `error`: Baris pesan penuh dengan latar `#FDECEE`, ikon peringatan, pesan gagal memuat dari server, dan tombol *"Coba Muat Ulang"*.

### 4.4 Modal Konfirmasi Destruktif & Modal Form

1. **Modal Konfirmasi Destruktif Global (`#smvConfirmModal`)**:
   - Dipanggil melalui helper JS `SMV.confirm({ title, message, confirmText, variant, onConfirm })` atau atribut `data-confirm="..."` pada form `POST`.
   - Berisi: ikon lingkaran `#FDECEE` (`#A61E2B`), judul tanya spesifik (mis. `"Hapus data perusahaan?"`), paragraf dampak menyebut nama item (`<strong>PT Makmur Jaya</strong>`) & konsekuensi (*"Tindakan ini tidak dapat dibatalkan."*), tombol **Batal** (`.smv-btn-ghost`) dan tombol aksi (**"Ya, Hapus"** `.smv-btn-danger` atau **"Ya, Reset"**).
2. **Modal Form / Detail**:
   - Menggantikan penggunaan `<iframe>` untuk detail cepat atau memakai halaman penuh yang bersih untuk formulir panjang seperti Checklist FKRTL (114 butir) & Detail FKTP (104 kolom) agar tidak ada *double scrollbar*. Jika popup ringkas dipakai (mis. Tambah Penunjang / Tambah Peserta PKP / Lihat Bulan BAR), modal dibatasi `max-height: 90dvh` dengan `modal-dialog-scrollable`.

**Matriks State Modal**: `default` (tertutup `hidden`), `open` (fokus pindah ke dalam modal, backdrop `rgba(8,24,42,0.55)`), `loading` (saat submit, tombol simpan menampilkan spinner & tombol batal dinonaktifkan sementara agar tidak dobel submit), `error` (banner alert merah di bagian atas `modal-body` tanpa menutup modal sehingga isian user tidak hilang).

### 4.5 Notifikasi / Toast & Flash Banner

- **Flash Banner** (untuk hasil redirect `POST` seperti simpan pengguna, pengaturan, import CSV, simpan BAR): diletakkan tepat di bawah `Page Header`, mendukung tombol tutup (`aria-label="Tutup"`).
- **Toast Mengambang** (`SMV.toast(type, message)` di kanan atas / kanan bawah): untuk aksi AJAX cepat tanpa reload halaman (toggle lunas PKP, simpan inline Rekap BU/PN, upload/hapus berkas lampiran Yanfaskes).
  - *Sukses*: hilang otomatis setelah `4000 ms` (`role="status"`, `aria-live="polite"`).
  - *Error*: **tidak** hilang otomatis (`role="alert"`, pengguna harus menutupnya atau menindaklanjuti).

### 4.6 Badge Status Kelengkapan & Status Domain

Seluruh status lintas modul menggunakan komponen `.smv-badge` (bentuk kapsul `border-radius: 999px`, titik indikator `6px` + teks jelas):

| Domain | Nilai Status | Kelas CSS | Latar / Teks |
| --- | --- | --- | --- |
| **Kelengkapan Yanfaskes** (`kl_status`) | `Lengkap` (`100%`) | `.smv-badge-success` | `#E6F6EE` / `#006934` |
| | `Sedang dalam Proses` (`1–99%` terisi) | `.smv-badge-warning` | `#FEF3C7` / `#92400E` |
| | `Belum Lengkap` (terisi semua, ada `TIDAK`) | `.smv-badge-danger` | `#FDECEE` / `#A61E2B` |
| | `Belum Dicek` (`0%`) | `.smv-badge-neutral` | `#E8EEF0` / `#334155` |
| **Status Berkas Manual** | `LENGKAP` | `.smv-badge-success` | `#E6F6EE` / `#006934` |
| | `TIDAK LENGKAP` | `.smv-badge-danger` | `#FDECEE` / `#A61E2B` |
| | `BELUM` (`BELUM DICEK`) | `.smv-badge-neutral` | `#E8EEF0` / `#334155` |
| **PKP SiBlast** | `Terkirim` / `Lunas` | `.smv-badge-success` | `#E6F6EE` / `#006934` |
| | `Belum Lunas` | `.smv-badge-warning` | `#FEF3C7` / `#92400E` |
| | `Belum Dikirim` | `.smv-badge-neutral` | `#E8EEF0` / `#334155` |
| **Pengguna & Role** | `Aktif` | `.smv-badge-success` | `#E6F6EE` / `#006934` |
| | `Nonaktif` | `.smv-badge-neutral` | `#E8EEF0` / `#334155` |
| | `Terkunci` | `.smv-badge-danger` | `#FDECEE` / `#A61E2B` |
| | `Anda` / `Admin` | `.smv-badge-info` | `#EAF3FB` / `#084275` |

Pada tabel daftar Yanfaskes, sel **Kelengkapan Data** menggabungkan `.smv-badge` + angka persentase (`tabular-nums`) + progress bar horizontal `6px` berwarna sama.

### 4.7 Komponen Unggah Berkas (Lampiran Yanfaskes & Dropzone Excel)

Selaras dengan `ARCHITECTURE.md` (`config/upload.php`), batas ukuran unggahan lampiran Yanfaskes diseragamkan menjadi **maksimal 15 MB** per berkas dengan whitelist tipe **`PDF, JPG, JPEG, PNG, WEBP, DOC, DOCX, XLS, XLSX`** (validasi ekstensi + MIME `finfo_file()` di server).

```text
+-------------------------------------------------------------------+
| [Ikon PDF] SIP_Dokter_2026.pdf (1,4 MB)  [Lihat] [Unduh] [x Hapus]|
| [Ikon IMG] Foto_Ruang_IGD.jpg  (820 KB)  [Lihat] [Unduh] [x Hapus]|
+-------------------------------------------------------------------+
| [+ Upload Berkas]   Maks 15 MB · PDF, Gambar, Word, Excel         |
+-------------------------------------------------------------------+
```

**Seluruh State Komponen Unggah Berkas**:
- `default`: Daftar file chip yang sudah tersimpan + tombol **Upload Berkas** (`.smv-btn-outline .smv-btn-sm`) + teks keterangan batas `15 MB` & tipe file.
- `hover` (pada dropzone Excel/CSV): Border putus-putus berubah dari `#94ACA3` menjadi `#007A3D` dan latar berubah ke `#E6F6EE`.
- `focus`: Ring fokus terlihat pada chip tautan pratinjau, tombol hapus, dan tombol upload.
- `active` / `preview`: Untuk berkas `PDF`, `JPG`, `JPEG`, `PNG`, `WEBP`, klik nama berkas / tombol **Lihat** membuka pratinjau inline aman (`/yanfaskes/berkas/{id}?view=1`) di tab/modal pratinjau; untuk `DOC/DOCX/XLS/XLSX` langsung mengunduh aman dengan header `X-Content-Type-Options: nosniff`.
- `disabled`: Saat proses upload berjalan, tombol upload dan hapus dikunci sementara (`disabled`).
- `loading`: Tombol berubah menjadi `[spinner] Mengunggah (45%)...` atau status unggah aktif.
- `empty`: Daftar chip tersembunyi rapi, hanya menampilkan tombol `+ Upload Berkas` dan keterangan `"Belum ada lampiran (maks. 15 MB)"`.
- `error`: Jika ukuran > 15 MB, ekstensi ditolak, atau MIME palsu terdeteksi server, tampilkan pesan error inline merah di bawah kotak unggah (bukan `alert()`), mis. *"Gagal unggah: isi file tidak sesuai dengan ekstensi .pdf yang dipilih."*

### 4.8 Kartu Ringkasan (*Summary / KPI Cards* & *Module Cards*)

1. **KPI Stat Card (`.smv-stat-card`)**:
   - Struktur: Ikon kotak `52x52px` (`.is-green`, `.is-blue`, `.is-amber`, `.is-red`) + Label kategori (`12.5px`) + Angka utama (`28px`, `800`, `tabular-nums`) + Sub-keterangan/perbandingan.
   - State: `default` (statis, tanpa hover lift), `loading` (skeleton angka), `empty` (`0` disertai keterangan `"Belum ada data pada tahun ini"`).
2. **Module Entry Card (`.smv-mod-card` — di Portal Admin & Beranda PKP)**:
   - Wajib berupa elemen `<a href="...">` (bukan `<div>`), memiliki garis aksen atas `4px` sesuai warna divisi/sub-modul, ikon, judul `16.5px`, deskripsi maks 2 baris, dan footer penunjuk aksi (`"Buka Modul ->"`).
   - State: `default`, `hover` (`translateY(-2px)` + `--shadow-md`), `focus` (`:focus-visible` 3px), `active`.

---

## 5. Wireframe & Alur Pengguna (*User Flow*) Seluruh Layar Inti

### 5.1 Peta Alur Pengguna Tingkat Atas

```mermaid
flowchart LR
    A["Buka Aplikasi /"] --> B{"Tabel users kosong?"}
    B -- "Ya" --> C["/setup (Preflight + Buat Admin Pertama)"]
    C --> D["/login"]
    B -- "Tidak" --> E{"Sudah Login & Aktif?"}
    E -- "Tidak" --> D["/login (Pilih Divisi)"]
    D -- "Salah 5x" --> D1["Terkunci 10 Menit"]
    D -- "Berhasil" --> F{"Role User?"}
    E -- "Ya" --> F
    F -- "admin (pilih Admin)" --> G["/admin/portal"]
    G --> G1["/admin/pengguna"]
    G --> G2["/admin/pengaturan"]
    G --> P["/pkp"]
    G --> K["/kepesertaan"]
    G --> Y["/yanfaskes"]
    F -- "pkp" --> P["/pkp (SiBlast Workspace)"]
    F -- "kepesertaan" --> K["/kepesertaan (Dashboard PDTT)"]
    F -- "yanfaskes" --> Y["/yanfaskes (Dashboard Yanfaskes)"]
    P & K & Y & G --> AK["/akun (Ganti Password)"]
    P & K & Y & G --> LO["POST /logout + CSRF -> /login"]
```

---

### 5.2 Layar Setup Awal (`/setup`) & Login (`/login`)

**Alur Pengguna**:
1. Saat database belum siap/kosong, pengguna diarahkan ke `/setup` (hanya aktif jika `users = 0` dan `SETUP_KEY` valid). Pengguna melihat hasil *Preflight Check* (PHP >= 8.1, ekstensi, koneksi DB), dapat menjalankan migrasi awal, lalu mengisi form Admin pertama -> otomatis redirect ke `/login`.
2. Di `/login`, pengguna mengisi Username, Password (dengan toggle lihat/sembunyikan), dan memilih Level Akses (`PKP`, `Kepesertaan`, `Yanfaskes`, `Admin`). Warna aksen tombol & lencana aktif menyesuaikan pilihan divisi secara langsung.
3. Pesan kesalahan spesifik ditampilkan di banner alert tepat di atas form:
   - Salah 5x: *"Terlalu banyak percobaan gagal. Akun terkunci sementara, coba lagi dalam 10 menit."*
   - Sesi dinonaktifkan admin (`?reason=inactive`, mitigasi `SEC-02`): *"Sesi Anda berakhir karena akun dinonaktifkan atau berubah. Hubungi administrator."*
   - Divisi tidak cocok: *"Akun ini tidak terdaftar pada divisi {Nama Divisi}."*

**Wireframe `/login` (Desktop `>= 900px`; di `< 900px` bertumpuk 1 kolom)**:
```text
+-----------------------------------------------------------------------------+
| [Brand Stripe: Navy -> Biru -> Hijau BPJS]                                  |
+-------------------------------------+---------------------------------------+
|  [Logo BPJS Kesehatan]    [SIMONEV] |  [Badge: SIGN IN]    (*) PKP          |
|                                     |                                       |
|                                     |  SIMONEV BPJS Kesehatan               |
|      [Ilustrasi hero-bpjs.jpg]      |  Masuk dengan akun & pilih level      |
|      (dua staf BPJS & monitor)      |  +----------------------------------+ |
|                                     |  | (!) Pesan error / kunci 10 menit | |
|                                     |  +----------------------------------+ |
|  +-------------------------------+  |  Username                             |
|  | SIMONEV BPJS Kesehatan        |  |  [ user icon | username...          ] |
|  | PKP · Kepesertaan · Yanfaskes |  |  Password                             |
|  +-------------------------------+  |  [ lock icon | password...    | eye ] |
|                                     |  Level Akses                          |
|                                     |  [ layer icon| PKP                v ] |
|                                     |  [        Masuk ke Aplikasi         ] |
|                                     |  ------------------------------------ |
|                                     |  Lupa password? Hubungi admin.        |
+-------------------------------------+---------------------------------------+
```

---

### 5.3 Portal Admin (`/admin/portal`), Kelola Pengguna (`/admin/pengguna`), Pengaturan (`/admin/pengaturan`) & Akun (`/akun`)

**Alur Pengguna**:
- **Portal Admin**: Admin melihat ringkasan 3 kartu akun (Total, Aktif, Nonaktif), 3 kartu informasi statistik akun per divisi (tanpa tautan masuk ke `/pkp`, `/kepesertaan`, `/yanfaskes`), tabel 6 login terakhir, serta panel Akses Cepat administrasi sistem (`/admin/pengguna`, `/admin/pengaturan`, `/admin/backup`, `/akun`).
- **Kelola Pengguna**: Admin menambah akun baru (field *ID Petugas* dan *Unit Kerja* muncul dinamis hanya jika divisi = `kepesertaan`; tersedia tombol generator password acak 12 karakter), menyaring tabel berdasarkan divisi/pencarian, serta membuka modal *Edit*, modal *Reset Password* (sekaligus membuka kunci akun), tombol *Toggle Aktif/Nonaktif*, atau modal *Hapus Akun* (diblokir untuk akun sendiri).
- **Pengaturan**: Admin mengubah UMK, batas atas upah, tarif iuran (%), dan teks judul/kota/pejabat BAR di kolom kiri, sementara kolom kanan (*sticky* di desktop) menampilkan **Pratinjau Dampak Iuran** (untuk upah `3,5 jt`, `7 jt`, `15 jt`) dan **Pratinjau Header & Tanda Tangan Excel BAR** secara real-time. Tombol *Kembalikan ke Bawaan* memunculkan modal konfirmasi standar.

**Wireframe `/admin/portal`**:
```text
+-----------------------------------------------------------------------------+
| [Banner Gradien BPJS] Selamat datang, Admin!           [+ Kelola Pengguna]  |
+-----------------------------------------------------------------------------+
| [ Total Pengguna: 14 ]  [ Akun Aktif: 12 ]  [ Akun Nonaktif: 2 ]            |
+-----------------------------------------------------------------------------+
| Modul Divisi                                                                |
| [==PKP (#007A3D)==]      [==Kepesertaan (#0D7A5F)==]  [==Yanfaskes (#0B5698)==]
| | SiBlast Penagihan |    | Rekonsiliasi PDTT       |  | Rekredensialing   | |
| | 4 akun aktif  ->  |    | 4 akun aktif        ->  |  | 3 akun aktif  ->  | |
+-----------------------------------------------------------------------------+
| Login Terakhir (6 terbaru)             | Akses Cepat                        |
| [Avatar] Nama (@user) | Divisi | Waktu | [>] Tambah akun pegawai            |
| ...                                    | [>] Pengaturan iuran & BAR         |
|                                        | [>] Ganti password saya            |
|                                        | [i] Info kunci akun 5x / 10 menit  |
+-----------------------------------------------------------------------------+
```

**Wireframe `/admin/pengaturan`**:
```text
+-----------------------------------------------------------------------------+
| Breadcrumb: Beranda / Administrasi / Pengaturan                             |
| Pengaturan                                                                  |
+--------------------------------------+--------------------------------------+
| [KARTU 1] Aturan Perhitungan Iuran   | [STICKY] Pratinjau Dampak (Live)     |
| Batas bawah (UMK) [Rp | 4.148.179  ] | Upah Sebenarnya | Dipakai | Iuran    |
| Batas atas upah   [Rp | 12.000.000 ] | Rp 3.500.000   | UMK     | Rp ...   |
| Tarif iuran       [ 5          | % ] | Rp 7.000.000   | Rp 7 jt | Rp ...   |
| [i] Berlaku untuk VLOOKUP berikutnya | Rp 15.000.000  | Maks    | Rp ...   |
|                                      +--------------------------------------+
| [KARTU 2] Isi BAR Excel              | [STICKY] Pratinjau Judul Excel BAR   |
| Judul 1..3, Kota, Pejabat, Jabatan1-2| [Teks Judul 1-3 + PT Mitra Sejahtera]|
| [Simpan Pengaturan] [Bawaan (Modal)] | [Blok Tanda Tangan Pihak Pertama]    |
+--------------------------------------+--------------------------------------+
```

---

### 5.4 Modul PKP — SiBlast (`/pkp`)

**Alur Pengguna**:
1. Di **Beranda PKP**, petugas memilih salah satu dari 3 kartu modul (`SiBlast-WE`, `SiBlast-AutoDebit`, `SiBlast-REHAB`) via `<a href>` yang dapat diakses keyboard, atau membuka **Rekap PPU BU**, **Rekap PPU PN**, dan **Menu LUNAS** dari sidebar.
2. Di **Workspace Modul**, petugas memilih nama petugas pengirim (Telekolekting), mengunggah Excel `.xlsx/.xls` atau menambah peserta manual via modal, menyunting template pesan bila perlu, memfilter/mencari peserta (paginasi 25 baris), mengirim **WA** (`wa.me`) atau **Email** (`mailto:`), serta menandai status **Lunas / Belum Lunas** (memperbarui 3 kartu metrik piutang & toast konfirmasi).
3. **Menu LUNAS** (`/pkp/lunas`) mengambil data dari API server lintas 3 modul (`siblast`, `autodebit`, `rehab`) dengan filter dropdown modul + total akumulasi rupiah lunas.
4. **Rekap PPU BU** (`/pkp/rekap-bu`) & **Rekap PPU PN** (`/pkp/rekap-pn`) memuat dan menyimpan data berdasarkan pasangan `(Tahun, Bulan)` ke database (`pkp_rekap_bu` dan `rekap_pn`), dengan indikator tersimpan otomatis per input.

**Wireframe Workspace PKP (`/pkp?modul=siblast`)**:
```text
+-----------------------------------------------------------------------------+
| Breadcrumb: Beranda / PKP / SiBlast-WE (Alihsegment)                        |
| Modul SiBlast-WE            [Petugas Pengirim: Wahri - Kabag PKP        v ] |
+-----------------------------------------------------------------------------+
| [Dropzone Upload .xlsx/.xls] | [+ Tambah BU/Peserta] [Unduh Template]       |
|                              | [Template Pesan v] [Export .xlsx] [Reset]    |
| (Panel lipat Editor Template Pesan + placeholder + tombol Reset/Simpan)     |
+-----------------------------------------------------------------------------+
| [ Total Piutang: Rp ... ] [ Sisa Belum Lunas: Rp ... ] [ Lunas: Rp ... ]    |
+-----------------------------------------------------------------------------+
| [Cari Nama / BU / VA / No HP...]   [Status Pesan v] [Status Bayar v]        |
+-----------------------------------------------------------------------------+
| No | Badan Usaha/Peserta | Noka/VA | Kontak | Tagihan | Pesan | Kirim | Bayar|
|  1 | Budi Santoso / PT A | 000..   | 0812.. | Rp 150rb| Blm   |[WA][@]| [Lns]|
+-----------------------------------------------------------------------------+
| Menampilkan 1–25 dari 120 peserta                       [<] [1] [2] [3] [>] |
+-----------------------------------------------------------------------------+
```

---

### 5.5 Modul Kepesertaan — PDTT (`/kepesertaan`)

**Alur Pengguna**:
1. **Dashboard** (`/kepesertaan`): Memilih filter Tahun -> melihat KPI Total BU (REKON) & Akumulasi Selisih, tabel perbandingan lintas tahun, pintasan ke Master BU & Rekonsiliasi, serta kartu **Identitas Petugas Kepesertaan** (`id_petugas`, `unit_kerja`).
2. **Master Badan Usaha** (`/kepesertaan/badan-usaha`): Mencari nama/NIB/NPWP/sub unit (paginasi 25 baris), membuka baris *expandable* Sub Unit, menambah/mengubah BU + hingga 50 Sub Unit (dari dropdown BU terdaftar atau manual), atau menghapus BU lewat modal konfirmasi.
3. **Form Rekonsiliasi PDTT** (`/kepesertaan/rekonsiliasi`): Memilih Tahun -> mengunggah File Master BPJS & File Data BU -> klik **VLOOKUP** (menampilkan spinner loading + progress) -> meninjau Ringkasan per Bulan & tab **Cocok** / **Gagal** -> mengunduh `Laporan_Detail_Pekerja.xlsx` -> hasil otomatis tersimpan ke tabel **BAR** per bulan -> klik **Lihat Bulan** (modal rincian 12 bulan + tombol hapus baris bulan) atau **Cetak ke Excel** (`.xlsx` multi-sheet via `PdttExcelService` di server).

**Wireframe Rekonsiliasi PDTT (`/kepesertaan/rekonsiliasi`)**:
```text
+-----------------------------------------------------------------------------+
| Breadcrumb: Beranda / Data Badan Usaha / Form Rekonsiliasi (PDTT)           |
| Rekonsiliasi PDTT Badan Usaha     [Panduan] [Tahun BAR: 2026 v] [Cetak .xlsx]|
+-----------------------------------------------------------------------------+
| [1. File Master BPJS]         | [2. File Data Badan Usaha]   | Tahun [2026v]|
| Dropzone + Unduh Template     | Dropzone + Unduh Template    | [> VLOOKUP ] |
| --------------------------------------------------------------------------- |
| Hasil: [v 42 Cocok] [! 3 Gagal]              [Unduh Detail Orang per Orang] |
+-----------------------------------------------------------------------------+
| Detail Hasil VLOOKUP (Ringkasan Bulan -> Tab [Cocok (42)] [Gagal (3)])      |
| No | Bulan | NIK | Nama | Upah Dilaporkan | Sebenarnya | Validasi | Selisih |
+-----------------------------------------------------------------------------+
| Berita Acara Rekonsiliasi (BAR)                            Tahun: [2026 v]  |
| No | Badan Usaha | -- Data BPJS -- | -- Data BU -- | -- Hasil Rekon -- |Aksi|
|  1 | PT Mitra S. | Pkj | Tag | Dib | Pkj | Tag| Dib| Pkj| Tag| Kor| L/K|[Eye]|
+-----------------------------------------------------------------------------+
```

---

### 5.6 Modul Yanfaskes — Rekredensialing (`/yanfaskes`)

**Alur Pengguna**:
1. **Topbar Kontekstual**: Seluruh halaman Yanfaskes menampilkan pemilih jenis (`FKTP | FKRTL | Penunjang`) dan pemilih **Tahun** global (`2020–2100`).
2. **Dashboard & Rekap**: Menampilkan filter Kab/Kota (+ jenis Penunjang), 4–5 kartu KPI, progress bar bertumpuk 4 status kelengkapan, grafik Chart.js (dengan pesan fallback rapi bila aset/data kosong), daftar faskes prioritas tindak lanjut, dan top butir kekurangan.
3. **Daftar FKTP / FKRTL / Penunjang** (`/yanfaskes/daftar`, `/yanfaskes/penunjang`): Toolbar pencarian + filter multi-kriteria, tombol **Salin dari Tahun Lain** (modal), tombol **+ Tambah**, tabel berpaginasi 25 baris dengan badge kelengkapan + progress bar, serta aksi *Detail/Checklist* dan *Hapus* (modal konfirmasi standar).
4. **Detail FKTP** (5 accordion: Dokumen, USG, Alat, Obat, Komitmen) & **Checklist FKRTL** (Bagian A wajib + checkbox aktivasi B–E, tabel 114 butir) & **Detail Penunjang** (Apotek 9 butir, Lab 6 butir, Optik 9 butir): Setiap butir dokumen menyematkan **Komponen Unggah Berkas Standar** (maks 15 MB, chip file + pratinjau inline + hapus via modal).
5. **Import CSV & Pusat Export**: Panduan ringkas 4 langkah sebelum upload CSV + laporan hasil impor (baru/update/dikoreksi/maks 50 nilai tak dikenali); Pusat Export menampilkan kartu per kategori (`FKTP`, `FKRTL`, `Apotek`, `Lab`, `Optik`, `Penunjang Gabungan`, dan `Paket Lengkap .zip`).

**Wireframe Daftar & Checklist Yanfaskes**:
```text
+-----------------------------------------------------------------------------+
| TOPBAR: [=] [FKTP | FKRTL | Penunjang]  [Tahun: 2026 v]    [Nama v] [Avatar]|
+-----------------------------------------------------------------------------+
| Breadcrumb: Beranda / Data Faskes / Daftar FKRTL (2026)                     |
| Daftar FKRTL & Checklist       [Salin Tahun] [+ Tambah FKRTL] [Unduh CSV]   |
+-----------------------------------------------------------------------------+
| Filter: [Cari nama/kode] [Kab/Kota v] [Tipe v] [Kelengkapan v] [Berkas v]   |
+-----------------------------------------------------------------------------+
| Rumah Sakit | Kab/Kota | Skor | Berkas | Kelengkapan Data | A..E | Tdk| Aksi|
| RS Contoh   | Makassar | 88,5 | [Lkp]  | [Proses 75% ===] | 42/45|  3 | [Buka][x]
+-----------------------------------------------------------------------------+
| Menampilkan 1–25 dari 48 FKRTL                          [<] [1] [2] [>]     |
+-----------------------------------------------------------------------------+
```

---

## 6. Panduan Implementasi Frontend & Template View (Ramah Programmer Awam)

Bagian ini disusun agar mahasiswa atau programmer pemula dapat langsung menyusun kode View, CSS, dan JS di arsitektur MVC tanpa perlu memasang Node.js, Vite, Webpack, atau alat *build* rumit.

### 6.1 Struktur Berkas Frontend (Selaras `ARCHITECTURE.md`)

```text
simonev-bpjs/
├── public/assets/
│   ├── css/
│   │   └── app.css                  # Satu file CSS utama berisi Design Tokens + komponen .smv-*
│   ├── js/
│   │   ├── app.js                   # Utilitas global: sidebar, toast, modal konfirmasi, fetchJson + CSRF
│   │   ├── pkp.js                   # Logika UI PKP (DOM API textContent aman anti-XSS)
│   │   ├── kepesertaan.js           # Logika VLOOKUP, tabel hasil & filter sub-unit
│   │   └── yanfaskes.js             # Upload async 15 MB, checklist, grafik dashboard
│   ├── img/
│   │   ├── logo-bpjs-horizontal.webp
│   │   ├── logo-bpjs.png
│   │   └── hero-bpjs.jpg
│   ├── templates/                   # Template_Master_BPJS.xlsx, Template_Data_BU.xlsx
│   └── vendor/                      # Aset lokal (Bootstrap 5.3.3, Font Awesome 6, Chart.js, SheetJS untuk VLOOKUP/impor browser)
└── app/Views/
    ├── layouts/
    │   ├── app.php                  # Kerangka utama (Sidebar + Topbar + Breadcrumb + Flash + Modal Global)
    │   ├── auth.php                 # Kerangka halaman Login & Setup (tanpa sidebar)
    │   └── embed.php                # Opsional bila ada halaman cetak/ringkas terisolasi
    ├── partials/
    │   ├── sidebar.php              # Menu navigasi dinamis berdasarkan divisi user
    │   ├── topbar.php               # Toggle sidebar, switcher Yanfaskes/Tahun, dropdown user + Logout POST
    │   ├── flash.php                # Render $_SESSION['flash_ok'] / ['flash_err'] sebagai alert
    │   ├── confirm_modal.php        # Satu modal konfirmasi global (#smvConfirmModal) untuk semua modul
    │   └── pagination.php           # Komponen paginasi 25 baris/halaman yang dapat dipakai ulang
    ├── auth/                        # login.php, setup.php
    ├── admin/                       # portal.php, pengguna.php, pengaturan.php, akun.php
    ├── pkp/                         # index.php (beranda 3 modul), workspace.php, rekap_bu.php, rekap_pn.php, lunas.php
    ├── kepesertaan/                 # dashboard.php, master_bu.php, form_bu.php, rekap_pdtt.php, panduan.php (ekspor BAR .xlsx ditangani server via PhpSpreadsheet)
    ├── yanfaskes/                   # dashboard.php, rekap.php, daftar.php, detail_fktp.php, checklist_fkrtl.php, form_faskes.php, penunjang.php (daftar & detail penuh), import.php, export.php
    └── errors/                      # 403.php, 404.php, 500.php
```

### 6.2 Aturan Penamaan Kelas CSS & Prinsip Anti-Bentrok
1. **Prefix Tunggal `.smv-*`**: Seluruh kelas komponen khusus SIMONEV memakai awalan `smv-` (singkatan **S**i**M**one**V**), menggantikan prefix lama yang terpecah (`.ad-*`, `.kp-*`, `.rk-*`).
2. **Gunakan Bootstrap 5.3.3 Lokal untuk Grid & Utilitas**: Layout grid (`row`, `col-md-6`, `g-3`), utilitas jarak (`mb-3`, `d-flex`, `gap-2`), dan komponen dasar (`modal`, `dropdown`, `accordion`) memakai Bootstrap 5.3.3 dari `public/assets/vendor/bootstrap/`.
3. **Variabel CSS (`:root`) untuk Semua Warna**: Jangan menulis kode warna hex mentah berulang-ulang di banyak baris CSS atau inline `style="..."` pada HTML. Selalu pakai variabel seperti `var(--color-primary)` atau `var(--status-danger-bg)`.
4. **Dilarang Inline CSS Panjang di View**: Semua styling dipusatkan di `public/assets/css/app.css` agar perubahan warna atau ukuran berlaku serentak di semua modul.

### 6.3 Contoh Praktis Template & Script untuk Programmer Pemula

#### A. Contoh View Menggunakan Layout Bersama (`app/Views/kepesertaan/master_bu.php`)

```php
<?php
// Variabel tersedia dari View::render(): $e (escape HTML), $url, $asset, $csrfField
$pageTitle = 'Master Data Badan Usaha';
$pageSubtitle = 'Daftar perusahaan yang menjadi peserta dan objek rekonsiliasi.';
$breadcrumbs = ['Data Badan Usaha' => null, 'Master Data' => null];
$pageActions = '<a href="' . $e($url('/kepesertaan/badan-usaha/tambah')) . '" class="smv-btn smv-btn-primary">'
    . '<i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Perusahaan</a>';
?>

<div class="smv-card">
    <div class="smv-card-head">
        <h2><span class="smv-chip"><i class="fa-solid fa-database" aria-hidden="true"></i></span> Daftar Perusahaan</h2>
        <div class="smv-search">
            <label for="cariBu" class="visually-hidden">Cari perusahaan</label>
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input id="cariBu" type="search" class="form-control form-control-sm" placeholder="Cari nama, NIB, atau NPWP...">
        </div>
    </div>
    <div class="smv-table-wrap">
        <table class="smv-table">
            <thead>
                <tr>
                    <th scope="col" class="smv-col-num">No</th>
                    <th scope="col">Nama Perusahaan</th>
                    <th scope="col" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="3">
                        <div class="smv-empty">
                            <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                            <p class="mb-2">Belum ada data perusahaan terdaftar.</p>
                            <a href="<?= $e($url('/kepesertaan/badan-usaha/tambah')) ?>" class="smv-btn smv-btn-primary smv-btn-sm">Tambah Perusahaan Pertama</a>
                        </div>
                    </td>
                </tr>
            <?php else: foreach ($rows as $i => $row): ?>
                <tr>
                    <td class="smv-col-num"><?= $i + 1 ?></td>
                    <td><strong><?= $e($row['nama_badan_usaha']) ?></strong></td>
                    <td class="text-end text-nowrap">
                        <form method="post" action="<?= $e($url('/kepesertaan/badan-usaha/' . (int)$row['id_bu'])) ?>" class="d-inline"
                              data-confirm-title="Hapus data perusahaan?"
                              data-confirm-message="Anda akan menghapus <?= $e($row['nama_badan_usaha']) ?> beserta seluruh sub unitnya.">
                            <?= $csrfField() ?>
                            <input type="hidden" name="_method" value="DELETE">
                            <button type="submit" class="smv-btn-icon is-danger" aria-label="Hapus <?= $e($row['nama_badan_usaha']) ?>">
                                <i class="fa-solid fa-trash" aria-hidden="true"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
```

#### B. Aturan Anti-XSS di JavaScript (`public/assets/js/pkp.js` & `app.js`)
Sesuai temuan `SEC-01` di `PRD.md` dan `ARCHITECTURE.md`, **dilarang** menyusun baris tabel JS dengan interpolasi string mentah ke `innerHTML`. Gunakan DOM API `document.createElement` + `textContent`:

```javascript
// BENAR (Aman dari XSS):
function buatBarisPeserta(item, indeks) {
    const tr = document.createElement('tr');

    const tdNo = document.createElement('td');
    tdNo.className = 'text-center';
    tdNo.textContent = String(indeks + 1);

    const tdNama = document.createElement('td');
    const namaEl = document.createElement('div');
    namaEl.className = 'fw-semibold';
    namaEl.textContent = item.namaPeserta; // textContent otomatis escape HTML!
    tdNama.appendChild(namaEl);

    tr.append(tdNo, tdNama);
    return tr;
}
```

#### C. Helper Global `SMV` di `public/assets/js/app.js`
Setiap modul cukup memanggil tiga fungsi standar dari `app.js`:
1. `SMV.toast('success' | 'danger' | 'info', 'Pesan singkat')` — menggantikan `alert()`.
2. `SMV.confirm({ title, message, confirmLabel, variant, onConfirm })` — otomatis diikat juga pada setiap `<form data-confirm-message="...">`.
3. `SMV.fetchJson(url, payload)` — otomatis mengirim header `X-CSRF-Token` dari `<meta name="csrf-token" content="...">` dan menangani status `401`/`403`/`419` secara seragam (jika `401`, langsung alihkan ke `/login?reason=inactive`).

### 6.4 Checklist Kepatuhan UI/UX Sebelum Implementasi Selesai

- [ ] Seluruh view menggunakan `layouts/app.php` atau `layouts/auth.php` (tidak ada HTML `<head>` berulang di halaman bisnis).
- [ ] Seluruh data dinamis di PHP memakai `$e(...)` dan di JS memakai `textContent`.
- [ ] Nol pemakaian `alert()` atau `confirm()` bawaan browser di seluruh skrip `.js`.
- [ ] Semua gambar dan vendor CSS/JS dimuat dari `public/assets/` lokal (berjalan offline di XAMPP/Laragon).
- [ ] Seluruh input memiliki `<label for="...">`, indikator fokus keyboard terlihat jelas, dan rasio kontras warna mengikuti token Bagian 3.1 (`>= 4.5:1`).
- [ ] Tabel berdata besar memakai paginasi (25 baris) + `.smv-table-wrap` + empty state yang memberi arahan tindakan.
- [ ] Tampilan diuji pada lebar layar `1440px`, `1024px`, `768px`, `375px`, serta Pratinjau Cetak (`Ctrl+P`).
