<?php

// Copied only for an explicitly authorized, five-minute check; no environment/DB access.
declare(strict_types=1);
use App\Support\SharedDatabaseLease;
use App\Support\WebLimits;

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
    require_once '/home/ensenada/backend-laravel-produccion/app/Support/SharedDatabaseLease.php';
    require_once '/home/ensenada/backend-laravel-produccion/app/Support/IwindsProduction.php';
    require_once '/home/ensenada/backend-laravel-produccion/app/Support/ProductionTransport.php';
    require_once '/home/ensenada/backend-laravel-produccion/app/Support/WebLimits.php';
    SharedDatabaseLease::production(false);
    $record = WebLimits::record();
    if (! WebLimits::allowed($_SERVER, $record, time()) || file_exists(WebLimits::ROOT.'/.iwinds-production-enabled')) {
        throw new RuntimeException;
    }
    $ini = [];
    foreach (['memory_limit', 'upload_max_filesize', 'post_max_size', 'max_execution_time'] as $name) {
        $ini[$name] = (string) ini_get($name);
    }
    $result = WebLimits::measure($ini, PHP_SAPI, PHP_VERSION_ID, function_exists('imagewebp') && function_exists('imagecreatefromwebp') && (imagetypes() & IMG_WEBP) !== 0);
    http_response_code($result['passed'] ? 200 : 503);
    header('Content-Type: application/json');
    echo json_encode(['check_id' => $record['name'], ...$result], JSON_THROW_ON_ERROR);
} catch (Throwable) {
    http_response_code(404);
}
