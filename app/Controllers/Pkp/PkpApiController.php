<?php

declare(strict_types=1);

namespace App\Controllers\Pkp;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Enums\PkpModule;
use App\Models\MessageTemplate;
use App\Models\Officer;
use App\Models\Participant;
use App\Models\PkpRekapBu;
use App\Models\RekapPn;
use App\Services\PkpBlastService;
use App\Services\PkpImportService;
use App\Services\PkpMailService;
use InvalidArgumentException;
use RuntimeException;

final class PkpApiController extends Controller
{
    private readonly Participant $participants;
    private readonly Officer $officers;
    private readonly PkpRekapBu $rekapBu;
    private readonly RekapPn $rekapPn;
    private readonly MessageTemplate $templates;
    private readonly PkpImportService $importService;
    private readonly PkpMailService $mailService;
    private readonly PkpBlastService $blastService;

    public function __construct(
        View $view,
        Session $session,
        ?Participant $participants = null,
        ?Officer $officers = null,
        ?PkpRekapBu $rekapBu = null,
        ?RekapPn $rekapPn = null,
        ?MessageTemplate $templates = null,
        ?PkpImportService $importService = null,
        ?PkpBlastService $blastService = null,
        ?PkpMailService $mailService = null,
    ) {
        parent::__construct($view, $session);
        $this->participants = $participants ?? new Participant();
        $this->officers = $officers ?? new Officer();
        $this->rekapBu = $rekapBu ?? new PkpRekapBu();
        $this->rekapPn = $rekapPn ?? new RekapPn();
        $this->templates = $templates ?? new MessageTemplate();
        $this->importService = $importService ?? new PkpImportService($this->participants);
        $this->mailService = $mailService ?? new PkpMailService();
        $this->blastService = $blastService ?? new PkpBlastService(
            $this->participants,
            $this->officers,
            $this->rekapBu,
            null,
            $this->templates,
            $this->mailService,
        );
    }

    public function handle(Request $request): Response
    {
        $action = strtolower(trim((string) ($request->param('action') ?? $request->query('action', ''))));

        return match ($action) {
            'load' => $this->load($request),
            'lunas' => $this->lunas($request),
            'import' => $this->requirePost($request, fn (): Response => $this->import($request)),
            'payment' => $this->requirePost($request, fn (): Response => $this->payment($request)),
            'mark_sent' => $this->requirePost($request, fn (): Response => $this->markSent($request)),
            'send_email' => $this->requirePost($request, fn (): Response => $this->sendEmail($request)),
            'officer_update' => $this->requirePost($request, fn (): Response => $this->officerUpdate($request)),
            'pn_update' => $this->requirePost($request, fn (): Response => $this->pnUpdate($request)),
            'template_save' => $this->requirePost($request, fn (): Response => $this->templateSave($request)),
            'reset' => $this->requirePost($request, fn (): Response => $this->reset($request)),
            default => $this->json(['ok' => false, 'error' => 'Aksi API PKP tidak ditemukan.'], 404),
        };
    }

    private function load(Request $request): Response
    {
        $module = $this->resolveModule($request->input('module', 'siblast'));
        if ($module === null) {
            return $this->json(['ok' => false, 'error' => 'Modul PKP tidak dikenal.'], 422);
        }

        $periode = $this->resolvePeriod($request);
        if ($periode === null) {
            return $this->json(['ok' => false, 'error' => 'Periode tahun atau bulan tidak valid.'], 422);
        }

        $defaults = $request->input('defaults');
        if (is_array($defaults) && $defaults !== []) {
            $this->templates->seedDefaultsIfMissing($defaults, $this->currentUserId());
        }

        [$tahun, $bulan] = $periode;

        return $this->json([
            'ok' => true,
            'module' => $module->value,
            'periode' => [
                'tahun' => $tahun,
                'bulan' => $bulan,
            ],
            'mailEnabled' => $this->mailService->isEnabled(),
            'participants' => $this->participants->listByModule($module),
            'officers' => $this->rekapBu->listByPeriod($tahun, $bulan),
            'pn' => $this->rekapPn->getByPeriod($tahun, $bulan),
            'templates' => $this->templates->allTemplates(),
        ]);
    }

    private function import(Request $request): Response
    {
        $module = $this->resolveModule($request->input('module', 'siblast'));
        if ($module === null) {
            return $this->json(['ok' => false, 'error' => 'Modul PKP tidak dikenal.'], 422);
        }

        $rows = $request->input('rows');
        if (!is_array($rows)) {
            return $this->json(['ok' => false, 'error' => 'Daftar baris peserta tidak valid.'], 422);
        }

        try {
            $result = $this->importService->import($module, $rows, $this->currentUserId());
        } catch (InvalidArgumentException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return $this->json([
            'ok' => true,
            'module' => $module->value,
            'count' => $result['count'],
            'skipped' => $result['skipped'],
        ]);
    }

    private function payment(Request $request): Response
    {
        $module = $this->resolveModule($request->input('module', 'siblast'));
        if ($module === null) {
            return $this->json(['ok' => false, 'error' => 'Modul PKP tidak dikenal.'], 422);
        }

        $id = (int) $request->input('id', 0);
        if ($id <= 0) {
            return $this->json(['ok' => false, 'error' => 'ID peserta tidak valid.'], 422);
        }

        $updated = $this->participants->togglePayment($id, $module);
        if ($updated === null) {
            return $this->json(['ok' => false, 'error' => 'Data peserta tidak ditemukan.'], 404);
        }

        return $this->json([
            'ok' => true,
            'id' => $updated['id'],
            'module' => $updated['moduleKey'],
            'statusPembayaran' => $updated['statusPembayaran'],
        ]);
    }

    private function markSent(Request $request): Response
    {
        $module = $this->resolveModule($request->input('module', 'siblast'));
        if ($module === null) {
            return $this->json(['ok' => false, 'error' => 'Modul PKP tidak dikenal.'], 422);
        }

        $periode = $this->resolvePeriod($request);
        if ($periode === null) {
            return $this->json(['ok' => false, 'error' => 'Periode tahun atau bulan tidak valid.'], 422);
        }

        $id = (int) $request->input('id', 0);
        $channel = (string) $request->input('channel', 'whatsapp');
        $rawOfficerId = $request->input('officerId', $request->input('officer_id', 0));
        $officerId = is_numeric($rawOfficerId) ? (int) $rawOfficerId : 0;

        try {
            $result = $this->blastService->markSent(
                $module,
                $id,
                $channel,
                $officerId > 0 ? $officerId : null,
                $this->currentUserId(),
                $periode[0],
                $periode[1]
            );
        } catch (InvalidArgumentException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $status = $e->getCode() === 404 ? 404 : 500;
            return $this->json(['ok' => false, 'error' => $e->getMessage()], $status);
        }

        return $this->json([
            'ok' => true,
            'id' => $result['id'],
            'module' => $result['module'],
            'channel' => $result['channel'],
            'statusPesan' => $result['statusPesan'],
            'logId' => $result['logId'],
            'officerId' => $result['officerId'],
            'periode' => [
                'tahun' => $result['tahun'],
                'bulan' => $result['bulan'],
            ],
        ]);
    }

    private function sendEmail(Request $request): Response
    {
        $module = $this->resolveModule($request->input('module', 'siblast'));
        if ($module === null) {
            return $this->json(['ok' => false, 'error' => 'Modul PKP tidak dikenal.'], 422);
        }

        $periode = $this->resolvePeriod($request);
        if ($periode === null) {
            return $this->json(['ok' => false, 'error' => 'Periode tahun atau bulan tidak valid.'], 422);
        }

        $id = (int) $request->input('id', 0);
        $rawOfficerId = $request->input('officerId', $request->input('officer_id', 0));
        $officerId = is_numeric($rawOfficerId) ? (int) $rawOfficerId : 0;
        $rawTemplate = $request->input('template');
        $templateOverride = is_string($rawTemplate) ? $rawTemplate : null;

        try {
            $result = $this->blastService->sendEmail(
                $module,
                $id,
                $officerId > 0 ? $officerId : null,
                $this->currentUserId(),
                $periode[0],
                $periode[1],
                $templateOverride
            );
        } catch (InvalidArgumentException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $code = $e->getCode();
            $status = in_array($code, [404, 429, 502], true) ? $code : 500;
            return $this->json(['ok' => false, 'error' => $e->getMessage()], $status);
        }

        return $this->json([
            'ok' => true,
            'id' => $result['id'],
            'module' => $result['module'],
            'channel' => $result['channel'],
            'statusPesan' => $result['statusPesan'],
            'logId' => $result['logId'],
            'officerId' => $result['officerId'],
            'recipientEmail' => $result['recipientEmail'],
            'periode' => [
                'tahun' => $result['tahun'],
                'bulan' => $result['bulan'],
            ],
        ]);
    }

    private function officerUpdate(Request $request): Response
    {
        $rawId = $request->input('id', $request->input('officerId', $request->input('officer_id', 0)));
        $id = is_numeric($rawId) ? (int) $rawId : 0;
        if ($id <= 0) {
            return $this->json(['ok' => false, 'error' => 'ID petugas tidak valid.'], 422);
        }

        $officer = $this->officers->findById($id);
        if ($officer === null) {
            return $this->json(['ok' => false, 'error' => 'Petugas tidak ditemukan.'], 404);
        }

        $field = trim((string) $request->input('field', ''));
        $rawValue = $request->input('value', '');

        if ($field === 'target') {
            $targetText = mb_substr(trim((string) $rawValue), 0, 60, 'UTF-8');
            $this->officers->updateTarget($id, $targetText);

            return $this->json([
                'ok' => true,
                'officerId' => $id,
                'field' => 'target',
                'value' => $targetText,
            ]);
        }

        $column = PkpRekapBu::FIELD_MAP[$field] ?? null;
        if ($column === null) {
            return $this->json(['ok' => false, 'error' => 'Kolom PIC tidak dapat diubah.'], 422);
        }

        $periode = $this->resolvePeriod($request);
        if ($periode === null) {
            return $this->json(['ok' => false, 'error' => 'Periode tahun atau bulan tidak valid.'], 422);
        }
        [$tahun, $bulan] = $periode;

        if ($column === 'iuran_bu') {
            $sanitizedValue = PkpImportService::parseNominal($rawValue);
        } else {
            $sanitizedValue = max(0, (int) $rawValue);
        }

        $this->rekapBu->updateField($id, $tahun, $bulan, $column, $sanitizedValue);

        return $this->json([
            'ok' => true,
            'officerId' => $id,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'field' => $field,
            'value' => $sanitizedValue,
        ]);
    }

    private function pnUpdate(Request $request): Response
    {
        $field = trim((string) $request->input('field', ''));
        $column = RekapPn::FIELD_MAP[$field] ?? null;
        if ($column === null) {
            return $this->json(['ok' => false, 'error' => 'Kolom rekap PPU PN tidak dikenal.'], 422);
        }

        $periode = $this->resolvePeriod($request);
        if ($periode === null) {
            return $this->json(['ok' => false, 'error' => 'Periode tahun atau bulan tidak valid.'], 422);
        }
        [$tahun, $bulan] = $periode;

        $rawValue = $request->input('value', 0);
        if (in_array($column, ['penerimaan_lalu', 'penerimaan_ini'], true)) {
            $sanitizedValue = PkpImportService::parseNominal($rawValue);
        } else {
            $sanitizedValue = max(0, (int) $rawValue);
        }

        $this->rekapPn->updateField($tahun, $bulan, $column, $sanitizedValue);

        return $this->json([
            'ok' => true,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'field' => $field,
            'value' => $sanitizedValue,
        ]);
    }

    private function templateSave(Request $request): Response
    {
        $module = $this->resolveModule($request->input('module', 'siblast'));
        if ($module === null) {
            return $this->json(['ok' => false, 'error' => 'Modul PKP tidak dikenal.'], 422);
        }

        $body = $request->input('body', '');
        if (!is_string($body)) {
            return $this->json(['ok' => false, 'error' => 'Isi template harus berupa teks.'], 422);
        }

        if (mb_strlen($body, 'UTF-8') > 20000) {
            return $this->json(['ok' => false, 'error' => 'Template terlalu panjang (maksimal 20.000 karakter).'], 422);
        }

        $this->templates->saveTemplate($module, $body, $this->currentUserId());

        return $this->json([
            'ok' => true,
            'module' => $module->value,
        ]);
    }

    private function reset(Request $request): Response
    {
        $module = $this->resolveModule($request->input('module', 'siblast'));
        if ($module === null) {
            return $this->json(['ok' => false, 'error' => 'Modul PKP tidak dikenal.'], 422);
        }

        $deleted = $this->participants->deleteByModule($module);

        return $this->json([
            'ok' => true,
            'module' => $module->value,
            'deleted' => $deleted,
        ]);
    }

    private function lunas(Request $request): Response
    {
        $rawModule = strtolower(trim((string) $request->input('module', 'all')));
        $moduleFilter = null;
        if ($rawModule !== '' && $rawModule !== 'all') {
            $moduleFilter = PkpModule::tryFromInput($rawModule);
            if ($moduleFilter === null) {
                return $this->json(['ok' => false, 'error' => 'Modul PKP tidak dikenal.'], 422);
            }
        }

        $search = trim((string) $request->input('q', ''));
        $items = $this->participants->listLunas($moduleFilter, $search);
        $summary = $this->participants->summarizeLunas($moduleFilter, $search);

        return $this->json([
            'ok' => true,
            'module' => $moduleFilter?->value ?? 'all',
            'participants' => $items,
            'count' => $summary['count'],
            'totalNominal' => $summary['totalNominal'],
            'summaryByModule' => $summary['byModule'],
        ]);
    }

    /** @param callable(): Response $callback */
    private function requirePost(Request $request, callable $callback): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->json(['ok' => false, 'error' => 'Metode HTTP tidak diizinkan untuk aksi ini.'], 405);
        }

        return $callback();
    }

    private function resolveModule(mixed $raw): ?PkpModule
    {
        if (!is_string($raw)) {
            return null;
        }

        return PkpModule::tryFromInput($raw);
    }

    /** @return array{0: int, 1: int}|null */
    private function resolvePeriod(Request $request): ?array
    {
        $rawTahun = $request->input('tahun');
        $rawBulan = $request->input('bulan');

        $tahun = ($rawTahun === null || $rawTahun === '') ? (int) date('Y') : (is_numeric($rawTahun) ? (int) $rawTahun : 0);
        $bulan = ($rawBulan === null || $rawBulan === '') ? (int) date('n') : (is_numeric($rawBulan) ? (int) $rawBulan : 0);

        if ($tahun < 2020 || $tahun > 2100 || $bulan < 1 || $bulan > 12) {
            return null;
        }

        return [$tahun, $bulan];
    }

    private function currentUserId(): ?int
    {
        $uid = (int) ($this->session->get('user_id') ?? 0);
        return $uid > 0 ? $uid : null;
    }
}
