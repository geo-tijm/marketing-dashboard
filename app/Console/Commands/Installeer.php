<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Alles wat je na het downloaden eenmalig moet doen, in één keer: .env, sleutels, database en
 * tabellen. Veilig om opnieuw te draaien: wat al is ingevuld, blijft staan.
 */
class Installeer extends Command
{
    protected $signature = 'dashboard:installeer
        {--url= : Het adres van het dashboard, bijvoorbeeld https://marketing.jouwbedrijf.nl}
        {--lokaal : Voor op je eigen pc: APP_ENV=local en APP_DEBUG=true}
        {--productie : Voor een server (dit is ook de standaard)}';

    protected $description = 'Installeer het dashboard: .env, sleutels, database en tabellen';

    public function handle(): int
    {
        $env = $this->laravel->environmentFilePath();
        if (! is_file($env)) {
            copy(base_path('.env.example'), $env);
            $this->info('.env gemaakt.');
        }

        $nieuw = [];
        if ($this->leeg($env, 'APP_KEY')) {
            $nieuw['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
        }
        if ($this->leeg($env, 'MARKETING_API_TOKEN')) {
            $nieuw['MARKETING_API_TOKEN'] = Str::random(64);
        }
        $cronSleutel = null;
        if ($this->leeg($env, 'CRON_SLEUTEL_HASH')) {
            $cronSleutel = Str::random(32);
            $nieuw['CRON_SLEUTEL_HASH'] = hash('sha256', $cronSleutel);
        }
        if ($url = $this->option('url')) {
            if (! filter_var($url, FILTER_VALIDATE_URL)) {
                $this->error('Dat is geen geldig adres: '.$url);

                return self::FAILURE;
            }
            $nieuw['APP_URL'] = rtrim($url, '/');
        }
        // .env.example staat al veilig (geen foutdetails op het scherm). Alleen met een vlag veranderen.
        if ($this->option('lokaal')) {
            $nieuw += ['APP_ENV' => 'local', 'APP_DEBUG' => 'true'];
        } elseif ($this->option('productie')) {
            $nieuw += ['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'LOG_LEVEL' => 'warning'];
        }
        if (str_starts_with((string) ($nieuw['APP_URL'] ?? ''), 'https://')) {
            $nieuw['SESSION_SECURE_COOKIE'] = 'true';
        }
        foreach ($nieuw as $sleutel => $waarde) {
            $this->zet($env, $sleutel, $waarde);
        }

        $db = database_path('database.sqlite');
        if (! is_file($db)) {
            touch($db);
            $this->info('Database gemaakt.');
        }

        $this->call('config:clear');
        $this->call('migrate', ['--force' => true]);

        $adres = rtrim((string) ($nieuw['APP_URL'] ?? $this->waarde($env, 'APP_URL') ?: 'http://localhost:8000'), '/');
        $this->newLine();
        $this->info('Klaar.');
        $this->line('1. Open '.$adres.'/instellen en maak je account aan.');
        $this->line('   Als code vul je MARKETING_API_TOKEN uit .env in. Die sleutel gebruik je ook om Claude te koppelen.');
        if ($cronSleutel) {
            $this->line('2. Laat de server elke 10 minuten deze link openen (bewaar hem, hij wordt niet opnieuw getoond):');
            $this->line('   '.$adres.'/cron/'.$cronSleutel);
        } else {
            $this->line('2. De geplande taak was al ingesteld. Kwijt? Haal CRON_SLEUTEL_HASH uit .env en draai dit opnieuw.');
        }
        $this->line('3. Koppel LinkedIn, Instagram en Facebook, en Claude: zie docs/ of Instellingen in het dashboard.');
        if (! $this->option('lokaal')) {
            $this->line('4. Draai daarna php artisan config:cache en php artisan route:cache.');
        }

        return self::SUCCESS;
    }

    private function waarde(string $env, string $sleutel): ?string
    {
        if (! preg_match('/^'.preg_quote($sleutel, '/').'=(.*)$/m', (string) file_get_contents($env), $m)) {
            return null;
        }

        return trim($m[1], " \t\"'\r");
    }

    private function leeg(string $env, string $sleutel): bool
    {
        return in_array($this->waarde($env, $sleutel), [null, '', 'null'], true);
    }

    private function zet(string $env, string $sleutel, string $waarde): void
    {
        $inhoud = (string) file_get_contents($env);
        $regel = $sleutel.'='.$waarde;
        $patroon = '/^'.preg_quote($sleutel, '/').'=.*$/m';
        $inhoud = preg_match($patroon, $inhoud)
            ? preg_replace_callback($patroon, fn () => $regel, $inhoud, 1)
            : rtrim($inhoud, "\n")."\n".$regel."\n";
        file_put_contents($env, $inhoud);
    }
}
