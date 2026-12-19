<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\MiddlewareInterface;
use RuntimeException;

final class Router
{
    /**
     * @var array<int, array{
     *     method: string,
     *     pattern: string,
     *     regex: string,
     *     paramNames: array<int, string>,
     *     handler: array{0: class-string, 1: string}|callable,
     *     middleware: array<int, string>
     * }>
     */
    private array $routes = [];

    /** @var array<int, array{prefix: string, middleware: array<int, string>}> */
    private array $groupStack = [];

    /** @var array<string, class-string<MiddlewareInterface>> */
    private array $middlewareMap = [];

    public function __construct(
        private readonly View $view,
        private readonly Session $session,
    ) {}

    /** @param class-string<MiddlewareInterface> $className */
    public function registerMiddleware(string $alias, string $className): void
    {
        $this->middlewareMap[$alias] = $className;
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, string> $middleware
     */
    public function get(string $path, array|callable $handler, array $middleware = []): void
    {
        $this->addRoute('GET', $path, $handler, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, string> $middleware
     */
    public function post(string $path, array|callable $handler, array $middleware = []): void
    {
        $this->addRoute('POST', $path, $handler, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, string> $middleware
     */
    public function put(string $path, array|callable $handler, array $middleware = []): void
    {
        $this->addRoute('PUT', $path, $handler, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, string> $middleware
     */
    public function delete(string $path, array|callable $handler, array $middleware = []): void
    {
        $this->addRoute('DELETE', $path, $handler, $middleware);
    }

    /**
     * @param array<int, string> $middleware
     * @param callable(self): void $callback
     */
    public function group(string $prefix, array $middleware, callable $callback): void
    {
        $this->groupStack[] = [
            'prefix' => trim($prefix, '/'),
            'middleware' => $middleware,
        ];

        try {
            $callback($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method();
        $path = $request->path();

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            $params = [];
            foreach ($route['paramNames'] as $name) {
                if (isset($matches[$name])) {
                    $params[$name] = (string) $matches[$name];
                }
            }
            $request->setParams($params);

            $coreAction = fn (Request $req): Response => $this->invokeHandler($route['handler'], $req);
            $pipeline = $this->buildMiddlewarePipeline($route['middleware'], $coreAction);

            return $pipeline($request);
        }

        return $this->notFound($request);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, string> $middleware
     */
    private function addRoute(string $method, string $path, array|callable $handler, array $middleware): void
    {
        $prefixSegments = [];
        $groupMiddleware = [];

        foreach ($this->groupStack as $group) {
            if ($group['prefix'] !== '') {
                $prefixSegments[] = $group['prefix'];
            }
            foreach ($group['middleware'] as $mw) {
                $groupMiddleware[] = $mw;
            }
        }

        $trimmedPath = trim($path, '/');
        if ($trimmedPath !== '') {
            $prefixSegments[] = $trimmedPath;
        }

        $fullPattern = '/' . implode('/', $prefixSegments);
        if ($fullPattern !== '/') {
            $fullPattern = rtrim($fullPattern, '/');
        }

        $paramNames = [];
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $match) use (&$paramNames): string {
                $paramNames[] = $match[1];
                return '(?P<' . $match[1] . '>[^/]+)';
            },
            $fullPattern
        );

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $fullPattern,
            'regex' => '#^' . $regex . '$#',
            'paramNames' => $paramNames,
            'handler' => $handler,
            'middleware' => array_values(array_unique(array_merge($groupMiddleware, $middleware))),
        ];
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    private function invokeHandler(array|callable $handler, Request $request): Response
    {
        if (is_callable($handler)) {
            $result = $handler($request);
            if ($result instanceof Response) {
                return $result;
            }
            return Response::html((string) $result);
        }

        [$class, $method] = $handler;
        if (!class_exists($class)) {
            throw new RuntimeException('Controller tidak ditemukan: ' . $class);
        }

        $controller = new $class($this->view, $this->session);
        if (!method_exists($controller, $method)) {
            throw new RuntimeException(sprintf('Method %s::%s tidak ditemukan.', $class, $method));
        }

        $result = $controller->$method($request);
        if ($result instanceof Response) {
            return $result;
        }

        return Response::html((string) $result);
    }

    /**
     * @param array<int, string> $middlewareList
     * @param callable(Request): Response $core
     * @return callable(Request): Response
     */
    private function buildMiddlewarePipeline(array $middlewareList, callable $core): callable
    {
        $next = $core;

        for ($i = count($middlewareList) - 1; $i >= 0; $i--) {
            $spec = $middlewareList[$i];
            $next = function (Request $req) use ($spec, $next): Response {
                $instance = $this->resolveMiddleware($spec);
                return $instance->handle($req, $next);
            };
        }

        return $next;
    }

    private function resolveMiddleware(string $spec): MiddlewareInterface
    {
        $parts = explode(':', $spec, 2);
        $alias = $parts[0];
        $argument = $parts[1] ?? null;

        $class = $this->middlewareMap[$alias] ?? $alias;
        if (!class_exists($class)) {
            throw new RuntimeException('Middleware tidak ditemukan: ' . $spec);
        }

        $instance = $argument !== null ? new $class($argument) : new $class();
        if (!$instance instanceof MiddlewareInterface) {
            throw new RuntimeException('Middleware harus mengimplementasikan MiddlewareInterface: ' . $class);
        }

        return $instance;
    }

    private function notFound(Request $request): Response
    {
        if ($request->expectsJson()) {
            return Response::json(['ok' => false, 'error' => 'Rute tidak ditemukan.'], 404);
        }

        return Response::html(
            '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>404 - Halaman Tidak Ditemukan</title></head>'
            . '<body style="font-family:system-ui,sans-serif;padding:40px;text-align:center;">'
            . '<h1>404 — Halaman Tidak Ditemukan</h1>'
            . '<p>Alamat yang Anda buka tidak tersedia pada aplikasi SIMONEV BPJS.</p></body></html>',
            404
        );
    }
}
