<?php

namespace App\Http\Controllers;

use App\Support\Instellingen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class InstellingenController extends Controller
{
    public function toon()
    {
        return view('instellingen', [
            'i' => Instellingen::alle(),
            'welkom' => ! Instellingen::ingesteld(),
        ]);
    }

    public function opslaan(Request $request)
    {
        $gegevens = $request->validate([
            'naam' => ['required', 'string', 'max:100'],
            'merknaam' => ['required', 'string', 'max:60'],
            'kleur' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'logo_weg' => ['nullable', 'boolean'],
            'over' => ['nullable', 'string', 'max:3000'],
            'doelgroep' => ['nullable', 'string', 'max:1000'],
            'schrijfregels' => ['nullable', 'string', 'max:5000'],
            'voorbeeld' => ['nullable', 'string', 'max:5000'],
        ], [
            'naam.required' => 'Vul je naam in.',
            'merknaam.required' => 'Geef het dashboard een naam.',
            'kleur.regex' => 'Kies een kleur als #rrggbb.',
            'logo.mimes' => 'Het logo moet een PNG, JPG of WebP zijn.',
            'logo.max' => 'Het logo mag hoogstens 1 MB zijn.',
        ]);

        $request->user()->forceFill(['name' => $gegevens['naam']])->save();

        $waarden = [
            'merknaam' => $gegevens['merknaam'],
            'kleur' => strtolower($gegevens['kleur']),
            'over' => (string) ($gegevens['over'] ?? ''),
            'doelgroep' => (string) ($gegevens['doelgroep'] ?? ''),
            'schrijfregels' => (string) ($gegevens['schrijfregels'] ?? ''),
            'voorbeeld' => (string) ($gegevens['voorbeeld'] ?? ''),
        ];

        $oud = Instellingen::get('logo');
        if ($request->hasFile('logo') || $request->boolean('logo_weg')) {
            if ($oud) {
                Storage::disk('local')->delete($oud);
            }
            $waarden['logo'] = $request->hasFile('logo') ? $request->file('logo')->store('huisstijl', 'local') : null;
        }

        $eersteKeer = ! Instellingen::ingesteld();
        if ($eersteKeer) {
            $waarden['ingesteld'] = now()->toIso8601String();
        }
        Instellingen::zet($waarden);

        return redirect($eersteKeer ? '/' : '/instellingen')
            ->with('melding', $eersteKeer ? 'Klaar. Je dashboard is ingesteld.' : 'Instellingen bewaard.');
    }

    /** Het logo is openbaar: het staat ook op het inlogscherm en als icoon in de browser. */
    public function logo()
    {
        $pad = Instellingen::get('logo');
        abort_unless($pad && Storage::disk('local')->exists($pad), 404);

        return Storage::disk('local')->response($pad, null, [
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
