<?php

namespace Tests\Feature;

use App\Models\Koppeling;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Support\Instellingen;
use App\Support\LinkedIn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class LinkedInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'marketing.linkedin.client_id' => 'app-id',
            'marketing.linkedin.client_secret' => 'app-geheim',
            'marketing.linkedin.versie' => '202609',
            'marketing.api_token' => str_repeat('s', 40),
        ]);
        Instellingen::zet(['ingesteld' => now()->toIso8601String()]);
        Sleep::fake();
    }

    private function koppeling(int $dagen = 50): Koppeling
    {
        return Koppeling::create([
            'dienst' => 'linkedin', 'naam' => 'Sam Voorbeeld', 'urn' => 'urn:li:person:abc',
            'token' => 'li-token', 'verloopt_op' => now()->addDays($dagen),
        ]);
    }

    /** Nep-LinkedIn: geeft per soort aanroep een passend antwoord en onthoudt wat er binnenkwam. */
    private function nepLinkedIn(): void
    {
        Http::fake(function (Request $r) {
            $url = $r->url();

            return match (true) {
                str_contains($url, '/rest/images?action=initializeUpload') => Http::response(['value' => [
                    'uploadUrl' => 'https://upload.example/img-'.uniqid(), 'image' => 'urn:li:image:'.uniqid()]]),
                str_contains($url, '/rest/documents?action=initializeUpload') => Http::response(['value' => [
                    'uploadUrl' => 'https://upload.example/doc', 'document' => 'urn:li:document:d1']]),
                str_contains($url, '/rest/videos?action=initializeUpload') => Http::response(['value' => [
                    'video' => 'urn:li:video:v1', 'uploadToken' => 'tok',
                    'uploadInstructions' => [
                        ['uploadUrl' => 'https://upload.example/v-1', 'firstByte' => 0, 'lastByte' => 4],
                        ['uploadUrl' => 'https://upload.example/v-2', 'firstByte' => 5, 'lastByte' => 9],
                    ]]]),
                str_contains($url, '/rest/videos?action=finalizeUpload') => Http::response([], 200),
                str_contains($url, '/rest/videos/'), str_contains($url, '/rest/documents/') => Http::response(['status' => 'AVAILABLE']),
                str_starts_with($url, 'https://upload.example/') => Http::response('', 201, ['ETag' => '"etag-'.substr($url, -1).'"']),
                str_ends_with($url, '/rest/posts') => Http::response('', 201, ['x-restli-id' => 'urn:li:share:123']),
                str_contains($url, '/comments') => Http::response([], 201),
                default => Http::response(['message' => 'onbekend: '.$url], 404),
            };
        });
    }

    private function verstuurdePost(): array
    {
        $post = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/rest/posts'))->first();
        $this->assertNotNull($post, 'er is geen post naar LinkedIn gestuurd');

        return $post[0]->data();
    }

    public function test_koppelen_controleert_state_en_bewaart_versleutelde_sleutel(): void
    {
        $this->actingAs(User::factory()->create());

        $doorsturen = $this->get('/linkedin/koppelen');
        $doorsturen->assertRedirect();
        $this->assertStringStartsWith('https://www.linkedin.com/oauth/v2/authorization?', $doorsturen->headers->get('Location'));
        $this->assertStringContainsString('scope=openid%20profile%20w_member_social', $doorsturen->headers->get('Location'));
        $state = session('linkedin_state');

        // Verkeerde state: niets gekoppeld
        $this->get('/linkedin/terug?code=x&state=fout')->assertRedirect('/instellingen#linkedin');
        $this->assertNull(LinkedIn::koppeling());

        Http::fake([
            'www.linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'nieuw-token', 'expires_in' => 5184000, 'scope' => 'openid,profile,w_member_social']),
            'api.linkedin.com/v2/userinfo' => Http::response(['sub' => 'xyz', 'name' => 'Sam Voorbeeld']),
        ]);
        $this->get('/linkedin/koppelen');
        $state = session('linkedin_state');
        $this->get('/linkedin/terug?code=goed&state='.$state)->assertRedirect('/instellingen#linkedin');

        $k = LinkedIn::koppeling();
        $this->assertSame('urn:li:person:xyz', $k->urn);
        $this->assertSame('nieuw-token', $k->token);
        $this->assertSame(60, $k->dagenGeldig());
        $this->assertStringNotContainsString('nieuw-token', (string) \DB::table('koppelingen')->value('token'));
    }

    public function test_tekst_wordt_veilig_voor_linkedin(): void
    {
        $this->assertSame(
            'Zie \(bijlage\) en \[1\] \*echt\* {hashtag|\#|marketing} 3 \# 4 mail\@x.nl \_a\_',
            LinkedIn::tekst('Zie (bijlage) en [1] *echt* #marketing 3 # 4 mail@x.nl _a_'),
        );
    }

    public function test_nu_plaatsen_met_een_foto_en_eerste_reactie(): void
    {
        Storage::fake('local');
        $this->koppeling();
        $this->nepLinkedIn();
        $post = Post::create(['tekst' => 'Hallo (wereld)', 'eerste_reactie' => 'Link: https://example.com', 'status' => 'goedgekeurd']);
        Storage::disk('local')->put('media/1/a.png', 'png');
        Media::create(['post_id' => $post->id, 'pad' => 'media/1/a.png', 'soort' => 'afbeelding']);

        $this->actingAs(User::factory()->create())->post("/posts/{$post->id}/plaatsen")->assertRedirect("/posts/{$post->id}");

        $post->refresh();
        $this->assertSame('gepost', $post->status);
        $this->assertSame('urn:li:share:123', $post->linkedin_urn);
        $this->assertSame('https://www.linkedin.com/feed/update/urn:li:share:123/', $post->extern_url);
        $this->assertNull($post->fout);

        $body = $this->verstuurdePost();
        $this->assertSame('urn:li:person:abc', $body['author']);
        $this->assertSame('Hallo \(wereld\)', $body['commentary']);
        $this->assertStringStartsWith('urn:li:image:', $body['content']['media']['id']);

        $reactie = Http::recorded(fn (Request $r) => str_contains($r->url(), '/comments'))->first()[0];
        $this->assertStringContainsString(rawurlencode('urn:li:share:123'), $reactie->url());
        $this->assertSame('Link: https://example.com', $reactie->data()['message']['text']);
        $this->assertTrue($reactie->hasHeader('LinkedIn-Version', '202609'));
    }

    public function test_meerdere_fotos_worden_een_multi_image(): void
    {
        Storage::fake('local');
        $this->koppeling();
        $this->nepLinkedIn();
        $post = Post::create(['tekst' => 'Drie foto\'s', 'status' => 'goedgekeurd']);
        foreach ([0, 1, 2] as $i) {
            Storage::disk('local')->put("media/x/{$i}.png", 'png');
            Media::create(['post_id' => $post->id, 'pad' => "media/x/{$i}.png", 'soort' => 'afbeelding', 'volgorde' => $i]);
        }

        $this->assertTrue(\App\Support\LinkedInPlaatsen::plaats($post));
        $this->assertCount(3, $this->verstuurdePost()['content']['multiImage']['images']);
    }

    public function test_video_in_stukken_en_pdf_als_document(): void
    {
        Storage::fake('local');
        $this->koppeling();
        $this->nepLinkedIn();

        $video = Post::create(['tekst' => 'Video', 'haak' => 'Mijn video', 'status' => 'goedgekeurd']);
        Storage::disk('local')->put('media/v/film.mp4', '0123456789');
        Media::create(['post_id' => $video->id, 'pad' => 'media/v/film.mp4', 'soort' => 'video']);
        $this->assertTrue(\App\Support\LinkedInPlaatsen::plaats($video));

        $stukken = Http::recorded(fn (Request $r) => str_starts_with($r->url(), 'https://upload.example/v-'));
        $this->assertSame(['01234', '56789'], $stukken->map(fn ($s) => $s[0]->body())->values()->all());
        $af = Http::recorded(fn (Request $r) => str_contains($r->url(), 'finalizeUpload'))->first()[0]->data();
        $this->assertSame(['etag-1', 'etag-2'], $af['finalizeUploadRequest']['uploadedPartIds']);
        $this->assertSame(['id' => 'urn:li:video:v1', 'title' => 'Mijn video'], $this->verstuurdePost()['content']['media']);

        $pdf = Post::create(['tekst' => 'Carrousel', 'status' => 'goedgekeurd']);
        Storage::disk('local')->put('media/p/c.pdf', '%PDF');
        Media::create(['post_id' => $pdf->id, 'pad' => 'media/p/c.pdf', 'soort' => 'document']);
        Media::create(['post_id' => $pdf->id, 'pad' => 'media/p/c.pdf', 'soort' => 'afbeelding']);
        $this->assertTrue(\App\Support\LinkedInPlaatsen::plaats($pdf));
        $laatste = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/rest/posts'))->last()[0]->data();
        $this->assertSame('urn:li:document:d1', $laatste['content']['media']['id']);
    }

    public function test_inplannen_en_de_cron_plaatst_op_tijd(): void
    {
        $this->koppeling();
        $this->nepLinkedIn();
        config(['marketing.cron_sleutel_hash' => hash('sha256', 'geheim')]);
        $post = Post::create(['tekst' => 'Later', 'status' => 'goedgekeurd']);

        $this->actingAs(User::factory()->create())
            ->post("/posts/{$post->id}/plan", ['gepland_op' => now('Europe/Amsterdam')->addHour()->format('Y-m-d H:i'), 'automatisch' => '1']);
        $post->refresh();
        $this->assertSame('gepland', $post->status);
        $this->assertTrue($post->automatisch);

        // Nog niet aan de beurt, en het overzicht zet hem niet vanzelf op gepost
        $this->get('/cron/geheim')->assertOk()->assertJson(['linkedin' => 0]);
        $this->travel(2)->hours();
        $this->get('/');
        $this->assertSame('gepland', $post->fresh()->status);

        $this->get('/cron/geheim')->assertOk()->assertJson(['linkedin' => 1]);
        $this->assertSame('gepost', $post->fresh()->status);
        $this->get('/cron/geheim')->assertJson(['linkedin' => 0]);
        Http::assertSentCount(1);
    }

    public function test_mislukt_plaatsen_zet_de_post_terug_met_de_fout(): void
    {
        $this->koppeling();
        Http::fake(['*' => Http::response(['message' => 'Content is a duplicate'], 422)]);
        $post = Post::create(['tekst' => 'Dubbel', 'status' => 'gepland', 'automatisch' => true, 'gepland_op' => now()->subMinute()]);

        $this->assertSame(0, \App\Support\LinkedInPlaatsen::verwerk());
        $post->refresh();
        $this->assertSame('goedgekeurd', $post->status);
        $this->assertFalse($post->automatisch);
        $this->assertStringContainsString('Content is a duplicate', $post->fout);
    }

    public function test_waarschuwing_voor_het_verlopen_en_verlopen_plaatst_niets(): void
    {
        $k = $this->koppeling(5);
        $gebruiker = User::factory()->create();
        $this->actingAs($gebruiker)->get('/')->assertSee('verloopt over 5 dagen');

        $k->update(['verloopt_op' => now()->subDay()]);
        $this->get('/')->assertSee('De koppeling met LinkedIn is verlopen');

        Http::fake();
        Post::create(['tekst' => 'x', 'status' => 'gepland', 'automatisch' => true, 'gepland_op' => now()->subMinute()]);
        $this->assertSame(0, \App\Support\LinkedInPlaatsen::verwerk());
        Http::assertNothingSent();
    }

    public function test_claude_kan_plaatsen_en_inplannen_via_de_api(): void
    {
        $sleutel = str_repeat('s', 40);
        $post = Post::create(['tekst' => 'Via Claude', 'status' => 'concept']);

        $this->withToken($sleutel)->postJson("/api/posts/{$post->id}/linkedin")->assertStatus(409);

        $this->koppeling();
        $this->nepLinkedIn();
        $this->withToken($sleutel)->getJson('/api/linkedin/status')->assertOk()->assertJson(['gekoppeld' => true, 'kan_plaatsen' => true, 'naam' => 'Sam Voorbeeld']);

        $moment = now('Europe/Amsterdam')->addDay()->format('Y-m-d H:i');
        $this->withToken($sleutel)->postJson("/api/posts/{$post->id}/linkedin", ['moment' => $moment])
            ->assertOk()->assertJson(['status' => 'gepland']);
        $this->assertTrue($post->fresh()->automatisch);

        $this->withToken($sleutel)->postJson("/api/posts/{$post->id}/linkedin")
            ->assertOk()->assertJson(['status' => 'gepost', 'url' => 'https://www.linkedin.com/feed/update/urn:li:share:123/']);
        $this->withToken($sleutel)->postJson("/api/posts/{$post->id}/linkedin")->assertStatus(409);
    }

    public function test_zonder_koppeling_blijft_het_oude_handmatige_inplannen(): void
    {
        $post = Post::create(['tekst' => 'Zelf', 'status' => 'goedgekeurd']);
        $this->actingAs(User::factory()->create())
            ->post("/posts/{$post->id}/plan", ['gepland_op' => now('Europe/Amsterdam')->addHour()->format('Y-m-d H:i'), 'automatisch' => '1']);
        $this->assertFalse($post->fresh()->automatisch);
        $this->get("/posts/{$post->id}")->assertOk()->assertDontSee('Nu op LinkedIn zetten');
    }
}
