<?php

use App\Http\Middleware\Beveiligingskoppen;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/inloggen');
        $middleware->redirectUsersTo('/');
        // Alleen proxies die je zelf noemt (TRUSTED_PROXIES in .env, bijvoorbeeld 127.0.0.1 achter
        // nginx). Zonder die regel geldt het echte IP van de bezoeker, zodat niemand met een
        // X-Forwarded-For-kop de inloglimiet kan omzeilen.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
        $middleware->append(Beveiligingskoppen::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
