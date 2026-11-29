<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AccountController extends Controller
{
    public function toon()
    {
        return view('account');
    }

    /**
     * Een nieuw wachtwoord kiezen. Vraagt het huidige wachtwoord en een nieuwe
     * code uit de app, ook al ben je ingelogd: wie even achter je open scherm
     * zit, kan je er zo niet uitzetten. Het nieuwe wachtwoord wordt eerst op
     * vorm bekeken, zodat een tikfout in de herhaling geen code kost.
     *
     * Andere sessies vallen daarna vanzelf af (middleware auth.session ziet
     * dat het wachtwoord anders is), en "onthoud mij" op andere apparaten ook.
     */
    public function wachtwoord(Request $request)
    {
        $gebruiker = $request->user();
        $teller = 'wijzigen|'.$gebruiker->id;
        if (RateLimiter::tooManyAttempts($teller, InlogController::MAX_CODES)) {
            return back()->withErrors(['huidig' => 'Te veel mislukte pogingen. Probeer het over een uur opnieuw.']);
        }

        $gegevens = $request->validate([
            'huidig' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'confirmed', 'different:huidig'],
            'code' => ['required', 'string'],
        ], [
            'password.min' => 'Kies een wachtwoord van minimaal 12 tekens.',
            'password.confirmed' => 'De twee nieuwe wachtwoorden zijn niet gelijk.',
            'password.different' => 'Kies een ander wachtwoord dan je huidige.',
        ]);

        // Eerst tellen, dan pas controleren: zo helpen veel gelijktijdige pogingen niet
        if (RateLimiter::increment($teller, 3600) > InlogController::MAX_CODES) {
            return back()->withErrors(['huidig' => 'Te veel mislukte pogingen. Probeer het over een uur opnieuw.']);
        }

        // De code pas verbruiken als het huidige wachtwoord klopt.
        $goed = Hash::check($gegevens['huidig'], $gebruiker->password)
            && $gebruiker->totp_geheim
            && InlogController::codeKlopt($gebruiker, $gegevens['code']);
        if (! $goed) {
            return back()->withErrors(['huidig' => 'Je huidige wachtwoord of de code klopt niet. Typ de code die de app nu laat zien.']);
        }
        RateLimiter::clear($teller);

        $gebruiker->forceFill([
            'password' => $gegevens['password'],
            'remember_token' => Str::random(60),
        ])->save();

        return redirect('/account')->with('melding', 'Je wachtwoord is gewijzigd. Op andere apparaten ben je uitgelogd.');
    }
}
