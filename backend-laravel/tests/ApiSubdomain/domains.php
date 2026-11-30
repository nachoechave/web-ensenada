<?php

require '/source/tests/SharedDatabase/common.php';
use App\Support\DomainMonitor;

$expected = ($argv[1] ?? '') === 'active' ? 200 : 503;
$base = '/home/ensenada/respaldos_privados/domains-before.json';
$report = '/tmp/api-domains-'.$expected.'-'.bin2hex(random_bytes(4)).'.json';
$script = P.'/deploy/production/compare-api-domains.php';
$p = command(['-d', 'curl.cainfo=/tmp/cert.pem', $script, 'check', $base, $report, '--api-expected='.$expected, '--after-cutover', '--acknowledge-preexisting-outages']);
$rows = json_decode(file_get_contents($report), true, flags: JSON_THROW_ON_ERROR)['hosts'];
ok(count($rows) === 46 && count(array_filter($rows, fn ($r) => $r['ok'])) === 46, '45 anteriores y API: tres muestras HTTPS sin diferencias nuevas');
ok(count(array_filter($rows, fn ($r) => $r['historical_unavailable'])) === 6, 'seis fallos históricos no se presentan como sanos');
if ($expected === 503) {
    $file = '/home/ensenada/public_html/aniversario.ensenada.gov.ar/.htaccess';
    file_put_contents($file, "Redirect 503 /\n");
    $failed = DomainMonitor::sample('https://aniversario.ensenada.gov.ar/');
    rename($file, '/tmp/api-synthetic-failure-retired');
    $recovered = DomainMonitor::sample('https://aniversario.ensenada.gov.ar/');
    ok($failed['status'] === 503 && $recovered['status'] === 200, 'fallo intermitente real reproducido y recuperado');
    $samples = array_map(fn ($r) => $r['samples'], $rows);
    $samples['aniversario.ensenada.gov.ar'] = [$failed, $recovered, $recovered];
    $evaluated = DomainMonitor::evaluate(json_decode(file_get_contents($base), true), $samples, 503, true);
    ok(! $evaluated['aniversario.ensenada.gov.ar']['ok'] && $evaluated['aniversario.ensenada.gov.ar']['intermittent'], 'recuperación posterior no oculta fallo ni autoriza corte');
}
echo "OK $checks monitor HTTPS de 46 hosts y bloqueo de intermitencias\n";
