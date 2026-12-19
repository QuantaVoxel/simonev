<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\User;

final class SetupGuardMiddleware implements MiddlewareInterface
{
    private readonly User $users;

    private readonly View $view;

    public function __construct(?User $users = null, ?View $view = null)
    {
        $this->users = $users ?? new User();
        $this->view = $view ?? new View(dirname(__DIR__) . '/Views');
    }

    public function handle(Request $request, callable $next): Response
    {
        $setupKey = trim((string) Config::get('app.setup_key', ''));
        if (strlen($setupKey) < 8) {
            return $this->forbidden(
                $request,
                'Halaman setup dikunci. Isi SETUP_KEY minimal 8 karakter di berkas .env untuk mengaktifkan setup awal.',
                '/login'
            );
        }

        if ($this->users->hasActiveAdmin()) {
            return $this->forbidden(
                $request,
                'Setup awal sudah selesai karena akun administrator aktif sudah tersedia. Silakan masuk melalui halaman login.',
                '/login'
            );
        }

        return $next($request);
    }

    private function forbidden(Request $request, string $message, string $backUrl): Response
    {
        if ($request->expectsJson()) {
            return Response::json(['ok' => false, 'error' => $message], 403);
        }

        $html = $this->view->render('errors/403', [
            'inAppLayout' => false,
            'backUrl' => $backUrl,
            'message' => $message,
        ], null);

        return Response::html($html, 403);
    }
}
