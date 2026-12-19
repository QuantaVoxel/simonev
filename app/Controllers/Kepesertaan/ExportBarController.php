<?php

declare(strict_types=1);

namespace App\Controllers\Kepesertaan;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\PdttExcelService;
use Throwable;

/**
 * Controller ekspor Berita Acara Rekonsiliasi (BAR) ke Excel multi-sheet (.xlsx).
 */
final class ExportBarController extends Controller
{
    private readonly PdttExcelService $excelService;

    public function __construct(
        View $view,
        Session $session,
        ?PdttExcelService $excelService = null,
    ) {
        parent::__construct($view, $session);
        $this->excelService = $excelService ?? new PdttExcelService();
    }

    public function export(Request $request): Response
    {
        $tahunSekarang = (int) date('Y');
        $rawTahun = $request->query('tahun', $tahunSekarang);
        $tahun = is_numeric($rawTahun) ? (int) $rawTahun : $tahunSekarang;
        if ($tahun < 2000 || $tahun > 2100) {
            $tahun = $tahunSekarang;
        }

        try {
            $binary = $this->excelService->exportYearToBinary($tahun);
        } catch (Throwable) {
            $errMsg = 'Gagal menyusun berkas Excel Berita Acara Rekonsiliasi. Silakan coba lagi.';
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $errMsg], 500);
            }

            return $this->redirect(
                '/kepesertaan/rekonsiliasi?tahun=' . $tahun,
                'flash_err',
                $errMsg
            );
        }

        if ($binary === null) {
            $emptyMsg = 'Belum ada data Berita Acara Rekonsiliasi untuk tahun ' . $tahun . '.';
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $emptyMsg], 404);
            }

            return $this->redirect(
                '/kepesertaan/rekonsiliasi?tahun=' . $tahun,
                'flash_err',
                $emptyMsg
            );
        }

        $filename = PdttExcelService::buildDownloadFilename($tahun);
        $safeName = str_replace(['"', "\r", "\n", '\\', '/'], '_', basename($filename));

        return (new Response($binary, 200))
            ->withHeader('Content-Type', PdttExcelService::XLSX_MIME)
            ->withHeader('Content-Disposition', sprintf('attachment; filename="%s"', $safeName))
            ->withHeader('Content-Length', (string) strlen($binary))
            ->withHeader('Cache-Control', 'no-store, private')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
