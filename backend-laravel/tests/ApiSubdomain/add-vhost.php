<?php

use Symfony\Component\Process\Process;

if (getenv('ENSENADA_PRODUCTION_TEST_DISPOSABLE') !== 'true' || ! is_file('/.dockerenv')) {
    exit(1);
}
$web = '/home/ensenada/public_html/api.ensenada.gov.ar';
mkdir($web, 0755);
file_put_contents($web.'/.htaccess', "<IfModule mime_module>\nAddHandler application/x-httpd-ea-php83 .php\n</IfModule>\n");
file_put_contents($web.'/index.html', 'API-NOT-INSTALLED');
chown($web, 'www-data');
chgrp($web, 'www-data');
chown($web.'/.htaccess', 'www-data');
$config = '/etc/apache2/sites-available/000-default.conf';
file_put_contents($config, "\n<VirtualHost *:443>\nServerName api.ensenada.gov.ar\nDocumentRoot $web\nSSLEngine on\nSSLCertificateFile /tmp/cert.pem\nSSLCertificateKeyFile /tmp/key.pem\n<FilesMatch \\.php$>\nSetHandler \"proxy:fcgi://127.0.0.1:9000\"\n</FilesMatch>\n</VirtualHost>\n", FILE_APPEND);
file_put_contents('/etc/hosts', "\n127.0.0.1 api.ensenada.gov.ar\n", FILE_APPEND);
$sans = ['DNS:api.ensenada.gov.ar', 'DNS:tramites.ensenada.gov.ar'];
foreach (file('/real-evidence/subdominios-pre-corte-20261130.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    [$host, $status] = explode("\t", $line);
    if ($status !== '000') {
        $sans[] = 'DNS:'.$host;
    }
}
require '/opt/devvendor/autoload.php';
(new Process(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-keyout', '/tmp/key.pem', '-out', '/tmp/cert.pem', '-subj', '/CN=www.ensenada.gov.ar', '-addext', 'subjectAltName='.implode(',', $sans)]))->mustRun();
chmod('/tmp/cert.pem', 0644);
