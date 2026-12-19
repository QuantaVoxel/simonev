<?php

declare(strict_types=1);

namespace App\Core;

use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger as MonologLogger;

final class Logger
{
    private static ?MonologLogger $instance = null;

    public static function channel(string $logDir = ''): MonologLogger
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $dir = $logDir !== '' ? $logDir : dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $logger = new MonologLogger('simonev');
        $logger->pushHandler(new RotatingFileHandler(
            rtrim($dir, '/') . '/app.log',
            30,
            Level::Debug
        ));

        self::$instance = $logger;
        return self::$instance;
    }

    /** @param array<string, mixed> $context */
    public static function debug(string $message, array $context = []): void
    {
        self::channel()->debug($message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function info(string $message, array $context = []): void
    {
        self::channel()->info($message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::channel()->warning($message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::channel()->error($message, $context);
    }
}
