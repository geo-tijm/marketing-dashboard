<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Instellingen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstellingenTest extends TestCase
{
    use RefreshDatabase;

    private function geldig(array $extra = []): array
    {
        return array_merge([
            'naam' => 'Sam Voorbeeld',
            'merknaam' => 'Bakkerij Voorbeeld',
            'kleur' => '#AA3300',
            'over' => 'Ik bak brood.',
            'doelgroep' => 'Mensen uit de buurt.',
            'schrijfregels' => 'Korte zinnen.',
            'voorbeeld' => '',
        ], $extra);
    }

    public function test_eerste_keer_gaat_het_overzicht_naar_de_instellingen(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/instellingen');
        $this->get('/instellingen')->assertOk()->assertSee('Welkom');
    }

    public function test_bewaren_zet_naam_huisstijl_en_schrijfregels(): void
    {
        Storage::fake('local');
        $gebruiker = User::factory()->create();

        $this->actingAs($gebruiker)
            ->post('/instellingen', $this->geldig(['logo' => UploadedFile::fake()->image('logo.png', 200, 60)]))
            ->assertRedirect('/');

        $this->assertSame('Sam Voorbeeld', $gebruiker->fresh()->name);
        $this->assertTrue(Instellingen::ingesteld());
        $this->assertSame('#aa3300', Instellingen::get('kleur'));
        Storage::disk('local')->assertExists(Instellingen::get('logo'));

        $this->get('/')->assertOk()->assertSee('Bakkerij Voorbeeld')->assertSee('--blauw: #aa3300', false);
        $this->get('/logo')->assertOk();

        // Tweede keer bewaren blijft op de instellingen; logo weghalen
        $this->post('/instellingen', $this->geldig(['logo_weg' => '1']))->assertRedirect('/instellingen');
        $this->assertNull(Instellingen::get('logo'));
        $this->get('/logo')->assertNotFound();
    }

    public function test_geen_svg_als_logo_en_alleen_geldige_kleuren(): void
    {
        $this->actingAs(User::factory()->create());
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post('/instellingen', $this->geldig(['logo' => $svg]))->assertSessionHasErrors('logo');
        $this->post('/instellingen', $this->geldig(['kleur' => 'red;}body{']))->assertSessionHasErrors('kleur');
        $this->assertFalse(Instellingen::ingesteld());
    }

    public function test_te_lichte_kleur_wordt_leesbaar_gemaakt(): void
    {
        $this->assertSame('#1d63d8', Instellingen::leesbareKleur('#1d63d8'));
        foreach (['#ffff00', '#ffffff', '#7fd4ff'] as $licht) {
            $donker = Instellingen::leesbareKleur($licht);
            $this->assertNotSame($licht, $donker);
            [$r, $g, $b] = array_map(fn ($d) => hexdec($d) / 255, str_split(substr($donker, 1), 2));
            $lin = fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            $l = 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
            $this->assertGreaterThanOrEqual(4.5, 1.05 / ($l + 0.05), "contrast van {$donker}");
        }
    }

    public function test_inlogscherm_toont_de_merknaam(): void
    {
        Instellingen::zet(['merknaam' => 'Bakkerij Voorbeeld']);
        $this->get('/inloggen')->assertOk()->assertSee('Bakkerij Voorbeeld');
    }

    public function test_account_aanmaken_vraagt_je_naam(): void
    {
        config(['marketing.api_token' => str_repeat('s', 40)]);
        $this->post('/instellen', [
            'code' => str_repeat('s', 40),
            'naam' => 'Sam Voorbeeld',
            'email' => 'sam@example.com',
            'password' => 'een-lang-wachtwoord',
            'password_confirmation' => 'een-lang-wachtwoord',
        ])->assertRedirect();
        $this->assertSame('Sam Voorbeeld', User::first()->name);
    }

    public function test_claude_kan_de_schrijfregels_lezen(): void
    {
        config(['marketing.api_token' => str_repeat('s', 40)]);
        User::factory()->create(['name' => 'Sam Voorbeeld']);
        Instellingen::zet(['schrijfregels' => 'Korte zinnen.', 'over' => 'Ik bak brood.']);

        $this->getJson('/api/instellingen')->assertUnauthorized();
        $this->withToken(str_repeat('s', 40))->getJson('/api/instellingen')
            ->assertOk()
            ->assertJson(['naam' => 'Sam Voorbeeld', 'schrijfregels' => 'Korte zinnen.', 'over' => 'Ik bak brood.', 'ingesteld' => false]);
    }
}
