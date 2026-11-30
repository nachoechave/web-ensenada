<?php

namespace App\Auth;

use App\Support\ProductionTransport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/** Short-lived signed double-submit nonce bound to the HttpOnly JWT, without another SQL session. */
final class CsrfTokens
{
    public const COOKIE = '__Host-WEB_ENSENADA_CSRF';

    public const TTL = 1800;

    private function signature(string $data): string
    {
        return hash_hmac('sha256', $data, hash_hkdf('sha256', (string) config('app.key'), 32, 'ensenada-api-csrf-v1'));
    }

    public function issue(Request $request): array
    {
        $nonce = $request->cookie(self::COOKIE);
        if (! is_string($nonce) || preg_match('/\A[a-f0-9]{64}\z/D', $nonce) !== 1) {
            $nonce = bin2hex(random_bytes(32));
        }
        $session = $request->cookie(JwtSessions::API_COOKIE, '');
        $data = 'v1.'.(time() + self::TTL).'.'.$nonce.'.'.hash('sha256', is_string($session) ? $session : '');

        return [$data.'.'.$this->signature($data), Cookie::create(self::COOKIE, $nonce)->withPath('/')
            ->withSecure(true)->withHttpOnly(true)->withSameSite('strict')->withExpires(time() + self::TTL)];
    }

    public function valid(Request $request): bool
    {
        $token = $request->header('X-CSRF-TOKEN');
        $session = $request->cookie(JwtSessions::API_COOKIE, '');
        if (! is_string($token) || preg_match('/\Av1\.([0-9]{10})\.([a-f0-9]{64})\.([a-f0-9]{64})\.([a-f0-9]{64})\z/D', $token, $m) !== 1
            || (int) $m[1] < time() || (int) $m[1] > time() + self::TTL
            || ! is_string($request->cookie(self::COOKIE)) || ! hash_equals($m[2], $request->cookie(self::COOKIE))
            || ! is_string($session) || ! hash_equals($m[3], hash('sha256', $session))) {
            return false;
        }

        return hash_equals($m[4], $this->signature(substr($token, 0, strrpos($token, '.'))));
    }

    public static function trusted(Request $request): bool
    {
        return $request->header('Origin') === ProductionTransport::FRONTEND && $request->header('Sec-Fetch-Site') === 'same-site'
            && $request->header('Sec-Fetch-Mode') === 'cors' && $request->header('Sec-Fetch-Dest') === 'empty';
    }
}
