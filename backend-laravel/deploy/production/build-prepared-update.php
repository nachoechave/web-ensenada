<?php

declare(strict_types=1);
[$script,$source,$baseFile,$output] = $argv;
if (hash_file('sha256', $baseFile) !== 'd69de378923c60e654d159a3c2be470bbb8cb762d3b73c14e50e42288f161d10') {
    throw new RuntimeException('Tercer incremento exacto requerido.');
}
$base = new ZipArchive;
$base->open($baseFile);
$old = json_decode($base->getFromName('UPDATE.json'), true, flags: JSON_THROW_ON_ERROR);
$base->close();
$baseline = $old['baseline'];
foreach ($old['changes'] as $name => $change) {
    $baseline[$name] = $change['new'];
}
$names = ['app/Support/AcceptanceHacienda.php', 'app/Support/DomainAcceptance.php', 'app/Support/WebLimits.php',
    'deploy/production/acceptance.php', 'deploy/production/compare-domains.php', 'deploy/production/web-check.php',
    'deploy/production/web-limits-template.php', 'deploy/production/FINAL-ACCEPTANCE.md'];
$files = [];
$changes = [];
foreach ($names as $name) {
    $path = $source.'/'.$name;
    if (! is_file($path) || is_link($path)) {
        throw new RuntimeException('Falta '.$name);
    }$changes[$name] = ['old' => $baseline[$name] ?? null, 'new' => hash_file('sha256', $path)];
    $files['private/'.$name] = $path;
}
$release = ['format' => 'prepared-acceptance-v1', 'id' => hash('sha256', json_encode($changes, JSON_THROW_ON_ERROR)), 'baseline_sha256' => hash_file('sha256', $baseFile), 'baseline' => $baseline, 'changes' => $changes];
$files['update.php'] = $source.'/deploy/production/update-prepared.php';
$files['README.md'] = $source.'/deploy/production/FINAL-ACCEPTANCE.md';
ksort($files);
$zip = new ZipArchive;
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('Salida debe ser nueva.');
}$manifest = [];
foreach ($files as $name => $path) {
    $zip->addFile($path, $name);
    $zip->setMtimeName($name, 315532800);
    $manifest[$name] = hash_file('sha256', $path);
}
$json = json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$zip->addFromString('UPDATE.json', $json);
$zip->setMtimeName('UPDATE.json', 315532800);
$manifest['UPDATE.json'] = hash('sha256', $json);
$zip->addFromString('MANIFEST.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
$zip->setMtimeName('MANIFEST.json', 315532800);
$zip->close();
$zip->open($output, ZipArchive::RDONLY | ZipArchive::CHECKCONS);
foreach ($manifest as $name => $sha) {
    if (hash('sha256', $zip->getFromName($name)) !== $sha) {
        throw new RuntimeException('ZIP alterado.');
    }
}$zip->close();
file_put_contents($output.'.sha256', hash_file('sha256', $output).'  '.basename($output)."\n");
echo count($changes)." componentes privados, sin cambios de infraestructura ni datos.\n";
