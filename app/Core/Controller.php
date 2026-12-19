<?php

declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    public function __construct(
        protected readonly View $view,
        protected readonly Session $session,
    ) {}

    /** @param array<string, mixed> $data */
    protected function view(
        string $template,
        array $data = [],
        ?string $layout = 'layouts/app',
        int $status = 200
    ): Response {
        return Response::html($this->view->render($template, $data, $layout), $status);
    }

    /** @param array<string, mixed> $payload */
    protected function json(array $payload, int $status = 200): Response
    {
        return Response::json($payload, $status);
    }

    protected function redirect(
        string $path,
        ?string $flashKey = null,
        ?string $flashMessage = null
    ): Response {
        if ($flashKey !== null && $flashMessage !== null) {
            $this->session->flash($flashKey, $flashMessage);
        }

        return Response::redirect($path);
    }
}
