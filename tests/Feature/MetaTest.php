<?php

namespace Tests\Feature;

use App\Models\MetaPost;
use App\Models\User;
use App\Support\MetaPlaatsen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MetaTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'api-sleutel-die-lang-genoeg-is-1234567890';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        config(['marketing.api_token' => self::API, 'marketing.meta.token' => 'meta', 'marketing.meta.page_id' => '111', 'app.url' => 'https://dash.test']);
    }

    private function maak(string $soort = 'carrousel', int $beelden = 2): MetaPost
    {
        $id = $this->withToken(self::API)->postJson('/api/meta-posts', [
            'ref' => 'meta:test:'.$soort, 'onderwerp' => 'Test', 'tekst' => 'Caption #geo', 'soort' => $soort,
            'gepland_op' => now('Europe/Amsterdam')->subMinute()->format('Y-m-d H:i'),
        ])->assertOk()->json('id');
        for ($i = 0; $i < $beelden; $i++) {
            $bestand = $soort === 'reel' ? UploadedFile::fake()->create('v.mp4', 100, 'video/mp4') : UploadedFile::fake()->image("b{$i}.png", 1080, 1350);
            $this->withToken(self::API)->post("/api/meta-posts/{$id}/media", ['bestand' => $bestand], ['Accept' => 'application/json'])->assertOk();
        }

        return MetaPost::find($id);
    }

    public function test_png_wordt_jpeg_en_is_openbaar_op_te_halen(): void
    {
        $post = $this->maak('afbeelding', 1);
        $m = $post->media->first();
        $this->assertStringEndsWith('.jpg', $m->pad);
        $this->get('/m/'.$m->sleutel.'.jpg')->assertOk();
        $this->get('/m/'.str_repeat('a', 32).'.jpg')->assertNotFound();
    }

    public function test_carrousel_op_instagram_en_facebook(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            return match (true) {
                str_contains($url, '/111?') && str_contains($url, 'instagram_business_account') => Http::response(['instagram_business_account' => ['id' => '999', 'username' => 'geo']]),
                str_contains($url, '/111?') && str_contains($url, 'access_token') && str_contains($url, 'fields=access_token') => Http::response(['access_token' => 'paginatoken']),
                str_contains($url, '/999/media_publish') => Http::response(['id' => 'ig-post']),
                str_contains($url, '/999/media') => Http::response(['id' => 'container-'.uniqid()]),
                str_contains($url, 'fields=status_code') => Http::response(['status_code' => 'FINISHED']),
                str_contains($url, 'fields=permalink') => Http::response(['permalink' => 'https://instagram.com/p/x']),
                str_contains($url, '/111/photos') => Http::response(['id' => 'foto-'.uniqid()]),
                str_contains($url, '/111/feed') => Http::response(['id' => '111_222']),
                default => Http::response(['error' => ['message' => 'onverwacht: '.$url]], 400),
            };
        });

        $post = $this->maak();
        $this->assertSame(1, MetaPlaatsen::verwerk());

        $post->refresh();
        $this->assertSame('geplaatst', $post->status, (string) $post->fout);
        $this->assertSame('https://instagram.com/p/x', $post->ig_url);
        $this->assertSame('https://www.facebook.com/111_222', $post->fb_url);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/999/media') && ($r['media_type'] ?? null) === 'CAROUSEL');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/111/feed') && isset($r['attached_media[1]']));
    }

    public function test_fout_bij_een_kanaal_en_daarna_alleen_dat_kanaal_opnieuw(): void
    {
        $post = $this->maak('afbeelding', 1);
        $post->update(['instagram' => false]);
        Http::fake(['*' => Http::response(['error' => ['message' => 'kapot']], 400)]);
        MetaPlaatsen::verwerk();
        $this->assertSame('mislukt', $post->fresh()->status);
        $this->assertStringContainsString('Facebook', $post->fresh()->fout);
    }

    public function test_pagina_overslaan_en_niet_plaatsen(): void
    {
        $post = $this->maak('afbeelding', 1);
        $gebruiker = User::factory()->create();
        $this->actingAs($gebruiker)->get('/meta')->assertOk()->assertSee('Instagram')->assertSee('Facebook')->assertSee('Test');
        $this->actingAs($gebruiker)->get('/meta/'.$post->id)->assertOk()->assertSee('Nu plaatsen');
        $this->actingAs($gebruiker)->post('/meta/'.$post->id.'/overslaan')->assertRedirect();
        Http::fake();
        $this->assertSame(0, MetaPlaatsen::verwerk());
        Http::assertNothingSent();
    }

    public function test_cron_alleen_met_juiste_sleutel(): void
    {
        config(['marketing.cron_sleutel_hash' => hash('sha256', 'geheim')]);
        $this->get('/cron/meta/fout')->assertNotFound();
        $this->get('/cron/meta/geheim')->assertOk()->assertJson(['geplaatst' => 0]);
    }
}
