<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @var array<string, string> */
    private array $routeParams = [];

    /** @var array<string, mixed>|null */
    private ?array $parsedJson = null;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @param array<string, mixed> $server
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly string $basePath,
        private readonly array $query,
        private readonly array $post,
        private readonly array $files,
        private readonly array $server,
        private readonly ?string $rawBody = null,
    ) {}

    public static function capture(): self
    {
        $rawMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $method = $rawMethod;

        if ($rawMethod === 'POST' && isset($_POST['_method'])) {
            $spoofed = strtoupper((string) $_POST['_method']);
            if (in_array($spoofed, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $spoofed;
            }
        }

        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $uriPath = (string) (parse_url($requestUri, PHP_URL_PATH) ?: '/');

        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $basePath = str_replace('\\', '/', dirname($scriptName));
        if ($basePath === '/' || $basePath === '.') {
            $basePath = '';
        }

        $path = $uriPath;
        if ($basePath !== '' && str_starts_with($uriPath, $basePath)) {
            $path = substr($uriPath, strlen($basePath));
        }

        $path = '/' . trim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $rawBody = PHP_SAPI === 'cli' ? null : (file_get_contents('php://input') ?: null);

        return new self(
            $method,
            $path,
            $basePath,
            $_GET,
            $_POST,
            $_FILES,
            $_SERVER,
            $rawBody
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function path(): string
    {
        return $this->path;
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }

        return $this->query[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }

        $json = $this->json();
        if (array_key_exists($key, $json)) {
            return $json[$key];
        }

        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }

        return $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_merge($this->query, $this->json(), $this->post);
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if ($this->parsedJson !== null) {
            return $this->parsedJson;
        }

        if ($this->rawBody === null || trim($this->rawBody) === '') {
            $this->parsedJson = [];
            return $this->parsedJson;
        }

        $decoded = json_decode($this->rawBody, true);
        $this->parsedJson = is_array($decoded) ? $decoded : [];
        return $this->parsedJson;
    }

    /** @return array<string, mixed>|null */
    public function file(string $key): ?array
    {
        if (!isset($this->files[$key]) || !is_array($this->files[$key])) {
            return null;
        }

        return $this->files[$key];
    }

    public function header(string $name): ?string
    {
        $normalized = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if (isset($this->server[$normalized])) {
            return (string) $this->server[$normalized];
        }

        if (strcasecmp($name, 'Content-Type') === 0 && isset($this->server['CONTENT_TYPE'])) {
            return (string) $this->server['CONTENT_TYPE'];
        }

        return null;
    }

    public function expectsJson(): bool
    {
        $accept = (string) ($this->header('Accept') ?? '');
        if (str_contains($accept, 'application/json')) {
            return true;
        }

        $requestedWith = (string) ($this->header('X-Requested-With') ?? '');
        if (strcasecmp($requestedWith, 'XMLHttpRequest') === 0) {
            return true;
        }

        return str_contains($this->path, '/api/') || str_ends_with($this->path, '/api');
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public function userAgent(): string
    {
        return (string) ($this->server['HTTP_USER_AGENT'] ?? '');
    }

    /** @param array<string, string> $params */
    public function setParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function param(string $key, ?string $default = null): ?string
    {
        return $this->routeParams[$key] ?? $default;
    }
}
