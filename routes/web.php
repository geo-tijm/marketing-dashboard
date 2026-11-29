<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IdeeController;
use App\Http\Controllers\InlogController;
use App\Http\Controllers\InstellingenController;
use App\Http\Controllers\LinkedInController;
use App\Http\Controllers\MetaController;
use App\Http\Controllers\MetaKoppelController;
use App\Http\Controllers\ResultatenController;
use Illuminate\Support\Facades\Route;

Route::get('/inloggen', [InlogController::class, 'toon'])->name('login')->middleware('guest');
Route::post('/inloggen', [InlogController::class, 'inloggen'])->middleware(['guest', 'throttle:inloggen']);
// Stap twee: de code uit de authenticator-app, of de app koppelen als dat nog niet is gebeurd
Route::get('/inloggen/code', [InlogController::class, 'codeToon'])->middleware('guest');
Route::post('/inloggen/code', [InlogController::class, 'code'])->middleware(['guest', 'throttle:inloggen']);
Route::get('/inloggen/app', [InlogController::class, 'appToon'])->middleware('guest');
Route::post('/inloggen/app', [InlogController::class, 'app'])->middleware(['guest', 'throttle:inloggen']);
Route::get('/instellen', [InlogController::class, 'instellenToon'])->middleware('guest');
Route::post('/instellen', [InlogController::class, 'instellen'])->middleware(['guest', 'throttle:inloggen']);
Route::post('/uitloggen', [InlogController::class, 'uitloggen'])->middleware('auth');

Route::get('/logo', [InstellingenController::class, 'logo']);

// Instagram en Facebook: bestanden die Meta zelf ophaalt, en de link voor de geplande taak op de server
Route::get('/m/{sleutel}.{ext}', [MetaController::class, 'bestand'])
    ->where(['sleutel' => '[A-Za-z0-9]{32}', 'ext' => 'jpg|mp4']);
Route::get('/cron/{sleutel}', [MetaController::class, 'cron'])->where('sleutel', '[A-Za-z0-9]+')->middleware('throttle:30,1');
Route::get('/cron/meta/{sleutel}', [MetaController::class, 'cron'])->middleware('throttle:30,1'); // oude link, blijft werken

// auth.session: na een nieuw wachtwoord vallen alle andere sessies af
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/', [DashboardController::class, 'overzicht']);
    Route::get('/account', [AccountController::class, 'toon']);
    Route::post('/account/wachtwoord', [AccountController::class, 'wachtwoord'])->middleware('throttle:inloggen');
    Route::get('/instellingen', [InstellingenController::class, 'toon']);
    Route::post('/instellingen', [InstellingenController::class, 'opslaan']);
    Route::get('/linkedin/koppelen', [LinkedInController::class, 'koppelen']);
    Route::get('/linkedin/terug', [LinkedInController::class, 'terug']);
    Route::post('/linkedin/ontkoppelen', [LinkedInController::class, 'ontkoppelen']);
    Route::post('/posts/{post}/plaatsen', [LinkedInController::class, 'nu']);
    Route::post('/meta-koppeling', [MetaKoppelController::class, 'sleutel']);
    Route::post('/meta-koppeling/pagina', [MetaKoppelController::class, 'pagina']);
    Route::post('/meta-koppeling/controleer', [MetaKoppelController::class, 'controleer']);
    Route::post('/meta-koppeling/ontkoppelen', [MetaKoppelController::class, 'ontkoppelen']);
    Route::get('/resultaten', [ResultatenController::class, 'index']);
    Route::post('/resultaten/nu', [ResultatenController::class, 'nu']);
    Route::post('/posts/{post}/resultaat', [ResultatenController::class, 'linkedin']);
    Route::get('/werk', [DashboardController::class, 'werk']);
    Route::post('/werk', [DashboardController::class, 'toevoegen']);
    Route::get('/ideeen', [IdeeController::class, 'index']);
    Route::post('/ideeen', [IdeeController::class, 'opslaan']);
    Route::post('/ideeen/{idee}/status', [IdeeController::class, 'status']);
    Route::get('/bijlagen/{bijlage}', [DashboardController::class, 'bijlage']);
    Route::get('/posts', [DashboardController::class, 'posts']);
    Route::get('/posts/{post}', [DashboardController::class, 'post']);
    Route::patch('/posts/{post}', [DashboardController::class, 'bewerk']);
    Route::post('/posts/{post}/status', [DashboardController::class, 'status']);
    Route::post('/posts/{post}/plan', [DashboardController::class, 'plan']);
    Route::get('/media/{media}', [DashboardController::class, 'media']);
    Route::get('/media/{media}/download', [DashboardController::class, 'download']);
    Route::get('/meta', [MetaController::class, 'index']);
    Route::get('/meta/{post}', [MetaController::class, 'toon'])->whereNumber('post');
    Route::patch('/meta/{post}', [MetaController::class, 'bijwerken'])->whereNumber('post');
    Route::post('/meta/{post}/overslaan', [MetaController::class, 'overslaan'])->whereNumber('post');
    Route::post('/meta/{post}/terugzetten', [MetaController::class, 'terugzetten'])->whereNumber('post');
    Route::post('/meta/{post}/nu', [MetaController::class, 'nu'])->whereNumber('post');
});
