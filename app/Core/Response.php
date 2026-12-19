<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Response
{
    /** @var array<string, string> */
    private array $headers = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'",
    ];

    public function __construct(
        private string $content = '',
        private int $status = 200,
        private ?string $filePath = null,
    ) {}

    public static function html(string $body, int $status = 200): self
    {
        $response = new self($body, $status);
        return $response->withHeader('Content-Type', 'text/html; charset=UTF-8');
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $response = new self($encoded === false ? '{}' : $encoded, $status);
        return $response->withHeader('Content-Type', 'application/json; charset=UTF-8');
    }

    public static function redirect(string $path, int $status = 302): self
    {
        $target = self::resolveUrl($path);
        $response = new self('', $status);
        return $response->withHeader('Location', $target);
    }

    public static function streamFile(
        string $absPath,
        string $downloadName,
        string $mimeType,
        bool $inline = false
    ): self {
        if (!is_file($absPath) || !is_readable($absPath)) {
            throw new RuntimeException('Berkas tidak ditemukan atau tidak dapat dibaca.');
        }

        $safeName = str_replace(['"', "\r", "\n", '\\', '/'], '_', basename($downloadName));
        $disposition = $inline ? 'inline' : 'attachment';

        $response = new self('', 200, $absPath);
        return $response
            ->withHeader('Content-Type', $mimeType)
            ->withHeader('Content-Disposition', sprintf('%s; filename="%s"', $disposition, $safeName))
            ->withHeader('Content-Length', (string) filesize($absPath))
            ->withHeader('Cache-Control', 'no-store, private');
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = $value;
        return $clone;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function content(): string
    {
        return $this->content;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }

        if ($this->filePath !== null) {
            readfile($this->filePath);
            return;
        }

        echo $this->content;
    }

    private static function resolveUrl(string $path): string
    {
        return Url::to($path);
    }
}
