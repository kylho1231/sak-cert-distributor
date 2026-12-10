<?php

declare(strict_types=1);

http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

echo json_encode(
    [
        'status' => 'ok',
        'service' => 'sak-cert-distributor',
        'php' => PHP_VERSION,
    ],
    JSON_UNESCAPED_SLASHES
);
