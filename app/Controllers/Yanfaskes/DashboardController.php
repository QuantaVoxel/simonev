<?php

declare(strict_types=1);

namespace App\Controllers\Yanfaskes;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Services\YanfaskesKelengkapanService;
use App\Services\YanfaskesService;

final class DashboardController extends Controller
{
    private readonly YanfaskesService $yanfaskes;

    public function __construct(
        View $view,
        Session $session,
        ?YanfaskesService $yanfaskes = null,
    ) {
        parent::__construct($view, $session);
        $this->yanfaskes = $yanfaskes ?? new YanfaskesService();
    }

    public function index(Request $request): Response
    {
        $tahun = $this->yanfaskes->resolveTahun($request, $this->session);
        $jenis = $this->yanfaskes->resolveJenis($request, $this->session);
        $tab = trim((string) $request->query('tab', '')) === 'penunjang' ? 'penunjang' : '';
        $kab = trim((string) $request->query('kab', ''));

        $pjenisRaw = strtoupper(trim((string) $request->query('pjenis', '')));
        $pjenis = in_array($pjenisRaw, YanfaskesKelengkapanService::PENUNJANG_JENIS, true) ? $pjenisRaw : '';

        $preservedQuery = $tab === 'penunjang'
            ? ['tab' => 'penunjang', 'pjenis' => $pjenis, 'kab' => $kab]
            : ['jenis' => $jenis, 'kab' => $kab];

        $topbarContext = $this->yanfaskes->buildTopbarContext('/yanfaskes', $jenis, $tab, $tahun, $preservedQuery);
        $extraScripts = $this->yanfaskesScripts();

        if ($tab === 'penunjang') {
            $pjData = $this->yanfaskes->getPenunjangSummary($tahun, $pjenis, $kab);
            $jenisLabel = $pjenis !== '' ? (string) YanfaskesKelengkapanService::penunjangMeta($pjenis)['label'] : '';

            $title = 'Dashboard Faskes Penunjang (' . $tahun . ')';
            if ($jenisLabel !== '') {
                $title .= ' — ' . $jenisLabel;
            }
            if ($kab !== '') {
                $title .= ' — ' . $kab;
            }

            return $this->view('yanfaskes/dashboard', [
                'pageTitle' => $title,
                'pageSubtitle' => 'Ringkasan kelengkapan berkas, status 4 level, dan progres dokumen Apotek, Lab, dan Optik.',
                'breadcrumbs' => [
                    'Yanfaskes' => '/yanfaskes',
                    'Dashboard Penunjang' => null,
                ],
                'activeDivisi' => 'yanfaskes',
                'currentPath' => '/yanfaskes',
                'currentQuery' => ['tab' => 'penunjang'],
                'yanfaskesTopbar' => $topbarContext,
                'extraScripts' => $extraScripts,
                'tab' => 'penunjang',
                'tahun' => $tahun,
                'jenis' => $jenis,
                'pjenis' => $pjenis,
                'kab' => $kab,
                'penunjangData' => $pjData,
                'penunjangMetaAll' => YanfaskesKelengkapanService::allPenunjangMeta(),
                'statusMeta' => YanfaskesKelengkapanService::STATUS_META,
            ]);
        }

        $data = $this->yanfaskes->getFaskesDashboardData($jenis, $tahun, $kab);
        $title = 'Dashboard ' . $jenis . ' (' . $tahun . ')';
        if ($kab !== '') {
            $title .= ' — ' . $kab;
        }

        return $this->view('yanfaskes/dashboard', [
            'pageTitle' => $title,
            'pageSubtitle' => 'Ringkasan status berkas manual, progres kelengkapan otomatis, dan prioritas tindak lanjut rekredensialing.',
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Dashboard ' . $jenis => null,
            ],
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes',
            'currentQuery' => [],
            'yanfaskesTopbar' => $topbarContext,
            'extraScripts' => $extraScripts,
            'tab' => '',
            'tahun' => $tahun,
            'jenis' => $jenis,
            'kab' => $kab,
            'dashboardData' => $data,
            'statusMeta' => YanfaskesKelengkapanService::STATUS_META,
        ]);
    }

    private function yanfaskesScripts(): string
    {
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<script src="' . $esc(Url::to('/assets/vendor/chartjs/chart.umd.min.js')) . '"></script>' . "\n"
            . '    <script src="' . $esc(Url::to('/assets/js/yanfaskes.js')) . '"></script>';
    }
}
