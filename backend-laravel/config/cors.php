<?php

return [
    // Production CORS is emitted once by ProductionTransport at the guarded entry point.
    'paths' => [],
    'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'DELETE', 'OPTIONS'],
    'allowed_origins' => ['https://www.ensenada.gov.ar'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type', 'X-CSRF-TOKEN', 'Range', 'Accept'],
    'exposed_headers' => ['Content-Disposition', 'Content-Range', 'Accept-Ranges'],
    'max_age' => 0,
    'supports_credentials' => true,
];
