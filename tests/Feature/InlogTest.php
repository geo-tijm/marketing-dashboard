<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InlogTest extends TestCase
{
    use RefreshDatabase;

    private const WACHTWOORD = 'een-lang-testwachtwoord';

    protected function setUp(): void
    {
        parent::setUp();
        // De grens van vijf per minuut per adres staat de test in de weg; de grens op codes wordt wel getest.
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function gebruiker(bool $metApp = true): User
    {
        $gebruiker = User::factory()->create(['email' => 'jij@example.com', 'password' => Hash::make(self::WACHTWOORD)]);
        if ($metApp) {
            $gebruiker->forceFill(['totp_geheim' => Totp::nieuwGeheim()])->save();
        }

        return $gebruiker;
    }

    private function stap(): int
    {
        return intdiv(time(), 30);
    }

    private function fouteCode(User $gebruiker): string
    {
        $goed = [Totp::code($gebruiker->totp_geheim, $this->stap() - 1), Totp::code($gebruiker->totp_geheim, $this->stap()), Totp::code($gebruiker->totp_geheim, $this->stap() + 1)];
        foreach (['000000', '111111', '222222', '333333'] as $code) {
            if (! in_array($code, $goed, true)) {
                return $code;
            }
        }

        return '444444';
    }

    public function test_alleen_het_wachtwoord_logt_niet_in(): void
    {
        $gebruiker = $this->gebruiker();

        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => 'verkeerd'])->assertSessionHasErrors('email');
        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => self::WACHTWOORD])->assertRedirect('/inloggen/code');
        $this->assertGuest();
        $this->get('/')->assertRedirect('/inloggen');
        $this->get('/account')->assertRedirect('/inloggen');
    }

    public function test_inloggen_met_wachtwoord_en_code(): void
    {
        $gebruiker = $this->gebruiker();

        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => self::WACHTWOORD]);
        $this->get('/inloggen/code')->assertOk()->assertSee('Code uit je app');

        $this->post('/inloggen/code', ['code' => $this->fouteCode($gebruiker)])->assertSessionHasErrors('code');
        $this->assertGuest();

        $code = Totp::code($gebruiker->totp_geheim, $this->stap());
        $this->post('/inloggen/code', ['code' => $code])->assertRedirect('/');
        $this->assertAuthenticatedAs($gebruiker);
        $this->assertSame($this->stap(), (int) $gebruiker->fresh()->totp_laatste_stap);

        // Dezelfde code werkt geen tweede keer
        $this->post('/uitloggen');
        $this->assertGuest();
        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => self::WACHTWOORD]);
        $this->post('/inloggen/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/inloggen/code', ['code' => Totp::code($gebruiker->totp_geheim, $this->stap() + 1)])->assertRedirect('/');
        $this->assertAuthenticatedAs($gebruiker);
    }

    public function test_zonder_wachtwoord_of_te_laat_geen_code(): void
    {
        $gebruiker = $this->gebruiker();

        $this->get('/inloggen/code')->assertRedirect('/inloggen');
        $this->post('/inloggen/code', ['code' => Totp::code($gebruiker->totp_geheim, $this->stap())])->assertRedirect('/inloggen');
        $this->get('/inloggen/app')->assertRedirect('/inloggen');
        $this->assertGuest();

        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => self::WACHTWOORD]);
        $this->travel(6)->minutes();
        $this->post('/inloggen/code', ['code' => Totp::code($gebruiker->totp_geheim, $this->stap())])->assertRedirect('/inloggen');
        $this->assertGuest();
    }

    public function test_na_tien_foute_codes_dicht(): void
    {
        $gebruiker = $this->gebruiker();
        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => self::WACHTWOORD]);

        for ($i = 0; $i < 10; $i++) {
            $this->post('/inloggen/code', ['code' => $this->fouteCode($gebruiker)]);
        }
        $antwoord = $this->post('/inloggen/code', ['code' => Totp::code($gebruiker->totp_geheim, $this->stap())]);
        $antwoord->assertSessionHasErrors('code');
        $this->assertStringContainsString('Te veel', session('errors')->first('code'));
        $this->assertGuest();
    }

    public function test_de_eerste_keer_koppel_je_de_app(): void
    {
        $gebruiker = $this->gebruiker(false);

        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => self::WACHTWOORD])->assertRedirect('/inloggen/app');
        $this->get('/inloggen/code')->assertRedirect('/inloggen/app');
        $pagina = $this->get('/inloggen/app')->assertOk()->assertSee('App koppelen');
        $geheim = session('nieuw_geheim');
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $geheim);
        $pagina->assertSee(Totp::leesbaar($geheim));
        $this->get('/inloggen/app')->assertSee(Totp::leesbaar($geheim));   // dezelfde sleutel bij opnieuw laden

        $this->post('/inloggen/app', ['code' => '12'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertNull($gebruiker->fresh()->totp_geheim);

        $this->post('/inloggen/app', ['code' => Totp::code($geheim, $this->stap())])->assertRedirect('/');
        $this->assertAuthenticatedAs($gebruiker);
        $this->assertSame($geheim, $gebruiker->fresh()->totp_geheim);
        // In de database staat de sleutel versleuteld
        $this->assertStringNotContainsString($geheim, (string) DB::table('users')->value('totp_geheim'));
        $this->assertNull(session('nieuw_geheim'));
    }

    public function test_onthoud_mij_alleen_als_je_het_aanvinkt(): void
    {
        $gebruiker = $this->gebruiker();
        $koekje = Auth::guard()->getRecallerName();

        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => self::WACHTWOORD]);
        $this->post('/inloggen/code', ['code' => Totp::code($gebruiker->totp_geheim, $this->stap())])->assertCookieMissing($koekje);
        $this->post('/uitloggen');

        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => self::WACHTWOORD, 'onthoud' => '1']);
        $this->post('/inloggen/code', ['code' => Totp::code($gebruiker->totp_geheim, $this->stap() + 1)])->assertCookie($koekje);
    }

    public function test_wachtwoord_wijzigen(): void
    {
        $gebruiker = $this->gebruiker();
        $nieuw = 'een-heel-ander-wachtwoord';
        $oudeHash = $gebruiker->password;
        $oudOnthoud = $gebruiker->remember_token;
        $velden = fn (array $anders = []) => $anders + ['huidig' => self::WACHTWOORD, 'password' => $nieuw, 'password_confirmation' => $nieuw, 'code' => Totp::code($gebruiker->totp_geheim, $this->stap())];

        $this->post('/account/wachtwoord', $velden())->assertRedirect('/inloggen');   // niet zonder inlog
        $this->actingAs($gebruiker)->get('/account')->assertOk()->assertSee('Wachtwoord wijzigen')->assertSee('Account');

        // Fouten in de vorm kosten geen code
        $this->actingAs($gebruiker)->post('/account/wachtwoord', $velden(['password' => 'tekort', 'password_confirmation' => 'tekort']))->assertSessionHasErrors('password');
        $this->actingAs($gebruiker)->post('/account/wachtwoord', $velden(['password_confirmation' => $nieuw.'x']))->assertSessionHasErrors('password');
        $this->actingAs($gebruiker)->post('/account/wachtwoord', $velden(['password' => self::WACHTWOORD, 'password_confirmation' => self::WACHTWOORD]))->assertSessionHasErrors('password');
        $this->assertSame(0, (int) $gebruiker->fresh()->totp_laatste_stap);

        // Een verkeerd huidig wachtwoord verbruikt de code niet; een verkeerde code wijzigt niets
        $this->actingAs($gebruiker)->post('/account/wachtwoord', $velden(['huidig' => 'niet-mijn-wachtwoord']))->assertSessionHasErrors('huidig');
        $this->assertSame(0, (int) $gebruiker->fresh()->totp_laatste_stap);
        $this->actingAs($gebruiker)->post('/account/wachtwoord', $velden(['code' => $this->fouteCode($gebruiker)]))->assertSessionHasErrors('huidig');
        $this->assertSame($oudeHash, $gebruiker->fresh()->password);

        $this->actingAs($gebruiker)->post('/account/wachtwoord', $velden())->assertRedirect('/account')->assertSessionHas('melding');
        $vers = $gebruiker->fresh();
        $this->assertTrue(Hash::check($nieuw, $vers->password));
        $this->assertFalse(Hash::check(self::WACHTWOORD, $vers->password));
        $this->assertNotSame($oudOnthoud, $vers->remember_token);
        $this->assertFalse(Auth::validate(['email' => $gebruiker->email, 'password' => self::WACHTWOORD]));
        $this->assertTrue(Auth::validate(['email' => $gebruiker->email, 'password' => $nieuw]));
    }

    public function test_na_een_nieuw_wachtwoord_valt_een_andere_sessie_af(): void
    {
        $gebruiker = $this->gebruiker();
        $this->post('/inloggen', ['email' => $gebruiker->email, 'password' => self::WACHTWOORD]);
        $this->post('/inloggen/code', ['code' => Totp::code($gebruiker->totp_geheim, $this->stap())]);
        $this->get('/account')->assertOk();

        // Het wachtwoord wordt op een ander apparaat gewijzigd
        User::whereKey($gebruiker->id)->update(['password' => Hash::make('gewijzigd-op-een-ander-apparaat')]);
        $this->app['auth']->forgetGuards();

        $this->get('/account')->assertRedirect('/inloggen');
        $this->assertGuest();
    }
}
