<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Enums\Divisi;
use App\Models\User;
use App\Services\BackupService;
use Throwable;

/**
 * Controller fitur Backup Database & Lampiran Web khusus Administrator (Fase 2 Opsional).
 */
final class BackupController extends Controller
{
    private readonly BackupService $backupService;

    private readonly User $users;

    public function __construct(
        View $view,
        Session $session,
        ?BackupService $backupService = null,
        ?User $users = null,
    ) {
        parent::__construct($view, $session);
        $this->backupService = $backupService ?? new BackupService();
        $this->users = $users ?? new User();
    }

    public function index(Request $request): Response
    {
        return $this->renderBackupPage();
    }

    public function download(Request $request): Response
    {
        $userId = (int) ($this->session->get('user_id') ?? 0);
        $user = $userId > 0 ? $this->users->findById($userId) : null;

        if (
            !is_array($user)
            || (int) ($user['aktif'] ?? 0) !== 1
            || strtolower((string) ($user['divisi'] ?? '')) !== Divisi::Admin->value
        ) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => 'Akses ditolak. Hanya administrator aktif yang dapat mengunduh backup.'], 403);
            }

            return $this->view('errors/403', [
                'pageTitle' => 'Akses Ditolak',
                'inAppLayout' => true,
                'backUrl' => '/login',
                'message' => 'Hanya administrator aktif yang dapat mengunduh paket backup sistem.',
            ], 'layouts/app', 403);
        }

        $password = (string) $request->input('password', '');
        if ($password === '') {
            $errMsg = 'Password admin wajib diisi untuk mengonfirmasi unduhan backup.';
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $errMsg], 422);
            }

            return $this->renderBackupPage($errMsg, 422);
        }

        $passwordHash = (string) ($user['password_hash'] ?? '');
        if ($passwordHash === '' || !password_verify($password, $passwordHash)) {
            $this->safeLogWarning('Konfirmasi password backup gagal', [
                'user_id' => $userId,
                'username' => (string) ($user['username'] ?? ''),
                'timestamp' => date(DATE_ATOM),
                'ip' => $request->ip(),
            ]);

            $errMsg = 'Password konfirmasi tidak sesuai. Silakan periksa kembali password akun admin Anda.';
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $errMsg], 422);
            }

            return $this->renderBackupPage($errMsg, 422);
        }

        try {
            $archive = $this->backupService->buildBackupArchive(
                adminUserId: $userId,
                adminUsername: (string) ($user['username'] ?? ''),
                adminNama: (string) ($user['nama'] ?? ''),
                ipAddress: $request->ip(),
            );
        } catch (Throwable $e) {
            $this->safeLogError('Gagal membuat arsip backup', [
                'user_id' => $userId,
                'username' => (string) ($user['username'] ?? ''),
                'error' => $e->getMessage(),
                'timestamp' => date(DATE_ATOM),
            ]);

            $errMsg = 'Gagal menyusun arsip backup database & lampiran. Periksa izin direktori storage/ dan ekstensi PHP zip.';
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => $errMsg], 500);
            }

            return $this->renderBackupPage($errMsg, 500);
        }

        $safeName = str_replace(['"', "\r", "\n", '\\', '/'], '_', basename($archive['filename']));

        return (new Response($archive['binary'], 200))
            ->withHeader('Content-Type', $archive['mime'])
            ->withHeader('Content-Disposition', sprintf('attachment; filename="%s"', $safeName))
            ->withHeader('Content-Length', (string) $archive['size'])
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }

    private function renderBackupPage(string $error = '', int $status = 200): Response
    {
        $summary = $this->backupService->getSummary();

        return $this->view('admin/backup', [
            'pageTitle' => 'Backup Database & Lampiran',
            'pageSubtitle' => 'Unduh cadangan penuh basis data MySQL/MariaDB dan berkas lampiran storage/uploads/ dalam satu arsip ZIP.',
            'breadcrumbs' => [
                'Administrasi' => '/admin/portal',
                'Backup Database & Lampiran' => null,
            ],
            'activeDivisi' => 'admin',
            'summary' => $summary,
            'error' => $error,
            'adminUsername' => (string) ($this->session->get('username') ?? 'admin'),
        ], 'layouts/app', $status);
    }

    /** @param array<string, mixed> $context */
    private function safeLogWarning(string $message, array $context = []): void
    {
        try {
            Logger::warning($message, $context);
        } catch (Throwable) {
        }
    }

    /** @param array<string, mixed> $context */
    private function safeLogError(string $message, array $context = []): void
    {
        try {
            Logger::error($message, $context);
        } catch (Throwable) {
        }
    }
}
