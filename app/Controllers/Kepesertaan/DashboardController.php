<?php

declare(strict_types=1);

namespace App\Controllers\Kepesertaan;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Enums\Divisi;
use App\Models\RekapPdttBu;
use App\Models\User;
use Throwable;

final class DashboardController extends Controller
{
    private readonly RekapPdttBu $rekap;

    private readonly User $users;

    public function __construct(
        View $view,
        Session $session,
        ?RekapPdttBu $rekap = null,
        ?User $users = null,
    ) {
        parent::__construct($view, $session);
        $this->rekap = $rekap ?? new RekapPdttBu();
        $this->users = $users ?? new User();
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

        $summary = $this->rekap->getYearlySummary($tahunPilih);
        $perTahun = $this->rekap->getAllYearsSummary();

        $userId = (int) ($this->session->get('user_id') ?? 0);
        $userDivisi = strtolower((string) ($this->session->get('divisi_key') ?? $this->session->get('divisi') ?? 'kepesertaan'));
        $isAdmin = $userDivisi === Divisi::Admin->value;
        $namaPetugas = (string) ($this->session->get('nama') ?? 'Petugas Kepesertaan');
        $idPetugas = '';
        $unitKerja = '';

        if ($userId > 0) {
            try {
                $userRow = $this->users->findForSession($userId);
                if (is_array($userRow)) {
                    $namaPetugas = (string) ($userRow['nama'] ?? $namaPetugas);
                    $idPetugas = (string) ($userRow['id_petugas'] ?? '');
                    $unitKerja = (string) ($userRow['unit_kerja'] ?? '');
                }
            } catch (Throwable) {
                // Abaikan jika profil tambahan tidak dapat dimuat
            }
        }

        return $this->view('kepesertaan/dashboard', [
            'pageTitle' => 'Dashboard Kepesertaan',
            'pageSubtitle' => 'Ringkasan rekonsiliasi PDTT Badan Usaha.',
            'breadcrumbs' => ['Kepesertaan — PDTT' => null, 'Dashboard' => null],
            'activeDivisi' => 'kepesertaan',
            'currentPath' => '/kepesertaan',
            'tahunPilih' => $tahunPilih,
            'opsiTahun' => $opsiTahun,
            'totalBu' => $summary['total_bu'],
            'totalSelisih' => $summary['total_selisih'],
            'perTahun' => $perTahun,
            'petugas' => [
                'is_admin' => $isAdmin,
                'nama' => $namaPetugas,
                'id_petugas' => $idPetugas,
                'unit_kerja' => $unitKerja,
            ],
        ]);
    }
}
