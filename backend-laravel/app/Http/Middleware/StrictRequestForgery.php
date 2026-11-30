<?php

namespace App\Http\Middleware;

use App\Auth\CsrfTokens;
use App\Support\ProductionTransport;
use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Exceptions\OriginMismatchException;

class StrictRequestForgery extends PreventRequestForgery
{
    public function handle($request, Closure $next)
    {
        if (! ProductionTransport::configured()) {
            return parent::handle($request, $next);
        }
        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && (! CsrfTokens::trusted($request) || ! app(CsrfTokens::class)->valid($request))) {
            return response()->json(['detail' => 'Verificación CSRF inválida o vencida'], 403);
        }

        return $next($request);
    }

    /** CSRF must also run in feature tests; Laravel normally skips it there. */
    protected function runningUnitTests(): bool
    {
        return false;
    }

    protected function hasValidOrigin($request): bool
    {
        if ($request->hasHeader('Origin') && $request->header('Origin') !== rtrim(config('app.url'), '/')) {
            throw new OriginMismatchException;
        }

        return parent::hasValidOrigin($request);
    }
}
