<?php

declare(strict_types=1);

namespace App\Core;

final class Url
{
    /**
     * Menyusun URL aplikasi agar tetap konsisten saat dijalankan di port/host berbeda
     * (mis. php -S 127.0.0.1:8089 ketika .env masih memakai APP_URL port 8000).
     */
    public static function to(string $path = '/'): string
    {
        if (preg_match('#^https?://#i', $path) === 1 || str_starts_with($path, '#') || str_starts_with($path, '?')) {
            return $path;
        }

        $normalized = '/' . ltrim($path, '/');
        if ($normalized === '//') {
            $normalized = '/';
        }

        $httpHost = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($httpHost !== '') {
            return self::scriptBasePath() . $normalized;
        }

        $appUrl = rtrim((string) Config::get('app.url', ''), '/');
        if ($appUrl !== '') {
            return $appUrl . $normalized;
        }

        return self::scriptBasePath() . $normalized;
    }

    private static function scriptBasePath(): string
    {
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $basePath = str_replace('\\', '/', dirname($scriptName));
        if ($basePath === '/' || $basePath === '.') {
            return '';
        }

        return rtrim($basePath, '/');
    }
}
