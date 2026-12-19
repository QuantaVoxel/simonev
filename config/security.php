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
        'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'",
    ],
];
