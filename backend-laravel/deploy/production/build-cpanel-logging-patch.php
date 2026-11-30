<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli' || count($argv) !== 4) {
    exit(1);
}
[$script, $source, $fifth, $output] = $argv;
if (hash_file('sha256', $fifth) !== '7d1ae76b54e5406c77e3b4a3e5cadfd48cbc0b37c5b4b5d1742f4b46fa610e2e') {
    throw new RuntimeException('Quinto ZIP exacto requerido.');
}
$old = new ZipArchive;
$old->open($fifth, ZipArchive::RDONLY | ZipArchive::CHECKCONS);
$oldManifest = $old->getFromName('MANIFEST.json');
$oldUpdate = $old->getFromName('update.php');
$updateJson = $old->getFromName('UPDATE.json');
$newUpdate = file_get_contents($source.'/update-api.php');
$helper = file_get_contents($source.'/CpanelPhpConfiguration.php');
$components = json_decode($oldManifest, true, flags: JSON_THROW_ON_ERROR);
foreach ($components as $name => $sha) {
    if (hash('sha256', $old->getFromName($name)) !== $sha) {
        throw new RuntimeException('Quinto ZIP alterado.');
    }
}
$components['update.php'] = hash('sha256', $newUpdate);
$components['CpanelPhpConfiguration.php'] = hash('sha256', $helper);
unset($components['UPDATE.json']);
ksort($components);
$components['UPDATE.json'] = hash('sha256', $updateJson);
$newManifest = json_encode($components, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$patch = ['format' => 'api-cpanel-logging-v1', 'fifth_zip' => hash_file('sha256', $fifth), 'update_json' => hash('sha256', $updateJson),
    'old_manifest' => hash('sha256', $oldManifest), 'new_manifest' => hash('sha256', $newManifest),
    'old_updater' => hash('sha256', $oldUpdate), 'new_updater' => hash('sha256', $newUpdate), 'helper' => hash('sha256', $helper)];
$old->close();
$files = ['patch.php' => file_get_contents($source.'/patch-cpanel-logging.php'), 'update.php' => $newUpdate,
    'CpanelPhpConfiguration.php' => $helper, 'fifth-MANIFEST.json' => $newManifest,
    'PATCH.json' => json_encode($patch, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n",
    'README.md' => file_get_contents($source.'/CPANEL-LOGGING-PATCH.md')];
ksort($files);
$manifest = array_map(fn ($bytes) => hash('sha256', $bytes), $files);
$files['MANIFEST.json'] = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$zip = new ZipArchive;
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('Salida nueva requerida.');
}
foreach ($files as $name => $bytes) {
    $zip->addFromString($name, $bytes);
    $zip->setMtimeName($name, 315532800);
    $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16);
}
$zip->close();
file_put_contents($output.'.sha256', hash_file('sha256', $output).'  '.basename($output)."\n");
file_put_contents(dirname($output).'/MANIFEST.json', $files['MANIFEST.json']);
echo "Parche: siete entradas; UPDATE.json, release id, backend y todos los demás componentes del quinto incremento permanecen intactos.\n";
