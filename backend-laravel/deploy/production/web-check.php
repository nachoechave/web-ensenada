<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
umask(0077);
require dirname(__DIR__, 2).'/vendor/autoload.php';
use App\Support\SharedDatabaseLease as Lease;
use App\Support\WebLimits;

try {
    Lease::lock(true);
    $state = Lease::state();
    $op = $argv[1] ?? '';
    if (($state['owner'] ?? '') !== 'production' || ! in_array($state['phase'] ?? '', ['prepared', 'active'], true) || Lease::role(false) !== 'production' || file_exists(WebLimits::ROOT.'/.iwinds-production-enabled')) {
        throw new RuntimeException('Producción debe ser propietaria exclusiva y permanecer cerrada.');
    }
    $directory = WebLimits::ROOT.'/deploy-state';
    if (! is_dir($directory)) {
        mkdir($directory, 0700);
    }
    if (realpath($directory) !== $directory || (fileperms($directory) & 0077) !== 0) {
        throw new RuntimeException('Estado privado no canónico.');
    }
    $access = WebLimits::WEB.'/.htaccess';
    if (is_link($access) || ! is_file($access) || realpath(WebLimits::WEB) !== WebLimits::WEB) {
        throw new RuntimeException('Protección web existente requerida.');
    }
    if ($op === 'prepare') {
        if (count($argv) !== 5 || $argv[4] !== '--authorize-temporary-web-check' || ! str_starts_with($argv[2], '--ip=') || ! str_starts_with($argv[3], '--basic-file=')) {
            throw new RuntimeException('prepare --ip=IP_REAL --basic-file=ARCHIVO_BASIC_EXISTENTE --authorize-temporary-web-check');
        }
        $ip = substr($argv[2], 5);
        $basic = substr($argv[3], 13);
        if (! filter_var($ip, FILTER_VALIDATE_IP) || realpath($basic) !== $basic || ! is_file($basic) || ! is_readable($basic) || ! str_starts_with($basic, '/home/ensenada/') || str_starts_with($basic, '/home/ensenada/public_html/') || preg_match('/["\r\n]/', $basic) || (fileperms($basic) & 0002) !== 0) {
            throw new RuntimeException('IP real y archivo Basic privado existente requeridos. No se crean contraseñas.');
        }
        if (file_exists(WebLimits::RECORD) || is_link(WebLimits::RECORD)) {
            throw new RuntimeException('Cerrar primero la comprobación anterior.');
        }
        $name = 'iwinds-web-limits-'.bin2hex(random_bytes(12)).'.php';
        $original = file_get_contents($access);
        $mode = fileperms($access) & 0777;
        $folder = $directory.'/'.substr($name, 0, -4);
        if (! mkdir($folder, 0700)) {
            throw new RuntimeException('Respaldo nuevo requerido.');
        }
        Lease::atomic($folder.'/htaccess-before', $original);
        $prefix = "RewriteEngine On\nRewriteCond %{REQUEST_URI} =/web-produccion/$name\nRewriteRule ^".preg_quote($name, '~')."$ - [END]\n";
        $suffix = "\n<Files \"$name\">\nAuthMerging Off\nAuthType Basic\nAuthName \"Ensenada temporary web check\"\nAuthUserFile \"$basic\"\n<RequireAll>\nRequire expr \"%{HTTP_HOST} == 'www.ensenada.gov.ar' && %{HTTPS} == 'on'\"\nRequire ip $ip\nRequire valid-user\n</RequireAll>\n</Files>\n";
        $modified = $prefix.$original.$suffix;
        $template = file_get_contents(__DIR__.'/web-limits-template.php');
        $data = ['name' => $name, 'ip' => $ip, 'expires_at' => time() + 300, 'folder' => $folder, 'before_sha256' => hash('sha256', $original), 'after_sha256' => hash('sha256', $modified), 'template_sha256' => hash('sha256', $template), 'mode' => $mode];
        Lease::atomic(WebLimits::RECORD, json_encode(['data' => $data, 'mac' => hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), Lease::key())], JSON_THROW_ON_ERROR));
        Lease::atomic(WebLimits::WEB.'/'.$name, $template);
        chmod(WebLimits::WEB.'/'.$name, 0644);
        Lease::atomic($access, $modified);
        chmod($access, $mode);
        echo 'URL temporal: https://www.ensenada.gov.ar/web-produccion/'.$name."\nVence en cinco minutos. Usa Basic existente y solo la IP autorizada. Ejecutar close al terminar.\n";
    } elseif ($op === 'close' && count($argv) === 2) {
        if (! file_exists(WebLimits::RECORD)) {
            echo "Diagnóstico ya cerrado.\n";
            exit(0);
        }
        $record = WebLimits::record();
        $folder = $record['folder'];
        $file = WebLimits::WEB.'/'.$record['name'];
        if (realpath($folder) !== $folder || ! str_starts_with($folder, $directory.'/iwinds-web-limits-') || hash_file('sha256', $access) !== $record['after_sha256'] || is_link($file) || ! is_file($file) || hash_file('sha256', $file) !== $record['template_sha256'] || is_link($folder.'/htaccess-before') || hash_file('sha256', $folder.'/htaccess-before') !== $record['before_sha256']) {
            throw new RuntimeException('Archivos cambiaron; no se sobrescriben protecciones concurrentes. Revisión manual requerida. El diagnóstico expira solo.');
        }
        Lease::atomic($access, file_get_contents($folder.'/htaccess-before'));
        chmod($access, $record['mode']);
        if (! rename($file, $folder.'/retired.php') || ! rename(WebLimits::RECORD, $folder.'/closed.json')) {
            throw new RuntimeException('Limpieza incompleta: mantener el corte bloqueado.');
        }
        echo "Protección web restaurada byte por byte y endpoint retirado. No se alteró .htaccess principal ni la API.\n";
    } else {
        throw new RuntimeException('Usar prepare o close; no existe habilitación permanente.');
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'BLOQUEADO: '.$error->getMessage()."\n");
    exit(1);
}
