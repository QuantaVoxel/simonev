<?php

declare(strict_types=1);

namespace App\Controllers\Yanfaskes;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Services\PenunjangService;
use App\Services\UploadService;
use App\Services\YanfaskesKelengkapanService;
use App\Services\YanfaskesService;
use InvalidArgumentException;
use Throwable;

/**
 * Controller halaman penuh CRUD & Checklist Faskes Penunjang (APOTEK, LAB, OPTIK).
 */
final class PenunjangController extends Controller
{
    private readonly PenunjangService $service;
    private readonly YanfaskesService $yanfaskes;

    public function __construct(
        View $view,
        Session $session,
        ?PenunjangService $service = null,
        ?YanfaskesService $yanfaskes = null,
    ) {
        parent::__construct($view, $session);
        $this->service = $service ?? new PenunjangService();
        $this->yanfaskes = $yanfaskes ?? new YanfaskesService();
    }

    public function index(Request $request): Response
    {
        $detailId = (int) $request->query('detail', 0);
        if ($detailId > 0) {
            return $this->show($request);
        }

        $tahun = $this->yanfaskes->resolveTahun($request, $this->session);
        $faskesJenis = $this->yanfaskes->resolveJenis($request, $this->session);
        $jenis = $this->resolvePenunjangJenis($request);

        $rawPage = $request->query('page', 1);
        $page = is_numeric($rawPage) ? max(1, (int) $rawPage) : 1;

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'kab' => trim((string) $request->query('kab', '')),
            'kl' => trim((string) $request->query('kl', '')),
            'status' => trim((string) $request->query('status', '')),
        ];

        $data = $this->service->getListData($jenis, $tahun, $filters, $page, PenunjangService::DEFAULT_PER_PAGE);

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'jenis' => $data['jenis'],
                'tahun' => $data['tahun'],
                'filters' => $data['filters'],
                'items' => $data['rows'],
                'klMap' => $data['klMap'],
                'berkasCounts' => $data['berkasCounts'],
                'pagination' => $data['pagination'],
            ]);
        }

        $availableYears = $this->yanfaskes->availableYears($tahun);
        $sourceYears = array_values(array_filter(
            $availableYears,
            static fn (int $yr): bool => $yr !== $tahun
        ));
        rsort($sourceYears);

        $preservedQuery = array_filter([
            'jenis' => $data['jenis'],
            'q' => $data['filters']['q'],
            'kab' => $data['filters']['kab'],
            'kl' => $data['filters']['kl'],
            'status' => $data['filters']['status'],
        ], static fn (string $v): bool => $v !== '');

        $paginationQuery = array_merge($preservedQuery, ['tahun' => $tahun]);

        $meta = $data['meta'];
        $topbarContext = $this->yanfaskes->buildTopbarContext(
            '/yanfaskes/penunjang',
            $faskesJenis,
            'penunjang',
            $tahun,
            $preservedQuery
        );

        return $this->view('yanfaskes/penunjang', [
            'pageTitle' => 'Daftar ' . $meta['label'] . ' (' . $tahun . ')',
            'pageSubtitle' => (string) ($meta['sub'] ?? ''),
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Faskes Penunjang' => '/yanfaskes?tab=penunjang',
                (string) $meta['label'] => null,
            ],
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes/penunjang',
            'yanfaskesTopbar' => $topbarContext,
            'extraScripts' => $this->yanfaskesScriptTag(),
            'mode' => 'list',
            'jenis' => $data['jenis'],
            'tahun' => $tahun,
            'meta' => $meta,
            'penunjangMetaAll' => YanfaskesKelengkapanService::allPenunjangMeta(),
            'statusMeta' => YanfaskesKelengkapanService::STATUS_META,
            'filters' => $data['filters'],
            'kabList' => $data['kabList'],
            'rows' => $data['rows'],
            'klMap' => $data['klMap'],
            'berkasCounts' => $data['berkasCounts'],
            'sourceYears' => $sourceYears,
            'pagination' => [
                'page' => $data['pagination']['page'],
                'perPage' => $data['pagination']['perPage'],
                'total' => $data['pagination']['total'],
                'baseUrl' => '/yanfaskes/penunjang',
                'query' => $paginationQuery,
            ],
        ]);
    }

    public function show(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? $request->query('detail', 0));
        $detail = $this->service->getDetailData($id);
        $fallbackJenis = $this->resolvePenunjangJenis($request);
        $fallbackTahun = $this->yanfaskes->resolveTahun($request, $this->session);

        if ($detail === null) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => 'Data faskes penunjang tidak ditemukan.'], 404);
            }

            return $this->redirect(
                $this->listUrl($fallbackJenis, $fallbackTahun),
                'flash_err',
                'Data faskes penunjang tidak ditemukan.'
            );
        }

        $row = $detail['row'];
        $jenis = (string) $detail['jenis'];
        $tahun = (int) $detail['tahun'];
        $meta = $detail['meta'];

        $this->session->set('rk_penunjang_jenis', $jenis);
        $this->session->set('rk_tahun', $tahun);

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'row' => $row,
                'jenis' => $jenis,
                'tahun' => $tahun,
                'nilai' => $detail['nilai'],
                'berkasMap' => $detail['berkasMap'],
                'kl' => $detail['kl'],
            ]);
        }

        $faskesJenis = $this->yanfaskes->resolveJenis($request, $this->session);
        $topbarContext = $this->yanfaskes->buildTopbarContext(
            '/yanfaskes/penunjang',
            $faskesJenis,
            'penunjang',
            $tahun,
            ['jenis' => $jenis]
        );

        return $this->view('yanfaskes/penunjang', [
            'pageTitle' => (string) $row['nama_faskes'],
            'pageSubtitle' => sprintf('%s · Kode %s · Tahun %d', $meta['label'], $row['kode_faskes'], $tahun),
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Faskes Penunjang' => '/yanfaskes?tab=penunjang',
                (string) $meta['label'] => $this->listUrl($jenis, $tahun),
                (string) $row['nama_faskes'] => null,
            ],
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes/penunjang',
            'yanfaskesTopbar' => $topbarContext,
            'extraScripts' => $this->yanfaskesScriptTag(),
            'mode' => 'detail',
            'jenis' => $jenis,
            'tahun' => $tahun,
            'meta' => $meta,
            'penunjangMetaAll' => YanfaskesKelengkapanService::allPenunjangMeta(),
            'statusMeta' => YanfaskesKelengkapanService::STATUS_META,
            'row' => $row,
            'nilai' => $detail['nilai'],
            'berkasMap' => $detail['berkasMap'],
            'kl' => $detail['kl'],
            'kabList' => $detail['kabList'],
            'selfBackUrl' => '/yanfaskes/penunjang/' . $id,
            'listBackUrl' => $this->listUrl($jenis, $tahun),
            'maxUploadBytes' => UploadService::DEFAULT_MAX_BYTES,
        ]);
    }

    public function store(Request $request): Response
    {
        $jenis = PenunjangService::normalizeJenis((string) $request->input('jenis', $this->session->get('rk_penunjang_jenis', 'APOTEK')));
        $tahun = $this->resolveYearFromInput($request);
        $this->session->set('rk_penunjang_jenis', $jenis);

        try {
            $created = $this->service->create($jenis, $tahun, $request->all());
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
            }

            return $this->redirect($this->listUrl($jenis, $tahun), 'flash_err', $e->getMessage());
        } catch (Throwable) {
            $msg = 'Gagal menyimpan data faskes penunjang baru.';
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $msg], 500);
            }

            return $this->redirect($this->listUrl($jenis, $tahun), 'flash_err', $msg);
        }

        $meta = YanfaskesKelengkapanService::penunjangMeta($jenis);
        $okMsg = sprintf(
            '%s "%s" (%s) berhasil ditambahkan.',
            $meta['label'],
            $created['nama_faskes'],
            $created['kode_faskes']
        );

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => $okMsg,
                'data' => $created,
            ], 201);
        }

        $after = strtolower(trim((string) $request->input('after', 'detail')));
        $target = $after === 'list'
            ? $this->listUrl($jenis, $tahun)
            : '/yanfaskes/penunjang/' . $created['id'];

        return $this->redirect($target, 'flash_ok', $okMsg);
    }

    public function update(Request $request): Response
    {
        if (strtoupper(trim((string) $request->input('_method', ''))) === 'DELETE') {
            return $this->destroy($request);
        }

        $id = (int) ($request->param('id') ?? $request->input('penunjang_id', 0));
        $detail = $this->service->getDetailData($id);
        $fallbackJenis = PenunjangService::normalizeJenis((string) $request->input('jenis', $this->session->get('rk_penunjang_jenis', 'APOTEK')));
        $fallbackTahun = $this->resolveYearFromInput($request);

        if ($detail === null) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => 'Data faskes penunjang tidak ditemukan.'], 404);
            }

            return $this->redirect($this->listUrl($fallbackJenis, $fallbackTahun), 'flash_err', 'Data faskes penunjang tidak ditemukan.');
        }

        $jenis = (string) $detail['jenis'];

        try {
            $updated = $this->service->updateDetail($id, $jenis, $request->all());
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
            }

            return $this->redirect('/yanfaskes/penunjang/' . $id, 'flash_err', $e->getMessage());
        } catch (Throwable) {
            $msg = 'Gagal memperbarui data dan checklist faskes penunjang.';
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $msg], 500);
            }

            return $this->redirect('/yanfaskes/penunjang/' . $id, 'flash_err', $msg);
        }

        $okMsg = 'Perubahan data dan kelengkapan berkas berhasil disimpan.';
        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => $okMsg,
                'data' => $updated,
            ]);
        }

        return $this->redirect('/yanfaskes/penunjang/' . $id, 'flash_ok', $okMsg);
    }

    public function copyYear(Request $request): Response
    {
        $jenis = PenunjangService::normalizeJenis((string) $request->input('jenis', $this->session->get('rk_penunjang_jenis', 'APOTEK')));
        $targetTahun = $this->resolveYearFromInput($request);
        $sumberTahun = (int) $request->input('sumber_tahun', 0);
        $this->session->set('rk_penunjang_jenis', $jenis);

        try {
            $copied = $this->service->copyYear($jenis, $sumberTahun, $targetTahun);
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
            }

            return $this->redirect($this->listUrl($jenis, $targetTahun), 'flash_err', $e->getMessage());
        } catch (Throwable) {
            $msg = 'Gagal menyalin data faskes penunjang antar tahun.';
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $msg], 500);
            }

            return $this->redirect($this->listUrl($jenis, $targetTahun), 'flash_err', $msg);
        }

        $meta = YanfaskesKelengkapanService::penunjangMeta($jenis);
        $okMsg = sprintf(
            '%d data master %s berhasil disalin dari tahun %d ke tahun %d.',
            $copied,
            $meta['label'],
            $sumberTahun,
            $targetTahun
        );

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'copied' => $copied,
                'message' => $okMsg,
            ]);
        }

        return $this->redirect($this->listUrl($jenis, $targetTahun), 'flash_ok', $okMsg);
    }

    public function destroy(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? $request->input('penunjang_id', 0));
        $detail = $this->service->getDetailData($id);
        $fallbackJenis = PenunjangService::normalizeJenis((string) $request->input('jenis', $this->session->get('rk_penunjang_jenis', 'APOTEK')));
        $fallbackTahun = $this->resolveYearFromInput($request);

        if ($detail === null) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => 'Data faskes penunjang tidak ditemukan.'], 404);
            }

            return $this->redirect($this->listUrl($fallbackJenis, $fallbackTahun), 'flash_err', 'Data faskes penunjang tidak ditemukan.');
        }

        $jenis = (string) $detail['jenis'];
        $deleted = $this->service->delete($id, $jenis);

        if ($deleted === null) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => 'Gagal menghapus data faskes penunjang.'], 404);
            }

            return $this->redirect($this->listUrl($jenis, $fallbackTahun), 'flash_err', 'Gagal menghapus data faskes penunjang.');
        }

        $meta = YanfaskesKelengkapanService::penunjangMeta($jenis);
        $okMsg = sprintf('Data %s "%s" beserta lampirannya telah dihapus.', $meta['label'], $deleted['nama_faskes']);

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => $okMsg,
                'deleted' => $deleted,
            ]);
        }

        return $this->redirect($this->listUrl($jenis, (int) $deleted['tahun']), 'flash_ok', $okMsg);
    }

    private function resolvePenunjangJenis(Request $request): string
    {
        $rawQuery = strtoupper(trim((string) $request->query('jenis', '')));
        if (in_array($rawQuery, YanfaskesKelengkapanService::PENUNJANG_JENIS, true)) {
            $this->session->set('rk_penunjang_jenis', $rawQuery);
            return $rawQuery;
        }

        $fromSession = strtoupper(trim((string) $this->session->get('rk_penunjang_jenis', 'APOTEK')));
        $resolved = PenunjangService::normalizeJenis($fromSession);
        $this->session->set('rk_penunjang_jenis', $resolved);

        return $resolved;
    }

    private function resolveYearFromInput(Request $request): int
    {
        $rawInput = $request->input('tahun');
        if ($rawInput !== null && $rawInput !== '') {
            $parsed = filter_var($rawInput, FILTER_VALIDATE_INT);
            if ($parsed !== false && $parsed >= YanfaskesService::MIN_YEAR && $parsed <= YanfaskesService::MAX_YEAR) {
                $this->session->set('rk_tahun', $parsed);
                return $parsed;
            }
        }

        return $this->yanfaskes->resolveTahun($request, $this->session);
    }

    private function listUrl(string $jenis, int $tahun): string
    {
        return '/yanfaskes/penunjang?jenis=' . urlencode($jenis) . '&tahun=' . $tahun;
    }

    private function yanfaskesScriptTag(): string
    {
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<script src="' . $esc(Url::to('/assets/js/yanfaskes.js')) . '"></script>';
    }
}
