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
            [
                'key' => 'admin',
                'title' => 'Backup Database & Lampiran',
                'description' => 'Unduh arsip ZIP berisi dump SQL database dan seluruh lampiran di storage/uploads.',
                'url' => '/admin/backup',
                'icon' => 'fa-solid fa-database',
                'active_users' => (int) ($byDivisi['admin']['aktif'] ?? 0),
                'status_label' => 'Khusus Admin',
                'status_class' => 'smv-badge-info',
                'meta' => 'Konfirmasi password & CSRF',
            ],
        ];

        $namaAdmin = (string) ($this->session->get('nama') ?? 'Administrator');

        return $this->view('portal/index', [
            'pageTitle' => 'Portal Admin',
            'pageSubtitle' => 'Ringkasan akun, administrasi sistem, dan status lingkungan aplikasi.',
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
}
