<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
umask(0077);
use App\Support\SharedDatabaseLease as Lease;
use Ensenada\Deployment\CpanelPhpConfiguration;

try {
    $op = $argv[1] ?? '';
    $target = rtrim($argv[2] ?? '', '/');
    if (count($argv) !== 3 || ! in_array($op, ['check', 'apply', 'rollback'], true)
        || ! str_starts_with($target, '/home/ensenada/') || str_starts_with($target, '/home/ensenada/public_html/')
        || $target === '/home/ensenada/public_html' || realpath($target) !== $target || $target === __DIR__) {
        throw new RuntimeException('Usar check|apply|rollback DIRECTORIO_PRIVADO_DEL_QUINTO_INCREMENTO.');
    }
    $regular = static function (string $path, ?string $sha = null): string {
        if (is_link($path) || ! is_file($path) || realpath(dirname($path)) !== dirname($path)
            || $sha !== null && hash_file('sha256', $path) !== $sha) {
            throw new RuntimeException('Archivo o integridad no válidos; no se fuerza.');
        }

        return file_get_contents($path);
    };
    $patch = json_decode($regular(__DIR__.'/PATCH.json'), true, flags: JSON_THROW_ON_ERROR);
    $manifest = json_decode($regular(__DIR__.'/MANIFEST.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($manifest as $name => $sha) {
        if (! preg_match('/\A[A-Za-z0-9_.-]+\z/D', $name)) {
            throw new RuntimeException('Ruta de parche no válida.');
        }
        $regular(__DIR__.'/'.$name, $sha);
    }
    if (($patch['format'] ?? '') !== 'api-cpanel-logging-v1' || ($patch['fifth_zip'] ?? '') !== '7d1ae76b54e5406c77e3b4a3e5cadfd48cbc0b37c5b4b5d1742f4b46fa610e2e') {
        throw new RuntimeException('Parche no corresponde al quinto incremento instalado.');
    }
    $release = json_decode($regular($target.'/UPDATE.json', $patch['update_json']), true, flags: JSON_THROW_ON_ERROR);
    $root = '/home/ensenada/backend-laravel-produccion';
    $leaseFile = $root.'/app/Support/SharedDatabaseLease.php';
    $regular($leaseFile, $release['baseline']['app/Support/SharedDatabaseLease.php']);
    require_once $leaseFile;
    $regular(Lease::ROOT.'/owner.lock');
    Lease::lock(true);
    $state = Lease::state();
    if (($state['owner'] ?? '') !== 'production' || ! in_array($state['phase'] ?? '', ['prepared', 'active'], true)) {
        throw new RuntimeException('Propiedad exclusiva de producción requerida.');
    }
    $regular('/home/ensenada/public_html/.htaccess', '8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e');
    foreach (['.iwinds-production-enabled', 'deploy-state/web-check.json', 'deploy-state/api-topology.json'] as $name) {
        if (file_exists($root.'/'.$name) || is_link($root.'/'.$name)) {
            throw new RuntimeException('API y diagnóstico cerrados; prepare-api debe seguir pendiente.');
        }
    }
    $regular($root.'/.production-control-lock');
    $gate = fopen($root.'/.production-control-lock', 'r');
    if (! $gate || ! flock($gate, LOCK_EX)) {
        throw new RuntimeException('No se pudo bloquear el instalador.');
    }
    $current = hash('sha256', $regular($target.'/MANIFEST.json'));
    $new = $current === $patch['new_manifest'];
    if (! $new && $current !== $patch['old_manifest']) {
        throw new RuntimeException('Manifiesto del quinto incremento distinto.');
    }
    $components = json_decode($regular($target.'/MANIFEST.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($components as $name => $sha) {
        if (! preg_match('~\A[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*\z~D', $name) || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $name)) {
            throw new RuntimeException('Ruta del quinto incremento no válida.');
        }
        $regular($target.'/'.$name, $sha);
    }
    $regular($target.'/update.php', $new ? $patch['new_updater'] : $patch['old_updater']);
    $helper = $target.'/CpanelPhpConfiguration.php';
    if ($new) {
        $regular($helper, $patch['helper']);
    } elseif (file_exists($helper) || is_link($helper)) {
        throw new RuntimeException('Helper previo desconocido.');
    }
    require_once __DIR__.'/CpanelPhpConfiguration.php';
    if ($op !== 'rollback') {
        CpanelPhpConfiguration::directory('/home/ensenada/public_html/api.ensenada.gov.ar');
    }
    $backup = $target.'/.cpanel-logging-backup-'.substr($patch['new_updater'], 0, 16);
    if ($op === 'apply' && ! $new) {
        if (! is_dir($backup) && ! mkdir($backup, 0700)) {
            throw new RuntimeException('No se pudo respaldar el instalador.');
        }
        if (realpath($backup) !== $backup || (fileperms($backup) & 0077) !== 0) {
            throw new RuntimeException('Respaldo privado no canónico.');
        }
        foreach (['update.php' => $patch['old_updater'], 'MANIFEST.json' => $patch['old_manifest']] as $name => $sha) {
            if (file_exists($backup.'/'.$name) || is_link($backup.'/'.$name)) {
                $regular($backup.'/'.$name, $sha);
            } else {
                Lease::atomic($backup.'/'.$name, $regular($target.'/'.$name, $sha));
            }
        }
        // Manifest is committed last. Any interruption fails closed on the next installer run.
        Lease::atomic($helper, $regular(__DIR__.'/CpanelPhpConfiguration.php', $patch['helper']));
        Lease::atomic($target.'/update.php', $regular(__DIR__.'/update.php', $patch['new_updater']));
        Lease::atomic($target.'/MANIFEST.json', $regular(__DIR__.'/fifth-MANIFEST.json', $patch['new_manifest']));
    } elseif ($op === 'rollback' && $new) {
        $oldUpdate = $regular($backup.'/update.php', $patch['old_updater']);
        $oldManifest = $regular($backup.'/MANIFEST.json', $patch['old_manifest']);
        Lease::atomic($target.'/update.php', $oldUpdate);
        if (! rename($helper, $backup.'/helper-retired-'.bin2hex(random_bytes(4)).'.php')) {
            throw new RuntimeException('No se pudo retirar el helper.');
        }
        Lease::atomic($target.'/MANIFEST.json', $oldManifest);
    }
    echo "OK $op: solo instalador/manifest/helper; logging revisado en .htaccess/.user.ini/php.ini cuando corresponde. No se modificaron backend, entorno, cachés, Apache, datos ni activación.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'BLOQUEADO: '.$e->getMessage()."\n");
    exit(1);
}
