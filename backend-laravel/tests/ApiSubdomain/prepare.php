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
$zip->extractTo('/tmp/api-update');
$zip->close();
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
file_put_contents($access, $old."\nRequire all granted\n");
command([$update, 'prepare-api', '--authorize-api-topology'], false);
ok(file_get_contents(P.'/.env') === $env, 'reglas API desconocidas bloquean sin cambiar entorno');
file_put_contents($access, $old);
command([$update, 'prepare-api'], false);
command([$update, 'prepare-api', '--authorize-api-topology']);
command([$update, 'prepare-api', '--authorize-api-topology']);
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
