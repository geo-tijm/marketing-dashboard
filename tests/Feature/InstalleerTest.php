<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstalleerTest extends TestCase
{
    use RefreshDatabase;

    private string $map;

    protected function setUp(): void
    {
        parent::setUp();
        // Een eigen .env in een tijdelijke map, zodat de echte niet wordt aangeraakt
        $this->map = sys_get_temp_dir().'/installeer-'.uniqid();
        mkdir($this->map);
        $this->app->useEnvironmentPath($this->map);
    }

    protected function tearDown(): void
    {
        @unlink($this->map.'/.env');
        @rmdir($this->map);
        parent::tearDown();
    }

    public function test_maakt_env_met_sleutels_en_laat_bestaande_waarden_staan(): void
    {
        $this->artisan('dashboard:installeer', ['--url' => 'https://marketing.example.com/', '--productie' => true])
            ->expectsOutputToContain('https://marketing.example.com/instellen')
            ->expectsOutputToContain('https://marketing.example.com/cron/')
            ->assertSuccessful();

        $env = file_get_contents($this->map.'/.env');
        $this->assertMatchesRegularExpression('/^APP_KEY=base64:.{44}$/m', $env);
        $this->assertMatchesRegularExpression('/^MARKETING_API_TOKEN=[A-Za-z0-9]{64}$/m', $env);
        $this->assertMatchesRegularExpression('/^CRON_SLEUTEL_HASH=[0-9a-f]{64}$/m', $env);
        $this->assertStringContainsString("APP_URL=https://marketing.example.com\n", $env);
        $this->assertStringContainsString("APP_DEBUG=false\n", $env);
        $this->assertStringContainsString("APP_ENV=production\n", $env);

        // Nog een keer: sleutels blijven gelijk
        preg_match('/^MARKETING_API_TOKEN=(.*)$/m', $env, $voor);
        $this->artisan('dashboard:installeer')->expectsOutputToContain('was al ingesteld')->assertSuccessful();
        preg_match('/^MARKETING_API_TOKEN=(.*)$/m', file_get_contents($this->map.'/.env'), $na);
        $this->assertSame($voor[1], $na[1]);
    }

    public function test_weigert_een_ongeldig_adres(): void
    {
        $this->artisan('dashboard:installeer', ['--url' => 'geen adres'])->assertFailed();
    }
}
