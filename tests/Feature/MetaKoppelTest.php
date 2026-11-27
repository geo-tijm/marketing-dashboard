<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Instellingen;
use App\Support\Meta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaKoppelTest extends TestCase
{
    use RefreshDatabase;

    private const SLEUTEL = 'EAAG-systeemgebruiker-sleutel-1234567890';

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketing.meta.token' => null, 'marketing.meta.page_id' => null]);
        Instellingen::zet(['ingesteld' => now()->toIso8601String()]);
        $this->actingAs(User::factory()->create());
    }

    private function nepMeta(array $paginas): void
    {
        Http::fake(function (Request $r) use ($paginas) {
            $url = $r->url();
            if (! str_contains($url, 'access_token='.self::SLEUTEL)) {
                return Http::response(['error' => ['message' => 'Invalid OAuth access token']], 400);
            }

            return match (true) {
                str_contains($url, '/me/accounts') => Http::response(['data' => $paginas]),
                str_contains($url, '/me/permissions') => Http::response(['data' => collect(['pages_show_list', 'pages_read_engagement', 'pages_manage_posts', 'instagram_basic', 'instagram_content_publish'])
                    ->map(fn ($p) => ['permission' => $p, 'status' => 'granted'])->all()]),
                str_contains($url, '/me?') => Http::response(['id' => '1', 'name' => 'Dashboard']),
                (bool) preg_match('#/(\d+)\?#', $url, $m) => Http::response(
                    collect($paginas)->firstWhere('id', $m[1]) + ['access_token' => 'pagina-sleutel']
                ),
                default => Http::response(['error' => ['message' => 'onbekend']], 404),
            };
        });
    }

    public function test_een_pagina_wordt_meteen_gekoppeld(): void
    {
        $this->nepMeta([['id' => '12345', 'name' => 'Bakkerij Voorbeeld', 'instagram_business_account' => ['id' => '9', 'username' => 'bakkerij']]]);

        $this->post('/meta-koppeling', ['token' => self::SLEUTEL])
            ->assertRedirect('/instellingen#meta')
            ->assertSessionHas('meta_controle', fn ($c) => $c['ok'] === true);

        $this->assertTrue(Meta::ingesteld());
        $this->assertSame('12345', Meta::paginaId());
        $this->assertSame(self::SLEUTEL, Meta::token());
        $this->assertStringNotContainsString(self::SLEUTEL, (string) DB::table('koppelingen')->value('token'));
        $this->get('/instellingen')->assertSee('Bakkerij Voorbeeld')->assertSee('@bakkerij');
        $this->get('/meta')->assertDontSee('nog niet gekoppeld');
    }

    public function test_bij_meerdere_paginas_kies_je_er_een(): void
    {
        $this->nepMeta([
            ['id' => '11111', 'name' => 'Eerste pagina'],
            ['id' => '22222', 'name' => 'Tweede pagina', 'instagram_business_account' => ['id' => '9', 'username' => 'tweede']],
        ]);

        $this->post('/meta-koppeling', ['token' => self::SLEUTEL])->assertSessionHas('meta_keuze');
        $this->assertFalse(Meta::ingesteld());
        $this->assertStringNotContainsString(self::SLEUTEL, (string) session('meta_nieuw'));

        $this->post('/meta-koppeling/pagina', ['pagina' => '22222'])->assertRedirect('/instellingen#meta');
        $this->assertSame('22222', Meta::paginaId());
        $this->assertSame('tweede', Meta::koppeling()->extra['instagram']);
        $this->assertNull(session('meta_nieuw'));
    }

    public function test_verkeerde_sleutel_geeft_een_nette_fout(): void
    {
        $this->nepMeta([]);
        $this->post('/meta-koppeling', ['token' => 'verkeerde-sleutel-1234567890'])
            ->assertSessionHasErrors(['meta' => 'Meta zegt: Invalid OAuth access token']);
        $this->assertFalse(Meta::ingesteld());
    }

    public function test_pagina_id_met_de_hand_en_ontkoppelen(): void
    {
        $this->nepMeta([['id' => '33333', 'name' => 'Verborgen pagina']]);
        $this->post('/meta-koppeling', ['token' => self::SLEUTEL, 'pagina' => '33333'])->assertRedirect();
        $this->assertSame('33333', Meta::paginaId());
        $this->get('/instellingen')->assertSee('geen Instagram-account');

        $this->post('/meta-koppeling/ontkoppelen')->assertRedirect('/instellingen#meta');
        $this->assertFalse(Meta::ingesteld());
    }

    public function test_koppeling_gaat_voor_env_en_env_werkt_nog(): void
    {
        config(['marketing.meta.token' => 'uit-env', 'marketing.meta.page_id' => '999']);
        $this->assertSame('uit-env', Meta::token());
        $this->assertSame('999', Meta::paginaId());

        $this->nepMeta([['id' => '12345', 'name' => 'Pagina']]);
        $this->post('/meta-koppeling', ['token' => self::SLEUTEL]);
        $this->assertSame(self::SLEUTEL, Meta::token());
        $this->assertSame('12345', Meta::paginaId());
    }
}
