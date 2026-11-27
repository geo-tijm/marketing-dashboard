<?php

namespace App\Http\Controllers;

use App\Models\Koppeling;
use App\Support\Meta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Instagram en Facebook koppelen vanuit Instellingen, zonder .env: je plakt de sleutel van een
 * systeemgebruiker, het dashboard zoekt de pagina's erbij en jij kiest er één.
 */
class MetaKoppelController extends Controller
{
    public function sleutel(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:2000'],
            'pagina' => ['nullable', 'regex:/^[0-9]{5,30}$/'],
        ], ['pagina.regex' => 'Een pagina-ID bestaat alleen uit cijfers.']);
        $token = trim($data['token']);

        if (! empty($data['pagina'])) {
            $pagina = Meta::pagina($token, $data['pagina']);
            if (isset($pagina['fout'])) {
                return $this->fout('Meta zegt: '.$pagina['fout']);
            }

            return $this->bewaar($token, $pagina);
        }

        $lijst = Meta::paginas($token);
        if (isset($lijst['fout'])) {
            return $this->fout('Meta zegt: '.$lijst['fout']);
        }
        $paginas = $lijst['paginas'];
        if ($paginas === []) {
            return $this->fout('Met deze sleutel is geen pagina te zien. Wijs de pagina toe aan de systeemgebruiker, of vul het pagina-ID in.');
        }
        if (count($paginas) === 1) {
            return $this->bewaar($token, $paginas[0]);
        }

        // Meerdere pagina's: de sleutel even (versleuteld) in de sessie, en laten kiezen
        $request->session()->put('meta_nieuw', Crypt::encryptString($token));

        return redirect('/instellingen#meta')->with('meta_keuze', $paginas);
    }

    public function pagina(Request $request)
    {
        $data = $request->validate(['pagina' => ['required', 'regex:/^[0-9]{5,30}$/']]);
        $versleuteld = $request->session()->pull('meta_nieuw');
        if (! $versleuteld) {
            return $this->fout('Dat duurde te lang. Plak de sleutel nog een keer.');
        }
        $token = Crypt::decryptString($versleuteld);

        $pagina = Meta::pagina($token, $data['pagina']);
        if (isset($pagina['fout'])) {
            return $this->fout('Meta zegt: '.$pagina['fout']);
        }

        return $this->bewaar($token, $pagina);
    }

    public function controleer()
    {
        abort_unless(Meta::ingesteld(), 409);

        return redirect('/instellingen#meta')->with('meta_controle', Meta::status());
    }

    public function ontkoppelen()
    {
        Meta::koppeling()?->delete();
        Meta::vergeet();

        return redirect('/instellingen#meta')->with('melding', 'Instagram en Facebook zijn ontkoppeld.');
    }

    private function bewaar(string $token, array $pagina)
    {
        Koppeling::updateOrCreate(['dienst' => 'meta'], [
            'naam' => $pagina['naam'],
            'urn' => $pagina['id'],
            'token' => $token,
            'extra' => ['instagram' => $pagina['instagram']],
            'verloopt_op' => null,
        ]);
        Meta::vergeet();
        session()->forget('meta_nieuw');

        return redirect('/instellingen#meta')
            ->with('melding', 'Gekoppeld met '.$pagina['naam'].($pagina['instagram'] ? ' en Instagram @'.$pagina['instagram'] : '').'.')
            ->with('meta_controle', Meta::status());
    }

    private function fout(string $melding)
    {
        return redirect('/instellingen#meta')->withErrors(['meta' => $melding]);
    }
}
