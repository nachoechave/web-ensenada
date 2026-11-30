<?php

namespace App\Support;

use RuntimeException;

/** Every sample matters: a later successful response cannot hide an intermittent failure. */
final class DomainMonitor
{
    public static function verifyInventory(array $baseline, array $approved): void
    {
        $actual = array_keys(DomainAcceptance::baseline($baseline));
        sort($actual);
        sort($approved);
        if (count($approved) !== 45 || count(array_unique($approved)) !== 45 || $actual !== $approved) {
            throw new RuntimeException('La base no contiene los 45 nombres aprobados originales.');
        }
    }

    public static function targets(array $baseline): array
    {
        $records = DomainAcceptance::baseline($baseline);
        if (isset($records['api.ensenada.gov.ar'])) {
            throw new RuntimeException('La base original de 45 hosts no debe contener api.');
        }
        $out = array_map(fn ($row) => $row['url'], $records);
        $out['api.ensenada.gov.ar'] = ProductionTransport::API.'/api/site-content';

        return $out;
    }

    public static function sample(string $url): array
    {
        if (! preg_match('~\Ahttps://(?:[a-z0-9-]+\.)*ensenada\.gov\.ar/(?:api/site-content)?\z~D', $url)) {
            throw new RuntimeException('Destino de comprobación no permitido.');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 10, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROXY => '']);
        $ok = curl_exec($ch);
        $info = curl_getinfo($ch);
        $errno = curl_errno($ch);
        curl_close($ch);

        return ['url' => $url, 'at' => gmdate('c'), 'status' => $ok === false ? 0 : (int) $info['http_code'],
            'location' => $ok === false ? '' : (string) ($info['redirect_url'] ?? ''),
            'content_type' => strtolower(trim(explode(';', $info['content_type'] ?? '')[0])),
            'curl_errno' => $errno, 'seconds' => $info['total_time'], 'ip' => $info['primary_ip'] ?? '',
            'tls_verify' => $info['ssl_verify_result'] ?? -1];
    }

    public static function evaluate(array $baseline, array $samples, int $apiStatus, bool $afterCutover = false): array
    {
        if (! in_array($apiStatus, [200, 503], true)) {
            throw new RuntimeException('Esperado API: 503 cerrada o 200 autorizada.');
        }
        $records = DomainAcceptance::baseline($baseline);
        $targets = self::targets($baseline);
        $keys = array_keys($samples);
        sort($keys);
        $wanted = array_keys($targets);
        sort($wanted);
        if ($keys !== $wanted) {
            throw new RuntimeException('Se requieren los 45 hosts originales y el nuevo api, sin sustituciones.');
        }
        $report = [];
        foreach ($targets as $host => $url) {
            $rows = $samples[$host];
            if (! is_array($rows) || count($rows) < 3 || count($rows) > 9) {
                throw new RuntimeException('Entre tres y nueve muestras por host.');
            }
            $unexpected = 0;
            $histogram = [];
            $errors = [];
            foreach ($rows as $row) {
                if (($row['url'] ?? '') !== $url) {
                    throw new RuntimeException('Muestra pertenece a otro destino.');
                }
                DomainAcceptance::validateRecord($row);
                $histogram[$row['status']] = ($histogram[$row['status']] ?? 0) + 1;
                if ($row['curl_errno'] ?? 0) {
                    $errors[] = $row['curl_errno'];
                }
                $same = $host === 'api.ensenada.gov.ar'
                    ? $row['status'] === $apiStatus && $row['location'] === ''
                    : DomainAcceptance::matches($records[$host], $row, $afterCutover);
                $unexpected += $same ? 0 : 1;
            }
            $historical = isset($records[$host]) && DomainAcceptance::unavailable($records[$host]);
            $report[$host] = ['ok' => $unexpected === 0, 'historical_unavailable' => $historical,
                'intermittent' => count($histogram) > 1 || $unexpected > 0 && $unexpected < count($rows),
                'unexpected_samples' => $unexpected, 'status_histogram' => $histogram, 'curl_errors' => $errors,
                'samples' => $rows];
        }

        return $report;
    }
}
