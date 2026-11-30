<?php

namespace Tests\Unit;

use App\Support\ProductionTransport;
use PHPUnit\Framework\TestCase;

final class ApiTransportTest extends TestCase
{
    private function server(string $method = 'POST', string $path = '/api/auth/login'): array
    {
        return ['HTTPS' => 'on', 'HTTP_HOST' => 'api.ensenada.gov.ar', 'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $path, 'REDIRECT_ENSENADA_PRODUCTION_ROUTE' => '1',
            'REDIRECT_ENSENADA_PRODUCTION_LINE' => "$method $path HTTP/1.1",
            'HTTP_ORIGIN' => ProductionTransport::FRONTEND, 'HTTP_SEC_FETCH_SITE' => 'same-site',
            'HTTP_SEC_FETCH_MODE' => 'cors', 'HTTP_SEC_FETCH_DEST' => 'empty'];
    }

    public function test_exact_frontend_can_use_the_existing_methods_and_new_csrf_route(): void
    {
        foreach ([['POST', '/api/auth/login'], ['GET', '/api/auth/csrf'], ['PUT', '/api/admin/noticias/1'],
            ['DELETE', '/api/admin/hacienda/1/archivos/2'], ['GET', '/uploads/sitio/historica.webp']] as [$method, $path]) {
            self::assertTrue(ProductionTransport::allows($this->server($method, $path)));
        }
    }

    public function test_siblings_missing_metadata_bearer_and_rewrite_spoofing_remain_rejected(): void
    {
        foreach ([['HTTP_ORIGIN' => 'https://prueba.ensenada.gov.ar'], ['HTTP_ORIGIN' => 'null'], ['HTTP_ORIGIN' => ''],
            ['HTTP_ORIGIN' => 'https://pagos.ensenada.gov.ar'], ['HTTP_ORIGIN' => ProductionTransport::FRONTEND.'.evil.test'],
            ['HTTP_HOST' => 'www.ensenada.gov.ar'], ['HTTP_SEC_FETCH_SITE' => 'cross-site'], ['HTTP_SEC_FETCH_SITE' => 'same-origin'],
            ['HTTP_SEC_FETCH_MODE' => 'navigate'], ['HTTP_SEC_FETCH_DEST' => 'document'], ['HTTP_AUTHORIZATION' => 'Bearer forged'],
            ['HTTP_X_FORWARDED_PROTO' => 'https'], ['REDIRECT_ENSENADA_PRODUCTION_ROUTE' => ''], ['HTTPS' => 'off']] as $change) {
            self::assertFalse(ProductionTransport::allows(array_replace($this->server(), $change)), json_encode($change));
        }
    }

    public function test_preflight_uses_route_method_and_header_allowlists_without_authentication(): void
    {
        $server = $this->server('OPTIONS');
        $server['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] = 'POST';
        $server['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] = 'content-type,x-csrf-token';
        self::assertTrue(ProductionTransport::allows($server));
        foreach ([['HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization'], ['HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'TRACE'],
            ['HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'DELETE'], ['HTTP_ORIGIN' => ''], ['HTTP_SEC_FETCH_SITE' => ''], ['CONTENT_LENGTH' => '1']] as $change) {
            self::assertFalse(ProductionTransport::allows(array_replace($server, $change)));
        }
    }

    public function test_unknown_and_encoded_routes_are_not_new_entry_points(): void
    {
        foreach (['/api/admin/unknown', '/api/%61dmin/usuarios', '//api/auth/login', '/api/auth/login?debug=1', '/api/auth/csrf?x=1'] as $path) {
            self::assertFalse(ProductionTransport::allows($this->server('POST', $path)));
        }
    }
}
