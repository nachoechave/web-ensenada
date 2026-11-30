<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
use App\Support\DomainAcceptance;

try {
    $op = $argv[1] ?? '';
    $file = $argv[2] ?? '';
    if ($op === 'import' && count($argv) === 4) {
        $data = DomainAcceptance::import(file_get_contents($file), file_get_contents($argv[3]));
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }
    $flags = array_slice($argv, 3);
    if (! in_array($op, ['snapshot', 'compare'], true) || ! is_file($file) || is_link($file) || count($flags) !== count(array_unique($flags)) || array_diff($flags, ['--after-cutover', '--acknowledge-preexisting-outages']) !== [] || ($op !== 'compare' && $flags !== [])) {
        throw new RuntimeException('Uso: compare-domains.php import TSV DOMINIOS_JSON | snapshot INVENTARIO_45 | compare BASELINE_JSON [--after-cutover] [--acknowledge-preexisting-outages]');
    }
    $text = file_get_contents($file);
    if ($op === 'snapshot') {
        $records = [];
        foreach (DomainAcceptance::inventory($text) as $url) {
            $records[] = DomainAcceptance::request($url);
        }
        echo json_encode(['version' => 2, 'captured_at' => gmdate('c'), 'domains' => $records], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    } else {
        $records = DomainAcceptance::baseline(json_decode($text, true, flags: JSON_THROW_ON_ERROR));
        $failed = false;
        $outages = 0;
        foreach ($records as $host => $before) {
            try {
                $same = DomainAcceptance::matches($before, DomainAcceptance::request($before['url']), in_array('--after-cutover', $flags, true));
            } catch (Throwable) {
                $same = false;
            }
            $outage = DomainAcceptance::unavailable($before);
            if ($outage) {
                $outages++;
            }
            echo ($same ? ($outage ? 'PREEXISTENTE NO VERIFICABLE ' : 'OK ') : 'BLOQUEADO ').$host."\n";
            $failed = $failed || ! $same;
        }
        if ($failed) {
            throw new RuntimeException('Interrumpir el corte: al menos un dominio cambió o dejó de ser verificable.');
        }
        if ($outages && ! in_array('--acknowledge-preexisting-outages', $flags, true)) {
            fwrite(STDERR, "PENDIENTE: $outages incidencias previas requieren reconocimiento explícito, no equivalen a salud comprobada.\n");
            exit(2);
        }
        echo "Sin diferencias inesperadas en 45 dominios. Incidencias previas NO verificables: $outages. Completar controles funcionales.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'BLOQUEADO: '.$e->getMessage()."\n");
    exit(1);
}
