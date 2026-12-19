<?php

declare(strict_types=1);

namespace App\Core;

final class Config
{
    /** @var array<string, array<string, mixed>> */
    private static array $items = [];

    private static bool $loaded = false;

    public static function load(string $configDir): void
    {
        if (self::$loaded) {
            return;
        }

        $files = glob(rtrim($configDir, '/') . '/*.php');
        if ($files !== false) {
            foreach ($files as $file) {
                $key = pathinfo($file, PATHINFO_FILENAME);
                $data = require $file;
                if (is_array($data)) {
                    self::$items[$key] = $data;
                }
            }
        }

        self::$loaded = true;
    }

    public static function reload(string $configDir): void
    {
        self::$items = [];
        self::$loaded = false;
        self::load($configDir);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = self::$items;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $target = &self::$items;

        foreach ($segments as $segment) {
            if (!isset($target[$segment]) || !is_array($target[$segment])) {
                $target[$segment] = [];
            }
            $target = &$target[$segment];
        }

        $target = $value;
    }
}
