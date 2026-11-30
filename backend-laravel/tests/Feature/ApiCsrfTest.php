<?php

namespace Tests\Feature;

use App\Auth\CsrfTokens;
use App\Auth\JwtSessions;
use App\Support\IwindsPublishedImages;
use App\Support\ProductionTransport;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ApiCsrfTest extends TestCase
{
    public function test_signed_token_is_bound_to_nonce_and_session_and_expires(): void
    {
        config(['production_transport.profile' => 'api-subdomain']);
        $tokens = app(CsrfTokens::class);
        $request = Request::create('/api/auth/csrf', cookies: [JwtSessions::API_COOKIE => 'synthetic-jwt']);
        [$token, $cookie] = $tokens->issue($request);
        $request->cookies->set(CsrfTokens::COOKIE, $cookie->getValue());
        $request->headers->set('X-CSRF-TOKEN', $token);
        self::assertTrue($tokens->valid($request));
        foreach (['nonce', 'session', 'signature', 'expired'] as $attack) {
            $bad = clone $request;
            if ($attack === 'nonce') {
                $bad->cookies->set(CsrfTokens::COOKIE, str_repeat('b', 64));
            }
            if ($attack === 'session') {
                $bad->cookies->set(JwtSessions::API_COOKIE, 'other-jwt');
            }
            if ($attack === 'signature') {
                $bad->headers->set('X-CSRF-TOKEN', substr($token, 0, -1).($token[-1] === '0' ? '1' : '0'));
            }
            if ($attack === 'expired') {
                $bad->headers->set('X-CSRF-TOKEN', preg_replace('/v1\.[0-9]+/', 'v1.1000000000', $token));
            }
            self::assertFalse($tokens->valid($bad), $attack);
        }
        self::assertNull($cookie->getDomain());
        self::assertTrue($cookie->isSecure() && $cookie->isHttpOnly());
        self::assertSame('/', $cookie->getPath());
        self::assertSame('strict', $cookie->getSameSite());
        $auth = app(JwtSessions::class)->cookie();
        self::assertSame(JwtSessions::API_COOKIE, $auth->getName());
        self::assertSame('/', $auth->getPath());
        self::assertNull($auth->getDomain());
    }

    public function test_image_preview_does_not_trust_sibling_subdomains(): void
    {
        config(['production_transport.profile' => 'api-subdomain']);
        $request = Request::create('/uploads/noticias/example.webp', server: [
            'HTTP_SEC_FETCH_SITE' => 'same-site', 'HTTP_SEC_FETCH_MODE' => 'no-cors', 'HTTP_SEC_FETCH_DEST' => 'image',
            'HTTP_REFERER' => ProductionTransport::FRONTEND.'/admin/noticias']);
        self::assertTrue(IwindsPublishedImages::trustedPreview($request));
        foreach (['https://pagos.ensenada.gov.ar/admin', 'https://www.ensenada.gov.ar.evil.test/', '', 'http://www.ensenada.gov.ar/'] as $referer) {
            $request->headers->set('Referer', $referer);
            self::assertFalse(IwindsPublishedImages::trustedPreview($request));
        }
    }
}
