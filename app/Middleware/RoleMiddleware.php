<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Enums\Divisi;

final class RoleMiddleware implements MiddlewareInterface
{
    /** @var array<int, string> */
    private readonly array $allowedRoles;

    private readonly Session $session;

    private readonly View $view;

    public function __construct(
        string $roles = '',
        ?Session $session = null,
        ?View $view = null,
    ) {
        $parsed = array_filter(array_map(
            static fn (string $r): string => strtolower(trim($r)),
            explode(',', $roles)
        ));
        $this->allowedRoles = array_values($parsed);
        $this->session = $session ?? new Session();
        $this->view = $view ?? new View(dirname(__DIR__) . '/Views');
    }

    public function handle(Request $request, callable $next): Response
    {
        $userId = (int) ($this->session->get('user_id') ?? 0);
        if ($userId <= 0) {
            if ($request->expectsJson()) {
                return Response::json(['ok' => false, 'error' => 'Sesi login berakhir.'], 401);
            }
            return Response::redirect('/login');
        }

        $userDivisi = strtolower((string) ($this->session->get('divisi_key') ?? $this->session->get('divisi') ?? ''));

        // Administrator memiliki akses penuh ke seluruh divisi dan area admin
        $isAllowed = $userDivisi === Divisi::Admin->value
            || ($userDivisi !== '' && in_array($userDivisi, $this->allowedRoles, true));

        if (!$isAllowed) {
            if ($request->expectsJson()) {
                return Response::json([
                    'ok' => false,
                    'error' => 'Akses ditolak untuk divisi Anda.',
                ], 403);
            }

            $homeUrl = Divisi::tryFromInput($userDivisi)?->homeUrl() ?? '/login';
            $html = $this->view->render('errors/403', [
                'pageTitle' => 'Akses Ditolak',
                'inAppLayout' => true,
                'backUrl' => $homeUrl,
                'message' => 'Halaman ini hanya dapat diakses oleh divisi yang berwenang. Akun Anda tidak memiliki hak akses.',
            ], 'layouts/app');

            return Response::html($html, 403);
        }

        return $next($request);
    }
}
