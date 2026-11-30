<?php

use Symfony\Component\Process\Process;

// Only synthetic application bodies are served. Real supplied configuration is read-only evidence.
if (! is_file('/.dockerenv') || getenv('ENSENADA_PRODUCTION_TEST_DISPOSABLE') !== 'true') {
    exit(1);
}
$original = file_get_contents('/real-evidence/htaccess-original');
$candidate = file_get_contents('/real-evidence/candidate.htaccess');
if (hash('sha256', $original) !== '92f9accd1628abc84d97a6a8d72d097ded426bba0eb3b9dac074de7bceb1bb25' || hash('sha256', $candidate) !== 'e7d92aa7480d2189d232b88d9fbf76cacd823ca9938dc230b85b74930c74f1c1') {
    throw new RuntimeException('Evidencia real distinta.');
}
copy('/real-evidence/htaccess-original', '/home/ensenada/public_html/.htaccess');
file_put_contents('/home/ensenada/public_html/index.php', '<?php if($_SERVER["HTTP_HOST"]==="ensenada.gov.ar"){header("Location: https://www.ensenada.gov.ar/",true,301);}else{echo "WORDPRESS-UNCHANGED";}');
file_put_contents('/home/ensenada/handler82.php', '<?php header("X-Synthetic-Handler: ea-php82"); require $_SERVER["PATH_TRANSLATED"];');
$config = file_get_contents('/etc/apache2/sites-available/000-default.conf');
$config .= "\nAction application/x-httpd-ea-php82 /php82-local-handler\nAlias /php82-local-handler /home/ensenada/handler82.php\n";
$hosts = [];
$sans = ['DNS:tramites.ensenada.gov.ar'];
foreach (file('/real-evidence/subdominios-pre-corte-20261130.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    [$host,$status,$redirect] = explode("\t", $line);
    $hosts[] = $host;
    if ($status !== '000') {
        $sans[] = 'DNS:'.$host;
    }
    if (in_array($host, ['ensenada.gov.ar', 'www.ensenada.gov.ar', 'prueba.ensenada.gov.ar'], true)) {
        continue;
    }
    $dir = '/home/ensenada/public_html/'.$host;
    mkdir($dir, 0755, true);
    file_put_contents($dir.'/index.html', 'synthetic-domain-'.$host);
    $extra = '';
    if ((int) $status >= 300 && (int) $status < 400) {
        $extra = 'RedirectMatch '.$status.' ^/$ '.$redirect;
    } elseif ($status === '503') {
        $extra = "Redirect 503 /\nErrorDocument 503 \"Synthetic preexisting unavailability\"";
    }
    $config .= "\n<VirtualHost *:443>\nServerName $host\nDocumentRoot $dir\nSSLEngine on\nSSLCertificateFile /tmp/cert.pem\nSSLCertificateKeyFile /tmp/key.pem\n$extra\n</VirtualHost>\n";
}
file_put_contents('/etc/apache2/sites-available/000-default.conf', $config);
file_put_contents('/etc/hosts', "\n127.0.0.1 ".implode(' ', $hosts)."\n", FILE_APPEND);
$command = ['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-keyout', '/tmp/key.pem', '-out', '/tmp/cert.pem', '-subj', '/CN=www.ensenada.gov.ar', '-addext', 'subjectAltName='.implode(',', $sans)];
require '/opt/devvendor/autoload.php';
(new Process($command))->mustRun();
chmod('/tmp/cert.pem', 0644);
file_put_contents('/home/ensenada/public_html/web-produccion/.user.ini', "memory_limit=256M\nupload_max_filesize=32M\npost_max_size=40M\nmax_execution_time=120\n");
