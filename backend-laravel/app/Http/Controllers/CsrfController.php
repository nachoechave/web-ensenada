<?php

namespace App\Http\Controllers;

use App\Auth\CsrfTokens;
use App\Support\ProductionTransport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CsrfController
{
    public function __invoke(Request $request, CsrfTokens $tokens): Response
    {
        if (! ProductionTransport::configured() || ! CsrfTokens::trusted($request)) {
            return response()->json(['detail' => 'Origen de solicitud no permitido'], 403);
        }
        [$token, $cookie] = $tokens->issue($request);

        return response()->json(['csrfToken' => $token])->withCookie($cookie);
    }
}
