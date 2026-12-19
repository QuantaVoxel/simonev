<?php

declare(strict_types=1);

namespace App\Controllers\Kepesertaan;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Setting;

final class PanduanController extends Controller
{
    private const TEMPLATE_FILES = [
        'bpjs' => 'Template_Master_BPJS.xlsx',
        'bu' => 'Template_Data_BU.xlsx',
    ];

    private const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private readonly Setting $settings;

    private readonly string $templatesDir;

    public function __construct(
        View $view,
        Session $session,
        ?Setting $settings = null,
        ?string $templatesDir = null,
    ) {
        parent::__construct($view, $session);
        $this->settings = $settings ?? new Setting();
        $this->templatesDir = $templatesDir ?? (dirname(__DIR__, 3) . '/public/assets/templates');
    }

    public function index(Request $request): Response
    {
        $aturan = $this->settings->iuranRules();

        return $this->view('kepesertaan/panduan', [
            'pageTitle' => 'Dokumen & Panduan PDTT',
            'pageSubtitle' => 'Alur kerja rekonsiliasi PDTT, format file Excel, dan aturan perhitungan iuran.',
            'breadcrumbs' => [
                'Kepesertaan — PDTT' => '/kepesertaan',
                'Dokumen & Panduan' => null,
            ],
            'activeDivisi' => 'kepesertaan',
            'currentPath' => '/kepesertaan/panduan',
            'umk' => $aturan['umk'],
            'batasAtas' => $aturan['batas_atas'],
            'tarifPersen' => str_replace('.', ',', (string) $aturan['tarif_persen']),
        ]);
    }

    public function downloadTemplate(Request $request): Response
    {
        $jenis = strtolower(trim((string) ($request->param('jenis') ?? $request->query('jenis', ''))));
        if (!array_key_exists($jenis, self::TEMPLATE_FILES)) {
            return $this->redirect(
                '/kepesertaan/panduan',
                'flash_err',
                'Jenis template Excel tidak dikenali.'
            );
        }

        $filename = self::TEMPLATE_FILES[$jenis];
        $absPath = rtrim($this->templatesDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

        if (!is_file($absPath) || !is_readable($absPath)) {
            return $this->redirect(
                '/kepesertaan/panduan',
                'flash_err',
                'Berkas template tidak ditemukan di server.'
            );
        }

        return Response::streamFile($absPath, $filename, self::XLSX_MIME, false);
    }
}
