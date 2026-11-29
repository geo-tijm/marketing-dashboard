<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Standaardkoppen tegen inbedden in een frame en het raden van bestandssoorten. */
class Beveiligingskoppen
{
    public function handle(Request $request, Closure $next): Response
    {
        $antwoord = $next($request);
        $antwoord->headers->set('X-Frame-Options', 'DENY');
        $antwoord->headers->set('X-Content-Type-Options', 'nosniff');
        $antwoord->headers->set('Referrer-Policy', 'same-origin');
        if ($request->isSecure()) {
            $antwoord->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $antwoord;
    }
}
