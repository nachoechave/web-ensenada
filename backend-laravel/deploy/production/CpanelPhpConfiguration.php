<?php

namespace Ensenada\Deployment;

use RuntimeException;

/** Installer-only validation; never loads Laravel or reads the contents of a log. */
final class CpanelPhpConfiguration
{
    public const LOG = '/home/ensenada/logs/php.error.log';

    private static function logPath(string $value): void
    {
        if ($value !== self::LOG) {
            throw new RuntimeException('Logging cPanel: error_log debe usar exclusivamente el destino privado autorizado.');
        }
        foreach (['/home', '/home/ensenada', '/home/ensenada/logs', self::LOG] as $path) {
            if (is_link($path) || file_exists($path) && (realpath($path) !== $path
                || ($path === self::LOG ? ! is_file($path) : ! is_dir($path)))) {
                throw new RuntimeException('Logging cPanel: destino enlazado o no canónico.');
            }
        }
    }

    public static function htaccess(string $text): void
    {
        $modules = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (preg_match('~\A<IfModule\s+(mime_module|mod_mime\.c|php8_module|lsapi_module)>\z~iD', $line, $m)) {
                $modules[] = strtolower($m[1]);

                continue;
            }
            if (strcasecmp($line, '</IfModule>') === 0) {
                if ($modules === []) {
                    throw new RuntimeException('Bloque cPanel no balanceado.');
                }
                array_pop($modules);

                continue;
            }
            if (preg_match('~\Aphp_(?:value|flag)\s+(?:error_log|log_errors)(?:\s|$)~i', $line)) {
                if (! in_array(end($modules), ['php8_module', 'lsapi_module'], true)) {
                    throw new RuntimeException('Logging cPanel fuera de su bloque PHP permitido.');
                }
                if (preg_match('~\Aphp_value\s+error_log\s+(?:"([^"\r\n]+)"|([^\s"\x27]+))\z~iD', $line, $m)) {
                    self::logPath($m[1] !== '' ? $m[1] : $m[2]);

                    continue;
                }
                if (preg_match('~\Aphp_flag\s+log_errors\s+On\z~iD', $line)) {
                    continue;
                }
                throw new RuntimeException('Logging cPanel: solo php_value error_log privado y php_flag log_errors On.');
            }
            // Original closed allowlist, unchanged for all non-logging directives.
            if (! preg_match('~\A(?:AddHandler application/x-httpd-ea-php83(?:\s+\.(?:php|php8|phtml))+|php_(?:value|flag)\s+(?:display_errors|max_execution_time|max_input_time|max_input_vars|memory_limit|post_max_size|session\.gc_maxlifetime|session\.save_path|upload_max_filesize|zlib\.output_compression)\s+[A-Za-z0-9_/." -]+)\z~iD', $line)) {
                throw new RuntimeException('Revisar .htaccess API desconocido; no se sobrescribe.');
            }
        }
        if ($modules !== []) {
            throw new RuntimeException('Bloque cPanel no balanceado.');
        }
    }

    public static function ini(string $text): void
    {
        $ini = @parse_ini_string($text, false, INI_SCANNER_RAW);
        if (! is_array($ini)) {
            throw new RuntimeException('INI API no válido.');
        }
        $seen = [];
        $section = '';
        foreach (preg_split('/\R/', $text) as $line) {
            if (preg_match('/^\s*\[([^\]]+)\]/', $line, $m)) {
                $section = $m[1];
            }
            if (! preg_match('/^\s*(error_log|log_errors)(?:\s*\[[^\]\r\n]*\])?\s*=/i', $line, $m)) {
                continue;
            }
            $key = strtolower($m[1]);
            if ($key !== $m[1] || isset($seen[$key]) || ! in_array($section, ['', 'PHP'], true)) {
                throw new RuntimeException('Logging INI duplicado, no canónico o con ámbito no permitido.');
            }
            $seen[$key] = true;
            $value = $ini[$key] ?? null;
            if (! is_string($value)) {
                throw new RuntimeException('Logging INI debe usar un valor escalar.');
            }
            if ($key === 'error_log') {
                self::logPath($value);
            } elseif (! in_array(strtolower($value), ['on', '1', 'true', 'yes'], true)) {
                throw new RuntimeException('Logging INI debe permanecer habilitado.');
            }
        }
        foreach (array_keys($ini) as $key) {
            if (in_array(strtolower((string) $key), ['error_log', 'log_errors'], true) && ! isset($seen[$key])) {
                throw new RuntimeException('Sintaxis de logging INI no permitida.');
            }
        }
    }

    public static function directory(string $web): void
    {
        if (realpath($web) !== $web) {
            throw new RuntimeException('Raíz API no canónica.');
        }
        foreach (['.htaccess', '.user.ini', 'php.ini'] as $name) {
            $file = $web.'/'.$name;
            if (is_link($file) || file_exists($file) && (! is_file($file) || ! is_readable($file) || filesize($file) > 1048576)) {
                throw new RuntimeException('Configuración API enlazada, ilegible o demasiado grande.');
            }
            if (is_file($file)) {
                $text = file_get_contents($file);
                $name === '.htaccess' ? self::htaccess($text) : self::ini($text);
            }
        }
    }
}
