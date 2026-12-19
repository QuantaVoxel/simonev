<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class CsrfMiddleware implements MiddlewareInterface
{
    /** @var array<int, string> */
    private const MUTATING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private readonly View $view;

    public function __construct(?View $view = null)
    {
        $this->view = $view ?? new View(dirname(__DIR__) . '/Views');
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!in_array($request->method(), self::MUTATING_METHODS, true)) {
            return $next($request);
        }

        $token = $this->extractToken($request);
        if (!Csrf::verify($token)) {
            if ($request->expectsJson()) {
                return Response::json([
                    'ok' => false,
                    'error' => 'Token keamanan (CSRF) tidak valid atau sesi kedaluwarsa. Muat ulang halaman dan coba lagi.',
                ], 419);
            }

            $backUrl = $request->path() === '/logout' ? '/' : $request->path();
            $html = $this->view->render('errors/403', [
                'inAppLayout' => false,
                'backUrl' => $backUrl,
                'message' => 'Token keamanan (CSRF) tidak valid atau sesi telah kedaluwarsa. Silakan kembali, muat ulang halaman, dan coba lagi.',
            ], null);

            return Response::html($html, 403);
        }

        return $next($request);
    }

    private function extractToken(Request $request): ?string
    {
        $raw = $request->input('_csrf');
        if (is_string($raw) && $raw !== '') {
            return $raw;
        }

        $legacyRaw = $request->input('csrf');
        if (is_string($legacyRaw) && $legacyRaw !== '') {
            return $legacyRaw;
        }

        $header = $request->header('X-CSRF-Token');
        if (is_string($header) && $header !== '') {
            return $header;
        }

        return null;
    }
}
