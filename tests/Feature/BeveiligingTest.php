<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class BeveiligingTest extends TestCase
{
    use RefreshDatabase;

    public function test_beveiligingskoppen_op_elk_antwoord(): void
    {
        $this->get('/inloggen')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin');
    }

    public function test_nep_ip_in_x_forwarded_for_omzeilt_de_inloglimiet_niet(): void
    {
        User::factory()->create(['email' => 'jij@example.com', 'password' => Hash::make('een-lang-wachtwoord')]);

        for ($i = 0; $i < 5; $i++) {
            $this->withHeader('X-Forwarded-For', "10.0.0.{$i}")
                ->post('/inloggen', ['email' => 'jij@example.com', 'password' => 'fout'])->assertRedirect();
        }
        $this->withHeader('X-Forwarded-For', '10.0.0.99')
            ->post('/inloggen', ['email' => 'jij@example.com', 'password' => 'fout'])->assertStatus(429);
    }

    public function test_limiet_per_account_op_het_wachtwoord(): void
    {
        User::factory()->create(['email' => 'jij@example.com', 'password' => Hash::make('een-lang-wachtwoord')]);

        // Elke minuut een nieuw venster voor het IP, maar het account telt door
        for ($i = 0; $i < 20; $i++) {
            $this->post('/inloggen', ['email' => 'JIJ@example.com', 'password' => 'fout'])->assertRedirect();
            $this->travel(61)->seconds();
        }
        $this->post('/inloggen', ['email' => 'jij@example.com', 'password' => 'fout'])->assertStatus(429);
    }

    public function test_code_uit_de_app_telt_voor_de_controle(): void
    {
        $gebruiker = User::factory()->create(['email' => 'jij@example.com', 'password' => Hash::make('een-lang-wachtwoord')]);
        $gebruiker->forceFill(['totp_geheim' => Totp::nieuwGeheim(), 'totp_laatste_stap' => 0])->save();
        $this->post('/inloggen', ['email' => 'jij@example.com', 'password' => 'een-lang-wachtwoord'])->assertRedirect('/inloggen/code');

        // Al tien pogingen geteld: ook een goede code helpt dan niet meer
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::increment('code|'.$gebruiker->id, 3600);
        }
        $goed = Totp::code($gebruiker->totp_geheim, intdiv(time(), 30));
        $this->post('/inloggen/code', ['code' => $goed])->assertSessionHasErrors('code');
        $this->assertGuest();
    }
}
