<?php

declare(strict_types=1);

namespace App\Controllers\Yanfaskes;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Services\YanfaskesImportService;
use App\Services\YanfaskesService;
use InvalidArgumentException;
use Throwable;

/**
 * Controller Import CSV data FKTP (104/105 kolom) & FKRTL.
 */
final class ImportController extends Controller
{
    private readonly YanfaskesService $yanfaskes;
    private readonly YanfaskesImportService $importService;

    public function __construct(
        View $view,
        Session $session,
        ?YanfaskesService $yanfaskes = null,
        ?YanfaskesImportService $importService = null,
    ) {
        parent::__construct($view, $session);
        $this->yanfaskes = $yanfaskes ?? new YanfaskesService();
        $this->importService = $importService ?? new YanfaskesImportService();
    }

    public function index(Request $request): Response
    {
        $tahun = $this->yanfaskes->resolveTahun($request, $this->session);
        $jenis = $this->yanfaskes->resolveJenis($request, $this->session);

        return $this->renderImportPage($tahun, $jenis);
    }

    public function store(Request $request): Response
    {
        $tahun = $this->resolvePostTahun($request);
        $jenis = $this->resolvePostJenis($request);

        try {
            $tmpPath = $this->importService->validateUploadedCsv($request->file('csv'));
            $report = $this->importService->importFile($tmpPath, $jenis, $tahun);
        } catch (InvalidArgumentException $e) {
            return $this->renderImportPage($tahun, $jenis, null, $e->getMessage(), 422);
        } catch (Throwable $e) {
            return $this->renderImportPage(
                $tahun,
                $jenis,
                null,
                'Gagal mengimpor berkas CSV: ' . $e->getMessage(),
                422
            );
        }

        return $this->renderImportPage($tahun, $jenis, $report, null, 200);
    }

    /**
     * @param array<string, mixed>|null $report
     */
    private function renderImportPage(
        int $tahun,
        string $jenis,
        ?array $report = null,
        ?string $error = null,
        int $status = 200,
    ): Response {
        $topbarContext = $this->yanfaskes->buildTopbarContext(
            '/yanfaskes/import',
            $jenis,
            '',
            $tahun,
            ['jenis' => $jenis]
        );

        $daftarJenis = is_array($report) && ($report['mode'] ?? '') === 'FKRTL' ? 'FKRTL' : $jenis;
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $pageActions = '<a href="' . $esc(Url::to('/yanfaskes/daftar?jenis=' . rawurlencode($daftarJenis) . '&tahun=' . $tahun)) . '" class="smv-btn smv-btn-outline smv-btn-sm">'
            . '<i class="fa-solid fa-table-list" aria-hidden="true"></i>'
            . '<span>Lihat Daftar ' . $esc($daftarJenis) . '</span>'
            . '</a>'
            . '<a href="' . $esc(Url::to('/yanfaskes/export?pilih=1&tahun=' . $tahun)) . '" class="smv-btn smv-btn-ghost smv-btn-sm">'
            . '<i class="fa-solid fa-file-export" aria-hidden="true"></i>'
            . '<span>Pusat Export</span>'
            . '</a>';

        $extraScripts = '<script>(function(){'
            . 'var form=document.getElementById("formImportCsv");'
            . 'if(!form){return;}'
            . 'form.addEventListener("submit",function(){'
            . 'var file=document.getElementById("csvFile");'
            . 'var btn=document.getElementById("btnImportCsv");'
            . 'if(file&&file.files&&file.files.length>0&&btn&&window.SMV&&typeof window.SMV.setLoading==="function"){'
            . 'window.SMV.setLoading(btn,true,"Mengimpor CSV...");'
            . '}'
            . '});'
            . '})();</script>';

        return $this->view('yanfaskes/import', [
            'pageTitle' => 'Import Data CSV (' . $tahun . ')',
            'pageSubtitle' => 'Unggah berkas CSV hasil ekspor Excel sheet FKTP (104/105 kolom) atau sheet FKRTL.',
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Import CSV' => null,
            ],
            'pageActions' => $pageActions,
            'extraScripts' => $extraScripts,
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes/import',
            'currentQuery' => [],
            'yanfaskesTopbar' => $topbarContext,
            'tahun' => $tahun,
            'jenis' => $jenis,
            'report' => $report,
            'importError' => $error,
            'maxBytes' => YanfaskesImportService::MAX_FILE_BYTES,
        ], 'layouts/app', $status);
    }

    private function resolvePostTahun(Request $request): int
    {
        $raw = $request->input('tahun');
        if ($raw !== null && $raw !== '') {
            $parsed = filter_var($raw, FILTER_VALIDATE_INT);
            if ($parsed !== false && $parsed >= YanfaskesService::MIN_YEAR && $parsed <= YanfaskesService::MAX_YEAR) {
                $this->session->set('rk_tahun', $parsed);
                return $parsed;
            }
        }

        return $this->yanfaskes->resolveTahun($request, $this->session);
    }

    private function resolvePostJenis(Request $request): string
    {
        $raw = strtoupper(trim((string) $request->input('jenis', '')));
        if (in_array($raw, YanfaskesService::JENIS_FASKES, true)) {
            $this->session->set('rk_jenis', $raw);
            return $raw;
        }

        return $this->yanfaskes->resolveJenis($request, $this->session);
    }
}
