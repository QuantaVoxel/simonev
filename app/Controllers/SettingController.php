<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Setting;
use Throwable;

final class SettingController extends Controller
{
    private readonly Setting $settings;

    public function __construct(
        View $view,
        Session $session,
        ?Setting $settings = null,
    ) {
        parent::__construct($view, $session);
        $this->settings = $settings ?? new Setting();
    }

    public function index(Request $request): Response
    {
        $values = $this->settings->all();
        $values['tarif_persen'] = str_replace('.', ',', $values['tarif_persen']);

        return $this->renderSettingsPage($values);
    }

    public function update(Request $request): Response
    {
        $aksi = (string) $request->input('aksi', 'simpan');

        if ($aksi === 'bawaan') {
            try {
                $this->settings->resetToDefaults();
                return $this->redirect(
                    '/pengaturan',
                    'flash_ok',
                    'Pengaturan berhasil dikembalikan ke nilai bawaan.'
                );
            } catch (Throwable) {
                return $this->redirect(
                    '/pengaturan',
                    'flash_err',
                    'Gagal mengembalikan pengaturan ke nilai bawaan. Periksa koneksi database.'
                );
            }
        }

        $raw = [
            'umk' => (string) $request->input('umk', ''),
            'batas_atas' => (string) $request->input('batas_atas', ''),
            'tarif_persen' => (string) $request->input('tarif', $request->input('tarif_persen', '')),
            'judul_1' => (string) $request->input('judul_1', ''),
            'judul_2' => (string) $request->input('judul_2', ''),
            'judul_3' => (string) $request->input('judul_3', ''),
            'kota_ttd' => (string) $request->input('kota_ttd', ''),
            'pejabat_bpjs' => (string) $request->input('pejabat_bpjs', ''),
            'jabatan_1' => (string) $request->input('jabatan_1', ''),
            'jabatan_2' => (string) $request->input('jabatan_2', ''),
        ];

        $umk = $this->parseRupiah($raw['umk']);
        $maks = $this->parseRupiah($raw['batas_atas']);
        $tarifText = str_replace(',', '.', trim($raw['tarif_persen']));

        $j1 = $this->sanitizeSingleLine($raw['judul_1']);
        $j2 = $this->sanitizeSingleLine($raw['judul_2']);
        $j3 = $this->sanitizeSingleLine($raw['judul_3']);
        $kota = $this->sanitizeSingleLine($raw['kota_ttd']);
        $pejabat = $this->sanitizeSingleLine($raw['pejabat_bpjs']);
        $jab1 = $this->sanitizeSingleLine($raw['jabatan_1']);
        $jab2 = $this->sanitizeSingleLine($raw['jabatan_2']);

        $error = $this->validate($umk, $maks, $tarifText, $j1, $j2, $j3, $kota, $pejabat, $jab1, $jab2);
        if ($error !== null) {
            return $this->renderSettingsPage($raw, $error, 422);
        }

        $persen = rtrim(rtrim(number_format((float) $tarifText, 2, '.', ''), '0'), '.');
        $userId = (int) ($this->session->get('user_id') ?? 0);
        $userName = (string) ($this->session->get('nama') ?? 'Admin');

        try {
            $this->settings->saveMany([
                'umk' => (string) $umk,
                'batas_atas' => (string) $maks,
                'tarif_persen' => $persen,
                'judul_1' => $j1,
                'judul_2' => $j2,
                'judul_3' => $j3,
                'kota_ttd' => $kota,
                'pejabat_bpjs' => $pejabat,
                'jabatan_1' => $jab1,
                'jabatan_2' => $jab2,
            ], $userId > 0 ? $userId : null, $userName);
        } catch (Throwable) {
            return $this->renderSettingsPage(
                $raw,
                'Pengaturan belum bisa disimpan. Periksa koneksi database dan tabel pengaturan.',
                500
            );
        }

        return $this->redirect(
            '/pengaturan',
            'flash_ok',
            'Pengaturan disimpan. Berlaku untuk perhitungan iuran PDTT dan Cetak ke Excel BAR berikutnya.'
        );
    }

    /**
     * @param array<string, string> $values
     */
    private function renderSettingsPage(array $values, string $error = '', int $status = 200): Response
    {
        return $this->view('settings/index', [
            'pageTitle' => 'Pengaturan Aplikasi',
            'pageSubtitle' => 'Aturan hitung iuran (UMK, batas atas, tarif) serta judul dan penandatangan Excel Berita Acara Rekonsiliasi.',
            'breadcrumbs' => ['Administrasi' => '/portal', 'Pengaturan' => null],
            'activeDivisi' => 'admin',
            'values' => $values,
            'defaults' => Setting::DEFAULTS,
            'lastUpdated' => $this->settings->lastUpdated(),
            'error' => $error,
        ], 'layouts/app', $status);
    }

    private function parseRupiah(string $raw): int
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if ($digits === '' || strlen($digits) > 12) {
            return -1;
        }

        return (int) $digits;
    }

    private function sanitizeSingleLine(string $raw): string
    {
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $raw) ?? '';
        return trim(preg_replace('/\s+/u', ' ', $cleaned) ?? '');
    }

    private function validate(
        int $umk,
        int $maks,
        string $tarifText,
        string $j1,
        string $j2,
        string $j3,
        string $kota,
        string $pejabat,
        string $jab1,
        string $jab2
    ): ?string {
        if ($umk < 100000 || $umk > 100000000) {
            return 'Batas bawah upah (UMK) harus antara Rp 100.000 dan Rp 100.000.000.';
        }
        if ($maks < $umk) {
            return 'Batas atas upah tidak boleh lebih kecil dari batas bawah (UMK).';
        }
        if ($maks > 1000000000) {
            return 'Batas atas upah terlalu besar (maksimal Rp 1.000.000.000).';
        }
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $tarifText) !== 1 || (float) $tarifText <= 0 || (float) $tarifText > 100) {
            return 'Tarif iuran harus lebih dari 0 dan paling besar 100 (persen), maksimal 2 angka desimal. Contoh: 5 atau 5,5.';
        }
        if ($j1 === '' || mb_strlen($j1) > 200) {
            return 'Judul baris 1 wajib diisi (maksimal 200 karakter).';
        }
        if ($j2 === '' || mb_strlen($j2) > 200) {
            return 'Judul baris 2 wajib diisi (maksimal 200 karakter).';
        }
        if ($j3 === '' || mb_strlen($j3) > 100) {
            return 'Judul baris 3 wajib diisi (maksimal 100 karakter).';
        }
        if ($kota === '' || mb_strlen($kota) > 60) {
            return 'Kota tanda tangan wajib diisi (maksimal 60 karakter).';
        }
        if ($pejabat === '' || mb_strlen($pejabat) > 100) {
            return 'Nama penandatangan wajib diisi (maksimal 100 karakter).';
        }
        if ($jab1 === '' || mb_strlen($jab1) > 100) {
            return 'Jabatan penandatangan baris 1 wajib diisi (maksimal 100 karakter).';
        }
        if ($jab2 === '' || mb_strlen($jab2) > 100) {
            return 'Jabatan penandatangan baris 2 wajib diisi (maksimal 100 karakter).';
        }

        return null;
    }
}
