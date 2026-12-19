<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\User;

/**
 * Memvalidasi ulang status akun secara real-time terhadap tabel users pada setiap request
 * untuk menutup celah keamanan SEC-02 (akun nonaktif/dihapus langsung ditolak).
 */
final class SessionValidatorMiddleware implements MiddlewareInterface
{
    private readonly User $users;

    private readonly Session $session;

    public function __construct(?User $users = null, ?Session $session = null)
    {
        $this->users = $users ?? new User();
        $this->session = $session ?? new Session();
    }

    public function handle(Request $request, callable $next): Response
    {
        $rawUserId = $this->session->get('user_id');
        if ($rawUserId === null || $rawUserId === '') {
            return $next($request);
        }

        $userId = (int) $rawUserId;
        $user = $userId > 0 ? $this->users->findForSession($userId) : null;

        if (!is_array($user) || (int) ($user['aktif'] ?? 0) !== 1) {
            $this->session->destroy();

            if ($request->expectsJson()) {
                return Response::json([
                    'ok' => false,
                    'error' => 'Sesi tidak valid atau akun telah dinonaktifkan.',
                ], 401);
            }

            return Response::redirect('/login?reason=inactive');
        }

        $sessionUser = [
            'id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'nama' => (string) $user['nama'],
            'divisi' => strtolower((string) $user['divisi']),
            'id_petugas' => $user['id_petugas'] ?? null,
            'unit_kerja' => $user['unit_kerja'] ?? null,
        ];

        $this->session->set('user_id', $sessionUser['id']);
        $this->session->set('username', $sessionUser['username']);
        $this->session->set('nama', $sessionUser['nama']);
        $this->session->set('divisi', $sessionUser['divisi']);
        $this->session->set('divisi_key', $sessionUser['divisi']);
        $this->session->set('id_petugas', $sessionUser['id_petugas']);
        $this->session->set('unit_kerja', $sessionUser['unit_kerja']);
        $this->session->set('user', $sessionUser);

        return $next($request);
    }
}
