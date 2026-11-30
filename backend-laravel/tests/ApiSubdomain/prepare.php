<?php

require '/source/tests/SharedDatabase/common.php';
use App\Support\SharedDatabaseAudit as Audit;
use App\Support\SharedDatabaseLease as Lease;

command([P.'/deploy/production/control.php', 'close']);
$main = '/home/ensenada/public_html/.htaccess';
if (hash_file('sha256', $main) !== '8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e') {
    command([P.'/deploy/production/cutover.php', 'rollback', $main, '/real-evidence/htaccess-original', hash_file('sha256', $main), '--authorized']);
    copy('/real-evidence/htaccess-post-rollback-php82', $main);
}
ok(hash_file('sha256', $main) === '8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e', 'base real postrollback comprobada');
$zip = new ZipArchive;
$zip->open($argv[1] ?? '/api-update.zip');
$packageDirectory = '/home/ensenada/iwinds-api-subdomain';
$zip->extractTo($packageDirectory);
$zip->close();
symlink($packageDirectory, '/tmp/api-update');
$update = '/tmp/api-update/update.php';
$env = file_get_contents(P.'/.env');
$identity = Lease::fingerprint(Audit::env(P));
$state = Lease::state();
$key = hash_file('sha256', Lease::ROOT.'/control.key');
$data = Audit::fullDigest(schema(), Lease::key());
$files = Audit::files(P.'/storage/app/private');
$cache = file_get_contents(P.'/bootstrap/cache/config.php');
foreach (['install-private', 'install-private', 'rollback', 'install-private'] as $op) {
    command([$update, $op]);
    ok(file_get_contents(P.'/.env') === $env && Lease::state() === $state && hash_file('sha256', Lease::ROOT.'/control.key') === $key, 'instalación privada no altera entorno/propiedad/claves '.$op);
    ok(file_get_contents(P.'/bootstrap/cache/config.php') === $cache, 'caché preservada antes de preparar transporte');
}
$access = '/home/ensenada/public_html/api.ensenada.gov.ar/.htaccess';
$old = file_get_contents($access);
if (getenv('ENSENADA_TEST_LOGGING_PATCH') === 'true') {
    $old = file_get_contents('/source/tests/ApiSubdomain/fixtures/cpanel-logging.htaccess');
    file_put_contents($access, $old);
    $web = dirname($access);
    $ini = "memory_limit=256M\nupload_max_filesize=32M\npost_max_size=40M\nmax_execution_time=120\ndisplay_errors=Off\nlog_errors=On\nerror_log=\"/home/ensenada/logs/php.error.log\"\n";
    file_put_contents($web.'/.user.ini', $ini);
    file_put_contents($web.'/php.ini', "[PHP]\nlog_errors=On\nerror_log=\"/home/ensenada/logs/php.error.log\"\n");
    command([$update, 'prepare-api', '--authorize-api-topology'], false);
    ok(file_get_contents(P.'/.env') === $env, 'reproducción: quinto original rechaza logging real sin tocar entorno');
    $releaseHash = hash_file('sha256', $packageDirectory.'/UPDATE.json');
    $originalManifest = hash_file('sha256', $packageDirectory.'/MANIFEST.json');
    $originalUpdater = hash_file('sha256', $packageDirectory.'/update.php');
    $protectedPaths = [P.'/.env', P.'/bootstrap/cache/config.php', P.'/vendor/autoload.php', Lease::ROOT.'/state.json', Lease::ROOT.'/control.key', '/home/ensenada/public_html/.htaccess', $access, $web.'/.user.ini', $web.'/php.ini'];
    $protectedHashes = array_map(fn ($path) => hash_file('sha256', $path), $protectedPaths);
    $patchZip = new ZipArchive;
    $patchZip->open('/source/output/logging-patch.zip');
    $patchZip->extractTo('/home/ensenada/iwinds-cpanel-logging-patch');
    $patchZip->close();
    $patch = '/home/ensenada/iwinds-cpanel-logging-patch/patch.php';
    command([$patch, 'check', $packageDirectory]);
    foreach (['apply', 'apply', 'rollback', 'rollback', 'apply'] as $operation) {
        command([$patch, $operation, $packageDirectory]);
        ok(hash_file('sha256', $packageDirectory.'/UPDATE.json') === $releaseHash, 'release/journal del quinto conservado '.$operation);
        ok(array_map(fn ($path) => hash_file('sha256', $path), $protectedPaths) === $protectedHashes, 'parche no toca backend, configuración, Apache ni claves '.$operation);
    }
    foreach (['.user.ini', 'php.ini'] as $name) {
        $valid = file_get_contents($web.'/'.$name);
        file_put_contents($web.'/'.$name, str_replace('/home/ensenada/logs/php.error.log', '/home/ensenada/public_html/error.log', $valid));
        command([$update, 'prepare-api', '--authorize-api-topology'], false);
        ok(file_get_contents(P.'/.env') === $env, 'INI inseguro bloquea antes de cambiar entorno '.$name);
        file_put_contents($web.'/'.$name, $valid);
    }
    $valid = file_get_contents($web.'/php.ini');
    unlink($web.'/php.ini');
    symlink('/etc/php.ini', $web.'/php.ini');
    command([$update, 'prepare-api', '--authorize-api-topology'], false);
    unlink($web.'/php.ini');
    file_put_contents($web.'/php.ini', $valid);
    mkdir('/home/ensenada/logs', 0700);
    symlink('/tmp/forbidden-log', '/home/ensenada/logs/php.error.log');
    command([$update, 'prepare-api', '--authorize-api-topology'], false);
    unlink('/home/ensenada/logs/php.error.log');
    file_put_contents('/tmp/logging-before.json', json_encode(['release' => $releaseHash, 'updater' => $originalUpdater, 'manifest' => $originalManifest, 'user_ini' => hash_file('sha256', $web.'/.user.ini'), 'php_ini' => hash_file('sha256', $web.'/php.ini')], JSON_THROW_ON_ERROR));
}
file_put_contents($access, $old."\nRequire all granted\n");
command([$update, 'prepare-api', '--authorize-api-topology'], false);
ok(file_get_contents(P.'/.env') === $env, 'reglas API desconocidas bloquean sin cambiar entorno');
file_put_contents($access, $old);
command([$update, 'prepare-api'], false);
command([$update, 'prepare-api', '--authorize-api-topology']);
command([$update, 'prepare-api', '--authorize-api-topology']);
if (getenv('ENSENADA_TEST_LOGGING_PATCH') === 'true') {
    ok(str_ends_with(file_get_contents($access), $old), 'bloques cPanel de logging conservados byte por byte');
    $logging = json_decode(file_get_contents('/tmp/logging-before.json'), true);
    ok(hash_file('sha256', dirname($access).'/php.ini') === $logging['php_ini'], 'php.ini existente nunca se reescribe');
    ok(str_contains(file_get_contents(dirname($access).'/.user.ini'), 'error_log="/home/ensenada/logs/php.error.log"'), 'destino de logging .user.ini conservado');
}
ok(Lease::fingerprint(Audit::env(P)) === $identity && Lease::state() === $state, 'nueva topología conserva identidad y todas las aprobaciones');
ok(Audit::fullDigest(schema(), Lease::key()) === $data && Audit::files(P.'/storage/app/private') === $files, 'ninguna fila/sesión/archivo histórico modificado por el incremento');
command([P.'/artisan', 'config:cache']);
command([P.'/artisan', 'route:cache']);
command([P.'/deploy/production/control.php', 'check']);
command([$update, 'install-angular']);
command([$update, 'install-angular']);
ok(! file_exists(P.'/.iwinds-production-enabled'), 'ninguna operación de instalación habilita API');
command([P.'/deploy/production/cutover.php', 'apply', $main, '/tmp/api-update/apache/main-candidate.htaccess', hash_file('sha256', $main), '--authorized']);
ok(Lease::state() === $state, 'publicar reglas sintéticas no altera la propiedad');
file_put_contents('/tmp/api-fixture-before.json', json_encode(['identity' => $identity, 'state' => $state, 'control_key_sha' => $key, 'env' => hash('sha256', $env)], JSON_THROW_ON_ERROR));
echo "OK $checks preparación incremental API, idempotencia y preservación sin SQL\n";
