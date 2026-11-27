<?php

namespace App\Providers;

use App\Support\Instellingen;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Elk een eigen teller: anders blokkeren de verzendingen van de
        // API het inlogscherm, want een naamloze limiet deelt de teller per IP.
        RateLimiter::for('inloggen', fn (Request $request) => Limit::perMinute(5)->by('inloggen|'.$request->ip()));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by('api|'.$request->ip()));

        // Naam, logo en kleur zijn in elke pagina nodig, ook op het inlogscherm
        View::composer('*', fn ($view) => $view->with('huisstijl', Instellingen::alle()));
    }
}
