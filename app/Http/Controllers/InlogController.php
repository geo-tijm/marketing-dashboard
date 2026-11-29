<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Inloggen gaat in twee stappen. Na het goede wachtwoord
 * onthoudt de sessie vijf minuten wie je bent (stap1). Pas met de goede code
 * uit je authenticator-app ben je ingelogd. Wie nog geen app heeft gekoppeld,
 * doet dat bij de eerste keer inloggen.
 */
class InlogController extends Controller
{
    private const STAP1_GELDIG = 300;   // na het wachtwoord vijf minuten voor de code

    public const MAX_CODES = 10;        // mislukte codes per uur, per account

    public function toon()
    {
        return view('inloggen');
    }

    public function inloggen(Request $request)
    {
        $gegevens = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::validate($gegevens)) {
            return back()->withErrors(['email' => 'Dat klopt niet.'])->onlyInput('email');
        }
        $gebruiker = User::where('email', $gegevens['email'])->firstOrFail();

        return $this->naarStapTwee($request, $gebruiker, $request->boolean('onthoud'));
    }

    public function codeToon(Request $request)
    {
        $gebruiker = $this->stap1($request);
        if (! $gebruiker) {
            return $this->verlopen();
        }
        if (! $gebruiker->totp_geheim) {
            return redirect('/inloggen/app');
        }

        return view('code');
    }

    public function code(Request $request)
    {
        $gebruiker = $this->stap1($request);
        if (! $gebruiker) {
            return $this->verlopen();
        }
        if (! $gebruiker->totp_geheim) {
            return redirect('/inloggen/app');
        }
        $teller = 'code|'.$gebruiker->id;
        // Eerst tellen, dan pas controleren: zo helpen veel gelijktijdige pogingen niet
        if (RateLimiter::increment($teller, 3600) > self::MAX_CODES) {
            return back()->withErrors(['code' => 'Te veel mislukte pogingen. Probeer het over een uur opnieuw.']);
        }

        if (! self::codeKlopt($gebruiker, (string) $request->input('code'))) {
            return back()->withErrors(['code' => 'Deze code klopt niet. Typ de code die de app nu laat zien.']);
        }
        RateLimiter::clear($teller);

        return $this->rondAf($request, $gebruiker);
    }

    public function appToon(Request $request)
    {
        $gebruiker = $this->stap1($request);
        if (! $gebruiker) {
            return $this->verlopen();
        }
        if ($gebruiker->totp_geheim) {
            return redirect('/inloggen/code');
        }
        $geheim = $request->session()->get('nieuw_geheim');
        if (! is_string($geheim) || $geheim === '') {
            $geheim = Totp::nieuwGeheim();
            $request->session()->put('nieuw_geheim', $geheim);
        }

        return view('koppel-app', [
            'sleutel' => Totp::leesbaar($geheim),
            'link' => Totp::link($geheim, $gebruiker->email),
        ]);
    }

    public function app(Request $request)
    {
        $gebruiker = $this->stap1($request);
        if (! $gebruiker) {
            return $this->verlopen();
        }
        if ($gebruiker->totp_geheim) {
            return redirect('/inloggen/code');
        }
        $geheim = $request->session()->get('nieuw_geheim');
        if (! is_string($geheim) || $geheim === '') {
            return redirect('/inloggen/app');
        }

        $stap = Totp::controleer($geheim, (string) $request->input('code'));
        if ($stap === null) {
            return back()->withErrors(['code' => 'Deze code klopt niet. Typ de code die de app nu laat zien.']);
        }
        $gebruiker->forceFill(['totp_geheim' => $geheim, 'totp_laatste_stap' => $stap])->save();

        return $this->rondAf($request, $gebruiker)->with('melding', 'Je authenticator-app is gekoppeld.');
    }

    // Eenmalig: het eerste account aanmaken zonder terminal. Werkt alleen zolang er
    // nog geen gebruiker is, en alleen met de API-sleutel uit .env als code.
    public function instellenToon()
    {
        abort_if(User::exists(), 404);

        return view('instellen');
    }

    public function instellen(Request $request)
    {
        abort_if(User::exists(), 404);

        $gegevens = $request->validate([
            'code' => ['required', 'string'],
            'naam' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $sleutel = (string) config('marketing.api_token');
        if (strlen($sleutel) < 32 || ! hash_equals($sleutel, $gegevens['code'])) {
            return back()->withErrors(['code' => 'Die code klopt niet.'])->onlyInput('email');
        }

        $gebruiker = User::create([
            'name' => $gegevens['naam'],
            'email' => $gegevens['email'],
            'password' => Hash::make($gegevens['password']),
        ]);

        // Daarna meteen de authenticator-app koppelen.
        return $this->naarStapTwee($request, $gebruiker, false);
    }

    public function uitloggen(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/inloggen');
    }

    /**
     * Klopt de code, en is hij nog niet gebruikt? Legt de tijdstap meteen vast,
     * zodat dezelfde code geen tweede keer werkt, ook niet bij twee verzoeken tegelijk.
     */
    public static function codeKlopt(User $gebruiker, string $invoer): bool
    {
        $stap = Totp::controleer((string) $gebruiker->totp_geheim, $invoer, (int) $gebruiker->totp_laatste_stap);
        if ($stap === null) {
            return false;
        }
        $geclaimd = User::whereKey($gebruiker->id)->where('totp_laatste_stap', '<', $stap)->update(['totp_laatste_stap' => $stap]) === 1;
        if ($geclaimd) {
            $gebruiker->totp_laatste_stap = $stap;
            $gebruiker->syncOriginalAttribute('totp_laatste_stap');
        }

        return $geclaimd;
    }

    private function naarStapTwee(Request $request, User $gebruiker, bool $onthoud)
    {
        // Een nieuw sessie-id, zodat een id dat iemand vooraf heeft geplant niets waard is.
        $request->session()->regenerate();
        $request->session()->forget('nieuw_geheim');
        $request->session()->put('stap1', ['id' => $gebruiker->id, 'om' => now()->timestamp, 'onthoud' => $onthoud]);

        return redirect($gebruiker->totp_geheim ? '/inloggen/code' : '/inloggen/app');
    }

    /** De gebruiker die net het goede wachtwoord gaf en nu de code moet invullen. */
    private function stap1(Request $request): ?User
    {
        $stap1 = $request->session()->get('stap1');
        if (! is_array($stap1) || (int) ($stap1['om'] ?? 0) < now()->timestamp - self::STAP1_GELDIG) {
            return null;
        }

        return User::find((int) ($stap1['id'] ?? 0));
    }

    private function verlopen()
    {
        return redirect('/inloggen')->withErrors(['email' => 'Die inlogpoging is verlopen. Begin opnieuw.']);
    }

    private function rondAf(Request $request, User $gebruiker)
    {
        $onthoud = (bool) ($request->session()->get('stap1')['onthoud'] ?? false);
        $request->session()->forget(['stap1', 'nieuw_geheim']);
        Auth::login($gebruiker, $onthoud);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }
}
