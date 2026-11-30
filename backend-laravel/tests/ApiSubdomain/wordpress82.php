<?php

if (getenv('ENSENADA_PRODUCTION_TEST_DISPOSABLE') !== 'true' || ! is_file('/.dockerenv')) {
    exit(1);
}
$config = '/etc/apache2/sites-available/000-default.conf';
$backup = '/tmp/apache-before-actual82';
if (($argv[1] ?? '') === 'restore') {
    copy($backup, $config);
} else {
    copy($config, $backup);
    $text = file_get_contents($config);
    $text = preg_replace('~(<VirtualHost \*:443>\s*ServerName www\.ensenada\.gov\.ar)~', '$1'."\n<FilesMatch \\.php$>\nSetHandler \"proxy:fcgi://127.0.0.1:9001\"\n</FilesMatch>", $text, 1, $count);
    if ($count !== 1) {
        throw new RuntimeException('Vhost principal sintético no encontrado.');
    }
    file_put_contents($config, $text);
    // Only a synthetic WordPress stub, no municipal data or original WordPress is used.
    $wp = '/home/ensenada/public_html/index.php';
    $original = file_get_contents($wp);
    file_put_contents($wp, str_replace('<?php', '<?php header("X-Actual-PHP: ".PHP_VERSION);', $original));
    chown($wp, 'www-data');
}
passthru('apache2ctl -t', $status);
if ($status !== 0) {
    exit($status);
}
passthru('apache2ctl -k graceful', $status);
if ($status !== 0) {
    exit($status);
}
usleep(500000);
echo "OK configuración local: solo WordPress sintético cambia de intérprete para demostrar coexistencia\n";
