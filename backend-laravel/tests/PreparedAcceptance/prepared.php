<?php

require '/source/tests/SharedDatabase/common.php';
use App\Support\DomainAcceptance;
use App\Support\SharedDatabaseAudit as Audit;
use App\Support\SharedDatabaseLease as Lease;
use App\Support\WebLimits;
use GuzzleHttp\Client;
use Symfony\Component\Process\Process;

$protected = [P.'/.env', P.'/.production-isolation', P.'/bootstrap/cache/config.php', P.'/bootstrap/cache/routes-v7.php', Lease::ROOT.'/state.json', Lease::ROOT.'/control.key',
    '/home/ensenada/public_html/.htaccess', '/home/ensenada/public_html/web-produccion/.htaccess', '/home/ensenada/public_html/web-produccion/.user.ini', '/home/ensenada/public_html/web-produccion/index.html'];
$hashes = fn () => array_map(fn ($f) => is_file($f) ? hash_file('sha256', $f) : null, $protected);
$before = $hashes();
$data = Audit::fullDigest(schema(), Lease::key());
$state = Lease::state();
$archive = '/home/ensenada/respaldos_privados/frontend-synthetic-before-cut.tar';
$tar = new Process(['tar', '-cpf', $archive, '-C', '/home/ensenada/public_html', '.htaccess', 'web-produccion']);
$tar->mustRun();
(new Process(['tar', '-df', $archive, '-C', '/home/ensenada/public_html']))->mustRun();
mkdir('/tmp/frontend-isolated-restore', 0700);
(new Process(['tar', '-xpf', $archive, '-C', '/tmp/frontend-isolated-restore']))->mustRun();
foreach (['.htaccess', 'web-produccion/.user.ini', 'web-produccion/index.html'] as $name) {
    ok(hash_file('sha256', '/tmp/frontend-isolated-restore/'.$name) === hash_file('sha256', '/home/ensenada/public_html/'.$name), 'respaldo complementario recuperable '.$name);
}
$main = glob('/home/ensenada/public_html/web-produccion/main-*.js');
ok(count($main) === 1 && hash_file('sha256', $main[0]) === hash_file('sha256', '/tmp/frontend-isolated-restore/web-produccion/'.basename($main[0])), 'build Angular recuperable sin reinstalarlo');
$zip = new ZipArchive;
$zip->open('/prepared-update.zip');
$zip->extractTo('/tmp/prepared-update');
$zip->close();
$update = '/tmp/prepared-update/update.php';
foreach (['install-private', 'install-private', 'rollback-code', 'install-private'] as $op) {
    command([$update, $op]);
    ok($hashes() === $before, 'estado, claves, cachés, Angular y Apache intactos después de '.$op);
}
ok(Lease::state() === $state, 'aprobaciones y restauración aceptada conservadas');
ok(Audit::fullDigest(schema(), Lease::key()) === $data, 'ninguna fila modificada por el instalador');
$root = '/home/ensenada/public_html/.htaccess';
ok(hash_file('sha256', $root) === '92f9accd1628abc84d97a6a8d72d097ded426bba0eb3b9dac074de7bceb1bb25', 'original real intacto antes del corte');
command([$update, 'prepare-web'], false);
$route = P.'/routes/api.php';
$saved = file_get_contents($route);
file_put_contents($route, $saved."\n// synthetic local collision\n");
command([$update, 'install-private'], false);
file_put_contents($route, $saved);
// A diagnostic cannot borrow an untrusted forwarded IP or be accessed with Basic alone.
$web = P.'/deploy/production/web-check.php';
command([$web, 'prepare', '--ip=127.0.0.1', '--basic-file=/home/ensenada/basic.htpasswd'], false);
command([$web, 'prepare', '--ip=127.0.0.1', '--basic-file=/home/ensenada/basic.htpasswd', '--authorize-temporary-web-check']);
$record = WebLimits::record();
$path = '/web-produccion/'.$record['name'];
$http = new Client(['base_uri' => 'https://www.ensenada.gov.ar', 'verify' => false, 'http_errors' => false, 'allow_redirects' => false]);
ok($http->get($path)->getStatusCode() === 401, 'sin Basic no se ejecuta diagnóstico');
$r = $http->get($path, ['auth' => ['staging', 'synthetic-basic-only']]);
ok($r->getStatusCode() === 200, 'PHP web medido con HTTPS, Basic e IP');
$result = json_decode((string) $r->getBody(), true);
ok($result['passed'] === true && $result['sapi'] === 'apache2handler', 'límites efectivos locales, no CLI');
ok(! preg_match('/(?:APP_KEY|DB_PASSWORD|password|\/home\/)/', (string) $r->getBody()), 'diagnóstico no expone entorno ni rutas');
ok($http->get($path, ['auth' => ['staging', 'synthetic-basic-only'], 'headers' => ['X-Forwarded-For' => '127.0.0.1']])->getStatusCode() === 404, 'no confía en IP reenviada');
command([$update, 'install-private'], false);
$record['expires_at'] = time() - 1;
Lease::atomic(WebLimits::RECORD, json_encode(['data' => $record, 'mac' => hash_hmac('sha256', json_encode($record, JSON_THROW_ON_ERROR), Lease::key())], JSON_THROW_ON_ERROR));
ok($http->get($path, ['auth' => ['staging', 'synthetic-basic-only']])->getStatusCode() === 404, 'diagnóstico expira automáticamente');
command([$web, 'close']);
command([$web, 'close']);
ok($hashes() === $before, 'cierre restaura todas las protecciones y el .htaccess de directorio exacto');
ok(! file_exists(WebLimits::RECORD), 'no queda diagnóstico activo');
ok($http->get($path, ['auth' => ['staging', 'synthetic-basic-only']])->getStatusCode() !== 200, 'PHP temporal retirado');
ok(! file_exists(P.'/.iwinds-production-enabled'), 'instalador y diagnóstico no habilitan API');
// Use the supplied inventory only as configuration; no real municipal application is contacted.
$baseline = DomainAcceptance::import(file_get_contents('/real-evidence/subdominios-pre-corte-20261130.txt'), file_get_contents('/real-evidence/dominios.json'));
file_put_contents('/home/ensenada/respaldos_privados/domains-before.json', json_encode($baseline, JSON_THROW_ON_ERROR));
command(['-d', 'curl.cainfo=/tmp/cert.pem', P.'/deploy/production/compare-domains.php', 'compare', '/home/ensenada/respaldos_privados/domains-before.json'], false);
command(['-d', 'curl.cainfo=/tmp/cert.pem', P.'/deploy/production/compare-domains.php', 'compare', '/home/ensenada/respaldos_privados/domains-before.json', '--acknowledge-preexisting-outages']);
$paths = ['/', '/api/site-content', '/api/admin/usuarios', '/hacienda', '/uploads/hacienda/00000000-0000-4000-8000-000000000000.pdf', '/turnos/consulta', '/wp-admin/'];
$responses = [];
foreach (DomainAcceptance::baseline($baseline) as $host => $item) {
    if (in_array($host, ['ensenada.gov.ar', 'www.ensenada.gov.ar', 'prueba.ensenada.gov.ar'], true)) {
        continue;
    }
    $c = new Client(['base_uri' => 'https://'.$host, 'verify' => false, 'http_errors' => false, 'allow_redirects' => false]);
    foreach ($paths as $p) {
        $r = $c->get($p);
        $responses[$host][$p] = [$r->getStatusCode(), $r->getHeaderLine('Location'), hash('sha256', (string) $r->getBody())];
    }
}
file_put_contents('/home/ensenada/respaldos_privados/synthetic-domains-responses.json', json_encode($responses, JSON_THROW_ON_ERROR));
echo "OK $checks comprobaciones de incremento preparado y PHP web temporal\n";
