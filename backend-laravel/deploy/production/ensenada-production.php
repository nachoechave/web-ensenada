<?php

// Public bridge only. Application, keys and files stay outside every document root.
declare(strict_types=1);
use App\Support\IwindsProduction;
use App\Support\IwindsPublicProbe;
use App\Support\ProductionTransport;
use App\Support\SharedDatabaseLease;
use Dotenv\Dotenv;

$root = '/home/ensenada/backend-laravel-produccion';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
    require_once $root.'/app/Support/IwindsPublicProbe.php';
    require_once $root.'/app/Support/IwindsProduction.php';
    require_once $root.'/app/Support/SharedDatabaseLease.php';
    require_once $root.'/app/Support/ProductionTransport.php';
    if (! IwindsProduction::allows($_SERVER) || array_key_exists('_method', $_POST)) {
        http_response_code(404);
        exit;
    }
    // Preserve Basic compatibility for an optional restricted Apache preview, never accept Bearer.
    if (! IwindsPublicProbe::stripApacheAuthorization($_SERVER, true)) {
        http_response_code(404);
        exit;
    }
    $apiTransport = ProductionTransport::api();
    if ($apiTransport) {
        ProductionTransport::cors($_SERVER);
        ProductionTransport::verify();
    }
    SharedDatabaseLease::production(true);
    // Always take the shared lease before the application-specific lock.
    $deploymentLock = @fopen($root.'/.production-control-lock', 'c');
    if ($deploymentLock === false || ! flock($deploymentLock, LOCK_SH)) {
        http_response_code(503);
        exit;
    }
    if (! is_file($root.'/'.IwindsProduction::MARKER)) {
        http_response_code(503);
        header('Retry-After: 300');
        exit;
    }
    if ($apiTransport) {
        // No bootstrap or database connection for preflight. A legacy marker cannot open this origin.
        require_once $root.'/vendor/autoload.php';
        $env = Dotenv::parse(file_get_contents($root.'/.env'));
        $expected = ProductionTransport::marker(SharedDatabaseLease::fingerprint($env));
        if (! hash_equals($expected, (string) file_get_contents($root.'/'.IwindsProduction::MARKER))) {
            http_response_code(503);
            exit;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }
    if (PHP_VERSION_ID < 80300 || PHP_VERSION_ID >= 80400
        || (ini_parse_quantity((string) ini_get('memory_limit')) !== -1 && ini_parse_quantity((string) ini_get('memory_limit')) < 268435456)
        || ini_parse_quantity((string) ini_get('upload_max_filesize')) < 33554432
        || ini_parse_quantity((string) ini_get('post_max_size')) < 41943040) {
        http_response_code(503);
        exit;
    }
    header_remove('Cache-Control');
    header_remove('X-Content-Type-Options');
    define('ENSENADA_IWINDS_PRODUCTION', true);
    require $root.'/public/index.php';
} catch (Throwable $exception) {
    // Do not print keys, paths, SQL, request bodies or credentials.
    error_log('Web Ensenada: producción bloqueada; revisar comprobaciones privadas.');
    http_response_code(503);
}
