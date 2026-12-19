<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class AuthMiddleware implements MiddlewareInterface
{
    private readonly Session $session;

    private readonly SessionValidatorMiddleware $validator;

    public function __construct(?Session $session = null, ?SessionValidatorMiddleware $validator = null)
    {
        $this->session = $session ?? new Session();
        $this->validator = $validator ?? new SessionValidatorMiddleware(session: $this->session);
    }

    public function handle(Request $request, callable $next): Response
    {
        $userId = (int) ($this->session->get('user_id') ?? 0);
        if ($userId <= 0) {
            if ($request->expectsJson()) {
                return Response::json([
                    'ok' => false,
                    'error' => 'Sesi login berakhir. Silakan masuk kembali.',
                ], 401);
            }

            $this->session->flash('flash_err', 'Silakan masuk terlebih dahulu untuk mengakses halaman tersebut.');
            return Response::redirect('/login');
        }

        return $this->validator->handle($request, $next);
    }
}
