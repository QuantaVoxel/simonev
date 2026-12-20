<?php

declare(strict_types=1);

namespace App\Controllers\Yanfaskes;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Models\FktpItem;
use App\Services\YanfaskesKelengkapanService;
use App\Services\YanfaskesService;

/**
 * Controller pengelola Master Butir Pemeriksaan FKTP (rk_item) & toggle status wajib.
 */
final class MasterItemController extends Controller
{
    private readonly FktpItem $fktpItem;
    private readonly YanfaskesService $yanfaskes;
    private readonly YanfaskesKelengkapanService $kelengkapan;

    public function __construct(
        View $view,
        Session $session,
        ?FktpItem $fktpItem = null,
        ?YanfaskesService $yanfaskes = null,
        ?YanfaskesKelengkapanService $kelengkapan = null,
    ) {
        parent::__construct($view, $session);
        $this->fktpItem = $fktpItem ?? new FktpItem();
        $this->yanfaskes = $yanfaskes ?? new YanfaskesService();
        $this->kelengkapan = $kelengkapan ?? new YanfaskesKelengkapanService();
    }

    public function index(Request $request): Response
    {
        $tahun = $this->yanfaskes->resolveTahun($request, $this->session);
        $jenis = $this->yanfaskes->resolveJenis($request, $this->session);

        $kelompokRaw = strtoupper(trim((string) $request->query('kelompok', '')));
        $kelompok = in_array($kelompokRaw, FktpItem::KELOMPOK_ORDER, true) ? $kelompokRaw : '';
        $search = trim((string) $request->query('q', ''));
        $wajibRaw = trim((string) $request->query('wajib', ''));
        $wajibFilter = in_array($wajibRaw, ['1', '0'], true) ? $wajibRaw : '';

        $items = $this->fktpItem->listMasterItems($kelompok, $search, $wajibFilter);

        $groupedItems = [];
        foreach (FktpItem::KELOMPOK_ORDER as $kel) {
            $groupedItems[$kel] = [];
        }
        foreach ($items as $item) {
            $kel = (string) ($item['kelompok'] ?? '');
            $groupedItems[$kel][] = $item;
        }
        $groupedItems = array_filter($groupedItems, static fn (array $rows): bool => $rows !== []);

        $summary = $this->fktpItem->masterSummaryCounts();
        $requiredCount = count($this->kelengkapan->getFktpRequiredItemIds());

        $preservedQuery = array_filter([
            'kelompok' => $kelompok,
            'q' => $search,
            'wajib' => $wajibFilter,
        ], static fn (string $v): bool => $v !== '');

        $topbarContext = $this->yanfaskes->buildTopbarContext(
            '/yanfaskes/master-item',
            $jenis,
            '',
            $tahun,
            $preservedQuery
        );

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $extraScripts = '<script src="' . $esc(Url::to('/assets/js/yanfaskes.js')) . '"></script>';

        return $this->view('yanfaskes/master_item', [
            'pageTitle' => 'Master Butir Pemeriksaan FKTP',
            'pageSubtitle' => 'Kelola status wajib (perhitungan kelengkapan otomatis) dan label tampilan 90 butir pemeriksaan FKTP tanpa mengubah struktur 105 kolom CSV.',
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Master Butir FKTP' => null,
            ],
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes/master-item',
            'currentQuery' => $preservedQuery,
            'yanfaskesTopbar' => $topbarContext,
            'extraScripts' => $extraScripts,
            'groupedItems' => $groupedItems,
            'totalFiltered' => count($items),
            'kelompokFilter' => $kelompok,
            'search' => $search,
            'wajibFilter' => $wajibFilter,
            'kelompokOrder' => FktpItem::KELOMPOK_ORDER,
            'kelompokLabels' => YanfaskesService::KELOMPOK_LABEL,
            'summary' => $summary,
            'requiredCount' => $requiredCount,
        ]);
    }

    /**
     * Mengubah status wajib (1/0) pada satu butir rk_item.
     */
    public function toggleWajib(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? $request->input('id', 0));
        $item = $id > 0 ? $this->fktpItem->findMasterItem($id) : null;

        if ($item === null) {
            return $this->respondError($request, 'Butir pemeriksaan FKTP tidak ditemukan.', 404);
        }

        $rawWajib = $request->input('wajib');
        if ($rawWajib === null || $rawWajib === '') {
            $targetWajib = ((int) $item['wajib']) !== 1;
        } else {
            $targetWajib = in_array((string) $rawWajib, ['1', 'true', 'on', 'ya'], true) || $rawWajib === true || $rawWajib === 1;
        }

        $this->fktpItem->setWajib($id, $targetWajib);
        $this->kelengkapan->clearCache();

        $updated = $this->fktpItem->findMasterItem($id) ?? $item;
        $summary = $this->fktpItem->masterSummaryCounts();
        $requiredCount = count($this->kelengkapan->getFktpRequiredItemIds());

        $statusLabel = $targetWajib ? 'Wajib' : 'Opsional';
        $message = sprintf(
            'Status butir #%d (%s) diubah menjadi %s.',
            (int) $updated['kolom_no'],
            (string) $updated['nama_bersih'],
            $statusLabel
        );

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => $message,
                'item' => $updated,
                'summary' => $summary,
                'required_count' => $requiredCount,
            ]);
        }

        $this->session->flash('ok', $message);
        return $this->redirect($this->buildRedirectBackUrl($request));
    }

    /**
     * Memperbarui label tampilan (nama) tanpa mengubah kolom_no atau header_asli.
     */
    public function updateLabel(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? $request->input('id', 0));
        $item = $id > 0 ? $this->fktpItem->findMasterItem($id) : null;

        if ($item === null) {
            return $this->respondError($request, 'Butir pemeriksaan FKTP tidak ditemukan.', 404);
        }

        $nama = trim((string) ($request->input('nama') ?? ''));
        if ($nama === '') {
            return $this->respondError($request, 'Label tampilan butir tidak boleh kosong.', 422);
        }
        if (mb_strlen($nama) > 255) {
            return $this->respondError($request, 'Label tampilan maksimal 255 karakter.', 422);
        }

        $this->fktpItem->updateLabel($id, $nama);
        $this->kelengkapan->clearCache();

        $updated = $this->fktpItem->findMasterItem($id) ?? $item;
        $requiredCount = count($this->kelengkapan->getFktpRequiredItemIds());
        $message = sprintf(
            'Label tampilan kolom #%d berhasil diperbarui.',
            (int) $updated['kolom_no']
        );

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => $message,
                'item' => $updated,
                'required_count' => $requiredCount,
            ]);
        }

        $this->session->flash('ok', $message);
        return $this->redirect($this->buildRedirectBackUrl($request));
    }

    private function respondError(Request $request, string $message, int $status): Response
    {
        if ($request->expectsJson()) {
            return $this->json([
                'ok' => false,
                'error' => $message,
            ], $status);
        }

        $this->session->flash('err', $message);
        return $this->redirect($this->buildRedirectBackUrl($request));
    }

    private function buildRedirectBackUrl(Request $request): string
    {
        $kelompok = strtoupper(trim((string) ($request->input('kelompok') ?? '')));
        $q = trim((string) ($request->input('q') ?? ''));
        $wajib = trim((string) ($request->input('wajib') ?? ''));

        $params = array_filter([
            'kelompok' => in_array($kelompok, FktpItem::KELOMPOK_ORDER, true) ? $kelompok : '',
            'q' => $q,
            'wajib' => in_array($wajib, ['1', '0'], true) ? $wajib : '',
        ], static fn (string $v): bool => $v !== '');

        return '/yanfaskes/master-item' . ($params !== [] ? '?' . http_build_query($params) : '');
    }
}
