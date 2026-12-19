<?php

declare(strict_types=1);

namespace App\Controllers\Yanfaskes;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\YanfaskesExportService;
use App\Services\YanfaskesService;

/**
 * Controller Pusat Export CSV & Paket ZIP Yanfaskes (SEC-03).
 */
final class ExportController extends Controller
{
    private readonly YanfaskesService $yanfaskes;
    private readonly YanfaskesExportService $exportService;

    public function __construct(
        View $view,
        Session $session,
        ?YanfaskesService $yanfaskes = null,
        ?YanfaskesExportService $exportService = null,
    ) {
        parent::__construct($view, $session);
        $this->yanfaskes = $yanfaskes ?? new YanfaskesService();
        $this->exportService = $exportService ?? new YanfaskesExportService();
    }

    public function index(Request $request): Response
    {
        $tahun = $this->yanfaskes->resolveTahun($request, $this->session);
        $jenisAktif = $this->yanfaskes->resolveJenis($request, $this->session);
        $kab = trim((string) $request->query('kab', ''));

        $pilih = $request->query('pilih');
        $reqJenis = trim((string) $request->query('jenis', ''));

        if ($pilih !== null && $reqJenis === '') {
            $data = $this->exportService->getExportCenterData($tahun, $kab);
            $preservedQuery = array_filter([
                'pilih' => '1',
                'kab' => $kab,
            ], static fn (string $v): bool => $v !== '');

            $topbarContext = $this->yanfaskes->buildTopbarContext(
                '/yanfaskes/export',
                $jenisAktif,
                '',
                $tahun,
                $preservedQuery
            );

            return $this->view('yanfaskes/export', [
                'pageTitle' => 'Pusat Export Data Yanfaskes (' . $tahun . ')',
                'pageSubtitle' => 'Unduh file CSV UTF-8 BOM untuk seluruh jenis faskes (FKTP, FKRTL, Apotek, Lab, Optik) maupun paket ZIP gabungan.',
                'breadcrumbs' => [
                    'Yanfaskes' => '/yanfaskes',
                    'Pusat Export CSV/ZIP' => null,
                ],
                'activeDivisi' => 'yanfaskes',
                'currentPath' => '/yanfaskes/export',
                'currentQuery' => ['pilih' => '1'],
                'yanfaskesTopbar' => $topbarContext,
                'tahun' => $tahun,
                'kab' => $kab,
                'exportData' => $data,
            ]);
        }

        $targetJenis = $reqJenis !== '' ? strtoupper($reqJenis) : $jenisAktif;
        $payload = $this->exportService->exportByJenis($targetJenis, $tahun, $kab);
        $safeName = str_replace(['"', "\r", "\n", '\\', '/'], '_', basename($payload['filename']));

        return (new Response($payload['binary'], 200))
            ->withHeader('Content-Type', $payload['mime'])
            ->withHeader('Content-Disposition', sprintf('attachment; filename="%s"', $safeName))
            ->withHeader('Content-Length', (string) strlen($payload['binary']))
            ->withHeader('Cache-Control', 'no-store, private')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
