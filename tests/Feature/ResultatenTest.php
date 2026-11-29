<?php

namespace Tests\Feature;

use App\Models\MetaPost;
use App\Models\Post;
use App\Models\Resultaat;
use App\Models\User;
use App\Support\Resultaten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResultatenTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'ssssssssssssssssssssssssssssssssssssssss';

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketing.api_token' => self::API, 'marketing.meta.token' => 'meta', 'marketing.meta.page_id' => '111']);
    }

    private function geplaatst(): MetaPost
    {
        return MetaPost::create([
            'onderwerp' => 'Taart', 'tekst' => 'Vers.', 'soort' => 'afbeelding', 'instagram' => true, 'facebook' => true,
            'gepland_op' => now()->subDay(), 'status' => 'geplaatst', 'geplaatst_op' => now()->subDay(),
            'ig_id' => '900', 'ig_url' => 'https://www.instagram.com/p/x/', 'fb_id' => '111_222', 'fb_url' => 'https://www.facebook.com/111_222',
        ]);
    }

    public function test_haalt_cijfers_van_instagram_en_facebook(): void
    {
        $post = $this->geplaatst();
        Http::fake(function (Request $r) {
            $url = $r->url();

            return match (true) {
                str_contains($url, '/900/insights') => Http::response(['data' => collect(['views' => 1200, 'reach' => 800, 'likes' => 40, 'comments' => 5, 'shares' => 3, 'saved' => 7])
                    ->map(fn ($v, $k) => ['name' => $k, 'values' => [['value' => $v]]])->values()->all()]),
                str_contains($url, '/111?') => Http::response(['access_token' => 'pagina']),
                str_contains($url, '/111_222?') => Http::response(['shares' => ['count' => 2], 'reactions' => ['summary' => ['total_count' => 12]], 'comments' => ['summary' => ['total_count' => 1]]]),
                default => Http::response(['error' => ['message' => 'onbekend']], 400),
            };
        });

        $this->assertSame(2, Resultaten::verwerk());

        $ig = Resultaat::where('kanaal', 'instagram')->first();
        $this->assertSame([1200, 800, 40, 5, 3, 7], [$ig->weergaven, $ig->bereik, $ig->likes, $ig->opmerkingen, $ig->gedeeld, $ig->bewaard]);
        $this->assertSame(55, $ig->interacties());
        $fb = Resultaat::where('kanaal', 'facebook')->first();
        $this->assertSame([12, 1, 2], [$fb->likes, $fb->opmerkingen, $fb->gedeeld]);

        // Tweede ronde werkt bij in plaats van een nieuwe rij te maken
        Resultaten::verwerk();
        $this->assertSame(2, Resultaat::count());
        $this->assertSame($post->id, $ig->meta_post_id);
    }

    public function test_zonder_insights_recht_alleen_likes_en_opmerkingen(): void
    {
        $this->geplaatst()->update(['fb_id' => null, 'fb_url' => null]);
        Http::fake(fn (Request $r) => str_contains($r->url(), '/insights')
            ? Http::response(['error' => ['message' => '(#10) Application does not have permission for this action']], 403)
            : Http::response(['like_count' => 9, 'comments_count' => 2]));

        Resultaten::verwerk();
        $ig = Resultaat::where('kanaal', 'instagram')->first();
        $this->assertSame([null, 9, 2], [$ig->weergaven, $ig->likes, $ig->opmerkingen]);
    }

    public function test_facebook_video_valt_terug_op_likes_en_opmerkingen(): void
    {
        $this->geplaatst()->update(['ig_id' => null, 'ig_url' => null, 'fb_id' => '333']);
        Http::fake(function (Request $r) {
            $url = $r->url();

            return match (true) {
                str_contains($url, '/111?') => Http::response(['access_token' => 'pagina']),
                str_contains($url, '/333?') && str_contains($url, 'shares') => Http::response(['error' => ['message' => 'Tried accessing nonexisting field (shares)']], 400),
                str_contains($url, '/333?') => Http::response(['likes' => ['summary' => ['total_count' => 4]], 'comments' => ['summary' => ['total_count' => 1]]]),
                default => Http::response(['error' => ['message' => 'onbekend']], 400),
            };
        });

        Resultaten::verwerk();
        $fb = Resultaat::where('kanaal', 'facebook')->first();
        $this->assertSame([4, 1, null], [$fb->likes, $fb->opmerkingen, $fb->gedeeld]);
    }

    public function test_cron_haalt_hoogstens_eens_per_zes_uur(): void
    {
        $this->geplaatst();
        Http::fake(['*' => Http::response(['like_count' => 1, 'comments_count' => 0])]);
        Cache::flush();

        $this->assertGreaterThan(0, Resultaten::misschien());
        $this->assertSame(0, Resultaten::misschien());
        $this->travel(7)->hours();
        $this->assertGreaterThan(0, Resultaten::misschien());
    }

    public function test_linkedin_cijfers_met_de_hand_en_via_api(): void
    {
        $post = Post::create(['tekst' => 'Gepost', 'haak' => 'Mijn post', 'status' => 'gepost', 'gepost_op' => now()->subDays(2)]);
        $concept = Post::create(['tekst' => 'Nog niet', 'status' => 'concept']);
        $this->actingAs(User::factory()->create());

        $this->get("/posts/{$post->id}")->assertOk()->assertSee('Cijfers van LinkedIn');
        $this->get('/resultaten')->assertOk()->assertSee('Bij 1 LinkedIn-post staan nog geen cijfers');

        $this->post("/posts/{$post->id}/resultaat", ['weergaven' => 1500, 'likes' => 30, 'opmerkingen' => 4, 'gedeeld' => 1])->assertRedirect();
        $r = Resultaat::where('kanaal', 'linkedin')->first();
        $this->assertSame([1500, 35, 'handmatig'], [$r->weergaven, $r->interacties(), $r->bron]);

        $this->get('/resultaten')->assertOk()->assertSee('Mijn post')->assertSee('1.500')->assertDontSee('staan nog geen cijfers');

        $this->withToken(self::API)->postJson("/api/posts/{$post->id}/resultaat", ['weergaven' => 2000])->assertOk();
        $this->assertSame(2000, $r->fresh()->weergaven);
        $this->withToken(self::API)->postJson("/api/posts/{$concept->id}/resultaat", ['weergaven' => 1])->assertStatus(409);
        $this->withToken(self::API)->postJson("/api/posts/{$post->id}/resultaat", ['weergaven' => -5])->assertStatus(422);

        $lijst = $this->withToken(self::API)->getJson('/api/resultaten')->assertOk()->json('resultaten');
        $this->assertSame('linkedin', $lijst[0]['kanaal']);
        $this->assertSame(2000, $lijst[0]['cijfers']['weergaven']);
    }

    public function test_periode_filtert(): void
    {
        Post::create(['tekst' => 'Oud', 'haak' => 'Heel oude post', 'status' => 'gepost', 'gepost_op' => now()->subDays(120)]);
        $this->actingAs(User::factory()->create());
        $this->get('/resultaten?periode=30')->assertDontSee('Heel oude post');
        $this->get('/resultaten?periode=alles')->assertSee('Heel oude post');
    }
}
