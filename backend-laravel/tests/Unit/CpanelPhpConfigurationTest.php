<?php

namespace Tests\Unit;

use Ensenada\Deployment\CpanelPhpConfiguration as Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once dirname(__DIR__, 2).'/deploy/production/CpanelPhpConfiguration.php';

final class CpanelPhpConfigurationTest extends TestCase
{
    public function test_real_cpanel_logging_is_accepted_without_transforming_original_bytes(): void
    {
        $file = dirname(__DIR__).'/ApiSubdomain/fixtures/cpanel-logging.htaccess';
        $original = file_get_contents($file);
        Configuration::htaccess($original);
        self::assertSame($original, file_get_contents($file));
    }

    public static function badHtaccess(): array
    {
        $values = [
            'php_value error_log "/home/ensenada/public_html/error.log"',
            'php_value error_log "/home/ensenada/logs/../php.error.log"',
            'php_value error_log "/home/otro/logs/php.error.log"',
            'php_value error_log "php://stderr"',
            'php_value error_log "syslog"',
            'php_value error_log "${HOME}/logs/php.error.log"',
            'php_value error_log "|/bin/sh"',
            'php_value error_log "/home/ensenada/logs/php.error.log" extra',
            'php_flag log_errors Off', 'php_flag log_errors 0',
            'php_value log_errors On', 'php_flag error_log On',
            'php_value auto_prepend_file /tmp/test.php', 'SetHandler anything',
            'Require all granted', 'RewriteRule ^ /index.php [L]',
        ];
        $cases = array_map(fn ($line) => ["<IfModule php8_module>\n$line\n</IfModule>"], $values);
        $cases[] = ['php_flag log_errors On'];
        $cases[] = ["<IfModule mime_module>\nphp_flag log_errors On\n</IfModule>"];
        $cases[] = ["<IfModule php8_module>\nphp_flag log_errors On"];

        return $cases;
    }

    #[DataProvider('badHtaccess')]
    public function test_unsafe_or_unrelated_htaccess_directives_are_rejected(string $text): void
    {
        $this->expectException(RuntimeException::class);
        Configuration::htaccess($text);
    }

    public function test_user_ini_and_php_ini_preserve_valid_logging_and_other_existing_settings(): void
    {
        foreach (['', '[PHP]'."\n"] as $section) {
            $text = $section.'error_log = "/home/ensenada/logs/php.error.log"'."\nlog_errors = On\nmemory_limit = 256M\n";
            Configuration::ini($text);
            self::assertStringContainsString('error_log = "/home/ensenada/logs/php.error.log"', $text);
        }
        foreach (['On', '1', 'true', 'yes'] as $value) {
            Configuration::ini('log_errors='.$value);
            self::assertTrue(true);
        }
    }

    public static function badIni(): array
    {
        return array_map(fn ($text) => [$text], [
            'error_log="/home/ensenada/public_html/php.error.log"',
            'error_log="/home/ensenada/logs/../php.error.log"',
            'error_log="${HOME}/logs/php.error.log"',
            'error_log="php://stderr"', 'error_log=0', 'error_log[]=anything',
            'log_errors=Off', 'log_errors=0', 'log_errors=false', 'log_errors[]=On',
            "log_errors=On\nlog_errors=On", "error_log=/home/ensenada/logs/php.error.log\nerror_log=other",
            '[PATH=/tmp]'."\nlog_errors=On", 'LOG_ERRORS=On', 'error_log="unterminated',
        ]);
    }

    #[DataProvider('badIni')]
    public function test_logging_bypasses_are_rejected_in_either_ini_file(string $text): void
    {
        $this->expectException(RuntimeException::class);
        Configuration::ini($text);
    }
}
