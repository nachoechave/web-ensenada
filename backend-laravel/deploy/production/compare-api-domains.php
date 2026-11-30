<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
umask(0077);
require dirname(__DIR__, 2).'/vendor/autoload.php';
use App\Support\DomainMonitor;

try {
    if (count($argv) < 4 || $argv[1] !== 'check') {
        throw new RuntimeException('Uso: check BASELINE_45.json NUEVO_REPORTE.json --api-expected=503|200 [--after-cutover] [--acknowledge-preexisting-outages]');
    }
    [$script, $op, $base, $output] = $argv;
    if (! is_file($base) || is_link($base) || file_exists($output) || is_link($output)) {
        throw new RuntimeException('Base existente y reporte nuevo requeridos.');
    }
    $flags = array_slice($argv, 4);
    if (count(array_unique($flags)) !== count($flags) || array_diff($flags, ['--api-expected=503', '--api-expected=200', '--after-cutover', '--acknowledge-preexisting-outages'])
        || count(array_intersect($flags, ['--api-expected=503', '--api-expected=200'])) !== 1) {
        throw new RuntimeException('Opciones inválidas.');
    }
    $baseData = json_decode(file_get_contents($base), true, flags: JSON_THROW_ON_ERROR);
    DomainMonitor::verifyInventory($baseData, json_decode(file_get_contents(__DIR__.'/municipal-hosts.json'), true, flags: JSON_THROW_ON_ERROR));
    $samples = [];
    // Three sequential rounds, never parallel load against municipal systems.
    for ($round = 0; $round < 3; $round++) {
        foreach (DomainMonitor::targets($baseData) as $host => $url) {
            $samples[$host][] = DomainMonitor::sample($url);
        }
    }
    $report = DomainMonitor::evaluate($baseData, $samples, in_array('--api-expected=200', $flags, true) ? 200 : 503, in_array('--after-cutover', $flags, true));
    $file = fopen($output, 'xb');
    if (! $file || fwrite($file, json_encode(['version' => 1, 'baseline_sha256' => hash_file('sha256', $base), 'hosts' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) === false) {
        throw new RuntimeException('No se pudo conservar la evidencia.');
    }
    fclose($file);
    $failed = false;
    $historical = false;
    foreach ($report as $host => $row) {
        echo ($row['ok'] ? ($row['historical_unavailable'] ? 'PREEXISTENTE NO VERIFICABLE ' : 'OK ') : 'BLOQUEADO ').$host.' estados='.json_encode($row['status_histogram']).' intermitente='.($row['intermittent'] ? 'si' : 'no')."\n";
        $failed = $failed || ! $row['ok'];
        $historical = $historical || $row['historical_unavailable'];
    }
    if ($failed) {
        throw new RuntimeException('Una recuperación posterior no elimina un fallo intermitente; revisar el reporte y detener el corte.');
    }
    if ($historical && ! in_array('--acknowledge-preexisting-outages', $flags, true)) {
        exit(2);
    }
    echo "46 hosts comprobados, tres muestras por host. Completar consultas funcionales de sus responsables.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'BLOQUEADO: '.$e->getMessage()."\n");
    exit(1);
}
