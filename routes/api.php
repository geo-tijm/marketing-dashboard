<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\IdeeApiController;
use App\Http\Controllers\McpController;
use App\Http\Controllers\ResultatenController;
use App\Models\Post;
use App\Models\Resultaat;
use Illuminate\Http\Request;
use App\Http\Controllers\MetaApiController;
use App\Http\Middleware\ApiToken;
use App\Models\User;
use App\Support\Instellingen;
use App\Support\LinkedIn;
use App\Support\Meta;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

// Alles hieronder is voor Claude op je eigen pc (met de API-sleutel uit .env)
Route::middleware([ApiToken::class, 'throttle:api'])->group(function () {
    Route::get('/versie', fn () => ['versie' => trim((string) @file_get_contents(base_path('versie.txt')))]);
    Route::post('/migreer', [ApiController::class, 'migreer']);
    Route::post('/werk', [ApiController::class, 'werk']);
    Route::post('/posts', [ApiController::class, 'post']);
    Route::post('/posts/{post}/media', [ApiController::class, 'media']);
    Route::patch('/posts/{post}', [ApiController::class, 'bijwerken']);
    Route::delete('/posts/{post}/media', [ApiController::class, 'mediaWissen']);
    Route::get('/ideeen', [IdeeApiController::class, 'index']);
    Route::post('/ideeen', [IdeeApiController::class, 'opslaan']);
    Route::patch('/ideeen/{idee}', [IdeeApiController::class, 'bijwerken']);
    Route::get('/bijlagen/{bijlage}', [IdeeApiController::class, 'bijlage']);
    Route::get('/handmatig', [ApiController::class, 'handmatig']);
    Route::post('/handmatig/{item}/verwerkt', [ApiController::class, 'verwerkt']);
    Route::get('/posts/recent', [ApiController::class, 'recentePosts']);

    // Wie je bent en hoe je schrijft: Claude leest dit voordat het een post maakt
    Route::get('/instellingen', function () {
        $i = Instellingen::alle();

        return [
            'naam' => User::value('name'),
            'merknaam' => $i['merknaam'],
            'over' => $i['over'],
            'doelgroep' => $i['doelgroep'],
            'schrijfregels' => $i['schrijfregels'],
            'voorbeeld' => $i['voorbeeld'],
            'kleur' => $i['kleur'],
            'logo' => $i['logo'] ? url('/logo') : null,
            'ingesteld' => (bool) $i['ingesteld'],
        ];
    });

    // LinkedIn: is er een koppeling, en hoe lang is die nog geldig?
    Route::get('/linkedin/status', function () {
        $k = LinkedIn::koppeling();

        return [
            'app_ingesteld' => LinkedIn::ingesteld(),
            'gekoppeld' => $k !== null,
            'naam' => $k?->naam,
            'verloopt_op' => $k?->verloopt_op?->toIso8601String(),
            'dagen_geldig' => $k?->dagenGeldig(),
            'kan_plaatsen' => LinkedIn::klaar(),
        ];
    });
    // Een post op LinkedIn zetten: meteen, of met "moment" op een later tijdstip
    Route::post('/posts/{post}/linkedin', [ApiController::class, 'linkedin']);

    // Resultaten: wat de posts deden, zodat Claude ziet wat werkt. LinkedIn-cijfers kun je ook doorgeven.
    Route::get('/resultaten', function (Request $request) {
        $periode = in_array($request->query('periode'), ['30', '90', 'alles'], true) ? $request->query('periode') : '90';

        return ['resultaten' => ResultatenController::rijen($periode)->map(fn ($r) => [
            'kanaal' => $r['kanaal'], 'titel' => $r['titel'], 'op' => $r['op']?->toIso8601String(), 'url' => $r['extern'],
            'cijfers' => $r['resultaat']?->only(Resultaat::CIJFERS),
            'interacties' => $r['resultaat']?->interacties(),
        ])];
    });
    Route::post('/posts/{post}/resultaat', function (Request $request, Post $post) {
        $r = ResultatenController::bewaarLinkedIn($post, $request->validate(ResultatenController::regels()));

        return ['id' => $r->id, 'interacties' => $r->interacties()];
    });

    // Controle van de koppeling met Meta; plaatst niets
    Route::get('/meta/status', fn () => response()->json(Meta::status() + ['cron_laatst' => Cache::get('meta-cron-laatst')]));
    // Wachtrij voor Instagram en Facebook
    Route::get('/meta-posts', [MetaApiController::class, 'index']);
    Route::post('/meta-posts', [MetaApiController::class, 'opslaan']);
    Route::post('/meta-posts/{post}/media', [MetaApiController::class, 'media'])->whereNumber('post');
    Route::delete('/meta-posts/{post}/media', [MetaApiController::class, 'mediaWissen'])->whereNumber('post');
    Route::patch('/meta-posts/{post}', [MetaApiController::class, 'bijwerken'])->whereNumber('post');
    Route::post('/meta-posts/{post}/nu', [MetaApiController::class, 'nu'])->whereNumber('post');

    // MCP: Claude Code en Claude Desktop praten via dit ene adres met het dashboard
    Route::post('/mcp', [McpController::class, 'verwerk']);
    Route::match(['get', 'delete'], '/mcp', [McpController::class, 'geenStroom']);
});
