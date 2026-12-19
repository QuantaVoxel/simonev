<?php

declare(strict_types=1);

return [
    'session_name' => 'SIMONEV_SESSID',
    'session_lifetime' => 7200,
    'max_login_attempts' => 5,
    'lockout_seconds' => 600,
    'headers' => [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
    ],
];
