<?php

require '/source/tests/SharedDatabase/common.php';
use GuzzleHttp\Client;

$baseline = '/home/ensenada/respaldos_privados/domains-before.json';
$script = P.'/deploy/production/compare-domains.php';
$p = command(['-d', 'curl.cainfo=/tmp/cert.pem', $script, 'compare', $baseline, '--after-cutover'], false);
ok($p->getExitCode() === 2, 'seis incidencias previas no se aprueban artificialmente');
$p = command(['-d', 'curl.cainfo=/tmp/cert.pem', $script, 'compare', $baseline, '--after-cutover', '--acknowledge-preexisting-outages']);
ok(substr_count($p->getOutput(), 'PREEXISTENTE NO VERIFICABLE') === 6, '503 y 000 se informan sin afirmar salud');
$before = json_decode(file_get_contents('/home/ensenada/respaldos_privados/synthetic-domains-responses.json'), true);
foreach ($before as $host => $paths) {
    $c = new Client(['base_uri' => 'https://'.$host, 'verify' => false, 'http_errors' => false, 'allow_redirects' => false]);
    foreach ($paths as $path => $expected) {
        $r = $c->get($path);
        ok([$r->getStatusCode(), $r->getHeaderLine('Location'), hash('sha256', (string) $r->getBody())] === $expected, 'aislamiento '.$host.' '.$path);
    }
}
// One newly failed synthetic service must stop comparison even with known outages acknowledged.
$file = '/home/ensenada/public_html/aniversario.ensenada.gov.ar/.htaccess';
file_put_contents($file, "Redirect 503 /\n");
try {
    $p = command(['-d', 'curl.cainfo=/tmp/cert.pem', $script, 'compare', $baseline, '--after-cutover', '--acknowledge-preexisting-outages'], false);
    ok($p->getExitCode() === 1, 'un fallo nuevo bloquea el corte');
} finally {
    rename($file, '/home/ensenada/respaldos_privados/synthetic-failure-retired.htaccess');
}
ok(hash_file('sha256', '/home/ensenada/public_html/.htaccess') === 'e7d92aa7480d2189d232b88d9fbf76cacd823ca9938dc230b85b74930c74f1c1', 'candidato real instalado solo en Docker');
echo "OK $checks comprobaciones de 45 dominios, herencia Apache y fallos\n";
