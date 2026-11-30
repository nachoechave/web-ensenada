<?php

require '/source/tests/SharedDatabase/common.php';
use App\Support\SharedDatabaseAudit as Audit;
use App\Support\SharedDatabaseLease as Lease;

$before = json_decode(file_get_contents('/tmp/api-fixture-before.json'), true, flags: JSON_THROW_ON_ERROR);
$data = Audit::fullDigest(schema(), Lease::key());
$files = Audit::files(P.'/storage/app/private');
command([P.'/deploy/production/control.php', 'close']);
$main = '/home/ensenada/public_html/.htaccess';
command([P.'/deploy/production/cutover.php', 'rollback', $main, '/tmp/api-update/apache/main-original.htaccess', hash_file('sha256', '/tmp/api-update/apache/main-candidate.htaccess'), '--authorized']);
// A changed backup must block rollback before any public or private component is written.
$release = json_decode(file_get_contents('/tmp/api-update/UPDATE.json'), true, flags: JSON_THROW_ON_ERROR);
$backup = Lease::ROOT.'/api-increment-'.substr($release['id'], 0, 16);
$backupFile = $backup.'/angular__index.html';
$original = file_get_contents($backupFile);
file_put_contents($backupFile, $original.'altered');
command(['/tmp/api-update/update.php', 'rollback'], false);
file_put_contents($backupFile, $original);
command(['/tmp/api-update/update.php', 'rollback']);
ok(Audit::fullDigest(schema(), Lease::key()) === $data && Audit::files(P.'/storage/app/private') === $files, 'rollback conserva todas las escrituras y archivos nuevos');
ok(Lease::state() === $before['state'] && hash_file('sha256', Lease::ROOT.'/control.key') === $before['control_key_sha'], 'rollback conserva propietario y claves');
ok(hash_file('sha256', P.'/.env') === $before['env'] && Lease::fingerprint(Audit::env(P)) === $before['identity'], 'entorno y claves anteriores exactos');
ok(! is_file('/home/ensenada/public_html/api.ensenada.gov.ar/ensenada-production.php') && ! is_file(P.'/deploy-state/api-topology.json'), 'API nueva retirada y cerrada');
copy('/real-evidence/htaccess-original', $main);
command([P.'/deploy/production/cutover.php', 'candidate', $main, '/tmp/legacy-restored-candidate']);
command([P.'/deploy/production/cutover.php', 'apply', $main, '/tmp/legacy-restored-candidate', hash_file('sha256', $main), '--authorized']);
hand('activate', ['--schema-config='.C, '--authorize-production', '--authorize-session-revocation']);
echo "OK $checks reversión API sin pérdida de datos, claves, documentos ni sesiones\n";
