<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\RoleMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\SessionValidatorMiddleware;
use App\Middleware\SetupGuardMiddleware;
use Dotenv\Dotenv;
use Throwable;

class Application
{
    private readonly Session $session;

    private readonly View $view;

    private readonly Router $router;

    public function __construct(
        private readonly string $basePath,
    ) {
        $this->bootEnvironment();
        Config::load($this->basePath . '/config');

        $timezone = (string) Config::get('app.timezone', 'Asia/Makassar');
        date_default_timezone_set($timezone);

        ExceptionHandler::register();

        $this->session = new Session();
        $this->view = new View($this->basePath . '/app/Views');
        $this->router = new Router($this->view, $this->session);

        $this->registerMiddleware();
        $this->loadRoutes();
    }

    public function handle(Request $request): Response
    {
        $securityHeaders = new SecurityHeadersMiddleware();

        try {
            $this->session->start();
            return $securityHeaders->handle(
                $request,
                fn (Request $req): Response => $this->router->dispatch($req)
            );
        } catch (Throwable $e) {
            return $securityHeaders->apply(ExceptionHandler::handle($e, $request));
        }
    }

    private function registerMiddleware(): void
    {
        $this->router->registerMiddleware('security_headers', SecurityHeadersMiddleware::class);
        $this->router->registerMiddleware('csrf', CsrfMiddleware::class);
        $this->router->registerMiddleware('auth', AuthMiddleware::class);
        $this->router->registerMiddleware('session_validator', SessionValidatorMiddleware::class);
        $this->router->registerMiddleware('role', RoleMiddleware::class);
        $this->router->registerMiddleware('divisi', RoleMiddleware::class);
        $this->router->registerMiddleware('guest', GuestMiddleware::class);
        $this->router->registerMiddleware('setup_guard', SetupGuardMiddleware::class);
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function session(): Session
    {
        return $this->session;
    }

    public function view(): View
    {
        return $this->view;
    }

    public function basePath(string $subPath = ''): string
    {
        if ($subPath === '') {
            return $this->basePath;
        }

        return $this->basePath . '/' . ltrim($subPath, '/');
    }

    private function bootEnvironment(): void
    {
        foreach (getenv() as $envKey => $envVal) {
            if (!array_key_exists($envKey, $_ENV)) {
                $_ENV[$envKey] = $envVal;
            }
        }

        if (is_file($this->basePath . '/.env')) {
            $dotenv = Dotenv::createImmutable($this->basePath);
            $dotenv->safeLoad();
        }
    }

    private function loadRoutes(): void
    {
        $routesFile = $this->basePath . '/routes/web.php';
        if (is_file($routesFile)) {
            $router = $this->router;
            require $routesFile;
        }
    }
}
