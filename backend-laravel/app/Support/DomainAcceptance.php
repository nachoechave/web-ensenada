<?php

namespace App\Support;

use RuntimeException;

final class DomainAcceptance
{
    public static function inventory(string $text): array
    {
        $urls = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $first = preg_split('/\s+/', $line)[0];
            $url = str_starts_with($first, 'https://') ? $first : 'https://'.$first.'/';
            $host = self::host($url);
            if (isset($urls[$host])) {
                throw new RuntimeException('Dominio duplicado en inventario.');
            }
            $urls[$host] = 'https://'.$host.'/';
        }
        self::complete($urls);
        ksort($urls);

        return $urls;
    }

    private static function host(string $url): string
    {
        if (! preg_match('~\Ahttps://((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)*ensenada\.gov\.ar)/\z~D', $url, $m)) {
            throw new RuntimeException('Inventario requiere dominios municipales HTTPS sin puerto, credenciales ni rutas.');
        }

        return $m[1];
    }

    private static function complete(array $records): void
    {
        if (count($records) !== 45 || array_diff(['ensenada.gov.ar', 'www.ensenada.gov.ar', 'prueba.ensenada.gov.ar'], array_keys($records)) !== []) {
            throw new RuntimeException('Se requieren exactamente 45 dominios únicos, incluidos principal, www y staging.');
        }
    }

    public static function baseline(array $input): array
    {
        if (($input['version'] ?? 0) !== 2 || ! is_array($input['domains'] ?? null)) {
            throw new RuntimeException('Baseline completo versión 2 requerido; generar antes del corte.');
        }
        $records = [];
        foreach ($input['domains'] as $record) {
            $host = self::host($record['url'] ?? '');
            self::validateRecord($record);
            if (isset($records[$host])) {
                throw new RuntimeException('Baseline con dominios duplicados.');
            }
            $records[$host] = $record;
        }
        self::complete($records);
        ksort($records);

        return $records;
    }

    public static function validateRecord(array $record): void
    {
        if (! is_int($record['status'] ?? null) || ($record['status'] !== 0 && ($record['status'] < 200 || $record['status'] > 599)) || ! is_string($record['location'] ?? null) || ! array_key_exists('content_type', $record) || (! is_string($record['content_type']) && $record['content_type'] !== null)) {
            throw new RuntimeException('Registro HTTP inválido; no se aprueba el baseline/corte.');
        }
    }

    public static function matches(array $before, array $after, bool $cutover): bool
    {
        self::validateRecord($after);
        $host = self::host($before['url']);
        if ($after['url'] !== $before['url']) {
            return false;
        }
        if ($cutover && $host === 'ensenada.gov.ar') {
            return $after['status'] === 302 && $after['location'] === 'https://www.ensenada.gov.ar/';
        }
        if ($cutover && $host === 'www.ensenada.gov.ar') {
            return $after['status'] === 200 && $after['location'] === '' && $after['content_type'] === 'text/html';
        }

        return $before['status'] === $after['status'] && $before['location'] === $after['location'] && ($before['content_type'] === null || $before['content_type'] === $after['content_type']);
    }

    public static function unavailable(array $record): bool
    {
        return $record['status'] === 0 || $record['status'] >= 500;
    }

    public static function import(string $tsv, string $cpanel): array
    {
        $json = json_decode($cpanel, true, flags: JSON_THROW_ON_ERROR);
        $data = $json['result']['data'] ?? [];
        if (($data['main_domain'] ?? '') !== 'ensenada.gov.ar' || ! is_array($data['sub_domains'] ?? null)) {
            throw new RuntimeException('Inventario cPanel no reconocido.');
        }
        $expected = self::inventory(implode("\n", [$data['main_domain'], 'www.ensenada.gov.ar', ...$data['sub_domains']]));
        $rows = [];
        foreach (preg_split('/\R/', $tsv) as $line) {
            if (trim($line) === '') {
                continue;
            }$parts = explode("\t", $line);
            if (count($parts) !== 3 || ! preg_match('/\A(?:000|[2-5][0-9]{2})\z/D', $parts[1])) {
                throw new RuntimeException('Baseline TSV incompleto o estado inválido.');
            }
            $rows[] = ['url' => 'https://'.$parts[0].'/', 'status' => (int) $parts[1], 'location' => $parts[2], 'content_type' => null];
        }
        $envelope = ['version' => 2, 'source_sha256' => hash('sha256', $tsv), 'inventory_sha256' => hash('sha256', $cpanel), 'domains' => $rows];
        if (array_keys(self::baseline($envelope)) !== array_keys($expected)) {
            throw new RuntimeException('Los 45 hosts no coinciden con cPanel.');
        }

        return $envelope;
    }

    public static function request(string $url): array
    {
        self::host($url);
        $ch = curl_init($url);
        $bytes = 0;
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$bytes): int {
                $bytes += strlen($chunk);

                return $bytes <= 2097152 ? strlen($chunk) : 0;
            }]);
        $ok = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $location = (string) (curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?? '');
        $type = strtolower(trim(explode(';', curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: '')[0]));
        curl_close($ch);
        if ($ok === false) {
            $status = 0;
            $location = '';
            $type = '';
        }
        $result = ['url' => $url, 'status' => $status, 'location' => $location, 'content_type' => $type];
        self::validateRecord($result);

        return $result;
    }
}
