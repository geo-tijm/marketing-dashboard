<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Het dashboard heeft één gebruiker: jij. Maakt het account aan of zet een nieuw wachtwoord.
Artisan::command('gebruiker:maak {email} {naam?}', function (string $email, ?string $naam = null) {
    $wachtwoord = $this->secret('Wachtwoord (minstens 12 tekens)');
    if (strlen((string) $wachtwoord) < 12) {
        $this->error('Te kort.');

        return 1;
    }
    User::updateOrCreate(['email' => $email], ['name' => $naam ?: Str::before($email, '@'), 'password' => Hash::make($wachtwoord)]);
    $this->info('Klaar.');
})->purpose('Maak het inlogaccount aan of zet een nieuw wachtwoord');

// Telefoon kwijt of een nieuwe telefoon: haalt de koppeling met de authenticator-app weg.
// Bij de volgende keer inloggen met het wachtwoord koppel je een nieuwe app.
Artisan::command('gebruiker:app-opnieuw {email}', function (string $email) {
    $gebruiker = User::where('email', $email)->first();
    if (! $gebruiker) {
        $this->error('Geen account met dat adres.');

        return 1;
    }
    $gebruiker->forceFill(['totp_geheim' => null, 'totp_laatste_stap' => 0, 'remember_token' => Str::random(60)])->save();
    $this->info('De oude app werkt niet meer. Log in met je wachtwoord en koppel een nieuwe.');
})->purpose('Haal de koppeling met de authenticator-app weg, voor een nieuwe telefoon');

Artisan::command('api:sleutel', function () {
    $this->line('MARKETING_API_TOKEN='.Str::random(64));
    $this->comment('Zet deze regel in .env op de server, en dezelfde sleutel in de instellingen van Claude op je pc.');
})->purpose('Maak een nieuwe sleutel voor Claude');

Artisan::command('cron:sleutel', function () {
    $sleutel = Str::random(32);
    $this->line('CRON_SLEUTEL_HASH='.hash('sha256', $sleutel));
    $this->comment('Zet die regel in .env. Laat de server elke 10 minuten deze link openen:');
    $this->line(rtrim((string) config('app.url'), '/').'/cron/'.$sleutel);
})->purpose('Maak de sleutel voor de geplande taak die geplande posts plaatst');
