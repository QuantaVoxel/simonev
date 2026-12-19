<?php
// Status kelengkapan data tiap faskes (FKTP dan FKRTL). Dihitung terpisah untuk SETIAP faskes dari isi datanya sendiri,
// bukan persentase global. Dipakai oleh Daftar, Detail/Checklist, Rekap, dan Dashboard.
//
// Aturan:  total    = jumlah persyaratan wajib faskes tersebut
//          terisi   = persyaratan yang sudah diperiksa (diisi Ada/Tidak Ada)
//          terpenuhi= persyaratan yang hasilnya Ada
//   Belum Dicek          : belum ada satu pun yang diperiksa
//   Sedang dalam Proses  : sebagian sudah diperiksa, sebagian belum  -> persen = terisi / total
//   Belum Lengkap        : semua sudah diperiksa, tetapi ada yang Tidak Ada -> persen = terpenuhi / total
//   Lengkap              : semua sudah diperiksa dan semuanya terpenuhi    -> 100%
const KL_STATUS = [
    'LENGKAP'       => ['label' => 'Lengkap',             'warna' => 'success',   'hex' => '#198754', 'tampil' => 'Kelengkapan'],
    'BELUM_LENGKAP' => ['label' => 'Belum Lengkap',       'warna' => 'danger',    'hex' => '#dc3545', 'tampil' => 'Kelengkapan'],
    'BELUM_DICEK'   => ['label' => 'Belum Dicek',         'warna' => 'secondary', 'hex' => '#6c757d', 'tampil' => 'Progres'],
    'PROSES'        => ['label' => 'Sedang dalam Proses', 'warna' => 'warning',   'hex' => '#ffc107', 'tampil' => 'Progres pemeriksaan'],
];

function kl_status(int $total, int $terisi, int $terpenuhi): array {
    if ($total <= 0 || $terisi <= 0)  { $s = 'BELUM_DICEK';   $p = 0;   $ket = 'Pemeriksaan belum dilakukan'; }
    elseif ($terisi < $total)         { $s = 'PROSES';         $p = min(99, (int)round($terisi / $total * 100));    $ket = "$terisi dari $total persyaratan sudah diperiksa"; }
    elseif ($terpenuhi >= $total)     { $s = 'LENGKAP';        $p = 100; $ket = "Seluruh $total persyaratan terpenuhi"; }
    else                              { $s = 'BELUM_LENGKAP';  $p = min(99, (int)round($terpenuhi / $total * 100)); $ket = "$terpenuhi dari $total persyaratan terpenuhi"; }
    return ['status' => $s, 'persen' => $p, 'total' => $total, 'terisi' => max(0, $terisi), 'terpenuhi' => max(0, $terpenuhi), 'ket' => $ket];
}

// Butir FKTP yang dihitung sebagai persyaratan wajib: dokumen, alat, obat, komitmen.
// Dikecualikan: butir ringkasan/angka (Tim, Jumlah ..., Belum Diisi, ...), USG (bergantung kepemilikan), dan butir yang diberi wajib=0.
function kl_butir_fktp(PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $punyaWajib = (bool)$pdo->query("SHOW COLUMNS FROM rk_item LIKE 'wajib'")->fetch();
    $rows = $pdo->query("SELECT id,kelompok,nama FROM rk_item WHERE kelompok IN ('DOKUMEN','ALAT','OBAT','KOMITMEN')" . ($punyaWajib ? ' AND wajib=1' : ''))->fetchAll();
    $cache = [];
    foreach ($rows as $r) {
        if ($r['kelompok'] === 'DOKUMEN' && preg_match('/^(tim|layanan tambahan|belum diisi|nilai rekredensialing|nama input)\b|^jumlah/iu', trim((string)$r['nama']))) continue;
        $cache[] = (int)$r['id'];
    }
    return $cache;
}

// Hitung status kelengkapan. $ids = daftar id faskes (null = semua faskes jenis tersebut). Hasil: [id faskes => kl_status()]
function kl_hitung(PDO $pdo, string $jenis, ?array $ids = null, ?int $tahun = null): array {
    if ($ids === null) { $th = $tahun ?? tahun_aktif(); $s = $pdo->prepare('SELECT id FROM rk_faskes WHERE jenis=? AND tahun=?'); $s->execute([$jenis, $th]); $ids = $s->fetchAll(PDO::FETCH_COLUMN); }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return [];
    $in = implode(',', $ids); $out = [];

    if ($jenis === 'FKRTL') {
        try {
            $cnt = $pdo->query("SELECT bagian, COUNT(*) FROM rk_fkrtl_item WHERE tipe='INPUT' GROUP BY bagian")->fetchAll(PDO::FETCH_KEY_PAIR);
            $lay = []; foreach ($pdo->query("SELECT faskes_id, bagian FROM rk_fkrtl_layanan WHERE faskes_id IN ($in)") as $r) $lay[(int)$r['faskes_id']][$r['bagian']] = true;
            $isi = []; foreach ($pdo->query("SELECT n.faskes_id, i.bagian, COUNT(*) terisi, SUM(n.nilai='ADA') ada FROM rk_fkrtl_nilai n
                        JOIN rk_fkrtl_item i ON i.id=n.item_id AND i.tipe='INPUT' WHERE n.faskes_id IN ($in) AND n.nilai IN ('ADA','TIDAK') GROUP BY n.faskes_id, i.bagian") as $r)
                $isi[(int)$r['faskes_id']][$r['bagian']] = [(int)$r['terisi'], (int)$r['ada']];
        } catch (Throwable $ex) { foreach ($ids as $id) $out[$id] = kl_status(0, 0, 0); return $out; }
        foreach ($ids as $id) {
            $t = $a = $d = 0;
            foreach ($cnt as $b => $n) {
                if ($b !== 'A' && empty($lay[$id][$b])) continue;      // bagian A selalu wajib; B-E hanya bila layanannya diselenggarakan
                $t += (int)$n; [$ti, $ad] = $isi[$id][$b] ?? [0, 0]; $a += $ti; $d += $ad;
            }
            $out[$id] = kl_status($t, $a, $d);
        }
        return $out;
    }

    $butir = kl_butir_fktp($pdo); $total = count($butir);
    $agg = [];
    if ($total) {
        $ib = implode(',', $butir);
        foreach ($pdo->query("SELECT fi.faskes_id, COUNT(*) terisi,
                    SUM(CASE WHEN i.kelompok IN ('ALAT','OBAT','KOMITMEN') THEN fi.nilai='ADA' ELSE LOWER(TRIM(fi.nilai)) NOT IN ('0','tidak ada','tidak') END) terpenuhi
                FROM rk_faskes_item fi JOIN rk_item i ON i.id=fi.item_id
                WHERE fi.faskes_id IN ($in) AND fi.item_id IN ($ib) AND TRIM(fi.nilai)<>'' GROUP BY fi.faskes_id") as $r)
            $agg[(int)$r['faskes_id']] = [(int)$r['terisi'], (int)$r['terpenuhi']];
    }
    foreach ($ids as $id) { [$ti, $tp] = $agg[$id] ?? [0, 0]; $out[$id] = kl_status($total, $ti, $tp); }
    return $out;
}

function kl_ringkas(array $map): array {
    $r = array_fill_keys(array_keys(KL_STATUS), 0);
    foreach ($map as $k) $r[$k['status']]++;
    return $r;
}

function kl_badge(array $k): string {
    $s = KL_STATUS[$k['status']];
    return '<span class="badge text-bg-' . $s['warna'] . '"><span style="display:inline-block;width:.55rem;height:.55rem;border-radius:50%;background:#fff;opacity:.85;margin-right:.35rem"></span>' . e($s['label']) . '</span>';
}

function kl_bar(array $k, string $tinggi = '8px'): string {
    $s = KL_STATUS[$k['status']];
    return '<div class="progress" style="height:' . $tinggi . '" role="progressbar" aria-valuenow="' . (int)$k['persen'] . '" aria-valuemin="0" aria-valuemax="100">'
         . '<div class="progress-bar" style="width:' . (int)$k['persen'] . '%;background:' . $s['hex'] . '"></div></div>';
}

// Sel ringkas untuk tabel daftar: label berwarna + persentase + progress bar
function kl_cell(array $k): string {
    $teks = $k['status'] === 'BELUM_DICEK' ? '<span class="small text-muted">belum diperiksa</span>' : '<span class="small fw-semibold">' . (int)$k['persen'] . '%</span>';
    return '<div style="min-width:140px" title="' . e($k['ket']) . '"><div class="d-flex justify-content-between align-items-center mb-1 gap-2">' . kl_badge($k) . $teks . '</div>' . kl_bar($k, '6px') . '</div>';
}

// Kartu besar untuk halaman detail/checklist satu faskes
function kl_card(array $k): string {
    $s = KL_STATUS[$k['status']];
    $angka = $k['status'] === 'BELUM_DICEK' ? '&ndash;' : (int)$k['persen'] . '%';
    $keterangan = $k['status'] === 'BELUM_DICEK' ? 'Pemeriksaan belum dilakukan.' : e($s['tampil']) . ': ' . e($k['ket']) . '.';
    $rinci = $k['total'] > 0 ? ' <span class="text-muted">Diperiksa ' . $k['terisi'] . '/' . $k['total'] . ' &middot; terpenuhi ' . $k['terpenuhi'] . '/' . $k['total'] . '.</span>' : '';
    return '<div class="card p-3 mb-3 border-start border-4 border-' . $s['warna'] . '"><div class="d-flex align-items-center gap-3 flex-wrap">'
         . '<div class="fs-2 fw-bold lh-1" style="min-width:4.2rem">' . $angka . '</div><div class="flex-grow-1" style="min-width:220px">'
         . '<div class="mb-1">' . kl_badge($k) . ' <span class="small ms-1">' . $keterangan . $rinci . '</span></div>' . kl_bar($k, '12px') . '</div></div></div>';
}
