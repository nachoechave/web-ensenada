<?php

// Local packaging only; never run on the hosting.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
[$script, $source, $baselineZip, $postRollback, $output] = $argv;
if (hash_file('sha256', $baselineZip) !== 'fafe2fce92b65c8ee63a4fed5610aadd6e634f8640418956a669373306ccdfd3'
    || hash_file('sha256', $postRollback) !== '8cab6f723edbf0818f7bc1225b1ffa6926daa5431b184e62d3243ed5a1bc8b0e') {
    throw new RuntimeException('Baseline o Apache real distintos.');
}
$prior = new ZipArchive;
$prior->open($baselineZip);
$old = json_decode($prior->getFromName('UPDATE.json'), true, flags: JSON_THROW_ON_ERROR);
$prior->close();
$baseline = $old['baseline'];
foreach ($old['changes'] as $name => $change) {
    $baseline[$name] = $change['new'];
}
$names = ['app/Auth/JwtSessions.php', 'app/Auth/CsrfTokens.php', 'app/Http/Controllers/AuthController.php', 'app/Http/Controllers/CsrfController.php',
    'app/Http/Middleware/StrictRequestForgery.php', 'app/Providers/AppServiceProvider.php', 'app/Support/IwindsProduction.php',
    'app/Support/IwindsPublishedImages.php', 'app/Support/SharedDatabaseTransfer.php', 'app/Support/WebLimits.php',
    'app/Support/ProductionTransport.php', 'app/Support/DomainMonitor.php', 'config/cors.php', 'config/production_transport.php', 'routes/api.php',
    'deploy/production/acceptance.php', 'deploy/production/cutover.php', 'deploy/production/ensenada-production.php',
    'deploy/production/verify-restore.php', 'deploy/production/web-check.php', 'deploy/production/web-limits-template.php',
    'deploy/production/api.htaccess', 'deploy/production/root-api.fragment', 'deploy/production/compare-api-domains.php',
    'deploy/production/municipal-hosts.json', 'deploy/production/API-SUBDOMAIN.md', 'deploy/production/README.md'];
$files = [];
$changes = [];
foreach ($names as $name) {
    if (! is_file($source.'/'.$name) || is_link($source.'/'.$name)) {
        throw new RuntimeException('Falta '.$name);
    }
    $sha = hash_file('sha256', $source.'/'.$name);
    if (($baseline[$name] ?? null) === $sha) {
        continue;
    }
    $changes[$name] = ['old' => $baseline[$name] ?? null, 'new' => $sha];
    $files['private/'.$name] = $source.'/'.$name;
}
$browser = $source.'/output/angular-api/browser';
$previous = $source.'/output/angular-production/browser';
$angular = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($browser, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isLink() || ! $file->isFile()) {
        throw new RuntimeException('Solo artefactos regulares.');
    }
    $name = str_replace('\\', '/', substr($file->getPathname(), strlen($browser) + 1));
    if ($name === 'index.csr.html') {
        $name = 'index.html';
    }
    if (str_ends_with($name, '.map') || str_starts_with($name, '.') || str_contains($name, '..')) {
        throw new RuntimeException('Artefacto no publicable.');
    }
    $oldPath = $previous.'/'.($name === 'index.html' ? 'index.csr.html' : $name);
    $oldHash = is_file($oldPath) ? hash_file('sha256', $oldPath) : null;
    $newHash = hash_file('sha256', $file->getPathname());
    if ($oldHash === $newHash) {
        continue;
    }
    $angular[$name] = ['old' => $oldHash, 'new' => $newHash];
    $files['angular/'.$name] = $file->getPathname();
}
if (! isset($angular['index.html'])) {
    throw new RuntimeException('Build Angular nuevo requerido.');
}
$candidate = tempnam(sys_get_temp_dir(), 'ensenada-api-candidate-');
unlink($candidate);
$process = proc_open([PHP_BINARY, $source.'/deploy/production/cutover.php', 'candidate-api', $postRollback, $candidate], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
if (proc_close($process) !== 0) {
    throw new RuntimeException('Candidato rechazado: '.$stderr);
}
$files['apache/main-original.htaccess'] = $postRollback;
$files['apache/main-candidate.htaccess'] = $candidate;
$files['apache/main-candidate.htaccess.receipt'] = $candidate.'.receipt';
$files['update.php'] = $source.'/deploy/production/update-api.php';
$files['CpanelPhpConfiguration.php'] = $source.'/deploy/production/CpanelPhpConfiguration.php';
$files['README.md'] = $source.'/deploy/production/API-SUBDOMAIN.md';
$release = ['format' => 'api-subdomain-v1', 'baseline_sha256' => hash_file('sha256', $baselineZip), 'baseline' => $baseline,
    'changes' => $changes, 'angular' => $angular, 'main_original' => hash_file('sha256', $postRollback), 'main_candidate' => hash_file('sha256', $candidate)];
$release['id'] = hash('sha256', json_encode($release, JSON_THROW_ON_ERROR));
ksort($files);
$zip = new ZipArchive;
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('Salida nueva requerida.');
}
$manifest = [];
foreach ($files as $name => $file) {
    $zip->addFile($file, $name);
    $zip->setMtimeName($name, 315532800);
    $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16);
    $manifest[$name] = hash_file('sha256', $file);
}
$json = json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$zip->addFromString('UPDATE.json', $json);
$zip->setMtimeName('UPDATE.json', 315532800);
$zip->setExternalAttributesName('UPDATE.json', ZipArchive::OPSYS_UNIX, 0100644 << 16);
$manifest['UPDATE.json'] = hash('sha256', $json);
$manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$zip->addFromString('MANIFEST.json', $manifestJson);
$zip->setMtimeName('MANIFEST.json', 315532800);
$zip->setExternalAttributesName('MANIFEST.json', ZipArchive::OPSYS_UNIX, 0100644 << 16);
$zip->close();
$zip->open($output, ZipArchive::RDONLY | ZipArchive::CHECKCONS);
foreach ($manifest as $name => $sha) {
    if (hash('sha256', $zip->getFromName($name)) !== $sha) {
        throw new RuntimeException('ZIP inválido.');
    }
}
$zip->close();
unlink($candidate);
unlink($candidate.'.receipt');
file_put_contents($output.'.sha256', hash_file('sha256', $output).'  '.basename($output)."\n");
file_put_contents(dirname($output).'/MANIFEST.json', $manifestJson);
echo 'ZIP: '.count($changes).' privados, '.count($angular).' artefactos Angular modificados; sin vendor/datos/secretos/activación.'."\n";
