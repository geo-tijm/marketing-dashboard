<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Support\LinkedIn;
use App\Support\LinkedInPlaatsen;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LinkedInController extends Controller
{
    public function koppelen(Request $request)
    {
        if (! LinkedIn::ingesteld()) {
            return redirect('/instellingen#linkedin')->withErrors(['linkedin' => 'Zet eerst LINKEDIN_CLIENT_ID en LINKEDIN_CLIENT_SECRET in .env.']);
        }
        $state = Str::random(40);
        $request->session()->put('linkedin_state', $state);

        return redirect()->away(LinkedIn::autorisatieUrl($state));
    }

    public function terug(Request $request)
    {
        $verwacht = (string) $request->session()->pull('linkedin_state');
        if ($verwacht === '' || ! hash_equals($verwacht, (string) $request->query('state'))) {
            return redirect('/instellingen#linkedin')->withErrors(['linkedin' => 'Koppelen is niet gelukt (de controle klopte niet). Probeer het opnieuw.']);
        }
        if ($request->filled('error')) {
            return redirect('/instellingen#linkedin')->withErrors(['linkedin' => 'LinkedIn gaf geen toestemming: '.$request->query('error_description', $request->query('error'))]);
        }

        try {
            $k = LinkedIn::koppel((string) $request->query('code'));
        } catch (\Throwable $e) {
            return redirect('/instellingen#linkedin')->withErrors(['linkedin' => $e->getMessage()]);
        }

        return redirect('/instellingen#linkedin')->with('melding',
            'LinkedIn is gekoppeld met '.($k->naam ?: 'je profiel').'. De koppeling is geldig tot '.$k->verloopt_op->timezone('Europe/Amsterdam')->translatedFormat('j F Y').'.');
    }

    public function ontkoppelen()
    {
        LinkedIn::koppeling()?->delete();
        Post::where('status', 'gepland')->where('automatisch', true)->update(['automatisch' => false]);

        return redirect('/instellingen#linkedin')->with('melding', 'LinkedIn is ontkoppeld. Geplande posts plaats je weer zelf.');
    }

    public function nu(Post $post)
    {
        abort_unless(LinkedIn::klaar(), 409, 'LinkedIn is niet gekoppeld.');
        abort_if($post->status === 'gepost', 409, 'Deze post is al gepost.');

        $gelukt = LinkedInPlaatsen::plaats($post);
        $post->refresh();

        return redirect('/posts/'.$post->id)->with('melding', $gelukt
            ? 'Hij staat op LinkedIn.'.($post->fout ? ' '.$post->fout : '')
            : 'Plaatsen is niet gelukt: '.$post->fout);
    }
}
