<?php

declare(strict_types=1);

namespace App\Controllers\Yanfaskes;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Berkas;
use App\Services\UploadService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Endpoint aman unggah, lihat/unduh, dan hapus berkas lampiran FKTP & FKRTL (SEC-04).
 */
final class BerkasController extends Controller
{
    private readonly Berkas $berkas;

    private readonly UploadService $uploadService;

    public function __construct(
        View $view,
        Session $session,
        ?Berkas $berkas = null,
        ?UploadService $uploadService = null,
    ) {
        parent::__construct($view, $session);
        $this->berkas = $berkas ?? new Berkas();
        $this->uploadService = $uploadService ?? new UploadService();
    }

    public function show(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? $request->query('id', 0));
        if ($id <= 0) {
            return $this->notFoundResponse($request, 'Berkas tidak ditemukan.');
        }

        $row = $this->berkas->findById($id);
        if ($row === null) {
            return $this->notFoundResponse($request, 'Berkas tidak ditemukan.');
        }

        $forceDownload = !empty($request->query('dl')) || !empty($request->query('download'));
        $response = $this->uploadService->createStreamResponse(
            UploadService::CATEGORY_BERKAS,
            (string) ($row['nama_file'] ?? ''),
            (string) ($row['nama_asli'] ?? 'berkas'),
            (string) ($row['mime_type'] ?? 'application/octet-stream'),
            $forceDownload,
        );

        if ($response === null) {
            return $this->notFoundResponse($request, 'File fisik tidak ditemukan di server.');
        }

        return $response;
    }

    public function upload(Request $request): Response
    {
        $faskesId = (int) $request->input('faskes_id', 0);
        $jenis = strtoupper(trim((string) $request->input('jenis', '')));
        $itemId = (int) $request->input('item_id', 0);

        if (!in_array($jenis, ['FKTP', 'FKRTL'], true) || $faskesId <= 0 || $itemId <= 0) {
            return $this->errorResponse($request, 'Parameter faskes atau butir dokumen tidak valid.', 422);
        }

        if (!$this->berkas->faskesExistsWithJenis($faskesId, $jenis)) {
            return $this->errorResponse($request, 'Faskes tidak ditemukan.', 404);
        }

        if (!$this->berkas->validItemExists($itemId, $jenis)) {
            return $this->errorResponse($request, 'Butir dokumen tidak valid.', 422);
        }

        try {
            $stored = $this->uploadService->store(
                $request->file('berkas'),
                UploadService::CATEGORY_BERKAS
            );
        } catch (InvalidArgumentException $e) {
            return $this->errorResponse($request, $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            return $this->errorResponse($request, $e->getMessage(), 500);
        }

        $userId = $this->currentUserId();

        try {
            $newId = $this->berkas->create([
                'faskes_id' => $faskesId,
                'jenis' => $jenis,
                'item_id' => $itemId,
                'nama_asli' => $stored['nama_asli'],
                'nama_file' => $stored['nama_simpan'],
                'mime_type' => $stored['mime_type'],
                'ukuran' => $stored['ukuran'],
                'diunggah_oleh' => $userId,
            ]);
        } catch (Throwable) {
            $this->uploadService->delete(UploadService::CATEGORY_BERKAS, $stored['nama_simpan']);
            return $this->errorResponse($request, 'Gagal mencatat metadata berkas ke database.', 500);
        }

        if ($this->shouldRedirectBack($request)) {
            return $this->redirect(
                $this->safeBackUrl($request, '/yanfaskes'),
                'flash_ok',
                'Berkas "' . $stored['nama_asli'] . '" berhasil diunggah.'
            );
        }

        return $this->json([
            'ok' => true,
            'message' => 'Berkas berhasil diunggah.',
            'file' => [
                'id' => $newId,
                'faskes_id' => $faskesId,
                'jenis' => $jenis,
                'item_id' => $itemId,
                'nama_asli' => $stored['nama_asli'],
                'mime_type' => $stored['mime_type'],
                'ukuran' => $stored['ukuran'],
                'diunggah_oleh' => $userId,
            ],
        ]);
    }

    public function destroy(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? $request->input('id', 0));
        if ($id <= 0) {
            return $this->errorResponse($request, 'Berkas tidak ditemukan.', 404);
        }

        $row = $this->berkas->findById($id);
        if ($row === null) {
            return $this->errorResponse($request, 'Berkas tidak ditemukan.', 404);
        }

        $this->berkas->deleteById($id);
        $this->uploadService->delete(UploadService::CATEGORY_BERKAS, (string) ($row['nama_file'] ?? ''));

        if ($this->shouldRedirectBack($request)) {
            return $this->redirect(
                $this->safeBackUrl($request, '/yanfaskes'),
                'flash_ok',
                'Berkas "' . (string) ($row['nama_asli'] ?? '') . '" telah dihapus.'
            );
        }

        return $this->json([
            'ok' => true,
            'message' => 'Berkas berhasil dihapus.',
        ]);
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

    private function shouldRedirectBack(Request $request): bool
    {
        if ($request->expectsJson()) {
            return false;
        }

        $back = $request->input('back');
        return is_string($back) && trim($back) !== '';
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

    private function errorResponse(Request $request, string $message, int $status): Response
    {
        if ($this->shouldRedirectBack($request)) {
            return $this->redirect($this->safeBackUrl($request, '/yanfaskes'), 'flash_err', $message);
        }

        return $this->json(['ok' => false, 'error' => $message], $status);
    }

    private function notFoundResponse(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return $this->json(['ok' => false, 'error' => $message], 404);
        }

        return Response::html($message, 404);
    }
}
