<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\User;
use Throwable;

final class PortalController extends Controller
{
    private readonly User $users;

    public function __construct(
        View $view,
        Session $session,
        ?User $users = null,
    ) {
        parent::__construct($view, $session);
        $this->users = $users ?? new User();
    }

    public function index(Request $request): Response
    {
        $summary = [
            'total' => 0,
            'aktif' => 0,
            'nonaktif' => 0,
            'by_divisi' => [],
        ];
        $recentLogins = [];
        $dbVersion = 'Tidak tersedia';

        try {
            $summary = $this->users->summaryByDivision();
            $recentLogins = $this->users->recentLogins(6);
            $rawVersion = Database::connection()->query('SELECT VERSION()')->fetchColumn();
            if (is_string($rawVersion) && $rawVersion !== '') {
                $dbVersion = $rawVersion;
            }
        } catch (Throwable) {
            $dbVersion = 'Tidak terhubung';
        }

        $byDivisi = $summary['by_divisi'];

        $modules = [
            [
                'key' => 'pkp',
                'title' => 'PKP — SiBlast',
                'description' => 'Penagihan peserta, pesan SiBlast-WE, AutoDebit, REHAB, dan rekap PPU BU/PN.',
                'url' => '/pkp',
                'icon' => 'fa-solid fa-paper-plane',
                'active_users' => (int) ($byDivisi['pkp']['aktif'] ?? 0),
                'status_label' => 'Tahap Misi Berikutnya',
                'status_class' => 'smv-badge-info',
                'meta' => ((int) ($byDivisi['pkp']['aktif'] ?? 0)) . ' akun aktif',
            ],
            [
                'key' => 'kepesertaan',
                'title' => 'Kepesertaan — PDTT',
                'description' => 'Master Badan Usaha, Sub Unit, rekonsiliasi PDTT (VLOOKUP), dan cetak Excel BAR.',
                'url' => '/kepesertaan',
                'icon' => 'fa-solid fa-building-user',
                'active_users' => (int) ($byDivisi['kepesertaan']['aktif'] ?? 0),
                'status_label' => 'Tahap Misi Berikutnya',
                'status_class' => 'smv-badge-info',
                'meta' => ((int) ($byDivisi['kepesertaan']['aktif'] ?? 0)) . ' akun aktif',
            ],
            [
                'key' => 'yanfaskes',
                'title' => 'Yanfaskes — Rekredensialing',
                'description' => 'Checklist FKTP, FKRTL, Penunjang (Apotek/Lab/Optik), berkas, dan ekspor CSV/ZIP.',
                'url' => '/yanfaskes',
                'icon' => 'fa-solid fa-hospital',
                'active_users' => (int) ($byDivisi['yanfaskes']['aktif'] ?? 0),
                'status_label' => 'Tahap Misi Berikutnya',
                'status_class' => 'smv-badge-info',
                'meta' => ((int) ($byDivisi['yanfaskes']['aktif'] ?? 0)) . ' akun aktif',
            ],
            [
                'key' => 'admin',
                'title' => 'Kelola Pengguna',
                'description' => 'Tambah akun pegawai per divisi, edit profil, nonaktifkan akses, dan reset password.',
                'url' => '/pengguna',
                'icon' => 'fa-solid fa-users-gear',
                'active_users' => (int) $summary['aktif'],
                'status_label' => 'Aktif',
                'status_class' => 'smv-badge-success',
                'meta' => ((int) $summary['total']) . ' total akun',
            ],
            [
                'key' => 'admin',
                'title' => 'Pengaturan Iuran & BAR',
                'description' => 'Atur UMK, batas atas upah, tarif iuran (%), serta judul dan penandatangan Excel BAR.',
                'url' => '/pengaturan',
                'icon' => 'fa-solid fa-sliders',
                'active_users' => (int) ($byDivisi['admin']['aktif'] ?? 0),
                'status_label' => 'Aktif',
                'status_class' => 'smv-badge-success',
                'meta' => '10 parameter sistem',
            ],
        ];

        $namaAdmin = (string) ($this->session->get('nama') ?? 'Administrator');

        return $this->view('portal/index', [
            'pageTitle' => 'Portal Admin',
            'pageSubtitle' => 'Ringkasan akun, pintu masuk modul divisi, dan status lingkungan aplikasi.',
            'breadcrumbs' => ['Administrasi' => null, 'Portal Admin' => null],
            'activeDivisi' => 'admin',
            'namaAdmin' => $namaAdmin,
            'summary' => $summary,
            'modules' => $modules,
            'recentLogins' => $recentLogins,
            'systemInfo' => [
                'php_version' => PHP_VERSION,
                'db_version' => $dbVersion,
            ],
        ]);
    }

    public function pkpPlaceholder(Request $request): Response
    {
        return $this->view('pkp/index', [
            'pageTitle' => 'Modul PKP — SiBlast',
            'pageSubtitle' => 'Penagihan peserta, AutoDebit, REHAB, serta rekapitulasi PPU BU & PPU PN.',
            'breadcrumbs' => ['PKP — SiBlast' => null],
            'activeDivisi' => 'pkp',
        ]);
    }

    public function kepesertaanPlaceholder(Request $request): Response
    {
        return $this->view('kepesertaan/dashboard', [
            'pageTitle' => 'Modul Kepesertaan — PDTT',
            'pageSubtitle' => 'Master Badan Usaha, Sub Unit, Rekonsiliasi PDTT (VLOOKUP), dan cetak Berita Acara Rekonsiliasi.',
            'breadcrumbs' => ['Kepesertaan — PDTT' => null],
            'activeDivisi' => 'kepesertaan',
        ]);
    }

    public function yanfaskesPlaceholder(Request $request): Response
    {
        return $this->view('yanfaskes/dashboard', [
            'pageTitle' => 'Modul Yanfaskes — Rekredensialing',
            'pageSubtitle' => 'Monitoring kelengkapan berkas dan checklist rekredensialing FKTP, FKRTL, serta Faskes Penunjang.',
            'breadcrumbs' => ['Yanfaskes — Rekredensialing' => null],
            'activeDivisi' => 'yanfaskes',
        ]);
    }
}
