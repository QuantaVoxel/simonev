<?php

declare(strict_types=1);

namespace App\Controllers\Pkp;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Enums\PkpModule;

final class PkpController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $rawModul = $request->query('modul', $request->query('module'));
        $modulInput = is_string($rawModul) ? trim($rawModul) : '';

        if ($modulInput === '') {
            return $this->renderLanding($request);
        }

        $module = PkpModule::tryFromInput($modulInput);
        if ($module === null) {
            return $this->redirect(
                '/pkp',
                'flash_err',
                'Sub-modul PKP tidak ditemukan. Silakan pilih salah satu modul layanan yang tersedia.'
            );
        }

        return $this->renderWorkspace($request, $module);
    }

    public function rekapBu(Request $request): Response
    {
        [$tahun, $bulan] = $this->resolvePeriod($request);

        return $this->view('pkp/rekap_bu', [
            'pageTitle' => 'Rekap Alihsegmen PPU BU',
            'pageSubtitle' => 'Monitoring pengiriman WA Blast dan capaian iuran terkumpul per petugas telekolekting berdasarkan periode.',
            'pageActions' => $this->backToPkpAction(),
            'extraScripts' => $this->pkpScriptTag(),
            'breadcrumbs' => [
                'PKP — SiBlast' => '/pkp',
                'Rekap PPU BU' => null,
            ],
            'activeDivisi' => 'pkp',
            'currentPath' => '/pkp/rekap-bu',
            'currentQuery' => [],
            'periodeTahun' => $tahun,
            'periodeBulan' => $bulan,
            'availableYears' => $this->availableYears($tahun),
            'bulanList' => self::bulanList(),
        ]);
    }

    public function rekapPn(Request $request): Response
    {
        [$tahun, $bulan] = $this->resolvePeriod($request);

        return $this->view('pkp/rekap_pn', [
            'pageTitle' => 'Rekap Alihsegmen PPU PN',
            'pageSubtitle' => 'Monitoring pengiriman WA Alihsegmen PPU PN dan akumulasi penerimaan iuran per periode.',
            'pageActions' => $this->backToPkpAction(),
            'extraScripts' => $this->pkpScriptTag(),
            'breadcrumbs' => [
                'PKP — SiBlast' => '/pkp',
                'Rekap PPU PN' => null,
            ],
            'activeDivisi' => 'pkp',
            'currentPath' => '/pkp/rekap-pn',
            'currentQuery' => [],
            'periodeTahun' => $tahun,
            'periodeBulan' => $bulan,
            'availableYears' => $this->availableYears($tahun),
            'bulanList' => self::bulanList(),
        ]);
    }

    public function lunas(Request $request): Response
    {
        $rawModule = strtolower(trim((string) $request->query('modul', $request->query('module', 'all'))));
        $selectedModule = 'all';
        if ($rawModule !== '' && $rawModule !== 'all') {
            $resolved = PkpModule::tryFromInput($rawModule);
            if ($resolved !== null) {
                $selectedModule = $resolved->value;
            }
        }

        $searchQuery = trim((string) $request->query('q', ''));

        return $this->view('pkp/lunas', [
            'pageTitle' => 'Menu LUNAS — Daftar Pelunasan',
            'pageSubtitle' => 'Rekapitulasi peserta yang telah melakukan pelunasan iuran lintas 3 sub-modul PKP.',
            'pageActions' => $this->backToPkpAction(),
            'extraScripts' => $this->pkpScriptTag(),
            'breadcrumbs' => [
                'PKP — SiBlast' => '/pkp',
                'Menu LUNAS' => null,
            ],
            'activeDivisi' => 'pkp',
            'currentPath' => '/pkp/lunas',
            'currentQuery' => [],
            'selectedModule' => $selectedModule,
            'searchQuery' => $searchQuery,
            'moduleOptions' => [
                ['value' => 'all', 'label' => 'Semua Sub-Modul (Gabungan)'],
                ['value' => PkpModule::Siblast->value, 'label' => PkpModule::Siblast->label()],
                ['value' => PkpModule::Autodebit->value, 'label' => PkpModule::Autodebit->label()],
                ['value' => PkpModule::Rehab->value, 'label' => PkpModule::Rehab->label()],
            ],
        ]);
    }

    private function backToPkpAction(): string
    {
        $esc = static fn (string $value): string => htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        return '<a href="' . $esc(Url::to('/pkp')) . '" class="smv-btn smv-btn-ghost">'
            . '<i class="fa-solid fa-arrow-left" aria-hidden="true"></i>'
            . '<span>Beranda Modul</span>'
            . '</a>';
    }

    private function pkpScriptTag(): string
    {
        $esc = static fn (string $value): string => htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        return '<script src="' . $esc(Url::to('/assets/js/pkp.js')) . '"></script>';
    }

    /** @return array{0: int, 1: int} */
    private function resolvePeriod(Request $request): array
    {
        $rawTahun = $request->query('tahun');
        $rawBulan = $request->query('bulan');

        $tahun = is_numeric($rawTahun) ? (int) $rawTahun : (int) date('Y');
        $bulan = is_numeric($rawBulan) ? (int) $rawBulan : (int) date('n');

        if ($tahun < 2020 || $tahun > 2100) {
            $tahun = (int) date('Y');
        }
        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) date('n');
        }

        return [$tahun, $bulan];
    }

    /** @return array<int, int> */
    private function availableYears(int $selectedTahun): array
    {
        $currentYear = (int) date('Y');
        $start = min(2024, $currentYear - 1, $selectedTahun);
        $end = max(2027, $currentYear + 1, $selectedTahun);
        $start = max(2020, $start);
        $end = min(2100, $end);

        return range($start, $end);
    }

    /** @return array<int, string> */
    public static function bulanList(): array
    {
        return [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];
    }

    private function renderLanding(Request $request): Response
    {
        $modules = [
            [
                'key' => PkpModule::Siblast->value,
                'number' => 'Modul 01',
                'title' => 'SiBlast-WE (Alihsegment)',
                'description' => 'Blast pesan penagihan tunggakan iuran masa transisi alih segmentasi PBPU secara massal, lengkap dengan nominal tagihan & kode VA.',
                'url' => '/pkp?modul=siblast',
                'icon' => 'fa-solid fa-paper-plane',
                'card_class' => 'is-pkp',
                'badge_class' => 'smv-badge-success',
            ],
            [
                'key' => PkpModule::Autodebit->value,
                'number' => 'Modul 02',
                'title' => 'SiBlast-AutoDebit',
                'description' => 'Blast pesan sosialisasi pendaftaran pembayaran iuran otomatis via rekening bank (Mandiri/BNI/BRI/BCA) atau Mobile JKN.',
                'url' => '/pkp?modul=autodebit',
                'icon' => 'fa-solid fa-credit-card',
                'card_class' => 'is-yanfaskes',
                'badge_class' => 'smv-badge-info',
            ],
            [
                'key' => PkpModule::Rehab->value,
                'number' => 'Modul 03',
                'title' => 'SiBlast-REHAB',
                'description' => 'Blast pesan informasi cicilan tunggakan 4 s.d. 24 bulan (Rencana Pembayaran Bertahap) bagi peserta PBPU.',
                'url' => '/pkp?modul=rehab',
                'icon' => 'fa-solid fa-handshake-angle',
                'card_class' => 'is-admin',
                'badge_class' => 'smv-badge-neutral',
            ],
        ];

        return $this->view('pkp/index', [
            'pageTitle' => 'Beranda Modul PKP — SiBlast',
            'pageSubtitle' => 'Pilih sub-modul layanan blast penagihan atau akses rekapitulasi PPU BU, PPU PN, dan Menu LUNAS.',
            'breadcrumbs' => ['PKP — SiBlast' => null],
            'activeDivisi' => 'pkp',
            'currentPath' => '/pkp',
            'currentQuery' => $request->query(),
            'modules' => $modules,
        ]);
    }

    private function renderWorkspace(Request $request, PkpModule $module): Response
    {
        $meta = $this->moduleMeta($module);
        $esc = static fn (string $value): string => htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $pageActions = '<a href="' . $esc(Url::to('/pkp')) . '" class="smv-btn smv-btn-ghost">'
            . '<i class="fa-solid fa-arrow-left" aria-hidden="true"></i>'
            . '<span>Beranda Modul</span>'
            . '</a>';

        $extraScripts = '<script src="' . $esc(Url::to('/assets/vendor/sheetjs/xlsx.full.min.js')) . '"></script>' . "\n"
            . '    <script src="' . $esc(Url::to('/assets/js/pkp.js')) . '"></script>';

        return $this->view('pkp/workspace', [
            'pageTitle' => 'Modul ' . $module->fullLabel(),
            'pageSubtitle' => $meta['subtitle'],
            'pageActions' => $pageActions,
            'extraScripts' => $extraScripts,
            'breadcrumbs' => [
                'PKP — SiBlast' => '/pkp',
                $module->fullLabel() => null,
            ],
            'activeDivisi' => 'pkp',
            'currentPath' => '/pkp',
            'currentQuery' => ['modul' => $module->value],
            'moduleKey' => $module->value,
            'moduleLabel' => $module->fullLabel(),
            'moduleMeta' => $meta,
            'defaultTemplates' => self::defaultTemplates(),
            'mailEnabled' => (bool) Config::get('mail.enabled', false),
            'periodeTahun' => (int) date('Y'),
            'periodeBulan' => (int) date('n'),
        ]);
    }

    /** @return array{title: string, subtitle: string, icon: string, badge: string, emailSubjectPrefix: string} */
    private function moduleMeta(PkpModule $module): array
    {
        return match ($module) {
            PkpModule::Siblast => [
                'title' => 'SiBlast-WE (Alihsegment)',
                'subtitle' => 'Blast pesan tunggakan iuran masa transisi alih segmentasi PBPU ke Badan Usaha.',
                'icon' => 'fa-solid fa-paper-plane',
                'badge' => 'Modul 01',
                'emailSubjectPrefix' => $module->emailSubjectPrefix(),
            ],
            PkpModule::Autodebit => [
                'title' => 'SiBlast-AutoDebit',
                'subtitle' => 'Sosialisasi pendaftaran pembayaran iuran otomatis bulanan via bank atau Mobile JKN.',
                'icon' => 'fa-solid fa-credit-card',
                'badge' => 'Modul 02',
                'emailSubjectPrefix' => $module->emailSubjectPrefix(),
            ],
            PkpModule::Rehab => [
                'title' => 'SiBlast-REHAB',
                'subtitle' => 'Informasi keringanan cicilan tunggakan 4 s.d. 24 bulan melalui program REHAB.',
                'icon' => 'fa-solid fa-handshake-angle',
                'badge' => 'Modul 03',
                'emailSubjectPrefix' => $module->emailSubjectPrefix(),
            ],
        };
    }

    /** @return array<string, string> */
    public static function defaultTemplates(): array
    {
        return [
            'siblast' => "Yth. Bapak/Ibu. *[nama peserta]* peserta JKN-KIS *BPJS Kesehatan*.\n\n"
                . "Kami menginfokan bahwa nomor kartu *[nomor kartu]* memiliki tunggakan Iuran PBPU (Mandiri) sebesar *[jumlah tagihan]*.\n\n"
                . "Tunggakan diatas adalah tunggakan saat masih sebagai peserta mandiri (membayar iuran sendiri), sebelum beralih ke perusahaan. Untuk mengecek tunggakan bisa melalui Aplikasi Mobile JKN pada Menu Lainnya lalu Info Iuran kemudian masukkan nomor *BPJS Kesehatan*.\n\n"
                . "Segera lakukan pembayaran di kanal pembayaran iuran (BRI, BCA, Indomaret, Tokopedia, Alfamart, PT Pos dan lain-lain).\n\n"
                . "Tunggakan bisa juga dibayar melalui mekanisme cicilan melalui Program Rencana Pembayaran Bertahap (REHAB) melalui Aplikasi Mobile JKN atau daftar langsung ke Kantor *BPJS Kesehatan* terdekat.\n\n"
                . "*Abaikan pesan ini jika sudah membayar iuran BPJS Kesehatan.*\n\n"
                . "Salam sehat *BPJS Kesehatan* 🙏",
            'autodebit' => "Yth. Bapak/Ibu. *[nama peserta]* peserta JKN-KIS BPJS Kesehatan Nomor Kartu *[nomor kartu]*\n\n"
                . "Bayarlah Iuran BPJS Kesehatan rutin setiap bulan. *Agar tidak lupa / terlambat membayar iuran, segera daftarkan pembayaran iuran BPJS Kesehatan Anda melalui Layanan AUTODEBIT yaitu penarikan otomatis dari rekening tabungan.*\n"
                . "Layanan AUTODEBIT dapat didaftarkan melalui *Bank Mandiri/BNI/BRI/BCA atau melalui Aplikasi Mobile JKN*.\n\n"
                . "*Pastikan saldo Tabungan diawal bulan tersedia cukup*, sebesar tagihan iuran *BPJS Kesehatan* agar berhasil dibayar otomatis dari rekening tabungan Bpk/Ibu..\n"
                . "*Abaikan pesan ini jika sudah membayar dan terdaftar layanan AUTODEBIT.*\n\n"
                . "Salam sehat *BPJS Kesehatan* 🙏",
            'rehab' => "Yth. Bapak/Ibu. *[nama peserta]* peserta JKN-KIS BPJS Kesehatan Nomor Kartu *[nomor kartu]*\n\n"
                . "Kami bermaksud menyampaikan informasi *keringanan dan kemudahan membayar tunggakan iuran BPJS Kesehatan melalui Rencana Pembayaran Bertahap (REHAB)* dengan cara mencicil tunggakan, khusus untuk Peserta yang menunggak 4 s/d 24 bulan dan *cicilannya rutin dibayarkan setiap bulan.*\n\n"
                . "Segera lakukan pembayaran di kanal pembayaran iuran *BPJS Kesehatan* (Bank Mandiri, BNI, BTN, BRI, BCA, Indomaret, Tokopedia, Alfamart, PT Pos dan lain-lain). Mohon membayar iuran secara rutin setiap bulan.\n"
                . "*Abaikan pesan ini jika sudah membayar iuran BPJS Kesehatan.*\n\n"
                . "Salam sehat *BPJS Kesehatan* 🙏",
        ];
    }
}
