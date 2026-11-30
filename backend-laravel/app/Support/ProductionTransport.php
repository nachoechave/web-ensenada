<?php

namespace App\Support;

use RuntimeException;

/** A second origin changes transport, never the identity or ownership of the database. */
final class ProductionTransport
{
    public const API = 'https://api.ensenada.gov.ar';

    public const FRONTEND = 'https://www.ensenada.gov.ar';

    public const WEB = '/home/ensenada/public_html/api.ensenada.gov.ar';

    public const RECORD = IwindsProduction::ROOT.'/deploy-state/api-topology.json';

    public const HEADERS = ['content-type', 'x-csrf-token', 'range', 'accept'];

    public static function api(): bool
    {
        return file_exists(self::RECORD) || is_link(self::RECORD);
    }

    public static function configured(): bool
    {
        return config('production_transport.profile') === 'api-subdomain';
    }

    public static function descriptor(): array
    {
        $root = IwindsProduction::ROOT;

        return ['version' => 1, 'api' => self::API, 'frontend' => self::FRONTEND, 'web' => self::WEB,
            'bridge' => hash_file('sha256', $root.'/deploy/production/ensenada-production.php'),
            'apache' => hash_file('sha256', $root.'/deploy/production/api.htaccess'),
            'access' => is_file(self::WEB.'/.htaccess') ? hash_file('sha256', self::WEB.'/.htaccess') : null];
    }

    public static function verify(): void
    {
        if (is_link(self::RECORD) || ! is_file(self::RECORD) || (fileperms(self::RECORD) & 0777) !== 0600) {
            throw new RuntimeException('Topología API no autorizada.');
        }
        $record = json_decode(file_get_contents(self::RECORD), true, flags: JSON_THROW_ON_ERROR);
        $data = self::descriptor();
        if (($record['data'] ?? null) !== $data || ! hash_equals(hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), SharedDatabaseLease::key()), $record['mac'] ?? '')
            || realpath(self::WEB) !== self::WEB || is_link(self::WEB.'/ensenada-production.php') || is_link(self::WEB.'/.htaccess')
            || ! is_file(self::WEB.'/ensenada-production.php') || ! is_file(self::WEB.'/.htaccess')
            || hash_file('sha256', self::WEB.'/ensenada-production.php') !== $data['bridge']) {
            throw new RuntimeException('Topología o puente API cambiaron.');
        }
    }

    public static function marker(string $fingerprint): string
    {
        if (! self::api()) {
            return 'production-v1 '.$fingerprint."\n";
        }
        self::verify();

        return 'production-api-v1 '.$fingerprint.' '.hash_file('sha256', self::RECORD)."\n";
    }

    public static function allows(array $server): bool
    {
        $method = $server['REQUEST_METHOD'] ?? '';
        $preflight = $method === 'OPTIONS';
        $uri = $server['REQUEST_URI'] ?? '';
        if (($server['HTTPS'] ?? '') !== 'on' || ($server['HTTP_HOST'] ?? '') !== 'api.ensenada.gov.ar'
            || (($server['HTTP_ORIGIN'] ?? self::FRONTEND) !== self::FRONTEND)
            || preg_match('~\A'.preg_quote($method, '~').' '.preg_quote($uri, '~').' HTTP/(?:1\.[01]|[23](?:\.0)?)\z~D', $server['REDIRECT_ENSENADA_PRODUCTION_LINE'] ?? '') !== 1) {
            return false;
        }
        if ($method === 'OPTIONS') {
            if (($server['HTTP_ORIGIN'] ?? '') !== self::FRONTEND || ! in_array($server['CONTENT_LENGTH'] ?? '', ['', '0'], true)) {
                return false;
            }
            $method = $server['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] ?? '';
            $headers = array_filter(array_map('trim', explode(',', strtolower($server['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? ''))));
            if (array_diff($headers, self::HEADERS) !== [] || ! in_array($method, ['GET', 'HEAD', 'POST', 'PUT', 'DELETE'], true)) {
                return false;
            }
        }
        if (($preflight || ! in_array($method, ['GET', 'HEAD'], true) || $uri === '/api/auth/csrf')
            && (($server['HTTP_ORIGIN'] ?? '') !== self::FRONTEND || ($server['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-site'
                || ($server['HTTP_SEC_FETCH_MODE'] ?? '') !== 'cors' || ($server['HTTP_SEC_FETCH_DEST'] ?? '') !== 'empty')) {
            return false;
        }
        // Reuse the audited path/method/header allowlist, without trusting any client rewrite header.
        $copy = $server;
        $copy['HTTP_HOST'] = 'www.ensenada.gov.ar';
        $copy['REQUEST_METHOD'] = $method;
        $copy['HTTP_SEC_FETCH_SITE'] = 'same-origin';
        $copy['REDIRECT_ENSENADA_PRODUCTION_LINE'] = "$method $uri HTTP/1.1";
        if ($uri === '/api/auth/csrf' && in_array($method, ['GET', 'HEAD'], true)) {
            $copy['REQUEST_URI'] = '/api/auth/me';
            $copy['REDIRECT_ENSENADA_PRODUCTION_LINE'] = "$method /api/auth/me HTTP/1.1";
        }

        return IwindsProduction::allowsLegacy($copy);
    }

    public static function cors(array $server): void
    {
        if (($server['HTTP_ORIGIN'] ?? '') !== self::FRONTEND) {
            return;
        }
        header('Access-Control-Allow-Origin: '.self::FRONTEND);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin', false);
        header('Access-Control-Expose-Headers: Content-Disposition, Content-Range, Accept-Ranges');
        if (($server['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            header('Access-Control-Allow-Methods: GET, HEAD, POST, PUT, DELETE');
            header('Access-Control-Allow-Headers: Content-Type, X-CSRF-TOKEN, Range, Accept');
            header('Vary: Access-Control-Request-Method, Access-Control-Request-Headers', false);
            header('Access-Control-Max-Age: 0');
        }
    }
}
