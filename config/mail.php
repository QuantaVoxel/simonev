<?php

declare(strict_types=1);

return [
    'enabled' => filter_var($_ENV['MAIL_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'host' => trim((string) ($_ENV['MAIL_HOST'] ?? '')),
    'port' => (int) ($_ENV['MAIL_PORT'] ?? 587),
    'username' => (string) ($_ENV['MAIL_USERNAME'] ?? ''),
    'password' => (string) ($_ENV['MAIL_PASSWORD'] ?? ''),
    'encryption' => strtolower(trim((string) ($_ENV['MAIL_ENCRYPTION'] ?? 'tls'))),
    'from_address' => trim((string) ($_ENV['MAIL_FROM_ADDRESS'] ?? '')),
    'from_name' => trim((string) ($_ENV['MAIL_FROM_NAME'] ?? 'SIMONEV BPJS Kesehatan')),
    'rate_limit_per_minute' => max(1, (int) ($_ENV['MAIL_RATE_LIMIT_PER_MINUTE'] ?? 30)),
];
