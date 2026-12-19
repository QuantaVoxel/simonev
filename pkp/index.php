<?php require_once dirname(__DIR__) . '/inc/bootstrap.php'; require_divisi('pkp'); csrf_token(); ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SiBlast PKP - Sistem Pesan dan Penagihan</title>
  <link rel="icon" type="image/png" href="<?= e(app_url('kepesertaan/assets/logo-bpjs.png')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <!-- Tailwind CSS CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <!-- SheetJS CDN -->
  <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
  <!-- Font Awesome Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            bpjs: {
              green: '#008b45',
              darkgreen: '#006934',
              lightgreen: '#e6f6ee',
              accent: '#00a859',
              blue: '#0b5698',
              softblue: '#eaf3fb',
              navy: '#162552'
            }
          }
        }
      }
    }
  </script>
  <style>
    body { font-family: 'Inter', 'Segoe UI', system-ui, sans-serif; background: #f2f6f7; color: #182622; -webkit-font-smoothing: antialiased; }
    h1, h2, h3, h4, .font-display { font-family: 'Plus Jakarta Sans', 'Inter', sans-serif; }
    .bpjs-stripe { height: 3px; background: linear-gradient(90deg, #1e255e 0%, #0b5698 48%, #009b4c 100%); }
    .tabular-nums { font-variant-numeric: tabular-nums; }
    input[type=number]::-webkit-inner-spin-button, 
    input[type=number]::-webkit-outer-spin-button { 
      -webkit-appearance: none; 
      margin: 0; 
    }
    input[type=number] {
      -moz-appearance: textfield;
    }
    .table-input {
      width: 100%;
      text-align: center;
      background: #f8fbfa;
      border: 1px solid #e0e8e6;
      border-radius: 8px;
      padding: 4px 6px;
      font-weight: 600;
      transition: all 0.18s;
    }
    .table-input:hover, .table-input:focus {
      background: #ffffff;
      border-color: #008b45;
      outline: none;
      box-shadow: 0 0 0 3px rgba(0,139,69,0.15);
    }
  </style>
</head>
<body class="bg-[#f2f6f7] text-[#182622] min-h-screen flex flex-col">

  <!-- AUTH SCREEN -->
  <div id="authScreen" style="display:none!important" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900 bg-opacity-80 backdrop-blur-sm">
    <div class="bg-white rounded-2xl shadow-2xl p-8 max-w-md w-full mx-4 border border-slate-100 text-center">
      <div class="mb-6">
        <div class="flex items-center justify-center gap-3 mb-4">
          <img src="LOGO-BPJS-Kesehatan.jpg" 
               onerror="this.onerror=null; this.src='https://upload.wikimedia.org/wikipedia/commons/thumb/e/e5/Logo_BPJS_Kesehatan.svg/1200px-Logo_BPJS_Kesehatan.svg.png';" 
               alt="Logo BPJS Kesehatan" 
               class="h-16 w-auto object-contain mx-auto">
        </div>
        <h2 class="text-2xl font-bold text-slate-800">SiBlast PKP</h2>
        <p class="text-xs text-slate-500 mt-1">Sistem informasi pengingat iuran peserta</p>
      </div>
      <form id="loginForm" onsubmit="handleLogin(event)" class="space-y-4 text-left">
        <div>
          <label class="block text-xs font-semibold text-slate-600 uppercase tracking-wider mb-1">Nama Pengguna</label>
          <input type="text" id="usernameInput" autocomplete="username" required class="w-full px-4 py-3 border border-slate-300 rounded-xl outline-none text-slate-700 mb-3" placeholder="Masukkan nama pengguna...">
          <label class="block text-xs font-semibold text-slate-600 uppercase tracking-wider mb-1">Kata Sandi</label>
          <div class="relative">
            <input type="password" id="passwordInput" required class="w-full px-4 py-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none text-slate-700 transition" placeholder="Masukkan kata sandi..." autocomplete="current-password">
            <button type="button" onclick="togglePasswordVisibility('passwordInput', 'passwordEyeIcon')" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
              <i id="passwordEyeIcon" class="fa-regular fa-eye"></i>
            </button>
          </div>
        </div>
        <div id="loginError" class="hidden text-xs text-red-500 text-center font-medium bg-red-50 py-2 rounded-lg border border-red-200">
          Nama pengguna atau kata sandi salah.
        </div>
        <button type="submit" class="w-full bg-bpjs-green hover:bg-bpjs-darkgreen text-white font-semibold py-3 rounded-xl transition shadow-md shadow-bpjs-green/20">
          Masuk ke WA-Blast
        </button>
      </form>
    </div>
  </div>

  <!-- MODAL GANTI PASSWORD -->
  <div id="changePasswordModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-[#08182a]/60 backdrop-blur-sm">
    <div class="bg-white rounded-2xl shadow-2xl p-6 max-w-sm w-full mx-4 border border-[#e0e8e6]">
      <div class="flex items-center justify-between mb-4">
        <h3 class="text-base font-extrabold text-[#11233b]"><i class="fa-solid fa-key text-bpjs-green mr-2"></i>Ubah Kata Sandi</h3>
        <button onclick="closePasswordModal()" class="text-[#60706a] hover:text-[#11233b]"><i class="fa-solid fa-xmark text-lg"></i></button>
      </div>
      <form onsubmit="handlePasswordChange(event)" class="space-y-3">
        <div>
          <label class="block text-[11px] font-semibold text-[#334740] uppercase tracking-wider mb-1">Password Lama</label>
          <input type="password" id="oldPass" required class="w-full px-3 py-2.5 border border-[#d1ded8] rounded-xl text-xs focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none" placeholder="Masukkan password lama...">
        </div>
        <div>
          <label class="block text-[11px] font-semibold text-[#334740] uppercase tracking-wider mb-1">Password Baru</label>
          <input type="password" id="newPass" required class="w-full px-3 py-2.5 border border-[#d1ded8] rounded-xl text-xs focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none" placeholder="Masukkan password baru...">
        </div>
        <button type="submit" class="w-full bg-bpjs-green hover:bg-bpjs-darkgreen text-white font-semibold py-2.5 rounded-xl transition text-xs shadow-sm mt-2">
          Simpan Password Baru
        </button>
      </form>
    </div>
  </div>

  <!-- MODAL TAMBAH BADAN USAHA / PESERTA -->
  <div id="addParticipantModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-[#08182a]/60 backdrop-blur-sm p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full border border-[#e0e8e6] overflow-hidden">
      <div class="bpjs-stripe"></div>
      <div class="p-6">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-[#e0e8e6]">
          <div class="flex items-center gap-2.5">
            <span class="w-9 h-9 rounded-xl bg-[#eaf3fb] text-[#0b5698] grid place-items-center"><i class="fa-solid fa-user-plus"></i></span>
            <div>
              <h3 class="text-base font-extrabold text-[#11233b]">Tambah Badan Usaha / Peserta</h3>
              <p class="text-[11px] text-[#60706a]">Input manual data peserta ke modul aktif</p>
            </div>
          </div>
          <button type="button" onclick="closeAddParticipantModal()" class="text-[#60706a] hover:text-[#11233b] w-8 h-8 rounded-lg hover:bg-[#f2f6f7] grid place-items-center"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form id="addParticipantForm" onsubmit="handleAddParticipant(event)" class="space-y-3.5">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] font-semibold text-[#334740] uppercase tracking-wider mb-1">Nama Badan Usaha</label>
              <input type="text" id="addNamaBU" maxlength="190" class="w-full px-3 py-2 border border-[#d1ded8] rounded-xl text-xs focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none" placeholder="Cth: PT Sejahtera Abadi">
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-[#334740] uppercase tracking-wider mb-1">Nama Peserta <span class="text-[#c62f3b]">*</span></label>
              <input type="text" id="addNamaPeserta" required maxlength="190" class="w-full px-3 py-2 border border-[#d1ded8] rounded-xl text-xs focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none" placeholder="Cth: Budi Santoso">
            </div>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] font-semibold text-[#334740] uppercase tracking-wider mb-1">Nomor Kartu (NOKA)</label>
              <input type="text" id="addNoka" maxlength="50" class="w-full px-3 py-2 border border-[#d1ded8] rounded-xl text-xs font-mono focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none" placeholder="Cth: 0001234567891">
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-[#334740] uppercase tracking-wider mb-1">Kode Virtual Account</label>
              <input type="text" id="addKodeVA" maxlength="80" class="w-full px-3 py-2 border border-[#d1ded8] rounded-xl text-xs font-mono focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none" placeholder="Cth: 8888800012345678">
            </div>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] font-semibold text-[#334740] uppercase tracking-wider mb-1">Nomor WhatsApp</label>
              <input type="text" id="addNohp" maxlength="40" class="w-full px-3 py-2 border border-[#d1ded8] rounded-xl text-xs focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none" placeholder="Cth: 081234567890">
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-[#334740] uppercase tracking-wider mb-1">Email</label>
              <input type="email" id="addEmail" maxlength="190" class="w-full px-3 py-2 border border-[#d1ded8] rounded-xl text-xs focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none" placeholder="Cth: peserta@email.com">
            </div>
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-[#334740] uppercase tracking-wider mb-1">Nilai Tagihan (Rp)</label>
            <input type="number" id="addNilaiTagihan" min="0" step="1" class="w-full px-3 py-2 border border-[#d1ded8] rounded-xl text-xs font-bold focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none" placeholder="0">
          </div>
          <div class="flex items-center justify-end gap-2 pt-3 border-t border-[#e0e8e6]">
            <button type="button" onclick="closeAddParticipantModal()" class="px-4 py-2 bg-white hover:bg-[#f2f6f7] text-[#182622] text-xs font-semibold rounded-xl border border-[#d1ded8] transition">Batal</button>
            <button type="submit" id="btnSaveParticipant" class="px-4 py-2 bg-bpjs-green hover:bg-bpjs-darkgreen text-white text-xs font-semibold rounded-xl transition shadow-sm flex items-center gap-1.5">
              <i class="fa-solid fa-save"></i> Simpan Data
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- MAIN APP CONTAINER -->
  <div id="appContainer" class="hidden flex-1 flex flex-col">
    <!-- NAVBAR -->
    <header class="bg-white/95 backdrop-blur-md border-b border-[#e0e8e6] shadow-[0_1px_3px_rgba(11,35,64,0.05)] sticky top-0 z-30">
      <div class="bpjs-stripe"></div>
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center space-x-3 cursor-pointer group" onclick="showPage('landingPage')">
          <div class="bg-white rounded-xl px-2.5 py-1.5 border border-[#e0e8e6] shadow-sm">
            <img src="logo-bpjs-horizontal.webp" 
                 onerror="this.onerror=null; this.src='LOGO-BPJS-Kesehatan.jpg';" 
                 alt="Logo BPJS" 
                 class="h-7 w-auto object-contain">
          </div>
          <div class="border-l border-[#e0e8e6] pl-3">
            <h1 class="text-base font-extrabold text-[#11233b] tracking-tight group-hover:text-bpjs-green transition-colors">SiPinter-PKP</h1>
            <p class="text-[11px] text-[#60706a] font-medium">Divisi Perencanaan, Keuangan, dan Pemeriksaan</p>
          </div>
        </div>
        
        <!-- NAV BUTTONS -->
        <div class="flex items-center gap-1.5 flex-wrap">
          <button id="navBtnHome" onclick="showPage('landingPage')" class="hidden text-xs bg-[#f2f6f7] hover:bg-[#e5eeef] text-[#182622] px-3 py-2 rounded-xl transition font-semibold flex items-center gap-1.5 border border-[#d6e2df]">
            <i class="fa-solid fa-house text-bpjs-green"></i> Utama
          </button>
          <button onclick="showPage('rekapBuPage')" class="text-xs bg-[#eaf3fb] hover:bg-[#dcebfa] text-[#0b5698] px-3.5 py-2 rounded-xl transition border border-[#c8dff3] font-bold flex items-center gap-1.5">
            <i class="fa-solid fa-table-columns"></i> Rekap PPU BU
          </button>
          <button onclick="showPage('rekapPnPage')" class="text-xs bg-[#edf2fb] hover:bg-[#dfe8f8] text-[#162552] px-3.5 py-2 rounded-xl transition border border-[#cfd9ee] font-bold flex items-center gap-1.5">
            <i class="fa-solid fa-chart-pie"></i> Rekap PPU PN
          </button>
          <button onclick="showPage('lunasPage')" class="text-xs bg-[#e6f6ee] hover:bg-[#d4efe1] text-[#006934] px-3.5 py-2 rounded-xl transition border border-[#bde3cf] font-bold flex items-center gap-1.5">
            <i class="fa-solid fa-circle-check"></i> Menu LUNAS
          </button>
          <span class="hidden sm:inline-block h-5 w-px bg-[#e0e8e6] mx-1"></span>
          <button onclick="openPasswordModal()" class="text-xs bg-white hover:bg-[#f2f6f7] text-[#334740] px-3 py-2 rounded-xl transition border border-[#d6e2df] font-semibold">
            <i class="fa-solid fa-key text-[#60706a] mr-1"></i> Pass
          </button>
          <?php if (is_admin()): ?><a href="<?= e(app_url('portal.php')) ?>" class="text-xs bg-white hover:bg-[#f2f6f7] text-[#0b5698] px-3 py-2 rounded-xl transition border border-[#d6e2df] font-semibold">Portal</a><?php endif; ?>
          <button onclick="handleLogout()" class="text-xs bg-[#fdecee] hover:bg-[#fbdde1] text-[#c62f3b] px-3 py-2 rounded-xl transition border border-[#f5c2c7] font-semibold">
            <i class="fa-solid fa-right-from-bracket mr-1"></i> Keluar
          </button>
        </div>
      </div>
    </header>

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-7 space-y-6">

      <!-- PAGE 1: LANDING PAGE -->
      <div id="landingPage" class="space-y-8">
        <div class="bg-gradient-to-r from-[#132a5c] via-[#0b5698] to-[#008b45] text-white rounded-2xl p-7 sm:p-8 shadow-[0_10px_28px_rgba(11,35,64,0.15)] relative overflow-hidden">
          <div class="relative z-10 max-w-2xl">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-white/15 border border-white/20 text-white text-[11px] font-bold rounded-full uppercase tracking-wider backdrop-blur-sm">Portal Divisi PKP</span>
            <h2 class="text-2xl sm:text-3xl font-extrabold mt-3 tracking-tight">Pilih Modul Layanan & Blast Penagihan</h2>
            <p class="text-sm text-white/85 mt-2 leading-relaxed">Selamat datang di SiPinter. Silakan pilih menu blast di bawah ini atau akses rekapitulasi PPU BU / PPU PN & Menu Lunas di bagian atas.</p>
          </div>
          <div class="absolute -right-10 -top-10 w-48 h-48 rounded-full bg-white/10 pointer-events-none"></div>
          <div class="absolute right-20 -bottom-16 w-36 h-36 rounded-full bg-white/5 pointer-events-none"></div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div onclick="openModule('siblast')" class="bg-white rounded-2xl p-6 shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] border-t-4 border-t-bpjs-green hover:shadow-xl hover:-translate-y-1 transition-all cursor-pointer group flex flex-col justify-between">
            <div>
              <div class="w-14 h-14 bg-[#e6f6ee] text-bpjs-green rounded-2xl flex items-center justify-center text-2xl font-bold mb-5 group-hover:scale-105 transition-transform">
                <i class="fa-solid fa-paper-plane"></i>
              </div>
              <span class="inline-block px-2.5 py-1 bg-[#e6f6ee] text-[#006934] text-[10px] font-bold rounded-full mb-3 uppercase tracking-wider">Modul 01</span>
              <h3 class="text-lg font-extrabold text-[#11233b] group-hover:text-bpjs-green transition-colors">SiBlast-WE (Alihsegment)</h3>
              <p class="text-xs text-[#60706a] mt-2 leading-relaxed">Blast pesan penagihan tunggakan iuran masa transisi alih segmentasi PBPU secara massal, lengkap dengan nominal tagihan & kode VA.</p>
            </div>
            <div class="mt-6 pt-4 border-t border-[#e0e8e6] flex items-center justify-between text-xs font-bold text-bpjs-green">
              <span>Buka Menu Blast</span>
              <i class="fa-solid fa-arrow-right group-hover:translate-x-1 transition-transform"></i>
            </div>
          </div>

          <div onclick="openModule('autodebit')" class="bg-white rounded-2xl p-6 shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] border-t-4 border-t-bpjs-blue hover:shadow-xl hover:-translate-y-1 transition-all cursor-pointer group flex flex-col justify-between">
            <div>
              <div class="w-14 h-14 bg-[#eaf3fb] text-bpjs-blue rounded-2xl flex items-center justify-center text-2xl font-bold mb-5 group-hover:scale-105 transition-transform">
                <i class="fa-solid fa-credit-card"></i>
              </div>
              <span class="inline-block px-2.5 py-1 bg-[#eaf3fb] text-[#0b5698] text-[10px] font-bold rounded-full mb-3 uppercase tracking-wider">Modul 02</span>
              <h3 class="text-lg font-extrabold text-[#11233b] group-hover:text-bpjs-blue transition-colors">SiBlast-AutoDebit</h3>
              <p class="text-xs text-[#60706a] mt-2 leading-relaxed">Blast pesan sosialisasi pendaftaran pembayaran iuran otomatis via rekening bank (Mandiri/BNI/BRI/BCA) atau Mobile JKN.</p>
            </div>
            <div class="mt-6 pt-4 border-t border-[#e0e8e6] flex items-center justify-between text-xs font-bold text-bpjs-blue">
              <span>Buka Menu Blast</span>
              <i class="fa-solid fa-arrow-right group-hover:translate-x-1 transition-transform"></i>
            </div>
          </div>

          <div onclick="openModule('rehab')" class="bg-white rounded-2xl p-6 shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] border-t-4 border-t-bpjs-navy hover:shadow-xl hover:-translate-y-1 transition-all cursor-pointer group flex flex-col justify-between">
            <div>
              <div class="w-14 h-14 bg-[#edf1fb] text-bpjs-navy rounded-2xl flex items-center justify-center text-2xl font-bold mb-5 group-hover:scale-105 transition-transform">
                <i class="fa-solid fa-handshake-angle"></i>
              </div>
              <span class="inline-block px-2.5 py-1 bg-[#edf1fb] text-bpjs-navy text-[10px] font-bold rounded-full mb-3 uppercase tracking-wider">Modul 03</span>
              <h3 class="text-lg font-extrabold text-[#11233b] group-hover:text-bpjs-navy transition-colors">SiBlast-REHAB</h3>
              <p class="text-xs text-[#60706a] mt-2 leading-relaxed">Blast pesan informasi cicilan tunggakan 4 s.d. 24 bulan (Rencana Pembayaran Bertahap) bagi peserta PBPU.</p>
            </div>
            <div class="mt-6 pt-4 border-t border-[#e0e8e6] flex items-center justify-between text-xs font-bold text-bpjs-navy">
              <span>Buka Menu Blast</span>
              <i class="fa-solid fa-arrow-right group-hover:translate-x-1 transition-transform"></i>
            </div>
          </div>
        </div>
      </div>

      <!-- PAGE 2: REKAP ALIHSEGMEN PPU BU -->
      <div id="rekapBuPage" class="hidden space-y-5">
        <div class="bg-gradient-to-r from-[#162552] via-[#0b5698] to-[#007a5c] text-white rounded-2xl p-6 shadow-[0_10px_28px_rgba(11,35,64,0.14)] flex flex-col md:flex-row items-center justify-between gap-4">
          <div>
            <span class="bg-white/15 border border-white/20 text-white text-[10px] font-bold px-3 py-1 rounded-full uppercase tracking-wider">Sheet Monitoring PPU BU</span>
            <h2 id="rekapBuTitle" class="text-xl md:text-2xl font-extrabold mt-2 tracking-tight">Rekap Alihsegmen PPU BU 2026</h2>
            <p class="text-xs text-white/80 mt-1 uppercase font-semibold">PENGIRIMAN WA BLAST EDUKASI PBPU MENUNGGAK ALIH SEGMEN PPU BU</p>
          </div>
          
          <div class="flex items-center gap-2.5 bg-white/10 backdrop-blur-sm p-2.5 rounded-xl border border-white/20">
            <div>
              <label class="block text-[10px] text-white/80 uppercase font-bold mb-0.5">Bulan</label>
              <select id="rekapBuBulan" onchange="renderRekapBuTable()" class="bg-white text-[#11233b] text-xs font-bold rounded-lg px-2.5 py-1.5 outline-none">
                <option value="Januari">Januari</option>
                <option value="Februari">Februari</option>
                <option value="Maret">Maret</option>
                <option value="April">April</option>
                <option value="Mei">Mei</option>
                <option value="Juni">Juni</option>
                <option value="Juli">Juli</option>
                <option value="Agustus">Agustus</option>
                <option value="September">September</option>
                <option value="Oktober">Oktober</option>
                <option value="November" selected>November</option>
                <option value="Desember">Desember</option>
              </select>
            </div>
            <div>
              <label class="block text-[10px] text-white/80 uppercase font-bold mb-0.5">Tahun</label>
              <select id="rekapBuTahun" onchange="renderRekapBuTable()" class="bg-white text-[#11233b] text-xs font-bold rounded-lg px-2.5 py-1.5 outline-none">
                <option value="2025">2025</option>
                <option value="2026" selected>2026</option>
                <option value="2027">2027</option>
              </select>
            </div>
          </div>
        </div>

        <div class="bg-[#eaf3fb] border border-[#c8dff3] rounded-xl p-3.5 text-xs text-[#124472] flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2.5">
            <i class="fa-solid fa-circle-info text-[#0b5698] text-sm"></i>
            <span><b>Info Pengisian:</b> Ketik langsung angka pada kolom Target, M1-M5, dan Iuran Terkumpul. Total & Capaian akan terhitung otomatis.</span>
          </div>
          <button onclick="resetRekapBuData()" class="px-3 py-1.5 bg-white border border-[#b9d4ee] text-[#0b5698] rounded-lg font-bold hover:bg-[#dcebfa] transition text-[11px]"><i class="fa-solid fa-rotate-left mr-1"></i> Reset Isian</button>
        </div>

        <div class="bg-white rounded-2xl shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] overflow-hidden">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs tabular-nums">
              <thead>
                <tr class="bg-[#0e2a4a] text-white text-[11px] font-bold uppercase tracking-wider text-center">
                  <th class="py-3 px-3 border-r border-white/10" rowspan="2">No</th>
                  <th class="py-3 px-4 border-r border-white/10 text-left" rowspan="2">Nama Telekolekting & Jabatan</th>
                  <th class="py-3 px-3 border-r border-white/10 w-32" rowspan="2">Target WA / Hari</th>
                  <th class="py-2.5 px-4 border-b border-r border-white/10 uppercase font-extrabold text-[#7cd4ff]" colspan="6" id="thBuHeader">PENGIRIMAN WA BLAST EDUKASI PBPU MENUNGGAK ALIH SEGMEN PPU BU (NOVEMBER 2026)</th>
                  <th class="py-3 px-3 border-r border-white/10" rowspan="2">Persentase Capaian</th>
                  <th class="py-3 px-3 border-r border-white/10" rowspan="2">Keterangan</th>
                  <th class="py-3 px-4 text-right w-40" rowspan="2">Iuran Terkumpul s/d Bulan Ini</th>
                </tr>
                <tr class="bg-[#16385e] text-[#dbe9f6] text-[10px] font-semibold text-center border-b border-white/10">
                  <th class="py-2 px-2 border-r border-white/10 w-16">M1</th>
                  <th class="py-2 px-2 border-r border-white/10 w-16">M2</th>
                  <th class="py-2 px-2 border-r border-white/10 w-16">M3</th>
                  <th class="py-2 px-2 border-r border-white/10 w-16">M4</th>
                  <th class="py-2 px-2 border-r border-white/10 w-16">M5</th>
                  <th class="py-2 px-3 border-r border-white/10 bg-[#0b4b83] text-white font-bold w-20">Total</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#edf2f0] font-medium text-[#182622]" id="rekapBuBody">
                <!-- Rendered by JS -->
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- PAGE 3: REKAP ALIHSEGMEN PPU PN -->
      <div id="rekapPnPage" class="hidden space-y-5">
        <div class="bg-gradient-to-r from-[#132a5c] via-[#0d4f6b] to-[#008b45] text-white rounded-2xl p-6 shadow-[0_10px_28px_rgba(11,35,64,0.14)] flex flex-col md:flex-row items-center justify-between gap-4">
          <div>
            <span class="bg-white/15 border border-white/20 text-white text-[10px] font-bold px-3 py-1 rounded-full uppercase tracking-wider">Sheet Monitoring PPU PN</span>
            <h2 id="rekapPnTitle" class="text-xl md:text-2xl font-extrabold mt-2 tracking-tight">Rekap Alihsegmen PPU PN 2026</h2>
            <p class="text-xs text-white/80 mt-1 uppercase font-semibold">PENGIRIMAN WA ALIHSEGMEN PU PN (DAPAT DIISI MANUAL)</p>
          </div>
          
          <div class="flex items-center gap-2.5 bg-white/10 backdrop-blur-sm p-2.5 rounded-xl border border-white/20">
            <div>
              <label class="block text-[10px] text-white/80 uppercase font-bold mb-0.5">Bulan</label>
              <select id="rekapPnBulan" onchange="renderRekapPnTable()" class="bg-white text-[#11233b] text-xs font-bold rounded-lg px-2.5 py-1.5 outline-none">
                <option value="Agustus">Agustus</option>
                <option value="September">September</option>
                <option value="Oktober">Oktober</option>
                <option value="November" selected>November</option>
                <option value="Desember">Desember</option>
              </select>
            </div>
            <div>
              <label class="block text-[10px] text-white/80 uppercase font-bold mb-0.5">Tahun</label>
              <select id="rekapPnTahun" onchange="renderRekapPnTable()" class="bg-white text-[#11233b] text-xs font-bold rounded-lg px-2.5 py-1.5 outline-none">
                <option value="2026" selected>2026</option>
                <option value="2027">2027</option>
              </select>
            </div>
          </div>
        </div>

        <div class="bg-[#eaf3fb] border border-[#c8dff3] rounded-xl p-3.5 text-xs text-[#124472] flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2.5">
            <i class="fa-solid fa-circle-info text-[#0b5698] text-sm"></i>
            <span><b>Info PPU PN:</b> Ketik langsung angka pada kolom Penerimaan s.d Bulan Lalu, Data Peserta, M1-M5, dan Penerimaan Bulan Ini. Total akumulasi akan dihitung otomatis.</span>
          </div>
          <button onclick="resetRekapPnData()" class="px-3 py-1.5 bg-white border border-[#b9d4ee] text-[#0b5698] rounded-lg font-bold hover:bg-[#dcebfa] transition text-[11px]"><i class="fa-solid fa-rotate-left mr-1"></i> Reset Isian PN</button>
        </div>

        <div class="bg-white rounded-2xl shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] overflow-hidden">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs tabular-nums">
              <thead>
                <tr class="bg-[#0e2a4a] text-white text-[11px] font-bold uppercase tracking-wider text-center">
                  <th class="py-3 px-2 border-r border-white/10" rowspan="2">No</th>
                  <th class="py-3 px-3 border-r border-white/10 text-left" rowspan="2">Nama Telekolekting</th>
                  <th class="py-3 px-3 border-r border-white/10 text-right w-36" rowspan="2">Penerimaan s/d Bulan Lalu</th>
                  <th class="py-3 px-3 border-r border-white/10 text-center w-24" rowspan="2">Data Peserta</th>
                  <th class="py-2.5 px-4 border-b border-r border-white/10 uppercase font-extrabold text-[#6ee7b7]" colspan="6" id="thPnHeader">PENGIRIMAN WA ALIHSEGMEN PPU PN (BULAN NOVEMBER 2026)</th>
                  <th class="py-3 px-3 border-r border-white/10 text-center w-24" rowspan="2">Sisa Data Peserta</th>
                  <th class="py-3 px-3 border-r border-white/10 text-right w-36" rowspan="2">Penerimaan Bulan Ini</th>
                  <th class="py-3 px-4 text-right w-40" rowspan="2">Penerimaan Akumulasi Total</th>
                </tr>
                <tr class="bg-[#16385e] text-[#dbe9f6] text-[10px] font-semibold text-center border-b border-white/10">
                  <th class="py-2 px-2 border-r border-white/10 w-14">M1</th>
                  <th class="py-2 px-2 border-r border-white/10 w-14">M2</th>
                  <th class="py-2 px-2 border-r border-white/10 w-14">M3</th>
                  <th class="py-2 px-2 border-r border-white/10 w-14">M4</th>
                  <th class="py-2 px-2 border-r border-white/10 w-14">M5</th>
                  <th class="py-2 px-3 border-r border-white/10 bg-[#0b4b83] text-white font-bold w-16">Total</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#edf2f0] font-medium text-[#182622]" id="rekapPnBody">
                <!-- Rendered by JS -->
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- PAGE 4: MENU LUNAS SEGMEN -->
      <div id="lunasPage" class="hidden space-y-5">
        <div class="bg-gradient-to-r from-[#083834] via-[#007a43] to-[#0b5698] text-white rounded-2xl p-6 shadow-[0_10px_28px_rgba(11,35,64,0.14)] flex flex-col md:flex-row items-center justify-between gap-4">
          <div>
            <span class="bg-white/15 border border-white/20 text-white text-[10px] font-bold px-3 py-1 rounded-full uppercase tracking-wider">Monitoring Pelunasan</span>
            <h2 class="text-xl md:text-2xl font-extrabold mt-2 tracking-tight">Daftar LUNAS Alihsegmen 2026</h2>
            <p class="text-xs text-white/85 mt-1">Daftar Rekapitulasi Peserta Yang Sudah Melakukan Pembayaran Iuran Lunas</p>
          </div>
          <div class="text-right bg-white/10 backdrop-blur-sm p-4 rounded-xl border border-white/20">
            <div class="text-[10px] uppercase font-bold text-white/80">Total Akumulasi Pembayaran Lunas</div>
            <div id="lunasTotalRupiah" class="text-2xl font-extrabold text-[#86efac] tabular-nums">Rp 0</div>
          </div>
        </div>

        <div class="bg-white rounded-2xl shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] overflow-hidden">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs tabular-nums">
              <thead>
                <tr class="bg-[#0e2a4a] text-white text-[11px] font-bold uppercase tracking-wider">
                  <th class="py-3.5 px-4 text-center">No</th>
                  <th class="py-3.5 px-4">Nama Peserta / Badan Usaha</th>
                  <th class="py-3.5 px-4">Nomor Kartu (NOKA)</th>
                  <th class="py-3.5 px-4">Kode Virtual Account</th>
                  <th class="py-3.5 px-4">Nomor WhatsApp</th>
                  <th class="py-3.5 px-4 text-right">Nominal Tagihan Lunas</th>
                  <th class="py-3.5 px-4 text-center">Status Pembayaran</th>
                </tr>
              </thead>
              <tbody id="lunasTableBody" class="divide-y divide-[#edf2f0] font-medium text-[#182622]">
                <tr>
                  <td colspan="7" class="text-center py-12 text-[#60706a]">
                    <i class="fa-solid fa-circle-check text-4xl mb-2 block text-bpjs-green"></i>
                    Belum ada data peserta yang ditandai Lunas.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- PAGE 5: DYNAMIC WORKSPACE -->
      <div id="workspacePage" class="hidden space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-4 sm:px-6 rounded-2xl border border-[#e0e8e6] shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)]">
          <div class="flex items-center gap-3.5">
            <div id="workspaceIconBox" class="p-3 rounded-xl text-xl"><i id="workspaceIcon" class="fa-solid"></i></div>
            <div>
              <h2 id="workspaceTitle" class="text-lg font-extrabold text-[#11233b]">Modul Kerja</h2>
              <p id="workspaceSubtitle" class="text-xs text-[#60706a]">Sistem Pengiriman Pesan Massal</p>
            </div>
          </div>
          <button onclick="showPage('landingPage')" class="text-xs bg-[#f2f6f7] hover:bg-[#e4ecee] text-[#182622] px-3.5 py-2 rounded-xl border border-[#d6e2df] flex items-center gap-1.5 font-semibold transition"><i class="fa-solid fa-arrow-left"></i> Kembali ke Menu Utama</button>
        </div>

        <!-- PETUGAS TELEKOLEKTING SELECTOR DINAMIS -->
        <div class="bg-white border border-[#e0e8e6] rounded-2xl p-4 sm:px-6 flex flex-col md:flex-row items-center justify-between gap-3 shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)]">
          <div class="flex items-center gap-2.5 text-[#11233b] font-bold text-xs">
            <span class="w-8 h-8 rounded-lg bg-[#e6f6ee] text-bpjs-green grid place-items-center"><i class="fa-solid fa-user-check text-sm"></i></span>
            <span>Pilih Nama Petugas Pengirim (Telekolekting):</span>
          </div>
          <select id="teleOfficerSelect" class="w-full md:w-80 bg-[#f8fbfa] border border-[#d1ded8] text-[#182622] font-semibold text-xs rounded-xl px-3.5 py-2.5 outline-none focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green">
            <!-- Dynamic Officers Options -->
          </select>
        </div>

        <!-- CONTROLS & FILE UPLOAD SECTION -->
        <div class="bg-white rounded-2xl p-5 sm:p-6 shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] space-y-4">
          <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
            <div class="w-full lg:w-5/12">
              <label class="block text-xs font-bold text-[#334740] uppercase tracking-wider mb-2">Upload Data Peserta (.xlsx / .xls)</label>
              <input type="file" id="excelFileInput" accept=".xlsx, .xls" onchange="handleFileUpload(event)" class="block w-full text-xs text-[#60706a] file:mr-4 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-[#eaf3fb] file:text-[#0b5698] hover:file:bg-[#dcebfa] cursor-pointer border border-dashed border-[#b4cbc2] bg-[#f9fcfb] rounded-xl p-1">
            </div>
            <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto lg:justify-end">
              <button type="button" onclick="openAddParticipantModal()" class="px-3.5 py-2.5 bg-bpjs-blue hover:bg-[#09457b] text-white text-xs font-semibold rounded-xl transition flex items-center gap-1.5 shadow-sm">
                <i class="fa-solid fa-plus"></i> Tambah BU / Peserta
              </button>
              <button type="button" onclick="downloadSampleTemplate()" class="px-3.5 py-2.5 bg-white hover:bg-[#f2f6f7] text-[#182622] text-xs font-semibold rounded-xl transition flex items-center gap-1.5 border border-[#d1ded8]">
                <i class="fa-solid fa-file-excel text-bpjs-green"></i> Unduh Template Contoh
              </button>
              <button type="button" onclick="toggleEditor()" class="px-3 py-2.5 bg-[#f4f8fc] hover:bg-[#e5eff9] text-[#0b5698] text-xs font-semibold rounded-xl transition flex items-center gap-1.5 border border-[#c8dff3]" title="Editor Template Teks Pesan">
                <i class="fa-solid fa-pen-to-square"></i> <span id="editorToggleIcon">Template Pesan <i class="fa-solid fa-chevron-down ml-0.5 text-[10px]"></i></span>
              </button>
              <button type="button" onclick="exportReport()" id="btnExport" disabled class="px-3.5 py-2.5 bg-bpjs-green hover:bg-bpjs-darkgreen disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-semibold rounded-xl transition flex items-center gap-1.5 shadow-sm">
                <i class="fa-solid fa-download"></i> Export Rekap (.xlsx)
              </button>
              <button type="button" onclick="resetData()" id="btnReset" disabled class="px-3.5 py-2.5 bg-[#fdecee] hover:bg-[#fbdde1] disabled:opacity-50 disabled:cursor-not-allowed text-[#c62f3b] text-xs font-semibold rounded-xl transition flex items-center gap-1.5 border border-[#f5c2c7]">
                <i class="fa-solid fa-rotate-left"></i> Reset
              </button>
            </div>
          </div>

          <!-- COMPACT TEMPLATE EDITOR PANEL -->
          <div id="editorContainer" class="hidden bg-[#f4f8fc] border border-[#cde0f2] rounded-xl p-4 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="text-[#0b5698] font-bold text-xs flex items-center gap-1.5">
                <i class="fa-solid fa-pen-to-square"></i> Editor Template Teks Pesan
              </div>
              <span class="text-[11px] text-[#124472]">Placeholder: <b>[nama peserta]</b>, <b>[nomor kartu]</b>, <b>[jumlah tagihan]</b></span>
            </div>
            <textarea id="templateTextarea" rows="7" class="w-full p-3 text-xs font-mono bg-white border border-[#c8dff3] rounded-xl focus:ring-2 focus:ring-bpjs-blue outline-none text-[#182622]"></textarea>
            <div class="flex items-center justify-end gap-2">
              <button type="button" onclick="resetTemplateToDefault()" class="px-3 py-1.5 bg-white border border-[#c8dff3] text-[#0b5698] hover:bg-[#eaf3fb] text-xs font-semibold rounded-xl transition">
                <i class="fa-solid fa-rotate-left mr-1"></i> Reset Default
              </button>
              <button type="button" onclick="saveTemplateChanges()" class="px-3.5 py-1.5 bg-bpjs-blue hover:bg-[#09457b] text-white text-xs font-semibold rounded-xl transition shadow-sm">
                <i class="fa-solid fa-floppy-disk mr-1"></i> Simpan Perubahan Template
              </button>
            </div>
          </div>
        </div>

        <!-- METRICS CARDS -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5 tabular-nums">
          <div class="bg-white rounded-2xl p-5 shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] flex items-center justify-between">
            <div>
              <p class="text-xs font-semibold text-[#60706a] uppercase tracking-wider">Total Nominal Piutang</p>
              <h3 id="statTotalPiutang" class="text-xl font-extrabold text-[#11233b] mt-1">Rp 0</h3>
              <p id="statTotalPeserta" class="text-xs text-[#60706a] mt-1">0 Peserta Terdata</p>
            </div>
            <div class="p-3.5 bg-[#eaf3fb] text-bpjs-blue rounded-2xl"><i class="fa-solid fa-wallet text-2xl"></i></div>
          </div>
          <div class="bg-white rounded-2xl p-5 shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] border-l-4 border-l-[#c88a1b] flex items-center justify-between">
            <div>
              <p class="text-xs font-semibold text-[#8a5a0d] uppercase tracking-wider">Sisa Tagihan (Belum Lunas)</p>
              <h3 id="statSisaTagihan" class="text-2xl font-extrabold text-[#b7791f] mt-1">Rp 0</h3>
              <p id="statPesertaBelumLunas" class="text-xs text-[#8a5a0d]/85 mt-1">0 Peserta Belum Bayar</p>
            </div>
            <div class="p-3.5 bg-[#fdf3e1] text-[#b7791f] rounded-2xl"><i class="fa-solid fa-clock-rotate-left text-2xl"></i></div>
          </div>
          <div class="bg-white rounded-2xl p-5 shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] border-l-4 border-l-bpjs-green flex items-center justify-between">
            <div>
              <p class="text-xs font-semibold text-[#60706a] uppercase tracking-wider">Total Pembayaran Masuk</p>
              <h3 id="statTotalLunas" class="text-xl font-extrabold text-bpjs-green mt-1">Rp 0</h3>
              <p id="statPesertaLunas" class="text-xs text-bpjs-green mt-1">0 Peserta Sudah Lunas</p>
            </div>
            <div class="p-3.5 bg-[#e6f6ee] text-bpjs-green rounded-2xl"><i class="fa-solid fa-circle-check text-2xl"></i></div>
          </div>
        </div>

        <!-- FILTER & TABLE -->
        <div class="bg-white rounded-2xl p-4 shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] flex flex-col md:flex-row items-center justify-between gap-4">
          <div class="relative w-full md:w-80">
            <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-[#60706a] text-xs"></i>
            <input type="text" id="searchInput" oninput="applyFilters()" placeholder="Cari Nama / Badan Usaha / No HP..." class="w-full pl-9 pr-4 py-2.5 border border-[#d1ded8] rounded-xl text-xs focus:ring-2 focus:ring-bpjs-green focus:border-bpjs-green outline-none">
          </div>
          <div class="flex items-center gap-3 w-full md:w-auto">
            <select id="filterPesan" onchange="applyFilters()" class="border border-[#d1ded8] rounded-xl text-xs py-2.5 px-3 text-[#182622] outline-none focus:border-bpjs-green">
              <option value="ALL">Semua Status Pesan</option>
              <option value="Belum Dikirim">Belum Dikirim</option>
              <option value="Terkirim">Sudah Terkirim</option>
            </select>
            <select id="filterBayar" onchange="applyFilters()" class="border border-[#d1ded8] rounded-xl text-xs py-2.5 px-3 text-[#182622] outline-none focus:border-bpjs-green">
              <option value="ALL">Semua Status Bayar</option>
              <option value="Belum Lunas">Belum Lunas</option>
              <option value="Lunas">Lunas</option>
            </select>
          </div>
        </div>

        <div class="bg-white rounded-2xl shadow-[0_1px_2px_rgba(11,35,64,0.04),0_6px_20px_rgba(11,35,64,0.05)] border border-[#e0e8e6] overflow-hidden">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse tabular-nums">
              <thead>
                <tr class="bg-[#f2f7f6] border-b border-[#e0e8e6] text-[11px] font-bold uppercase tracking-wider text-[#23433b]">
                  <th class="py-3.5 px-4 text-center">No</th>
                  <th class="py-3.5 px-4">Badan Usaha / Peserta</th>
                  <th class="py-3.5 px-4">Identitas (Noka / VA)</th>
                  <th class="py-3.5 px-4">Kontak (WA / Email)</th>
                  <th class="py-3.5 px-4 text-right">Nilai Tagihan</th>
                  <th class="py-3.5 px-4 text-center">Status Pesan</th>
                  <th class="py-3.5 px-4 text-center">Aksi Kirim Blast</th>
                  <th class="py-3.5 px-4 text-center">Status Pembayaran</th>
                </tr>
              </thead>
              <tbody id="tableBody" class="divide-y divide-[#edf2f0] text-xs text-[#182622]">
                <tr>
                  <td colspan="8" class="text-center py-12 text-[#60706a]">
                    <i class="fa-solid fa-folder-open text-4xl mb-2 block text-[#b7c9c0]"></i>
                    Belum ada data file Excel yang diunggah. Silakan upload file terlebih dahulu.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

    </main>
  </div>

  <script>

    function getStoredPassword(){return ''}

    let defaultOfficers = [
      { id: 1, nama: 'Wahri', jabatan: 'Kabag PKP', target: 'Target: 50/Hr', iuranBu: 47376623, m1: 0, m2: 0, m3: 0, m4: 0, m5: 0 },
      { id: 2, nama: 'Indah Wardani', jabatan: 'Staf Wasrik', target: 'Target: 35/Hr', iuranBu: 42772435, m1: 0, m2: 0, m3: 0, m4: 0, m5: 0 },
      { id: 3, nama: 'Dini Fauziyah', jabatan: 'Adm Wasrik', target: 'Target: 25/Hr', iuranBu: 62066176, m1: 0, m2: 0, m3: 0, m4: 0, m5: 0 },
      { id: 4, nama: 'Surya Oktavianty', jabatan: 'Kasir', target: 'Target: 15/Hr', iuranBu: 19532676, m1: 0, m2: 0, m3: 0, m4: 0, m5: 0 },
      { id: 5, nama: 'Erni Ekawaty', jabatan: 'Pembukuan KC', target: 'Target: 15/Hr', iuranBu: 21452361, m1: 0, m2: 0, m3: 0, m4: 0, m5: 0 }
    ];

    let officersStore=[];
    function getOfficers(){return officersStore}

    async function saveOfficers(list){officersStore=list;for(const o of list){for(const field of ['target','iuranBu','m1','m2','m3','m4','m5'])await apiCall('officer_update',{id:o.id,field:field,value:o[field]})}populateOfficerDropdown();renderRekapBuTable();renderRekapPnTable()}

    let defaultPnData = {
      penerimaanLalu: 99161878,
      dataPeserta: 2646,
      m1: 1961,
      m2: 685,
      m3: 0,
      m4: 0,
      m5: 0,
      penerimaanIni: 16204149
    };

    let pnStore={...defaultPnData};
    function getPnData(){return pnStore}

    async function savePnData(data){pnStore={...data};for(const field of Object.keys(pnStore))await apiCall('pn_update',{field:field,value:pnStore[field]});renderRekapPnTable()}

    let currentModule = 'siblast';
    let dataStore = [];
    let filteredStore = [];

    const defaultTemplates = {
      siblast: `Yth. Bapak/Ibu. *[nama peserta]* peserta JKN-KIS *BPJS Kesehatan*.\n\nKami menginfokan bahwa nomor kartu *[nomor kartu]* memiliki tunggakan Iuran PBPU (Mandiri) sebesar *[jumlah tagihan]*.\n\nTunggakan diatas adalah tunggakan saat masih sebagai peserta mandiri (membayar iuran sendiri), sebelum beralih ke perusahaan. Untuk mengecek tunggakan bisa melalui Aplikasi Mobile JKN pada Menu Lainnya lalu Info Iuran kemudian masukkan nomor *BPJS Kesehatan*.\n\nSegera lakukan pembayaran di kanal pembayaran iuran (BRI, BCA, Indomaret, Tokopedia, Alfamart, PT Pos dan lain-lain).\n\nTunggakan bisa juga dibayar melalui mekanisme cicilan melalui Program Rencana Pembayaran Bertahap (REHAB) melalui Aplikasi Mobile JKN atau daftar langsung ke Kantor *BPJS Kesehatan* terdekat.\n\n*Abaikan pesan ini jika sudah membayar iuran BPJS Kesehatan.*\n\nSalam sehat *BPJS Kesehatan* 🙏`,
      
      autodebit: `Yth. Bapak/Ibu. *[nama peserta]* peserta JKN-KIS BPJS Kesehatan Nomor Kartu *[nomor kartu]*\n\nBayarlah Iuran BPJS Kesehatan rutin setiap bulan. *Agar tidak lupa / terlambat membayar iuran, segera daftarkan pembayaran iuran BPJS Kesehatan Anda melalui Layanan AUTODEBIT yaitu penarikan otomatis dari rekening tabungan.*\nLayanan AUTODEBIT dapat didaftarkan melalui *Bank Mandiri/BNI/BRI/BCA atau melalui Aplikasi Mobile JKN*.\n\n*Pastikan saldo Tabungan diawal bulan tersedia cukup*, sebesar tagihan iuran *BPJS Kesehatan* agar berhasil dibayar otomatis dari rekening tabungan Bpk/Ibu..\n*Abaikan pesan ini jika sudah membayar dan terdaftar layanan AUTODEBIT.*\n\nSalam sehat *BPJS Kesehatan* 🙏`,
      
      rehab: `Yth. Bapak/Ibu. *[nama peserta]* peserta JKN-KIS BPJS Kesehatan Nomor Kartu *[nomor kartu]*\n\nKami bermaksud menyampaikan informasi *keringanan dan kemudahan membayar tunggakan iuran BPJS Kesehatan melalui Rencana Pembayaran Bertahap (REHAB)* dengan cara mencicil tunggakan, khusus untuk Peserta yang menunggak 4 s/d 24 bulan dan *cicilannya rutin dibayarkan setiap bulan.*\n\nSegera lakukan pembayaran di kanal pembayaran iuran *BPJS Kesehatan* (Bank Mandiri, BNI, BTN, BRI, BCA, Indomaret, Tokopedia, Alfamart, PT Pos dan lain-lain). Mohon membayar iuran secara rutin setiap bulan.\n*Abaikan pesan ini jika sudah membayar iuran BPJS Kesehatan.*\n\nSalam sehat *BPJS Kesehatan* 🙏`
    };

    let activeTemplates = { ...defaultTemplates };

    let csrfToken='', currentUser='';
    async function apiCall(action,payload={},method='POST'){
      const options={method:method,credentials:'same-origin',headers:{'Accept':'application/json'}};
      if(method!=='GET'){options.headers['Content-Type']='application/json';if(csrfToken)options.headers['X-CSRF-Token']=csrfToken;options.body=JSON.stringify(payload)}
      const response=await fetch('api.php?action='+encodeURIComponent(action),options);
      let result={};try{result=await response.json()}catch(e){}
      if(!response.ok||!result.ok)throw new Error(result.error||'Permintaan ke server gagal.');return result
    }
    function showServerError(error){alert(error&&error.message?error.message:'Terjadi kendala saat menghubungi server.')}
    function esc(value){return String(value==null?'':value).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
    async function loadWorkspace(moduleKey,openPage){
      const result=await apiCall('load',{module:moduleKey,defaults:defaultTemplates});
      dataStore=result.participants.map(function(x){return {...x,id:Number(x.id),nilaiTagihan:Number(x.nilaiTagihan)||0}});
      filteredStore=[...dataStore];officersStore=result.officers.map(function(x){return {...x,id:Number(x.id),iuranBu:Number(x.iuranBu)||0,m1:Number(x.m1)||0,m2:Number(x.m2)||0,m3:Number(x.m3)||0,m4:Number(x.m4)||0,m5:Number(x.m5)||0}});
      pnStore=Object.keys(result.pn||{}).length?result.pn:{...defaultPnData};
      activeTemplates={...defaultTemplates,...result.templates};populateOfficerDropdown();updateMetrics();
      if(openPage){document.getElementById('templateTextarea').value=activeTemplates[currentModule];showPage('workspacePage');renderTable();}
    }
    async function bootstrap(){
      try{const r=await apiCall('session',{},'GET');if(!r.loggedIn){location.href=<?= json_encode(app_url('login.php')) ?>;return}csrfToken=r.csrf;currentUser=r.user.username;document.getElementById('authScreen').classList.add('hidden');document.getElementById('appContainer').classList.remove('hidden');await loadWorkspace('siblast',false);showPage('landingPage');}
      catch(e){document.getElementById('loginError').textContent=e.message;document.getElementById('loginError').classList.remove('hidden')}
    }


    function showPage(pageId) {
      const pages = ['landingPage', 'rekapBuPage', 'rekapPnPage', 'lunasPage', 'workspacePage'];
      pages.forEach(id => {
        document.getElementById(id).classList.add('hidden');
      });
      document.getElementById(pageId).classList.remove('hidden');

      const navHome = document.getElementById('navBtnHome');
      if (pageId === 'landingPage') {
        navHome.classList.add('hidden');
      } else {
        navHome.classList.remove('hidden');
      }

      if (pageId === 'rekapBuPage') renderRekapBuTable();
      if (pageId === 'rekapPnPage') renderRekapPnTable();
      if (pageId === 'lunasPage') renderLunasTable();
    }

    function populateOfficerDropdown() {
      const select = document.getElementById('teleOfficerSelect');
      const officers = getOfficers();
      select.innerHTML = officers.map(o => `<option value="${o.id}">${o.nama} - ${o.jabatan}</option>`).join('');
    }

    async function updateOfficerField(id,field,value){
      const officer=getOfficers().find(function(o){return o.id==id});if(!officer)return;
      try{await apiCall('officer_update',{id:id,field:field,value:value});if(field==='target')officer.target=value;else if(field==='iuranBu')officer.iuranBu=parseFloat(value)||0;else officer[field]=parseInt(value)||0;renderRekapBuTable();renderRekapPnTable();}
      catch(e){showServerError(e)}
    }
    async function updatePnField(field,value){try{await apiCall('pn_update',{field:field,value:value});if(field==='penerimaanLalu'||field==='penerimaanIni')pnStore[field]=parseFloat(value)||0;else pnStore[field]=parseInt(value)||0;renderRekapPnTable()}catch(e){showServerError(e)}}
    async function resetRekapBuData(){if(!confirm('Reset seluruh data isian angka Rekap PPU BU ke 0?'))return;try{const list=getOfficers();for(const o of list){for(const f of ['m1','m2','m3','m4','m5']){await apiCall('officer_update',{id:o.id,field:f,value:0});o[f]=0}}renderRekapBuTable();renderRekapPnTable()}catch(e){showServerError(e)}}
    async function resetRekapPnData(){if(!confirm('Reset isian Rekap PPU PN?'))return;try{await savePnData({...defaultPnData})}catch(e){showServerError(e)}}


    function renderRekapBuTable() {
      const b = document.getElementById('rekapBuBulan').value;
      const t = document.getElementById('rekapBuTahun').value;
      document.getElementById('rekapBuTitle').innerText = `Rekap Alihsegmen PPU BU ${t}`;
      document.getElementById('thBuHeader').innerText = `PENGIRIMAN WA BLAST EDUKASI PBPU MENUNGGAK ALIH SEGMEN PPU BU (${b.toUpperCase()} ${t})`;

      const officers = getOfficers();
      const tbody = document.getElementById('rekapBuBody');
      let grandTotalIuran = 0;
      let grandTotalPesan = 0;

      tbody.innerHTML = officers.map((o, idx) => {
        const m1 = parseInt(o.m1 || 0);
        const m2 = parseInt(o.m2 || 0);
        const m3 = parseInt(o.m3 || 0);
        const m4 = parseInt(o.m4 || 0);
        const m5 = parseInt(o.m5 || 0);
        const totalSent = m1 + m2 + m3 + m4 + m5;
        const iuranVal = parseFloat(o.iuranBu || 0);

        grandTotalIuran += iuranVal;
        grandTotalPesan += totalSent;

        return `
          <tr class="hover:bg-[#f4faf7] transition">
            <td class="py-3 px-3 text-center font-bold text-[#60706a]">${idx + 1}</td>
            <td class="py-3 px-4">
              <div class="font-bold text-[#11233b]">${o.nama}</div>
              <div class="text-[10px] text-[#60706a]">${o.jabatan}</div>
            </td>
            <td class="py-3 px-2 text-center">
              <input type="text" value="${o.target || 'Target: 15/Hr'}" onchange="updateOfficerField(${o.id}, 'target', this.value)" class="table-input text-xs">
            </td>
            <td class="py-2 px-1 text-center"><input type="number" value="${m1}" onchange="updateOfficerField(${o.id}, 'm1', this.value)" class="table-input text-[#182622]"></td>
            <td class="py-2 px-1 text-center"><input type="number" value="${m2}" onchange="updateOfficerField(${o.id}, 'm2', this.value)" class="table-input text-[#182622]"></td>
            <td class="py-2 px-1 text-center"><input type="number" value="${m3}" onchange="updateOfficerField(${o.id}, 'm3', this.value)" class="table-input text-[#182622]"></td>
            <td class="py-2 px-1 text-center"><input type="number" value="${m4}" onchange="updateOfficerField(${o.id}, 'm4', this.value)" class="table-input text-[#182622]"></td>
            <td class="py-2 px-1 text-center"><input type="number" value="${m5}" onchange="updateOfficerField(${o.id}, 'm5', this.value)" class="table-input text-[#182622]"></td>
            <td class="py-3 px-3 text-center font-bold bg-[#f2f7f6] text-[#11233b]">${totalSent}</td>
            <td class="py-3 px-3 text-center font-bold ${totalSent > 0 ? 'text-[#006934] bg-[#e6f6ee]' : 'text-[#c62f3b] bg-[#fdecee]'}">${totalSent > 0 ? '100%' : '0%'}</td>
            <td class="py-3 px-3 text-center">
              <span class="px-2.5 py-1 rounded-full text-[10px] font-bold ${totalSent > 0 ? 'bg-[#e6f6ee] text-[#006934]' : 'bg-[#fdecee] text-[#c62f3b]'}">
                ${totalSent > 0 ? 'Tercapai' : 'Tidak Tercapai'}
              </span>
            </td>
            <td class="py-2 px-2 text-right">
              <input type="number" value="${iuranVal}" onchange="updateOfficerField(${o.id}, 'iuranBu', this.value)" class="table-input text-right font-bold text-[#11233b]">
            </td>
          </tr>
        `;
      }).join('') + `
        <tr class="bg-[#0e2a4a] text-white font-extrabold text-xs">
          <td class="py-3.5 px-4 text-center" colspan="3">TOTAL HASIL CAPAIAN</td>
          <td class="py-3.5 px-2 text-center" colspan="5">${grandTotalPesan} Peserta Terblast</td>
          <td class="py-3.5 px-3 text-center bg-[#16385e]">${grandTotalPesan}</td>
          <td class="py-3.5 px-3 text-center text-[#6ee7b7]">${grandTotalPesan > 0 ? '100%' : '0,00%'}</td>
          <td class="py-3.5 px-3 text-center">-</td>
          <td class="py-3.5 px-4 text-right text-[#6ee7b7] font-black">${formatRupiah(grandTotalIuran)}</td>
        </tr>
      `;
    }

    function renderRekapPnTable() {
      const b = document.getElementById('rekapPnBulan').value;
      const t = document.getElementById('rekapPnTahun').value;
      document.getElementById('rekapPnTitle').innerText = `Rekap Alihsegmen PPU PN ${t}`;
      document.getElementById('thPnHeader').innerText = `PENGIRIMAN WA ALIHSEGMEN PPU PN (BULAN ${b.toUpperCase()} ${t})`;

      const pn = getPnData();
      const m1 = parseInt(pn.m1 || 0);
      const m2 = parseInt(pn.m2 || 0);
      const m3 = parseInt(pn.m3 || 0);
      const m4 = parseInt(pn.m4 || 0);
      const m5 = parseInt(pn.m5 || 0);
      const totalSent = m1 + m2 + m3 + m4 + m5;
      const dataPeserta = parseInt(pn.dataPeserta || 0);
      const sisaData = dataPeserta - totalSent;
      const penerimaanLalu = parseFloat(pn.penerimaanLalu || 0);
      const penerimaanIni = parseFloat(pn.penerimaanIni || 0);
      const totalAkumulasi = penerimaanLalu + penerimaanIni;

      const tbody = document.getElementById('rekapPnBody');
      const officers = getOfficers();

      tbody.innerHTML = `
        <tr class="hover:bg-[#f4faf7] transition">
          <td class="py-3 px-2 text-center font-bold text-[#60706a]">1</td>
          <td class="py-3 px-3 font-bold text-[#11233b]">KC Makassar (${officers[0]?.nama || 'Wahri'})</td>
          <td class="py-2 px-2 text-right">
            <input type="number" value="${penerimaanLalu}" onchange="updatePnField('penerimaanLalu', this.value)" class="table-input text-right font-bold text-[#006934] bg-[#e6f6ee]/70">
          </td>
          <td class="py-2 px-2 text-center">
            <input type="number" value="${dataPeserta}" onchange="updatePnField('dataPeserta', this.value)" class="table-input font-bold text-[#11233b]">
          </td>
          <td class="py-2 px-1 text-center"><input type="number" value="${m1}" onchange="updatePnField('m1', this.value)" class="table-input text-[#182622]"></td>
          <td class="py-2 px-1 text-center"><input type="number" value="${m2}" onchange="updatePnField('m2', this.value)" class="table-input text-[#182622]"></td>
          <td class="py-2 px-1 text-center"><input type="number" value="${m3}" onchange="updatePnField('m3', this.value)" class="table-input text-[#182622]"></td>
          <td class="py-2 px-1 text-center"><input type="number" value="${m4}" onchange="updatePnField('m4', this.value)" class="table-input text-[#182622]"></td>
          <td class="py-2 px-1 text-center"><input type="number" value="${m5}" onchange="updatePnField('m5', this.value)" class="table-input text-[#182622]"></td>
          <td class="py-3 px-3 text-center font-bold bg-[#f2f7f6] text-[#11233b]">${totalSent}</td>
          <td class="py-3 px-3 text-center font-bold ${sisaData <= 0 ? 'text-[#60706a]' : 'text-[#b7791f]'}">${sisaData <= 0 ? 'Data habis' : sisaData}</td>
          <td class="py-2 px-2 text-right">
            <input type="number" value="${penerimaanIni}" onchange="updatePnField('penerimaanIni', this.value)" class="table-input text-right font-bold text-[#0b5698] bg-[#eaf3fb]/70">
          </td>
          <td class="py-3 px-4 text-right font-extrabold text-[#006934] bg-[#e6f6ee]">${formatRupiah(totalAkumulasi)}</td>
        </tr>
        <tr class="bg-[#0e2a4a] text-white font-extrabold text-xs">
          <td class="py-3.5 px-4 text-center" colspan="2">TOTAL HASIL CAPAIAN PPU PN</td>
          <td class="py-3.5 px-3 text-right text-[#6ee7b7]">${formatRupiah(penerimaanLalu)}</td>
          <td class="py-3.5 px-3 text-center">${dataPeserta}</td>
          <td class="py-3.5 px-2 text-center" colspan="5">${totalSent} Peserta Terblast</td>
          <td class="py-3.5 px-3 text-center bg-[#16385e]">${totalSent}</td>
          <td class="py-3.5 px-3 text-center">${sisaData <= 0 ? '-' : sisaData}</td>
          <td class="py-3.5 px-3 text-right text-[#7cd4ff]">${formatRupiah(penerimaanIni)}</td>
          <td class="py-3.5 px-4 text-right text-[#86efac] font-black">${formatRupiah(totalAkumulasi)}</td>
        </tr>
      `;
    }

    function renderLunasTable() {
      const tbody = document.getElementById('lunasTableBody');
      const lunasItems = dataStore.filter(d => d.statusPembayaran === 'Lunas');
      let totalLunasRupiah = 0;

      if (lunasItems.length === 0) {
        tbody.innerHTML = `
          <tr>
            <td colspan="7" class="text-center py-12 text-slate-400">
              <i class="fa-solid fa-circle-check text-4xl mb-2 block text-emerald-500"></i>
              Belum ada data peserta yang ditandai Lunas pada sesi saat ini.
            </td>
          </tr>`;
        document.getElementById('lunasTotalRupiah').innerText = 'Rp 0';
        return;
      }

      tbody.innerHTML = lunasItems.map((item, idx) => {
        totalLunasRupiah += item.nilaiTagihan;
        return `
          <tr class="hover:bg-[#f4faf7] transition">
            <td class="py-3 px-4 text-center font-bold text-[#60706a]">${idx + 1}</td>
            <td class="py-3 px-4">
              <div class="font-bold text-[#11233b]">${item.namaPeserta}</div>
              <div class="text-[11px] text-[#60706a] font-medium"><i class="fa-solid fa-building mr-1"></i> ${item.namaBU}</div>
            </td>
            <td class="py-3 px-4 font-mono font-semibold text-[#182622]">${item.noka}</td>
            <td class="py-3 px-4 font-mono text-[#60706a]">${item.kodeVA}</td>
            <td class="py-3 px-4 text-[#008b45] font-semibold"><i class="fa-brands fa-whatsapp mr-1"></i> ${item.nohp || '-'}</td>
            <td class="py-3 px-4 text-right font-bold text-[#006934]">${formatRupiah(item.nilaiTagihan)}</td>
            <td class="py-3 px-4 text-center">
              <button onclick="togglePaymentStatus(${item.id})" class="px-3 py-1 bg-[#e6f6ee] hover:bg-[#fdecee] text-[#006934] hover:text-[#c62f3b] text-[10px] font-extrabold rounded-full transition shadow-xs border border-[#bde3cf] hover:border-[#f5c2c7]">
                LUNAS (Klik Batalkan)
              </button>
            </td>
          </tr>
        `;
      }).join('');

      document.getElementById('lunasTotalRupiah').innerText = formatRupiah(totalLunasRupiah);
    }

    async function openModule(moduleKey){
      currentModule=moduleKey;dataStore=[];filteredStore=[];document.getElementById('excelFileInput').value='';document.getElementById('btnExport').disabled=true;document.getElementById('btnReset').disabled=true;
      const titleEl=document.getElementById('workspaceTitle'),subtitleEl=document.getElementById('workspaceSubtitle'),iconEl=document.getElementById('workspaceIcon'),iconBoxEl=document.getElementById('workspaceIconBox');
      if(moduleKey==='siblast'){titleEl.innerText='Modul SiBlast-WE (Alihsegmentation)';subtitleEl.innerText='Blast pesan tunggakan masa transisi mandiri ke perusahaan';iconEl.className='fa-solid fa-paper-plane text-xl';iconBoxEl.className='p-3 rounded-xl text-xl bg-[#e6f6ee] text-[#008b45]'}
      else if(moduleKey==='autodebit'){titleEl.innerText='Modul SiBlast-AutoDebit';subtitleEl.innerText='Sosialisasi pendaftaran pembayaran iuran otomatis bulanan';iconEl.className='fa-solid fa-credit-card text-xl';iconBoxEl.className='p-3 rounded-xl text-xl bg-[#eaf3fb] text-[#0b5698]'}
      else{titleEl.innerText='Modul SiBlast-REHAB';subtitleEl.innerText='Informasi cicilan tunggakan 4 s.d. 24 bulan';iconEl.className='fa-solid fa-handshake-angle text-xl';iconBoxEl.className='p-3 rounded-xl text-xl bg-[#edf1fb] text-[#162552]'}
      try{await loadWorkspace(moduleKey,false);document.getElementById('templateTextarea').value=activeTemplates[currentModule];document.getElementById('editorContainer').classList.add('hidden');document.getElementById('editorToggleIcon').innerHTML='Template Pesan <i class="fa-solid fa-chevron-down ml-0.5 text-[10px]"></i>';showPage('workspacePage');renderTable();document.getElementById('btnExport').disabled=dataStore.length===0;document.getElementById('btnReset').disabled=dataStore.length===0}
      catch(e){showServerError(e)}
    }


    function toggleEditor() {
      const container = document.getElementById('editorContainer');
      const toggleBtn = document.getElementById('editorToggleIcon');
      if (container.classList.contains('hidden')) {
        container.classList.remove('hidden');
        toggleBtn.innerHTML = 'Tutup Editor <i class="fa-solid fa-chevron-up ml-0.5 text-[10px]"></i>';
      } else {
        container.classList.add('hidden');
        toggleBtn.innerHTML = 'Template Pesan <i class="fa-solid fa-chevron-down ml-0.5 text-[10px]"></i>';
      }
    }

    function openAddParticipantModal() {
      document.getElementById('addParticipantForm').reset();
      document.getElementById('addParticipantModal').classList.remove('hidden');
      setTimeout(() => document.getElementById('addNamaPeserta').focus(), 50);
    }

    function closeAddParticipantModal() {
      document.getElementById('addParticipantModal').classList.add('hidden');
    }

    async function handleAddParticipant(e) {
      e.preventDefault();
      const namaPeserta = document.getElementById('addNamaPeserta').value.trim();
      if (!namaPeserta) { alert('Nama Peserta wajib diisi.'); return; }
      const row = {
        namaBU: document.getElementById('addNamaBU').value.trim() || 'Badan Usaha Mandiri',
        noka: document.getElementById('addNoka').value.trim(),
        namaPeserta: namaPeserta,
        kodeVA: document.getElementById('addKodeVA').value.trim(),
        nohp: document.getElementById('addNohp').value.replace(/[^0-9]/g, ''),
        email: document.getElementById('addEmail').value.trim(),
        nilaiTagihan: Math.max(0, Number(document.getElementById('addNilaiTagihan').value) || 0)
      };
      const btn = document.getElementById('btnSaveParticipant');
      btn.disabled = true;
      try {
        await apiCall('import', { module: currentModule, rows: [row] });
        await loadWorkspace(currentModule, false);
        document.getElementById('btnExport').disabled = dataStore.length === 0;
        document.getElementById('btnReset').disabled = dataStore.length === 0;
        applyFilters();
        closeAddParticipantModal();
        alert('Data badan usaha / peserta berhasil ditambahkan.');
      } catch (err) {
        showServerError(err);
      } finally {
        btn.disabled = false;
      }
    }

    async function saveTemplateChanges(){const body=document.getElementById('templateTextarea').value;try{await apiCall('template_save',{module:currentModule,body:body});activeTemplates[currentModule]=body;alert('Template pesan tersimpan di database.')}catch(e){showServerError(e)}}


    async function resetTemplateToDefault(){if(!confirm('Kembalikan teks ke format awal?'))return;try{const body=defaultTemplates[currentModule];await apiCall('template_save',{module:currentModule,body:body});activeTemplates[currentModule]=body;document.getElementById('templateTextarea').value=body}catch(e){showServerError(e)}}


    const formatRupiah = (number) => {
      return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(number || 0);
    };

    function togglePasswordVisibility(inputId, iconId) {
      const input = document.getElementById(inputId);
      const icon = document.getElementById(iconId);
      if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
      } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
      }
    }

    async function handleLogin(e){e.preventDefault();const username=document.getElementById('usernameInput').value.trim(),password=document.getElementById('passwordInput').value;try{const r=await apiCall('login',{username:username,password:password});csrfToken=r.csrf;currentUser=r.user.username;document.getElementById('loginError').classList.add('hidden');document.getElementById('authScreen').classList.add('hidden');document.getElementById('appContainer').classList.remove('hidden');await loadWorkspace('siblast',false);showPage('landingPage')}catch(err){document.getElementById('loginError').textContent=err.message;document.getElementById('loginError').classList.remove('hidden')}}


    async function handleLogout(){try{await apiCall('logout',{})}catch(e){}location.href=<?= json_encode(app_url('login.php')) ?>}


    function openPasswordModal() {
      document.getElementById('oldPass').value = '';
      document.getElementById('newPass').value = '';
      document.getElementById('changePasswordModal').classList.remove('hidden');
    }

    function closePasswordModal() {
      document.getElementById('changePasswordModal').classList.add('hidden');
    }

    async function handlePasswordChange(e){e.preventDefault();const oldP=document.getElementById('oldPass').value,newP=document.getElementById('newPass').value;try{await apiCall('password_change',{oldPassword:oldP,newPassword:newP});alert('Kata sandi berhasil diubah.');closePasswordModal()}catch(err){alert(err.message)}}


    function handleFileUpload(event){
      const file=event.target.files[0];if(!file)return;
      const reader=new FileReader();reader.onload=async function(e){
        try{const wb=XLSX.read(new Uint8Array(e.target.result),{type:'array'}),sheet=wb.Sheets[wb.SheetNames[0]],source=XLSX.utils.sheet_to_json(sheet,{defval:'',raw:false});
          const val=function(row,names){for(const n of names)if(row[n]!=null&&String(row[n]).trim()!=='')return row[n];return ''};
          const rows=source.map(function(r){return {namaBU:val(r,['Nama BU','NAMA BU','Perusahaan'])||'Badan Usaha Mandiri',noka:String(val(r,['Nokapst P','NOKA','NoKartu'])).trim(),namaPeserta:String(val(r,['Nama Peserta','NAMA PESERTA','Nama'])).trim(),kodeVA:String(val(r,['Kode VA','KODE VA'])).trim(),nohp:String(val(r,['Nohp Clean','NO HP','NoWA'])).replace(/[^0-9]/g,''),email:String(val(r,['Email'])).trim(),nilaiTagihan:Number(String(val(r,['Nilai tagihan','NILAI TAGIHAN','Tunggakan'])||0).replace(/[^0-9.,-]/g,'').replace(/.(?=d{3}(?:D|$))/g,'').replace(',','.'))||0}}).filter(function(x){return x.namaPeserta});
          const result=await apiCall('import',{module:currentModule,rows:rows});await loadWorkspace(currentModule,false);document.getElementById('btnExport').disabled=dataStore.length===0;document.getElementById('btnReset').disabled=dataStore.length===0;applyFilters();alert(result.count+' baris peserta disimpan ke database.');
        }catch(err){showServerError(err)}
      };reader.readAsArrayBuffer(file)
    }


    function updateMetrics() {
      let totalPiutang = 0;
      let totalSisa = 0;
      let totalLunas = 0;
      let countBelumLunas = 0;
      let countLunas = 0;

      dataStore.forEach(item => {
        totalPiutang += item.nilaiTagihan;
        if (item.statusPembayaran === 'Lunas') {
          totalLunas += item.nilaiTagihan;
          countLunas++;
        } else {
          totalSisa += item.nilaiTagihan;
          countBelumLunas++;
        }
      });

      document.getElementById('statTotalPiutang').innerText = formatRupiah(totalPiutang);
      document.getElementById('statTotalPeserta').innerText = `${dataStore.length} Peserta Terdata`;

      document.getElementById('statSisaTagihan').innerText = formatRupiah(totalSisa);
      document.getElementById('statPesertaBelumLunas').innerText = `${countBelumLunas} Peserta Belum Bayar`;

      document.getElementById('statTotalLunas').innerText = formatRupiah(totalLunas);
      document.getElementById('statPesertaLunas').innerText = `${countLunas} Peserta Sudah Lunas`;
    }

    function applyFilters() {
      const searchVal = document.getElementById('searchInput').value.toLowerCase();
      const pesanVal = document.getElementById('filterPesan').value;
      const bayarVal = document.getElementById('filterBayar').value;

      filteredStore = dataStore.filter(item => {
        const matchSearch = item.namaPeserta.toLowerCase().includes(searchVal) ||
                            item.namaBU.toLowerCase().includes(searchVal) ||
                            item.kodeVA.toLowerCase().includes(searchVal) ||
                            item.nohp.includes(searchVal);
        const matchPesan = pesanVal === 'ALL' || item.statusPesan === pesanVal;
        const matchBayar = bayarVal === 'ALL' || item.statusPembayaran === bayarVal;

        return matchSearch && matchPesan && matchBayar;
      });

      renderTable();
      updateMetrics();
    }

    function renderTable(){
      const tbody=document.getElementById('tableBody');
      if(!filteredStore.length){tbody.innerHTML='<tr><td colspan="8" class="text-center py-10 text-slate-400">Tidak ada data yang cocok dengan kriteria pencarian.</td></tr>';return}
      tbody.innerHTML=filteredStore.map(function(item,idx){const id=Number(item.id),stat=esc(item.statusPesan),paid=item.statusPembayaran==='Lunas',nohp=String(item.nohp||'').replace(/[^0-9]/g,''),wa=nohp.startsWith('0')?'62'+nohp.slice(1):nohp;return '<tr class="hover:bg-[#f4faf7] transition"><td class="py-3 px-4 text-center font-medium text-[#60706a]">'+(idx+1)+'</td><td class="py-3 px-4"><div class="font-bold text-[#11233b]">'+esc(item.namaPeserta)+'</div><div class="text-[11px] text-[#60706a] font-medium">'+esc(item.namaBU)+'</div></td><td class="py-3 px-4"><div class="font-mono text-xs font-semibold text-[#182622]">Noka: '+esc(item.noka||'-')+'</div><div class="text-[10px] text-[#60706a]">VA: '+esc(item.kodeVA||'-')+'</div></td><td class="py-3 px-4 text-xs"><div>'+esc(item.nohp||'-')+'</div><div class="text-[#60706a] text-[11px]">'+esc(item.email||'-')+'</div></td><td class="py-3 px-4 text-right font-bold text-[#11233b]">'+formatRupiah(item.nilaiTagihan)+'</td><td class="py-3 px-4 text-center"><span class="px-2.5 py-1 rounded-full text-[10px] font-bold '+(stat==='Terkirim'?'bg-[#e6f6ee] text-[#006934]':'bg-[#eef2f0] text-[#60706a]')+'">'+stat+'</span></td><td class="py-3 px-4 text-center"><div class="flex items-center justify-center gap-2"><button onclick="sendWA('+id+')" class="px-3 py-1.5 bg-[#008b45] hover:bg-[#006934] text-white rounded-xl text-xs font-semibold transition shadow-xs">WA</button><button onclick="sendEmail('+id+')" '+(!item.email?'disabled':'')+' class="px-3 py-1.5 bg-[#0b5698] hover:bg-[#09457b] disabled:opacity-40 text-white rounded-xl text-xs font-semibold transition shadow-xs">Email</button></div></td><td class="py-3 px-4 text-center"><button onclick="togglePaymentStatus('+id+')" class="px-3 py-1.5 rounded-xl font-bold text-xs border transition '+(paid?'bg-[#008b45] text-white border-[#006934]':'bg-[#fdf3e1] text-[#8a5a0d] border-[#e5c88e] hover:bg-[#fae8c7]')+'">'+(paid?'LUNAS (Klik Ubah)':'Belum Lunas (Klik Lunas)')+'</button></td></tr>'}).join('')
    }


    async function togglePaymentStatus(id){const item=dataStore.find(function(d){return d.id===Number(id)});if(!item)return;try{await apiCall('payment',{module:currentModule,id:id});item.statusPembayaran=item.statusPembayaran==='Lunas'?'Belum Lunas':'Lunas';applyFilters()}catch(e){showServerError(e)}}


    function generateMessageText(item) {
      let template = activeTemplates[currentModule];
      
      return template
        .replace(/\[nama peserta\]/gi, item.namaPeserta)
        .replace(/\[nomor kartu\]/gi, item.noka)
        .replace(/\[jumlah tagihan\]/gi, formatRupiah(item.nilaiTagihan))
        .replace(/\[tagihan\]/gi, formatRupiah(item.nilaiTagihan));
    }

    async function markMessage(id,channel){const officerId=Number(document.getElementById('teleOfficerSelect').value)||0;await apiCall('mark_sent',{module:currentModule,id:id,channel:channel,officerId:officerId});const item=dataStore.find(function(d){return d.id===Number(id)});if(item)item.statusPesan='Terkirim';const officer=officersStore.find(function(x){return x.id===officerId});if(officer)officer.m1=(Number(officer.m1)||0)+1}
    async function sendWA(id){const item=dataStore.find(function(d){return d.id===Number(id)});if(!item||!item.nohp){alert('Nomor WhatsApp peserta tidak valid!');return}let phone=String(item.nohp).replace(/[^0-9]/g,'');if(phone.startsWith('0'))phone='62'+phone.slice(1);const url='https://wa.me/'+phone+'?text='+encodeURIComponent(generateMessageText(item));window.open(url,'_blank');try{await markMessage(id,'whatsapp');applyFilters()}catch(e){showServerError(e)}}
    async function sendEmail(id){const item=dataStore.find(function(d){return d.id===Number(id)});if(!item||!item.email){alert('Email peserta belum tersedia!');return}const subj={siblast:'Pemberitahuan Tunggakan Iuran PBPU - ',autodebit:'Informasi Layanan Auto Debit Iuran BPJS Kesehatan - ',rehab:'Informasi Keringanan Cicilan Program REHAB BPJS Kesehatan - '},subject=(subj[currentModule]||'Informasi BPJS - ')+item.namaPeserta,body=generateMessageText(item).replaceAll('*','');window.open('mailto:'+encodeURIComponent(item.email)+'?subject='+encodeURIComponent(subject)+'&body='+encodeURIComponent(body),'_blank');try{await markMessage(id,'email');applyFilters()}catch(e){showServerError(e)}}


    function exportReport() {
      if (dataStore.length === 0) return;

      const exportRows = dataStore.map(item => ({
        'No': item.id,
        'Modul': currentModule.toUpperCase(),
        'Nama Badan Usaha': item.namaBU,
        'Nama Peserta': item.namaPeserta,
        'Noka': item.noka,
        'Kode VA': item.kodeVA,
        'No WhatsApp': item.nohp,
        'Email': item.email,
        'Nilai Tagihan (Rp)': item.nilaiTagihan,
        'Status Pesan': item.statusPesan,
        'Status Pembayaran': item.statusPembayaran
      }));

      const ws = XLSX.utils.json_to_sheet(exportRows);
      const wb = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(wb, ws, `Rekap_${currentModule.toUpperCase()}`);
      
      XLSX.writeFile(wb, `Rekap_Blast_${currentModule.toUpperCase()}_${new Date().toISOString().slice(0,10)}.xlsx`);
    }

    function downloadSampleTemplate() {
      const sample = [
        { 'Nama BU': 'PT Sejahtera Abadi', 'Nokapst P': '0001234567891', 'Nama Peserta': 'Budi Santoso', 'Kode VA': '8888800012345678', 'Nohp Clean': '081234567890', 'Email': 'budi.santoso@example.com', 'Nilai tagihan': 150000 },
        { 'Nama BU': 'CV Maju Bersama', 'Nokapst P': '0001234567892', 'Nama Peserta': 'Siti Rahma', 'Kode VA': '8888800012345679', 'Nohp Clean': '085299887766', 'Email': 'siti.rahma@example.com', 'Nilai tagihan': 300000 }
      ];
      const ws = XLSX.utils.json_to_sheet(sample);
      const wb = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(wb, ws, "Template Sample");
      XLSX.writeFile(wb, `Template_Data_${currentModule.toUpperCase()}.xlsx`);
    }

    async function resetData(){if(!confirm('Hapus semua data peserta untuk modul saat ini dari database?'))return;try{await apiCall('reset',{module:currentModule});dataStore=[];filteredStore=[];document.getElementById('excelFileInput').value='';document.getElementById('btnExport').disabled=true;document.getElementById('btnReset').disabled=true;applyFilters()}catch(e){showServerError(e)}}
    bootstrap();

  </script>
</body>
</html>