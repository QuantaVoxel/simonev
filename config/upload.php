<?php

declare(strict_types=1);

return [
    'max_bytes' => 15 * 1024 * 1024,
    'allowed_mime_map' => [
        'pdf'  => ['application/pdf'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'doc'  => ['application/msword', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls'  => ['application/vnd.ms-excel', 'application/CDFV2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ],
    'inline_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
    'paths' => [
        'berkas' => dirname(__DIR__) . '/storage/uploads/berkas',
        'penunjang' => dirname(__DIR__) . '/storage/uploads/penunjang',
    ],
];
