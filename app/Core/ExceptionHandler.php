<?php

declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

final class ExceptionHandler
{
    public static function register(): void
    {
        set_error_handler(static function (
            int $severity,
            string $message,
            string $file,
            int $line
        ): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }

            throw new ErrorException($message, 0, $severity, $file, $line);
        });
    }

    public static function handle(Throwable $e, Request $request): Response
    {
        $userId = $_SESSION['user_id'] ?? null;

        Logger::error($e->getMessage(), [
            'exception' => $e::class,
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'uri' => $request->path(),
            'method' => $request->method(),
            'user_id' => $userId,
        ]);

        $debug = (bool) Config::get('app.debug', false)
            && Config::get('app.env', 'production') === 'local';

        if ($request->expectsJson()) {
            $payload = [
                'ok' => false,
                'error' => $debug
                    ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
                    : 'Terjadi kesalahan sistem. Hubungi administrator.',
            ];
            return Response::json($payload, 500);
        }

        if ($debug) {
            $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = sprintf(
                '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Kesalahan Aplikasi</title>'
                . '<style>body{font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;padding:24px;}'
                . '.box{max-width:900px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;}'
                . 'pre{background:#0f172a;color:#e2e8f0;padding:16px;border-radius:8px;overflow:auto;font-size:13px;}</style></head>'
                . '<body><div class="box"><h1>%s</h1><p><strong>%s</strong></p><p>%s:%d</p><pre>%s</pre></div></body></html>',
                $esc($e::class),
                $esc($e->getMessage()),
                $esc($e->getFile()),
                $e->getLine(),
                $esc($e->getTraceAsString())
            );
            return Response::html($html, 500);
        }

        return Response::html(
            '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>500 - Kesalahan Sistem</title></head>'
            . '<body style="font-family:system-ui,sans-serif;padding:40px;text-align:center;">'
            . '<h1>500 — Terjadi Kesalahan Sistem</h1>'
            . '<p>Silakan coba lagi atau hubungi administrator.</p></body></html>',
            500
        );
    }
}
