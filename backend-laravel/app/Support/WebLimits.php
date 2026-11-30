<?php

namespace App\Support;

use RuntimeException;

/** Whitelisted web-SAPI facts only; never loads Laravel, environment or a database. */
final class WebLimits
{
    public const ROOT = '/home/ensenada/backend-laravel-produccion';

    public const WEB = '/home/ensenada/public_html/web-produccion';

    public const RECORD = self::ROOT.'/deploy-state/web-check.json';

    public static function web(): string
    {
        return ProductionTransport::api() ? ProductionTransport::WEB : self::WEB;
    }

    public static function host(): string
    {
        return ProductionTransport::api() ? 'api.ensenada.gov.ar' : 'www.ensenada.gov.ar';
    }

    public static function prefix(): string
    {
        return ProductionTransport::api() ? '/' : '/web-produccion/';
    }

    public static function record(): array
    {
        if (is_link(self::RECORD) || ! is_file(self::RECORD) || (fileperms(self::RECORD) & 0777) !== 0600) {
            throw new RuntimeException('Diagnóstico temporal ausente.');
        }
        $signed = json_decode(file_get_contents(self::RECORD), true, flags: JSON_THROW_ON_ERROR);
        $data = $signed['data'] ?? [];
        if (! hash_equals(hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), SharedDatabaseLease::key()), $signed['mac'] ?? '')) {
            throw new RuntimeException('Autorización temporal inválida.');
        }

        return $data;
    }

    public static function allowed(array $server, array $record, int $now): bool
    {
        if (($record['expires_at'] ?? 0) <= $now || ($record['expires_at'] ?? 0) > $now + 300 || ($server['HTTPS'] ?? '') !== 'on'
            || ($server['HTTP_HOST'] ?? '') !== self::host() || ($server['REQUEST_METHOD'] ?? '') !== 'GET'
            || ($server['REQUEST_URI'] ?? '') !== self::prefix().($record['name'] ?? '') || ($server['REMOTE_ADDR'] ?? '') !== ($record['ip'] ?? null)
            || ($server['REMOTE_USER'] ?? '') === '' || strcasecmp($server['AUTH_TYPE'] ?? '', 'Basic') !== 0 || ! in_array($server['CONTENT_LENGTH'] ?? '', ['', '0'], true)) {
            return false;
        }
        foreach (array_keys($server) as $key) {
            if (str_starts_with($key, 'HTTP_X_FORWARDED_') || in_array($key, ['HTTP_FORWARDED', 'HTTP_X_REAL_IP', 'HTTP_REMOTE_USER', 'HTTP_X_ORIGINAL_URL', 'HTTP_X_REWRITE_URL'], true)) {
                return false;
            }
        }

        return ! isset($server['HTTP_ORIGIN']) || $server['HTTP_ORIGIN'] === 'https://www.ensenada.gov.ar';
    }

    public static function measure(array $ini, string $sapi, int $version, bool $webp): array
    {
        $values = ['memory_limit' => ini_parse_quantity($ini['memory_limit']), 'upload_max_filesize' => ini_parse_quantity($ini['upload_max_filesize']),
            'post_max_size' => ini_parse_quantity($ini['post_max_size']), 'max_execution_time' => (int) $ini['max_execution_time']];

        return ['version' => 1, 'sapi' => $sapi, 'php' => intdiv($version, 10000).'.'.intdiv($version % 10000, 100), 'limits' => $values, 'gd_webp' => $webp,
            'passed' => in_array($sapi, ['fpm-fcgi', 'cgi-fcgi', 'apache2handler', 'litespeed'], true) && $version >= 80300 && $version < 80400 && $values['memory_limit'] >= 268435456
                && $values['upload_max_filesize'] >= 33554432 && $values['post_max_size'] >= 41943040 && $values['max_execution_time'] >= 120];
    }
}
