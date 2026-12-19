<?php

declare(strict_types=1);

namespace App\Controllers\Yanfaskes;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\PenunjangBerkas;
use App\Services\UploadService;
use App\Services\YanfaskesKelengkapanService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Endpoint aman unggah, lihat/unduh, dan hapus berkas lampiran Faskes Penunjang (SEC-04).
 */
final class PenunjangBerkasController extends Controller
{
    private readonly PenunjangBerkas $penunjangBerkas;

    private readonly UploadService $uploadService;

    public function __construct(
        View $view,
        Session $session,
        ?PenunjangBerkas $penunjangBerkas = null,
        ?UploadService $uploadService = null,
    ) {
        parent::__construct($view, $session);
        $this->penunjangBerkas = $penunjangBerkas ?? new PenunjangBerkas();
        $this->uploadService = $uploadService ?? new UploadService();
    }

    public function show(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? $request->query('id', 0));
        if ($id <= 0) {
            return $this->notFoundResponse($request, 'Berkas tidak ditemukan.');
        }

        $row = $this->penunjangBerkas->findById($id);
        if ($row === null) {
            return $this->notFoundResponse($request, 'Berkas tidak ditemukan.');
        }

        $forceDownload = !empty($request->query('dl')) || !empty($request->query('download'));
        $response = $this->uploadService->createStreamResponse(
            UploadService::CATEGORY_PENUNJANG,
            (string) ($row['nama_simpan'] ?? ''),
            (string) ($row['nama_asli'] ?? 'berkas'),
            (string) ($row['mime_type'] ?? 'application/octet-stream'),
            $forceDownload,
        );

        if ($response === null) {
            return $this->notFoundResponse($request, 'File fisik tidak ditemukan.');
        }

        return $response;
    }

    public function upload(Request $request): Response
    {
        $penunjangId = (int) $request->input('penunjang_id', 0);
        $itemKey = trim((string) $request->input('item_key', ''));
        $rawJenis = strtoupper(trim((string) $request->input('jenis', 'APOTEK')));
        if (!in_array($rawJenis, YanfaskesKelengkapanService::PENUNJANG_JENIS, true)) {
            $rawJenis = 'APOTEK';
        }

        $defaultBack = '/yanfaskes/penunjang?jenis=' . urlencode($rawJenis)
            . ($penunjangId > 0 ? '&detail=' . $penunjangId : '');
        $backUrl = $this->safeBackUrl($request, $defaultBack);

        $penunjang = $penunjangId > 0 ? $this->penunjangBerkas->findPenunjang($penunjangId) : null;
        if ($penunjang === null) {
            return $this->errorResponse($request, 'Data faskes penunjang tidak ditemukan.', 404, $backUrl);
        }

        $jenis = strtoupper(trim((string) ($penunjang['jenis'] ?? $rawJenis)));
        $meta = YanfaskesKelengkapanService::penunjangMeta($jenis);
        $items = is_array($meta['items'] ?? null) ? $meta['items'] : [];
        if ($itemKey === '' || !array_key_exists($itemKey, $items)) {
            return $this->errorResponse($request, 'Item berkas penunjang tidak dikenali.', 422, $backUrl);
        }

        try {
            $stored = $this->uploadService->store(
                $request->file('berkas'),
                UploadService::CATEGORY_PENUNJANG
            );
        } catch (InvalidArgumentException $e) {
            return $this->errorResponse($request, $e->getMessage(), 422, $backUrl);
        } catch (RuntimeException $e) {
            return $this->errorResponse($request, $e->getMessage(), 500, $backUrl);
        }

        // Perbaikan SEC-04: selalu baca user_id standar aplikasi (bukan $_SESSION['user']['id'])
        $userId = $this->currentUserId();

        try {
            $newId = $this->penunjangBerkas->create([
                'penunjang_id' => $penunjangId,
                'jenis' => $jenis,
                'item_key' => $itemKey,
                'nama_asli' => $stored['nama_asli'],
                'nama_simpan' => $stored['nama_simpan'],
                'mime_type' => $stored['mime_type'],
                'ukuran' => $stored['ukuran'],
                'uploaded_by' => $userId,
            ]);
        } catch (Throwable) {
            $this->uploadService->delete(UploadService::CATEGORY_PENUNJANG, $stored['nama_simpan']);
            return $this->errorResponse($request, 'Gagal menyimpan metadata berkas lampiran.', 500, $backUrl);
        }

        $okMessage = 'Lampiran "' . $stored['nama_asli'] . '" berhasil diunggah.';
        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => $okMessage,
                'file' => [
                    'id' => $newId,
                    'penunjang_id' => $penunjangId,
                    'jenis' => $jenis,
                    'item_key' => $itemKey,
                    'nama_asli' => $stored['nama_asli'],
                    'mime_type' => $stored['mime_type'],
                    'ukuran' => $stored['ukuran'],
                    'uploaded_by' => $userId,
                ],
            ]);
        }

        return $this->redirect($backUrl, 'flash_ok', $okMessage);
    }

    public function destroy(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? $request->input('berkas_id', $request->input('id', 0)));
        $rawJenis = strtoupper(trim((string) $request->input('jenis', 'APOTEK')));
        if (!in_array($rawJenis, YanfaskesKelengkapanService::PENUNJANG_JENIS, true)) {
            $rawJenis = 'APOTEK';
        }
        $penunjangId = (int) $request->input('penunjang_id', 0);
        $defaultBack = '/yanfaskes/penunjang?jenis=' . urlencode($rawJenis)
            . ($penunjangId > 0 ? '&detail=' . $penunjangId : '');
        $backUrl = $this->safeBackUrl($request, $defaultBack);

        if ($id <= 0) {
            return $this->errorResponse($request, 'Berkas lampiran tidak ditemukan.', 404, $backUrl);
        }

        $row = $this->penunjangBerkas->findById($id);
        if ($row === null) {
            return $this->errorResponse($request, 'Berkas lampiran tidak ditemukan.', 404, $backUrl);
        }

        $this->penunjangBerkas->deleteById($id);
        $this->uploadService->delete(UploadService::CATEGORY_PENUNJANG, (string) ($row['nama_simpan'] ?? ''));

        $okMessage = 'Lampiran "' . (string) ($row['nama_asli'] ?? '') . '" telah dihapus.';
        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => $okMessage,
            ]);
        }

        return $this->redirect($backUrl, 'flash_ok', $okMessage);
    }

    private function currentUserId(): ?int
    {
        $raw = $this->session->get('user_id');
        if ($raw === null || $raw === '' || !is_numeric($raw)) {
            return null;
        }

        $id = (int) $raw;
        return $id > 0 ? $id : null;
    }

    private function safeBackUrl(Request $request, string $fallback): string
    {
        $raw = trim((string) $request->input('back', ''));
        if (
            $raw === ''
            || !str_starts_with($raw, '/')
            || str_starts_with($raw, '//')
            || str_contains($raw, '..')
            || preg_match('/[\r\n\0]/', $raw) === 1
        ) {
            return $fallback;
        }

        return $raw;
    }

    private function errorResponse(Request $request, string $message, int $status, string $backUrl): Response
    {
        if ($request->expectsJson()) {
            return $this->json(['ok' => false, 'error' => $message], $status);
        }

        return $this->redirect($backUrl, 'flash_err', $message);
    }

    private function notFoundResponse(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return $this->json(['ok' => false, 'error' => $message], 404);
        }

        return Response::html($message, 404);
    }
}
