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

final class RekapController extends Controller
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

        $topbarContext = $this->yanfaskes->buildTopbarContext('/yanfaskes/rekap', $jenis, $tab, $tahun, $preservedQuery);
        $extraScripts = '<script src="' . htmlspecialchars(Url::to('/assets/js/yanfaskes.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>';

        if ($tab === 'penunjang') {
            $pjData = $this->yanfaskes->getPenunjangSummary($tahun, $pjenis, $kab);
            $jenisLabel = $pjenis !== '' ? (string) YanfaskesKelengkapanService::penunjangMeta($pjenis)['label'] : '';

            $title = 'Rekap Faskes Penunjang (' . $tahun . ')';
            if ($jenisLabel !== '') {
                $title .= ' — ' . $jenisLabel;
            }
            if ($kab !== '') {
                $title .= ' — ' . $kab;
            }

            return $this->view('yanfaskes/rekap', [
                'pageTitle' => $title,
                'pageSubtitle' => 'Rekapitulasi tabular status berkas dan kelengkapan butir dokumen Apotek, Lab, dan Optik.',
                'breadcrumbs' => [
                    'Yanfaskes' => '/yanfaskes',
                    'Rekap Penunjang' => null,
                ],
                'activeDivisi' => 'yanfaskes',
                'currentPath' => '/yanfaskes/rekap',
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

        $data = $this->yanfaskes->getFaskesRekapData($jenis, $tahun, $kab);
        $title = 'Rekap ' . $jenis . ' (' . $tahun . ')';
        if ($kab !== '') {
            $title .= ' — ' . $kab;
        }

        return $this->view('yanfaskes/rekap', [
            'pageTitle' => $title,
            'pageSubtitle' => 'Rekap jumlah dan persentase status berkas manual serta status kelengkapan data otomatis per wilayah & tipe.',
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Rekap ' . $jenis => null,
            ],
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes/rekap',
            'currentQuery' => [],
            'yanfaskesTopbar' => $topbarContext,
            'extraScripts' => $extraScripts,
            'tab' => '',
            'tahun' => $tahun,
            'jenis' => $jenis,
            'kab' => $kab,
            'rekapData' => $data,
            'statusMeta' => YanfaskesKelengkapanService::STATUS_META,
        ]);
    }
}
