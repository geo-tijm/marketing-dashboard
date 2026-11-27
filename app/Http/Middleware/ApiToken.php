<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $verwacht = (string) config('marketing.api_token');
        $gekregen = (string) $request->bearerToken();

        // Zonder ingestelde sleutel staat de API dicht, ook lokaal.
        if (strlen($verwacht) < 32 || ! hash_equals($verwacht, $gekregen)) {
            return response()->json(['fout' => 'geen toegang'], 401);
        }

        return $next($request);
    }
}
