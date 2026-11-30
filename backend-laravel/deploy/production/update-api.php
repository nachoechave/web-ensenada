<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
umask(0077);
use App\Support\ProductionTransport as Transport;
use App\Support\SharedDatabaseLease as Lease;
use Dotenv\Dotenv;

try {
    $root = '/home/ensenada/backend-laravel-produccion';
    $web = '/home/ensenada/public_html/api.ensenada.gov.ar';
    $angular = '/home/ensenada/public_html/web-produccion';
    $main = '/home/ensenada/public_html/.htaccess';
    $op = $argv[1] ?? '';
    $authorized = $argv[2] ?? '';
    if (! in_array($op, ['install-private', 'prepare-api', 'install-angular', 'rollback'], true)
        || ($op === 'prepare-api' ? count($argv) !== 3 || $authorized !== '--authorize-api-topology' : count($argv) !== 2)) {
        throw new RuntimeException('Usar install-private | prepare-api --authorize-api-topology | install-angular | rollback. Nunca activa ni aplica Apache principal.');
    }
    $release = json_decode(file_get_contents(__DIR__.'/UPDATE.json'), true, flags: JSON_THROW_ON_ERROR);
    $manifest = json_decode(file_get_contents(__DIR__.'/MANIFEST.json'), true, flags: JSON_THROW_ON_ERROR);
    if (($release['format'] ?? '') !== 'api-subdomain-v1' || ($release['baseline_sha256'] ?? '') !== 'fafe2fce92b65c8ee63a4fed5610aadd6e634f8640418956a669373306ccdfd3') {
        throw new RuntimeException('Cuarto incremento exacto requerido.');
    }
    foreach ($manifest as $name => $sha) {
        if (preg_match('~(?:^|/)\.\.(?:/|$)|^/|\\\\~', $name) || is_link(__DIR__.'/'.$name) || ! is_file(__DIR__.'/'.$name) || hash_file('sha256', __DIR__.'/'.$name) !== $sha) {
            throw new RuntimeException('Paquete alterado.');
        }
    }
    foreach (['app/Support/SharedDatabaseLease.php', 'vendor/autoload.php'] as $name) {
        if (! is_file($root.'/'.$name) || is_link($root.'/'.$name) || hash_file('sha256', $root.'/'.$name) !== ($release['baseline'][$name] ?? null)) {
            throw new RuntimeException('Baseline de control/vendor distinto.');
        }
    }
    require $root.'/vendor/autoload.php';
    require_once $root.'/app/Support/SharedDatabaseLease.php';
    Lease::lock(true);
    $state = Lease::state();
    if (($state['owner'] ?? '') !== 'production' || ! in_array($state['phase'] ?? '', ['prepared', 'active'], true)
        || Lease::role(false) !== 'production' || file_exists($root.'/.iwinds-production-enabled') || is_link($root.'/.iwinds-production-enabled')
        || file_exists($root.'/deploy-state/web-check.json') || is_link($root.'/deploy-state/web-check.json')) {
        throw new RuntimeException('Cerrar API y diagnóstico; propiedad exclusiva production/prepared o active requerida.');
    }
    if (is_link($main) || hash_file('sha256', $main) !== '8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e') {
        throw new RuntimeException('Apache principal cambió; no se modifica ni se fuerza. Revertir primero el candidato si ya fue aplicado.');
    }
    $gate = fopen($root.'/.production-control-lock', 'c');
    if (! $gate || ! flock($gate, LOCK_EX)) {
        throw new RuntimeException('No se pudo bloquear.');
    }
    $backup = Lease::ROOT.'/api-increment-'.substr($release['id'], 0, 16);
    if (! is_dir($backup) && ! mkdir($backup, 0700)) {
        throw new RuntimeException('No se pudo respaldar el incremento.');
    }
    if (realpath($backup) !== $backup || (fileperms($backup) & 0077) !== 0) {
        throw new RuntimeException('Respaldo privado no canónico.');
    }
    $journal = $backup.'/journal.json';
    $saved = is_file($journal) ? json_decode(file_get_contents($journal), true, flags: JSON_THROW_ON_ERROR) : ['api' => [], 'angular' => [], 'env_after' => null];
    $path = static function (string $base, string $name): string {
        if (! preg_match('~\A[A-Za-z0-9_@.-]+(?:/[A-Za-z0-9_@.-]+)*\z~D', $name) || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $name)) {
            throw new RuntimeException('Ruta de paquete no permitida.');
        }
        if (realpath($base) !== $base) {
            throw new RuntimeException('Raíz no canónica.');
        }
        $target = $base.'/'.$name;
        $parts = explode('/', $name);
        array_pop($parts);
        $parent = $base;
        foreach ($parts as $part) {
            $parent .= '/'.$part;
            if (is_link($parent)) {
                throw new RuntimeException('Directorio enlazado.');
            }
            if (! is_dir($parent) && ! mkdir($parent, str_starts_with($base, '/home/ensenada/public_html/') ? 0755 : 0700)) {
                throw new RuntimeException('No se pudo crear directorio.');
            }
            if (realpath($parent) !== $parent) {
                throw new RuntimeException('Directorio no canónico.');
            }
        }
        if (is_link($target)) {
            throw new RuntimeException('Destino enlazado.');
        }

        return $target;
    };
    $save = static function (string $key, string $target) use ($backup): void {
        $file = $backup.'/'.$key;
        if (is_link($target) || is_link($file)) {
            throw new RuntimeException('No respaldar enlaces.');
        }
        if (is_file($target) && ! file_exists($file)) {
            Lease::atomic($file, file_get_contents($target));
        }
    };
    $store = static function () use ($journal, &$saved): void {
        Lease::atomic($journal, json_encode($saved, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    };
    $protected = [$root.'/.production-isolation', Lease::ROOT.'/state.json', Lease::ROOT.'/control.key', $main];
    $before = array_map(fn ($p) => hash_file('sha256', $p), $protected);
    $envHash = hash_file('sha256', $root.'/.env');
    if ($op === 'install-private') {
        foreach ($release['baseline'] as $name => $sha) {
            $target = $path($root, $name);
            if (! is_file($target) || ! in_array(hash_file('sha256', $target), [$sha, $release['changes'][$name]['new'] ?? $sha], true)) {
                throw new RuntimeException('Baseline distinto: '.$name);
            }
        }
        foreach ($release['changes'] as $name => $change) {
            $target = $path($root, $name);
            if ($change['old'] === null && file_exists($target) && hash_file('sha256', $target) !== $change['new']) {
                throw new RuntimeException('Componente adicional distinto: '.$name);
            }
        }
        foreach ($release['changes'] as $name => $change) {
            $target = $path($root, $name);
            if (is_file($target) && hash_file('sha256', $target) === $change['new']) {
                continue;
            }
            $save('private__'.str_replace('/', '__', $name), $target);
            Lease::atomic($target, file_get_contents(__DIR__.'/private/'.$name));
        }
        if (hash_file('sha256', $root.'/.env') !== $envHash) {
            throw new RuntimeException('El entorno cambió durante la instalación.');
        }
    } elseif ($op === 'prepare-api') {
        require_once $root.'/app/Support/ProductionTransport.php';
        if ($saved['env_after'] !== null) {
            if (hash_file('sha256', $root.'/.env') !== $saved['env_after']) {
                throw new RuntimeException('Entorno preparado cambió.');
            }
            Transport::verify();
        } else {
            if (realpath($web) !== $web || is_link($web.'/.htaccess') || file_exists($web.'/ensenada-production.php') || file_exists(Transport::RECORD)) {
                throw new RuntimeException('Raíz API propia, sin puente/topología previos requerida.');
            }
            $original = is_file($web.'/.htaccess') ? file_get_contents($web.'/.htaccess') : '';
            // Preserve cPanel-generated handlers/INI, reject an unknown access or rewrite policy.
            foreach (preg_split('/\R/', $original) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                if (! preg_match('~\A(?:</?IfModule(?:\s+(?:mime_module|mod_mime\.c|php8_module|lsapi_module))?>|AddHandler application/x-httpd-ea-php83(?:\s+\.(?:php|php8|phtml))+|php_(?:value|flag)\s+(?:display_errors|max_execution_time|max_input_time|max_input_vars|memory_limit|post_max_size|session\.gc_maxlifetime|session\.save_path|upload_max_filesize|zlib\.output_compression)\s+[A-Za-z0-9_/." -]+)\z~iD', $line)) {
                    throw new RuntimeException('Revisar .htaccess API desconocido; no se sobrescribe.');
                }
            }
            $envFile = $root.'/.env';
            $raw = file_get_contents($envFile);
            $env = Dotenv::parse($raw);
            if (($env['APP_URL'] ?? '') !== Transport::FRONTEND || ($env['APP_ENV'] ?? '') !== 'production'
                || isset($env['PRODUCTION_TRANSPORT']) && $env['PRODUCTION_TRANSPORT'] !== 'legacy'
                || preg_match_all('/^APP_URL=/m', $raw) !== 1 || preg_match_all('/^PRODUCTION_TRANSPORT=/m', $raw) > 1) {
                throw new RuntimeException('Entorno inicial distinto; no se modifican claves.');
            }
            $save('env-before', $envFile);
            $saved['env_before'] = hash('sha256', $raw);
            $saved['fingerprint'] = Lease::fingerprint($env);
            if (! hash_equals($state['fingerprint'] ?? '', $saved['fingerprint'])) {
                throw new RuntimeException('Credenciales fuera de la propiedad autorizada.');
            }
            foreach (['.htaccess', 'ensenada-production.php', '.user.ini'] as $name) {
                $target = $path($web, $name);
                $save('api__'.$name, $target);
                $bytes = $name === '.htaccess' ? file_get_contents($root.'/deploy/production/api.htaccess')."\n# Preserved cPanel configuration\n".$original : file_get_contents($root.'/deploy/production/ensenada-production.php');
                if ($name === '.user.ini') {
                    $bytes = is_file($target) ? file_get_contents($target) : '';
                    $ini = is_file($target) ? parse_ini_file($target, false, INI_SCANNER_RAW) : [];
                    if (! is_array($ini)) {
                        throw new RuntimeException('INI API no válido.');
                    }
                    foreach (['memory_limit' => '256M', 'upload_max_filesize' => '32M', 'post_max_size' => '40M', 'max_execution_time' => '120', 'display_errors' => 'Off', 'log_errors' => 'On'] as $key => $minimum) {
                        if (preg_match_all('/^'.preg_quote($key, '/').'\s*=/m', $bytes) > 1) {
                            throw new RuntimeException('INI duplicado; revisar antes.');
                        }
                        $value = isset($ini[$key]) && ! in_array($key, ['display_errors', 'log_errors'], true) && ini_parse_quantity((string) $ini[$key]) >= ini_parse_quantity($minimum) ? $ini[$key] : $minimum;
                        $bytes = isset($ini[$key]) ? preg_replace('/^'.preg_quote($key, '/').'\s*=[^\r\n]*/m', $key.'='.$value, $bytes) : rtrim($bytes, "\r\n")."\n$key=$value\n";
                    }
                }
                $saved['api'][$name] = ['old' => is_file($target) ? hash_file('sha256', $target) : null, 'new' => hash('sha256', $bytes)];
                Lease::atomic($backup.'/api-planned-'.$name, $bytes);
            }
            $next = preg_replace('/^APP_URL=[^\r\n]*/m', 'APP_URL='.Transport::API, $raw);
            $next = isset($env['PRODUCTION_TRANSPORT']) ? preg_replace('/^PRODUCTION_TRANSPORT=[^\r\n]*/m', 'PRODUCTION_TRANSPORT=api-subdomain', $next) : rtrim($next, "\r\n")."\nPRODUCTION_TRANSPORT=api-subdomain\n";
            if (Lease::fingerprint(Dotenv::parse($next)) !== $saved['fingerprint']) {
                throw new RuntimeException('La identidad de datos no debe cambiar.');
            }
            $saved['env_after'] = hash('sha256', $next);
            $store(); // Journal all intended bytes before any write.
            foreach ($saved['api'] as $name => $entry) {
                $bytes = file_get_contents($backup.'/api-planned-'.$name);
                Lease::atomic($web.'/'.$name, $bytes);
                chmod($web.'/'.$name, 0644);
            }
            Lease::atomic($envFile, $next);
            foreach (['config.php', 'routes-v7.php'] as $cache) {
                $target = $root.'/bootstrap/cache/'.$cache;
                $save('cache__'.$cache, $target);
                if (is_file($target) && ! rename($target, $backup.'/retired-before-'.$cache)) {
                    throw new RuntimeException('No se pudo retirar caché anterior.');
                }
            }
            $data = Transport::descriptor();
            Lease::atomic(Transport::RECORD, json_encode(['data' => $data, 'mac' => hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), Lease::key())], JSON_THROW_ON_ERROR));
            Transport::verify();
        }
    } elseif ($op === 'install-angular') {
        if ($saved['env_after'] === null || hash_file('sha256', $root.'/.env') !== $saved['env_after']) {
            throw new RuntimeException('Preparar API primero.');
        }
        foreach ($release['angular'] as $name => $change) {
            $target = $path($angular, $name);
            if (is_file($target) && ! in_array(hash_file('sha256', $target), [$change['old'], $change['new']], true)) {
                throw new RuntimeException('Angular distinto: '.$name);
            }
        }
        foreach ($release['angular'] as $name => $change) {
            $target = $path($angular, $name);
            if (is_file($target) && hash_file('sha256', $target) === $change['new']) {
                continue;
            }
            if (! isset($saved['angular'][$name])) {
                $save('angular__'.str_replace('/', '__', $name), $target);
                $saved['angular'][$name] = ['old' => is_file($target) ? hash_file('sha256', $target) : null, 'new' => $change['new']];
                $store();
            }
            Lease::atomic($target, file_get_contents(__DIR__.'/angular/'.$name));
            chmod($target, 0644);
        }
    } else {
        if ($saved['env_after'] !== null && hash_file('sha256', $root.'/.env') !== $saved['env_after']) {
            throw new RuntimeException('Entorno cambió después del incremento; no forzar.');
        }
        foreach (['api' => $web, 'angular' => $angular] as $group => $base) {
            foreach ($saved[$group] as $name => $entry) {
                $target = $path($base, $name);
                $old = $backup.'/'.$group.'__'.str_replace('/', '__', $name);
                if (! is_file($target) || hash_file('sha256', $target) !== $entry['new']) {
                    throw new RuntimeException('Componente público cambió; rollback detenido.');
                }
                if ($entry['old'] !== null && (is_link($old) || ! is_file($old) || hash_file('sha256', $old) !== $entry['old'])) {
                    throw new RuntimeException('Respaldo público cambió; rollback detenido antes de escribir.');
                }
            }
        }
        if ($saved['env_after'] !== null && (is_link($backup.'/env-before') || ! is_file($backup.'/env-before')
            || hash_file('sha256', $backup.'/env-before') !== ($saved['env_before'] ?? null))) {
            throw new RuntimeException('Respaldo del entorno cambió; no forzar.');
        }
        foreach ($release['changes'] as $name => $change) {
            $target = $path($root, $name);
            $old = $backup.'/private__'.str_replace('/', '__', $name);
            if (! is_file($target) || hash_file('sha256', $target) !== $change['new'] || $change['old'] !== null && (! is_file($old) || hash_file('sha256', $old) !== $change['old'])) {
                throw new RuntimeException('Componente privado o respaldo cambió.');
            }
        }
        foreach (['api' => $web, 'angular' => $angular] as $group => $base) {
            foreach ($saved[$group] as $name => $entry) {
                $target = $path($base, $name);
                $old = $backup.'/'.$group.'__'.str_replace('/', '__', $name);
                if ($entry['old'] === null) {
                    if (! rename($target, $old.'.retired-'.bin2hex(random_bytes(4)))) {
                        throw new RuntimeException('No se pudo conservar componente retirado.');
                    }
                } else {
                    Lease::atomic($target, file_get_contents($old));
                    chmod($target, 0644);
                }
            }
        }
        if ($saved['env_after'] !== null) {
            Lease::atomic($root.'/.env', file_get_contents($backup.'/env-before'));
        }
        $record = $root.'/deploy-state/api-topology.json';
        if (is_file($record) && ! rename($record, $backup.'/topology.retired')) {
            throw new RuntimeException('No se pudo retirar topología.');
        }
        if ($saved['env_after'] !== null) {
            foreach (['config.php', 'routes-v7.php'] as $cache) {
                $target = $root.'/bootstrap/cache/'.$cache;
                if (is_file($target) && ! rename($target, $backup.'/api-'.$cache.'.retired-'.bin2hex(random_bytes(4)))) {
                    throw new RuntimeException('No se pudo conservar caché nueva.');
                }
                if (is_file($backup.'/cache__'.$cache)) {
                    Lease::atomic($target, file_get_contents($backup.'/cache__'.$cache));
                }
            }
        }
        foreach ($release['changes'] as $name => $change) {
            $target = $path($root, $name);
            $old = $backup.'/private__'.str_replace('/', '__', $name);
            if ($change['old'] === null) {
                if (! rename($target, $old.'.retired-'.bin2hex(random_bytes(4)))) {
                    throw new RuntimeException('No se pudo conservar código retirado.');
                }
            } else {
                Lease::atomic($target, file_get_contents($old));
            }
        }
        if (is_file($journal)) {
            rename($journal, $backup.'/journal-retired-'.bin2hex(random_bytes(4)).'.json');
        }
    }
    if (array_map(fn ($p) => hash_file('sha256', $p), $protected) !== $before) {
        throw new RuntimeException('Cambió estado, control o Apache principal. Detener.');
    }
    echo "OK $op; datos, claves, propiedad y Apache principal conservados. API cerrada; regenerar cachés por CLI después de prepare-api.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'BLOQUEADO: '.$e->getMessage()."\n");
    exit(1);
}
