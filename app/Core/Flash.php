<?php

declare(strict_types=1);

namespace App\Core;

final class Flash
{
    private const SESSION_KEY = '_flash';

    public static function set(string $key, string $message): void
    {
        $_SESSION[self::SESSION_KEY][$key] = $message;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[self::SESSION_KEY][$key]);
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (!isset($_SESSION[self::SESSION_KEY][$key])) {
            return $default;
        }

        $message = (string) $_SESSION[self::SESSION_KEY][$key];
        unset($_SESSION[self::SESSION_KEY][$key]);
        return $message;
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            return [];
        }

        $messages = $_SESSION[self::SESSION_KEY];
        unset($_SESSION[self::SESSION_KEY]);
        return $messages;
    }
}
