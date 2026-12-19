<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    public function __construct(
        private readonly string $viewsPath,
    ) {}

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $e = static fn (mixed $value): string => htmlspecialchars(
            (string) ($value ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $js = static function (mixed $value): string {
            $encoded = json_encode(
                $value,
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            );
            return $encoded === false ? 'null' : $encoded;
        };

        $csrfField = static fn (): string => Csrf::field();
        $csrfToken = static fn (): string => Csrf::token();
        $url = static fn (string $path = '/'): string => self::buildUrl($path);
        $asset = static fn (string $path): string => self::buildUrl('/assets/' . ltrim($path, '/'));
        $flash = static fn (string $key, ?string $default = null): ?string => Flash::get($key, $default);

        $content = $this->renderFile($template, array_merge($data, [
            'e' => $e,
            'js' => $js,
            'csrfField' => $csrfField,
            'csrfToken' => $csrfToken,
            'url' => $url,
            'asset' => $asset,
            'flash' => $flash,
        ]));

        if ($layout === null || $layout === '') {
            return $content;
        }

        return $this->renderFile($layout, array_merge($data, [
            'content' => $content,
            'e' => $e,
            'js' => $js,
            'csrfField' => $csrfField,
            'csrfToken' => $csrfToken,
            'url' => $url,
            'asset' => $asset,
            'flash' => $flash,
        ]));
    }

    /** @param array<string, mixed> $variables */
    private function renderFile(string $template, array $variables): string
    {
        $file = rtrim($this->viewsPath, '/') . '/' . ltrim($template, '/') . '.php';
        if (!is_file($file)) {
            throw new RuntimeException('Template view tidak ditemukan: ' . $template);
        }

        extract($variables, EXTR_SKIP);

        ob_start();
        try {
            require $file;
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            throw $e;
        }
    }

    private static function buildUrl(string $path): string
    {
        return Url::to($path);
    }
}
