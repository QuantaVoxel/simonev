<?php

declare(strict_types=1);

namespace App\Controllers\Kepesertaan;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Models\RekapPdtt;
use App\Services\PdttService;
use InvalidArgumentException;
use Throwable;

/**
 * Controller Rekonsiliasi PDTT (VLOOKUP Excel Multi-Bulan & Berita Acara Rekonsiliasi).
 */
final class RekapPdttController extends Controller
{
    private readonly RekapPdtt $rekap;

    private readonly PdttService $pdttService;

    public function __construct(
        View $view,
        Session $session,
        ?RekapPdtt $rekap = null,
        ?PdttService $pdttService = null,
    ) {
        parent::__construct($view, $session);
        $this->rekap = $rekap ?? new RekapPdtt();
        $this->pdttService = $pdttService ?? new PdttService($this->rekap);
    }

    public function index(Request $request): Response
    {
        $tahunSekarang = (int) date('Y');
        $rawTahun = (int) $request->query('tahun', $tahunSekarang);
        $tahunPilih = ($rawTahun >= 2000 && $rawTahun <= 2100) ? $rawTahun : $tahunSekarang;

        $opsiTahun = $this->rekap->getAvailableYears($tahunSekarang);
        if (!in_array($tahunPilih, $opsiTahun, true)) {
            $opsiTahun[] = $tahunPilih;
            rsort($opsiTahun);
        }

        $barData = $this->rekap->groupByBadanUsahaForYear($tahunPilih);
        $aturan = $this->pdttService->getAturanIuran();

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $tahunOptionsHtml = '';
        foreach ($opsiTahun as $tahunOpt) {
            $y = (int) $tahunOpt;
            $selected = $y === $tahunPilih ? ' selected' : '';
            $tahunOptionsHtml .= '<option value="' . $y . '"' . $selected . '>' . $y . '</option>';
        }

        $pageActions = '<a href="' . $esc(Url::to('/kepesertaan/badan-usaha')) . '" class="smv-btn smv-btn-outline">'
            . '<i class="fa-solid fa-building" aria-hidden="true"></i>'
            . '<span>Master BU</span>'
            . '</a>'
            . '<a href="' . $esc(Url::to('/kepesertaan/panduan')) . '" class="smv-btn smv-btn-ghost">'
            . '<i class="fa-solid fa-circle-question" aria-hidden="true"></i>'
            . '<span>Panduan</span>'
            . '</a>'
            . '<form action="' . $esc(Url::to('/kepesertaan/rekonsiliasi/cetak-excel')) . '" method="get" class="d-flex align-items-center gap-2 m-0">'
            . '<label for="tahunCetak" class="visually-hidden">Tahun BAR</label>'
            . '<select name="tahun" id="tahunCetak" class="form-select form-select-sm w-auto" title="Tahun yang dicantumkan di BAR">'
            . $tahunOptionsHtml
            . '</select>'
            . '<button type="submit" class="smv-btn smv-btn-primary">'
            . '<i class="fa-solid fa-file-excel" aria-hidden="true"></i>'
            . '<span>Cetak ke Excel</span>'
            . '</button>'
            . '</form>';

        $extraScripts = '<script src="' . $esc(Url::to('/assets/vendor/sheetjs/xlsx.full.min.js')) . '"></script>' . "\n"
            . '    <script src="' . $esc(Url::to('/assets/js/kepesertaan.js')) . '"></script>';

        $namaPerKunci = [];
        foreach ($barData['kelompok'] as $kunci => $grup) {
            $namaPerKunci[$kunci] = (string) ($grup['nama'] ?? '');
        }

        return $this->view('kepesertaan/rekap_pdtt', [
            'pageTitle' => 'Rekonsiliasi PDTT Badan Usaha',
            'pageSubtitle' => 'Cocokkan data NIK/Nomor Kartu secara massal, hitung selisih iuran, dan simpan ke Berita Acara Rekonsiliasi.',
            'pageActions' => $pageActions,
            'extraScripts' => $extraScripts,
            'breadcrumbs' => [
                'Kepesertaan — PDTT' => '/kepesertaan',
                'Data Perusahaan' => '/kepesertaan/badan-usaha',
                'Form Rekonsiliasi (PDTT)' => null,
            ],
            'activeDivisi' => 'kepesertaan',
            'currentPath' => '/kepesertaan/rekonsiliasi',
            'tahunPilih' => $tahunPilih,
            'opsiTahun' => $opsiTahun,
            'kelompok' => $barData['kelompok'],
            'totals' => $barData['totals'],
            'aturan' => [
                'umk' => $aturan['umk'],
                'batasAtas' => $aturan['batas_atas'],
                'tarif' => $aturan['tarif'],
                'tarifPersen' => $aturan['tarif_persen'],
            ],
            'barDetail' => [
                'tahun' => $tahunPilih,
                'nama' => $namaPerKunci,
                'bulan' => $barData['detailBulan'],
            ],
        ]);
    }

    public function storeMany(Request $request): Response
    {
        $namaBu = trim((string) $request->input('nama_bu_banyak', ''));
        $rawTahun = $request->input('tahun_banyak', 0);
        $tahunSimpan = is_numeric($rawTahun) ? (int) $rawTahun : 0;
        $rawBulan = $request->input('data_bulan', '');

        if (is_array($rawBulan)) {
            $dataBulan = $rawBulan;
        } else {
            $decoded = json_decode((string) $rawBulan, true);
            $dataBulan = is_array($decoded) ? $decoded : [];
        }

        $redirectTahun = ($tahunSimpan >= 2000 && $tahunSimpan <= 2100) ? $tahunSimpan : (int) date('Y');
        $userId = (int) ($this->session->get('user_id') ?? 0);

        try {
            $result = $this->pdttService->simpanBarBanyakBulan(
                $namaBu,
                $tahunSimpan,
                $dataBulan,
                $userId > 0 ? $userId : null
            );
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
            }

            return $this->redirect(
                '/kepesertaan/rekonsiliasi?tahun=' . $redirectTahun,
                'flash_err',
                $e->getMessage()
            );
        } catch (Throwable) {
            $errMsg = 'Gagal menyimpan hasil rekonsiliasi ke database. Periksa koneksi dan coba lagi.';
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $errMsg], 500);
            }

            return $this->redirect(
                '/kepesertaan/rekonsiliasi?tahun=' . $redirectTahun,
                'flash_err',
                $errMsg
            );
        }

        $msg = 'Hasil VLOOKUP untuk "' . trim((string) preg_replace('/\s+/', ' ', $namaBu))
            . '" disimpan ke Berita Acara Rekonsiliasi: '
            . $result['inserted'] . ' bulan ditambahkan'
            . ($result['updated'] > 0 ? ', ' . $result['updated'] . ' bulan diperbarui (sudah ada sebelumnya)' : '')
            . '.';

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => $msg,
                'inserted' => $result['inserted'],
                'updated' => $result['updated'],
                'id_bu' => $result['id_bu'],
                'saved_months' => $result['saved_months'],
            ]);
        }

        return $this->redirect(
            '/kepesertaan/rekonsiliasi?tahun=' . $redirectTahun,
            'flash_ok',
            $msg
        );
    }

    public function destroy(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $existing = $id > 0 ? $this->rekap->findById($id) : null;
        $fallbackTahun = (int) $request->input('tahun', $request->query('tahun', date('Y')));
        if ($fallbackTahun < 2000 || $fallbackTahun > 2100) {
            $fallbackTahun = (int) date('Y');
        }

        if ($existing === null) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => 'Baris Berita Acara Rekonsiliasi tidak ditemukan.'], 404);
            }

            return $this->redirect(
                '/kepesertaan/rekonsiliasi?tahun=' . $fallbackTahun,
                'flash_err',
                'Baris Berita Acara Rekonsiliasi tidak ditemukan.'
            );
        }

        $tahun = (int) ($existing['tahun'] ?? $fallbackTahun);
        if ($tahun < 2000 || $tahun > 2100) {
            $tahun = $fallbackTahun;
        }

        $this->rekap->deleteById($id);
        $msg = 'Data rekonsiliasi ' . (string) ($existing['nama_badan_usaha'] ?? '')
            . ' bulan ' . (string) ($existing['bulan'] ?? '')
            . ' berhasil dihapus dari BAR.';

        if ($request->expectsJson()) {
            return $this->json(['ok' => true, 'message' => $msg]);
        }

        return $this->redirect(
            '/kepesertaan/rekonsiliasi?tahun=' . $tahun,
            'flash_ok',
            $msg
        );
    }
}
