<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
umask(0077);
use App\Support\SharedDatabaseLease as Lease;

try {
    $root = '/home/ensenada/backend-laravel-produccion';
    $op = $argv[1] ?? '';
    $bundle = __DIR__;
    if (count($argv) !== 2 || ! in_array($op, ['install-private', 'rollback-code'], true) || realpath($root) !== $root) {
        throw new RuntimeException('Usar install-private o rollback-code sobre la instalación existente.');
    }
    $release = json_decode(file_get_contents($bundle.'/UPDATE.json'), true, flags: JSON_THROW_ON_ERROR);
    if (($release['format'] ?? '') !== 'prepared-acceptance-v1' || ($release['baseline_sha256'] ?? '') !== 'd69de378923c60e654d159a3c2be470bbb8cb762d3b73c14e50e42288f161d10') {
        throw new RuntimeException('Baseline incompatible.');
    }
    $manifest = json_decode(file_get_contents($bundle.'/MANIFEST.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($manifest as $name => $sha) {
        if (preg_match('~(?:^|/)\.\.(?:/|$)|^/|\\\\~', $name) || is_link($bundle.'/'.$name) || ! is_file($bundle.'/'.$name) || hash_file('sha256', $bundle.'/'.$name) !== $sha) {
            throw new RuntimeException('Integridad de paquete inválida.');
        }
    }
    foreach (['app/Support/SharedDatabaseLease.php', 'vendor/autoload.php'] as $name) {
        if (is_link($root.'/'.$name) || ! is_file($root.'/'.$name) || hash_file('sha256', $root.'/'.$name) !== ($release['baseline'][$name] ?? null)) {
            throw new RuntimeException('Instalación/control original diferente.');
        }
    }
    require $root.'/vendor/autoload.php';
    require_once $root.'/app/Support/SharedDatabaseLease.php';
    Lease::lock(true);
    $state = Lease::state();
    if (($state['owner'] ?? '') !== 'production' || ! in_array($state['phase'] ?? '', $op === 'install-private' ? ['prepared'] : ['prepared', 'active'], true) || Lease::role(false) !== 'production'
        || file_exists($root.'/.iwinds-production-enabled') || is_link($root.'/.iwinds-production-enabled') || file_exists($root.'/deploy-state/web-check.json')) {
        throw new RuntimeException('Propiedad exclusiva production/prepared, API cerrada y diagnóstico cerrado requeridos.');
    }
    $gate = fopen($root.'/.production-control-lock', 'c');
    if (! $gate || ! flock($gate, LOCK_EX)) {
        throw new RuntimeException('No se pudo bloquear el cambio de código.');
    }
    $protected = [$root.'/.env', $root.'/.production-isolation', Lease::ROOT.'/state.json', Lease::ROOT.'/control.key',
        $root.'/bootstrap/cache/config.php', $root.'/bootstrap/cache/routes-v7.php', '/home/ensenada/public_html/.htaccess',
        '/home/ensenada/public_html/web-produccion/.htaccess', '/home/ensenada/public_html/web-produccion/.user.ini', '/home/ensenada/public_html/web-produccion/index.html'];
    $hashes = static function () use ($protected): array {
        $out = [];
        foreach ($protected as $path) {
            if (is_link($path)) {
                throw new RuntimeException('Protección enlazada.');
            }$out[$path] = is_file($path) ? hash_file('sha256', $path) : null;
        }

        return $out;
    };
    $before = $hashes();
    $check = static function (string $name) use ($root): string {
        if (! preg_match('~\A(?:app/Support|deploy/production)/[A-Za-z0-9_.-]+\z~D', $name)) {
            throw new RuntimeException('Destino fuera del incremento autorizado.');
        }$path = $root.'/'.$name;
        if (realpath(dirname($path)) !== dirname($path) || is_link($path)) {
            throw new RuntimeException('Destino enlazado.');
        }

        return $path;
    };
    $backup = Lease::ROOT.'/prepared-increment-'.substr($release['id'], 0, 16);
    if ($op === 'install-private') {
        foreach ($release['baseline'] as $name => $sha) {
            $path = $root.'/'.$name;
            $parent = dirname($path);
            while ($parent !== $root) {
                if (realpath($parent) !== $parent) {
                    throw new RuntimeException('Baseline enlazado.');
                }$parent = dirname($parent);
            }if (is_link($path) || ! is_file($path) || ! in_array(hash_file('sha256', $path), [$sha, $release['changes'][$name]['new'] ?? $sha], true)) {
                throw new RuntimeException('Baseline distinto: '.$name);
            }
        }
        foreach ($release['changes'] as $name => $change) {
            $path = $check($name);
            if ($change['old'] === null && file_exists($path) && hash_file('sha256', $path) !== $change['new']) {
                throw new RuntimeException('Archivo adicional distinto: '.$name);
            }
        }
        if (! is_dir($backup) && ! mkdir($backup, 0700)) {
            throw new RuntimeException('No se pudo crear respaldo de código.');
        }
        if (realpath($backup) !== $backup || (fileperms($backup) & 0077) !== 0) {
            throw new RuntimeException('Respaldo de código inseguro.');
        }
        foreach ($release['changes'] as $name => $change) {
            $path = $check($name);
            if (is_file($path) && hash_file('sha256', $path) === $change['new']) {
                continue;
            }$saved = $backup.'/'.str_replace('/', '__', $name);
            if (is_file($path) && ! file_exists($saved)) {
                Lease::atomic($saved, file_get_contents($path));
            }Lease::atomic($path, file_get_contents($bundle.'/private/'.$name));
        }
    } else {
        foreach ($release['changes'] as $name => $change) {
            $path = $check($name);
            $saved = $backup.'/'.str_replace('/', '__', $name);
            if (! is_file($path) || hash_file('sha256', $path) !== $change['new'] || $change['old'] !== null && (! is_file($saved) || is_link($saved) || hash_file('sha256', $saved) !== $change['old'])) {
                throw new RuntimeException('Código o respaldo cambió; no se inició rollback.');
            }
        }
        foreach ($release['changes'] as $name => $change) {
            $path = $check($name);
            $saved = $backup.'/'.str_replace('/', '__', $name);
            if ($change['old'] === null) {
                $retired = $saved.'.retired-'.bin2hex(random_bytes(4));
                if (! rename($path, $retired)) {
                    throw new RuntimeException('No se pudo conservar componente retirado.');
                }
            } else {
                Lease::atomic($path, file_get_contents($saved));
            }
        }
    }
    if ($hashes() !== $before) {
        throw new RuntimeException('Cambió una protección: detener y revisar.');
    }
    echo "OK código actualizado/revertido; estado firmado, aprobaciones, respaldo aceptado, claves, cachés, Angular, Apache y datos conservados. API cerrada.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'BLOQUEADO: '.$error->getMessage()."\n");
    exit(1);
}
