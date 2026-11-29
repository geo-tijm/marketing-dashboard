<?php

namespace App\Http\Controllers;

use App\Models\MetaMedia;
use App\Models\MetaPost;
use App\Support\Meta;
use App\Support\MetaPlaatsen;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Instagram en Facebook. Loopt vanzelf: Claude vult de wachtrij, het dashboard plaatst
 * op het geplande moment. Jij kunt overslaan, aanpassen of iets meteen plaatsen.
 */
class MetaController extends Controller
{
    public const FILTERS = ['wachtrij' => 'Wachtrij', 'geplaatst' => 'Geplaatst', 'mislukt' => 'Mislukt', 'overgeslagen' => 'Overgeslagen'];

    public function index(Request $request)
    {
        $filter = array_key_exists($request->query('filter'), self::FILTERS) ? $request->query('filter') : 'wachtrij';
        $query = MetaPost::with('media');
        $posts = match ($filter) {
            'wachtrij' => $query->whereIn('status', ['wachtrij', 'bezig'])->orderBy('gepland_op')->get(),
            'geplaatst' => $query->where('status', 'geplaatst')->orderByDesc('geplaatst_op')->limit(60)->get(),
            default => $query->where('status', $filter)->orderByDesc('updated_at')->limit(60)->get(),
        };

        return view('meta', [
            'posts' => $posts,
            'filter' => $filter,
            'tellers' => [
                'wachtrij' => MetaPost::whereIn('status', ['wachtrij', 'bezig'])->count(),
                'geplaatst' => MetaPost::where('status', 'geplaatst')->count(),
                'mislukt' => MetaPost::where('status', 'mislukt')->count(),
                'overgeslagen' => MetaPost::where('status', 'overgeslagen')->count(),
            ],
            'ingesteld' => Meta::ingesteld(),
            'cronLaatst' => ($c = \Illuminate\Support\Facades\Cache::get('meta-cron-laatst')) ? Carbon::parse($c)->timezone('Europe/Amsterdam') : null,
            'dezeWeek' => MetaPost::where('status', 'geplaatst')->where('geplaatst_op', '>=', now()->startOfWeek())->count(),
            'volgende' => MetaPost::where('status', 'wachtrij')->where('gepland_op', '>', now())->orderBy('gepland_op')->first(),
        ]);
    }

    public function toon(MetaPost $post)
    {
        return view('meta-detail', ['post' => $post->load('media')]);
    }

    public function bijwerken(Request $request, MetaPost $post)
    {
        $data = $request->validate([
            'tekst' => ['required', 'string', 'max:2200'],
            'gepland_op' => ['nullable', 'date'],
            'instagram' => ['nullable', 'boolean'],
            'facebook' => ['nullable', 'boolean'],
        ]);
        $post->update([
            'tekst' => $data['tekst'],
            'gepland_op' => ! empty($data['gepland_op']) ? Carbon::parse($data['gepland_op'], 'Europe/Amsterdam')->utc() : $post->gepland_op,
            'instagram' => $request->boolean('instagram'),
            'facebook' => $request->boolean('facebook'),
        ]);

        return back()->with('melding', 'Opgeslagen.');
    }

    public function overslaan(MetaPost $post)
    {
        abort_unless(in_array($post->status, ['wachtrij', 'mislukt'], true), 403);
        $post->update(['status' => 'overgeslagen']);

        return back()->with('melding', 'Overgeslagen: deze gaat niet de deur uit.');
    }

    public function terugzetten(MetaPost $post)
    {
        abort_unless(in_array($post->status, ['overgeslagen', 'mislukt'], true), 403);
        $post->update(['status' => 'wachtrij', 'fout' => null]);

        return back()->with('melding', 'Weer in de wachtrij.');
    }

    public function nu(MetaPost $post)
    {
        abort_unless(in_array($post->status, ['wachtrij', 'mislukt', 'bezig'], true), 403);
        abort_unless(Meta::ingesteld(), 503);
        MetaPlaatsen::plaats($post);
        $post->refresh();

        return back()->with('melding', match ($post->status) {
            'geplaatst' => 'Geplaatst.',
            'bezig' => 'Instagram verwerkt de video nog; hij wordt over een paar minuten vanzelf afgemaakt.',
            default => 'Niet gelukt: '.$post->fout,
        });
    }

    /** Openbaar: Instagram en Facebook halen de bestanden hier op. De sleutel is onraadbaar. */
    public function bestand(string $sleutel, string $ext)
    {
        $media = MetaMedia::where('sleutel', $sleutel)->firstOrFail();
        abort_unless(strtolower(pathinfo($media->pad, PATHINFO_EXTENSION)) === strtolower($ext), 404);
        abort_unless(Storage::disk('local')->exists($media->pad), 404);

        return Storage::disk('local')->response($media->pad, null, ['Cache-Control' => 'public, max-age=86400']);
    }

    /** Instagram, Facebook en LinkedIn. Voor een geplande taak op de server (cron) die elke 10 minuten deze link opent. */
    public function cron(string $sleutel)
    {
        $hash = (string) config('marketing.cron_sleutel_hash');
        abort_unless(strlen($hash) === 64 && hash_equals($hash, hash('sha256', $sleutel)), 404);

        \Illuminate\Support\Facades\Cache::forever('meta-cron-laatst', now()->toIso8601String());

        return response()->json([
            'geplaatst' => MetaPlaatsen::verwerk(),
            'linkedin' => \App\Support\LinkedInPlaatsen::verwerk(),
            'resultaten' => \App\Support\Resultaten::misschien(),
        ]);
    }
}
