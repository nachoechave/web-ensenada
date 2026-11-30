<?php

require '/source/tests/SharedDatabase/common.php';
use App\Support\SharedDatabaseAudit as Audit;
use App\Support\SharedDatabaseLease as Lease;
use App\Support\WebLimits;
use GuzzleHttp\Client;

$before = json_decode(file_get_contents('/tmp/api-fixture-before.json'), true, flags: JSON_THROW_ON_ERROR);
$data = Audit::fullDigest(schema(), Lease::key());
$files = Audit::files(P.'/storage/app/private');
command([P.'/deploy/production/control.php', 'close']);
$main = '/home/ensenada/public_html/.htaccess';
command([P.'/deploy/production/cutover.php', 'rollback', $main, '/tmp/api-update/apache/main-original.htaccess', hash_file('sha256', '/tmp/api-update/apache/main-candidate.htaccess'), '--authorized']);
// The operator must be able to measure the new FPM before applying any main-root candidate.
$probe = new Client(['verify' => '/tmp/cert.pem', 'proxy' => '', 'http_errors' => false]);
ok($probe->get('https://api.ensenada.gov.ar/api/site-content')->getStatusCode() === 503, 'API cerrada antes de cambiar Apache principal');
command([P.'/deploy/production/web-check.php', 'prepare', '--ip=127.0.0.1', '--basic-file=/home/ensenada/basic.htpasswd', '--authorize-temporary-web-check']);
$probeUrl = 'https://api.ensenada.gov.ar/'.WebLimits::record()['name'];
ok($probe->get($probeUrl)->getStatusCode() !== 200, 'Basic obligatorio antes del corte');
$facts = json_decode((string) $probe->get($probeUrl, ['auth' => ['staging', 'synthetic-basic-only']])->getBody(), true, flags: JSON_THROW_ON_ERROR);
ok(($facts['passed'] ?? false) && $facts['php'] === '8.3' && $facts['sapi'] === 'fpm-fcgi', 'PHP83 efectivo con Apache principal todavía intacto');
command([P.'/deploy/production/web-check.php', 'close']);
ok(hash_file('sha256', $main) === '8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e', 'diagnóstico no requiere aplicar candidato principal');
ok(Audit::fullDigest(schema(), Lease::key()) === $data, 'diagnóstico previo no modifica ninguna fila');
// A changed backup must block rollback before any public or private component is written.
$release = json_decode(file_get_contents('/tmp/api-update/UPDATE.json'), true, flags: JSON_THROW_ON_ERROR);
$backup = Lease::ROOT.'/api-increment-'.substr($release['id'], 0, 16);
$backupFile = $backup.'/angular__index.html';
$original = file_get_contents($backupFile);
file_put_contents($backupFile, $original.'altered');
command(['/tmp/api-update/update.php', 'rollback'], false);
file_put_contents($backupFile, $original);
command(['/tmp/api-update/update.php', 'rollback']);
if (getenv('ENSENADA_TEST_LOGGING_PATCH') === 'true') {
    $logging = json_decode(file_get_contents('/tmp/logging-before.json'), true);
    $web = '/home/ensenada/public_html/api.ensenada.gov.ar';
    ok(hash_file('sha256', $web.'/.user.ini') === $logging['user_ini'] && hash_file('sha256', $web.'/php.ini') === $logging['php_ini'], 'reversión conserva ambos INI originales');
    command(['/home/ensenada/iwinds-cpanel-logging-patch/patch.php', 'rollback', '/home/ensenada/iwinds-api-subdomain']);
    ok(hash_file('sha256', '/tmp/api-update/update.php') === $logging['updater'] && hash_file('sha256', '/tmp/api-update/MANIFEST.json') === $logging['manifest'], 'instalador y manifiesto del quinto restaurados exactamente');
    ok(hash_file('sha256', '/tmp/api-update/UPDATE.json') === $logging['release'], 'release id intacto después de ambas reversiones');
}
ok(Audit::fullDigest(schema(), Lease::key()) === $data && Audit::files(P.'/storage/app/private') === $files, 'rollback conserva todas las escrituras y archivos nuevos');
ok(Lease::state() === $before['state'] && hash_file('sha256', Lease::ROOT.'/control.key') === $before['control_key_sha'], 'rollback conserva propietario y claves');
ok(hash_file('sha256', P.'/.env') === $before['env'] && Lease::fingerprint(Audit::env(P)) === $before['identity'], 'entorno y claves anteriores exactos');
ok(! is_file('/home/ensenada/public_html/api.ensenada.gov.ar/ensenada-production.php') && ! is_file(P.'/deploy-state/api-topology.json'), 'API nueva retirada y cerrada');
copy('/real-evidence/htaccess-original', $main);
command([P.'/deploy/production/cutover.php', 'candidate', $main, '/tmp/legacy-restored-candidate']);
command([P.'/deploy/production/cutover.php', 'apply', $main, '/tmp/legacy-restored-candidate', hash_file('sha256', $main), '--authorized']);
hand('activate', ['--schema-config='.C, '--authorize-production', '--authorize-session-revocation']);
echo "OK $checks reversión API sin pérdida de datos, claves, documentos ni sesiones\n";
