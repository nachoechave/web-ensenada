<?php

// Dependency-free regression: this job must not need Laravel, credentials or a database.
require dirname(__DIR__, 2).'/deploy/production/CpanelPhpConfiguration.php';
use Ensenada\Deployment\CpanelPhpConfiguration as Configuration;

$checks = 0;
$assert = static function (bool $ok) use (&$checks): void {
    $checks++;
    if (! $ok) {
        throw new RuntimeException('Regresión logging cPanel: comprobación '.$checks);
    }
};
$reject = static function (callable $call) use ($assert): void {
    try {
        $call();
    } catch (RuntimeException) {
        $assert(true);

        return;
    }
    $assert(false);
};
$directory = sys_get_temp_dir().'/ensenada-logging-ci-'.bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $real = file_get_contents(__DIR__.'/fixtures/cpanel-logging.htaccess');
    file_put_contents($directory.'/.htaccess', $real);
    $ini = "log_errors=On\nerror_log=\"/home/ensenada/logs/php.error.log\"\n";
    file_put_contents($directory.'/.user.ini', $ini);
    file_put_contents($directory.'/php.ini', "[PHP]\n".$ini);
    $before = array_map(fn ($name) => hash_file('sha256', $directory.'/'.$name), ['.htaccess', '.user.ini', 'php.ini']);
    Configuration::directory($directory);
    $assert($before === array_map(fn ($name) => hash_file('sha256', $directory.'/'.$name), ['.htaccess', '.user.ini', 'php.ini']));
    foreach (['php_flag log_errors Off', 'php_value error_log /home/ensenada/public_html/error.log', 'php_value error_log php://stderr', 'php_value error_log /home/ensenada/logs/../error.log', 'Require all granted', 'php_value auto_prepend_file /tmp/test.php'] as $bad) {
        $reject(fn () => Configuration::htaccess("<IfModule php8_module>\n$bad\n</IfModule>"));
    }
    foreach (['.user.ini', 'php.ini'] as $name) {
        foreach (['log_errors=Off', 'error_log=/home/ensenada/public_html/error.log', "log_errors=On\nlog_errors=On", 'log_errors[]=On'] as $bad) {
            file_put_contents($directory.'/'.$name, $bad);
            $reject(fn () => Configuration::directory($directory));
        }
        file_put_contents($directory.'/'.$name, $ini);
    }
    unlink($directory.'/php.ini');
    symlink($directory.'/.user.ini', $directory.'/php.ini');
    $reject(fn () => Configuration::directory($directory));
    echo "OK $checks comprobaciones CI de logging cPanel, INI, rechazos y lectura sin modificaciones\n";
} finally {
    foreach (['.htaccess', '.user.ini', 'php.ini'] as $name) {
        if (file_exists($directory.'/'.$name) || is_link($directory.'/'.$name)) {
            unlink($directory.'/'.$name);
        }
    }
    rmdir($directory);
}
