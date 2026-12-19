<?php
include "koneksi.php";
require_once dirname(__DIR__) . '/inc/pengaturan.php';
$set_bar = pengaturan_semua();   // isi judul & penandatangan diatur admin di menu Pengaturan


// Tahun yang dicantumkan pada kolom Bulan (BAR di database hanya menyimpan nama bulan)
$tahun = (int)($_GET['tahun'] ?? date('Y'));
if ($tahun < 2000 || $tahun > 2100) $tahun = (int)date('Y');

// Ambil seluruh data rekonsiliasi: dikelompokkan per perusahaan, lalu urut Januari - Desember
$query = "SELECT * FROM rekap_pdtt_bu WHERE tahun = " . (int)$tahun . " ORDER BY nama_badan_usaha ASC, FIELD(bulan, 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'), id_rekap ASC";
$result = mysqli_query($koneksi, $query);

$data_rekon = [];
while ($row = mysqli_fetch_assoc($result)) {
    $data_rekon[] = $row;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Proses Ekspor Excel - SIMONEV BPJS</title>
    <!-- Library ExcelJS dan FileSaver -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.3.0/exceljs.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/FileSaver.js/2.0.5/FileSaver.min.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="icon" type="image/png" href="assets/logo-bpjs.png">
    <link rel="stylesheet" href="assets/kepesertaan.css?v=5">
</head>
<body class="kp">

    <div class="kp-center">
        <div class="kp-loading" role="status" aria-live="polite">
            <div class="big"><i class="fas fa-file-excel"></i></div>
            <h1 class="h5 fw-bold mb-2">Membuat File Excel...</h1>
            <p class="text-muted small mb-4">Mohon tunggu sebentar, sistem sedang menyusun Berita Acara Rekonsiliasi. Setiap perusahaan mendapat satu sheet berisi hasil rekon Januari sampai Desember.</p>

            <div class="spinner-border text-success" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-3 mb-0 text-success fw-bold" id="status-text">Memproses Data...</p>
        </div>
    </div>

    <script>
        // Ambil data JSON dari PHP
        const rawData = <?php echo json_encode($data_rekon); ?>;
        const TAHUN = <?php echo (int)$tahun; ?>;

        // ===== Isi dokumen: diatur admin di menu Pengaturan (portal admin), bukan di kode ini =====
        const JUDUL_1 = <?= pengaturan_js($set_bar['judul_1']) ?>;
        const JUDUL_2 = <?= pengaturan_js($set_bar['judul_2']) ?>;
        const JUDUL_3 = <?= pengaturan_js($set_bar['judul_3']) ?>;   // nama perusahaan ditambahkan di belakangnya
        const KOTA_TTD = <?= pengaturan_js($set_bar['kota_ttd']) ?>;
        const JABATAN_1 = <?= pengaturan_js($set_bar['jabatan_1']) ?>;   // jabatan penandatangan Pihak Pertama, baris 1
        const JABATAN_2 = <?= pengaturan_js($set_bar['jabatan_2']) ?>;   // jabatan penandatangan Pihak Pertama, baris 2
        const PEJABAT_BPJS = <?= pengaturan_js($set_bar['pejabat_bpjs']) ?>;   // nama penandatangan Pihak Pertama
        const NAMA_BULAN = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

        // Nama sheet Excel: maksimal 31 karakter, tanpa \ / ? * [ ] : dan tidak boleh kembar
        function namaSheet(nama, terpakai) {
            let n = String(nama || 'Tanpa Nama').replace(/[\\\/\?\*\[\]:]/g, ' ').replace(/\s+/g, ' ').trim().substring(0, 31).trim() || 'Tanpa Nama';
            let kandidat = n, i = 2;
            while (terpakai.has(kandidat.toLowerCase())) { const akhir = ' (' + i++ + ')'; kandidat = n.substring(0, 31 - akhir.length).trim() + akhir; }
            terpakai.add(kandidat.toLowerCase());
            return kandidat;
        }

        // Satu sheet = satu perusahaan, berisi baris Januari - Desember (bulan yang ada datanya)
        function buatSheet(workbook, nama, baris, terpakai) {
            const sheet = workbook.addWorksheet(namaSheet(nama, terpakai), { pageSetup: { orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0, paperSize: 9 } });
            const TEPI = { top: { style: 'thin' }, left: { style: 'thin' }, bottom: { style: 'thin' }, right: { style: 'thin' } };
            const huruf = { name: 'Arial', size: 10 };
            [5, 14, 9, 16, 16, 10, 16, 16, 9, 16, 16, 14].forEach((w, i) => { sheet.getColumn(i + 1).width = w; });

            // Judul
            [[1, JUDUL_1], [2, JUDUL_2], [3, JUDUL_3 + ' ' + nama]].forEach(([r, teks]) => {
                sheet.mergeCells(r, 1, r, 12);
                const c = sheet.getCell(r, 1); c.value = teks; c.font = { name: 'Arial', size: 11, bold: true }; c.alignment = { horizontal: 'center', vertical: 'middle' };
            });

            // Header tabel (2 baris) + baris nomor kolom
            sheet.mergeCells('A5:A6'); sheet.mergeCells('B5:B6');
            sheet.mergeCells('C5:E5'); sheet.mergeCells('F5:H5'); sheet.mergeCells('I5:L5');
            const h1 = { A5: 'No', B5: 'Bulan', C5: 'Data BPJS Kesehatan', F5: 'Data Badan Usaha', I5: 'Data Hasil Rekonsiliasi' };
            const h2 = ['Jml. Pekerja', 'Tagihan Iuran', 'Iuran Dibayar', 'Jml. Pekerja', 'Tagihan Iuran', 'Iuran Dibayar', 'Jml. Pekerja', 'Tagihan Iuran', 'Koreksi Tagihan', 'Lebih/Kurang Bayar'];
            Object.entries(h1).forEach(([k, v]) => { sheet.getCell(k).value = v; });
            h2.forEach((v, i) => { sheet.getCell(6, i + 3).value = v; });
            const nomor = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, '11 = 10 - 4', '12 = 10 - 8'];
            nomor.forEach((v, i) => { sheet.getCell(7, i + 1).value = v; });
            for (let r = 5; r <= 7; r++) for (let c = 1; c <= 12; c++) {
                const cell = sheet.getCell(r, c); cell.border = TEPI;
                cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                cell.font = r === 7 ? { name: 'Arial', size: 9, italic: true } : { name: 'Arial', size: 10, bold: true };
            }
            sheet.getRow(6).height = 30;

            // Isi data
            const mulai = 8; let totD = 0, totE = 0, totG = 0, totH = 0, totJ = 0, totK = 0, totL = 0;
            baris.forEach((row, i) => {
                const r = mulai + i;
                const jb = parseInt(row.jml_pekerja_bpjs) || 0, d = parseFloat(row.tagihan_iuran_bpjs) || 0, e = parseFloat(row.iuran_dibayar_bpjs) || 0;
                const ju = parseInt(row.jml_pekerja_bu) || 0, g = parseFloat(row.tagihan_iuran_bu) || 0, h = parseFloat(row.iuran_dibayar_bu) || 0;
                const jr = parseInt(row.jml_pekerja_rekonsiliasi) || 0, j = parseFloat(row.tagihan_iuran_rekonsiliasi) || 0;
                const k = j - d, l = j - h;   // kolom 11 = 10 - 4 ; kolom 12 = 10 - 8
                totD += d; totE += e; totG += g; totH += h; totJ += j; totK += k; totL += l;
                const nilai = [i + 1, row.bulan + ' ' + TAHUN, jb, d, e, ju, g, h, jr, j, { formula: 'J' + r + '-D' + r, result: k }, { formula: 'J' + r + '-H' + r, result: l }];
                nilai.forEach((v, c) => {
                    const cell = sheet.getCell(r, c + 1); cell.value = v; cell.border = TEPI; cell.font = huruf;
                    if ([4, 5, 7, 8, 10, 11, 12].includes(c + 1)) cell.numFmt = '#,##0';
                    cell.alignment = { vertical: 'middle', horizontal: [1, 3, 6, 9].includes(c + 1) ? 'center' : (c + 1 === 2 ? 'left' : 'right') };
                });
            });

            // Baris JUMLAH
            const rJ = mulai + baris.length, akhirData = rJ - 1;
            sheet.mergeCells(rJ, 1, rJ, 2);
            sheet.getCell(rJ, 1).value = 'JUMLAH';
            const jumlah = { 4: ['D', totD], 5: ['E', totE], 7: ['G', totG], 8: ['H', totH], 10: ['J', totJ], 11: ['K', totK], 12: ['L', totL] };
            for (let c = 1; c <= 12; c++) {
                const cell = sheet.getCell(rJ, c); cell.border = TEPI; cell.font = { name: 'Arial', size: 10, bold: true };
                if (jumlah[c]) { cell.value = { formula: 'SUM(' + jumlah[c][0] + mulai + ':' + jumlah[c][0] + akhirData + ')', result: jumlah[c][1] }; cell.numFmt = '#,##0'; cell.alignment = { horizontal: 'right', vertical: 'middle' }; }
                else cell.alignment = { horizontal: 'center', vertical: 'middle' };
            }

            // Keterangan hasil rekonsiliasi
            const hasil = totL > 0.5 ? 'kurang' : (totL < -0.5 ? 'lebih' : 'sesuai');
            const ket = sheet.getCell(rJ + 2, 1);
            ket.value = 'Ket: Rekon ' + hasil + ', hasil PDTT'; ket.font = { name: 'Arial', size: 10, italic: true, color: { argb: 'FFFF0000' } };

            // Tanda tangan
            const tgl = KOTA_TTD + ',';   // bulan dan tahun sengaja dikosongkan, diisi manual setelah dicetak
            const t = rJ + 5;
            const taruh = (r, c, teks, tebal) => { const cell = sheet.getCell(r, c); cell.value = teks; cell.font = { name: 'Arial', size: 10, bold: !!tebal }; };
            taruh(t, 7, tgl);
            taruh(t + 1, 3, 'PIHAK PERTAMA'); taruh(t + 1, 7, 'PIHAK KEDUA');
            taruh(t + 2, 3, JABATAN_1); taruh(t + 3, 3, JABATAN_2);
            taruh(t + 9, 3, PEJABAT_BPJS);
            sheet.views = [{ showGridLines: false }];
        }

        async function generateExcel() {
            if (rawData.length === 0) {
                alert("Belum ada data rekonsiliasi untuk diekspor!");
                window.close();
                return;
            }

            try {
                // 1. Kelompokkan data per perusahaan (sudah terurut Januari - Desember dari database)
                // Nama dianggap sama bila hanya berbeda spasi di ujung / spasi ganda / huruf besar-kecil
                const perPerusahaan = new Map();
                rawData.forEach(row => {
                    const tampil = String(row.nama_badan_usaha || '').replace(/\s+/g, ' ').trim() || 'Tanpa Nama';
                    const kunci = tampil.toLowerCase();
                    if (!perPerusahaan.has(kunci)) perPerusahaan.set(kunci, { nama: tampil, baris: [] });
                    perPerusahaan.get(kunci).baris.push(row);
                });

                // 2. Satu sheet per perusahaan
                const workbook = new ExcelJS.Workbook();
                workbook.creator = 'SIMONEV BPJS Cabang Makassar';
                workbook.created = new Date();
                const terpakai = new Set();
                perPerusahaan.forEach(grup => buatSheet(workbook, grup.nama, grup.baris, terpakai));

                // 3. Simpan dan unduh
                document.getElementById('status-text').innerText = "Berhasil! Mengunduh file...";
                const buffer = await workbook.xlsx.writeBuffer();
                const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
                saveAs(blob, 'Berita_Acara_Rekonsiliasi_' + TAHUN + '.xlsx');

                // Tutup tab otomatis setelah 2 detik
                setTimeout(() => { window.close(); }, 2000);

            } catch (error) {
                console.error("Gagal membuat Excel:", error);
                document.getElementById('status-text').innerText = "Terjadi Kesalahan!";
                document.getElementById('status-text').classList.replace('text-success', 'text-danger');
                alert("Terjadi kesalahan saat membuat file Excel.");
            }
        }

        // Jalankan fungsi saat halaman dimuat
        window.onload = () => {
            setTimeout(generateExcel, 1000); // Jeda 1 detik agar animasi loading terlihat
        };
    </script>
</body>
</html>