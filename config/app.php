<?php

declare(strict_types=1);

return [
    'name' => $_ENV['APP_NAME'] ?? 'SIMONEV BPJS',
    'env' => $_ENV['APP_ENV'] ?? 'production',
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) ($_ENV['APP_URL'] ?? ''), '/'),
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Asia/Makassar',
    'auto_migrate' => filter_var($_ENV['AUTO_MIGRATE'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'setup_key' => (string) ($_ENV['SETUP_KEY'] ?? ''),
];
