<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Enums\Divisi;

final class GuestMiddleware implements MiddlewareInterface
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
        return $this->validator->handle($request, function (Request $req) use ($next): Response {
            $userId = (int) ($this->session->get('user_id') ?? 0);
            if ($userId > 0) {
                $divisi = Divisi::tryFromInput((string) ($this->session->get('divisi_key') ?? $this->session->get('divisi') ?? ''));
                return Response::redirect($divisi?->homeUrl() ?? '/admin/portal');
            }

            return $next($req);
        });
    }
}
