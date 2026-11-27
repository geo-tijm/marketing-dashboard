<?php

namespace App\Http\Controllers;

use App\Models\Bijlage;
use App\Models\Idee;
use App\Models\Media;
use App\Models\Post;
use App\Models\WerkItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    public const PERIODES = ['7' => 'Week', '30' => 'Maand', '90' => '3 maanden', 'alles' => 'Alles'];

    public const STATUS_NAMEN = [
        'concept' => 'Concepten',
        'goedgekeurd' => 'Klaar om te posten',
        'gepland' => 'Gepland',
        'gepost' => 'Gepost',
        'afgewezen' => 'Niet gepost',
    ];

    public function overzicht()
    {
        // Eerste keer: eerst naam, huisstijl en schrijfregels
        if (! \App\Support\Instellingen::ingesteld()) {
            return redirect('/instellingen');
        }
        Post::verwerkGepland();
        $week = WerkItem::where('datum', '>=', now()->subDays(6)->startOfDay())->get();

        return view('overzicht', [
            'wachtend' => Post::with('media', 'werkItem')->where('status', 'concept')->latest()->take(3)->get(),
            'aantalConcept' => Post::where('status', 'concept')->count(),
            'klaar' => Post::with('media', 'werkItem')->where('status', 'goedgekeurd')->latest()->get(),
            'gepland' => Post::where('status', 'gepland')->orderBy('gepland_op')->get(),
            'weekAantal' => $week->count(),
            'weekProjecten' => $week->groupBy(fn ($w) => $w->project ?: 'Overig')->map->count()->sortDesc(),
            'maandAantal' => WerkItem::where('datum', '>=', now()->subDays(29)->startOfDay())->count(),
            'gepostMaand' => Post::where('status', 'gepost')->where('gepost_op', '>=', now()->subDays(29))->count(),
            'laatste' => WerkItem::orderByDesc('datum')->orderByDesc('id')->take(6)->get(),
            'ideeenKlaar' => Idee::where('status', 'klaar')->count(),
            'opvolgen' => Idee::where('status', 'wacht')->whereNotNull('opvolgen_op')
                ->where('opvolgen_op', '<=', now()->addDays(7))->orderBy('opvolgen_op')->get(),
        ]);
    }

    public function werk(Request $request)
    {
        $periode = array_key_exists((string) $request->query('periode'), self::PERIODES) ? (string) $request->query('periode') : '30';
        $project = $request->query('project');

        $basis = WerkItem::query()->when($periode !== 'alles',
            fn ($q) => $q->where('datum', '>=', now()->subDays((int) $periode - 1)->startOfDay()));

        $projecten = (clone $basis)->get()->groupBy(fn ($w) => $w->project ?: 'Overig')->map->count()->sortDesc();

        $werk = (clone $basis)->with('posts:id,werk_item_id,status,haak', 'bijlagen')
            ->when($project, fn ($q) => $project === 'Overig' ? $q->whereNull('project') : $q->where('project', $project))
            ->orderByDesc('datum')->orderByDesc('id')->get()
            ->groupBy(fn ($w) => $w->datum->format('Y-m-d'));

        return view('werk', compact('werk', 'projecten', 'periode', 'project'));
    }

    public function posts(Request $request)
    {
        Post::verwerkGepland();
        $status = array_key_exists((string) $request->query('status'), self::STATUS_NAMEN) ? (string) $request->query('status') : 'concept';

        return view('posts', [
            'status' => $status,
            'posts' => Post::with('media', 'werkItem')->where('status', $status)
                ->when($status === 'gepland', fn ($q) => $q->orderBy('gepland_op'),
                    fn ($q) => $q->orderByDesc($status === 'gepost' ? 'gepost_op' : 'created_at'))
                ->orderByDesc('id')->get(),
            'tellingen' => Post::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function post(Post $post)
    {
        Post::verwerkGepland();
        $post->refresh();
        $post->load('media', 'werkItem');
        $zelfde = Post::where('status', $post->status)->orderByDesc('created_at')->orderByDesc('id')->pluck('id')->values();
        $plek = $zelfde->search($post->id);

        return view('post-detail', [
            'post' => $post,
            'vorige' => $plek > 0 ? $zelfde[$plek - 1] : null,
            'volgende' => $plek !== false && $plek < $zelfde->count() - 1 ? $zelfde[$plek + 1] : null,
            'plek' => $plek === false ? null : $plek + 1,
            'totaal' => $zelfde->count(),
        ]);
    }

    public function toevoegen(Request $request)
    {
        $data = $request->validate([
            'titel' => ['required', 'string', 'max:255'],
            'datum' => ['nullable', 'date'],
            'bestanden' => ['nullable', 'array', 'max:10'],
            'bestanden.*' => ['file', 'mimes:jpg,jpeg,png,webp,heic,mp4,mov', 'max:102400'],
        ]);

        $werk = WerkItem::create([
            'datum' => $data['datum'] ?? now()->toDateString(),
            'titel' => $data['titel'],
            'bron' => 'handmatig',
        ]);

        foreach ($request->file('bestanden', []) as $bestand) {
            $werk->bijlagen()->create([
                'pad' => $bestand->store('bijlagen/'.$werk->id, 'local'),
                'soort' => in_array(strtolower($bestand->getClientOriginalExtension()), ['mp4', 'mov']) ? 'video' : 'afbeelding',
            ]);
        }

        return back()->with('melding', 'Toegevoegd. Claude neemt het mee bij de volgende ronde.');
    }

    public function bewerk(Request $request, Post $post)
    {
        $post->update($request->validate([
            'tekst' => ['required', 'string', 'max:5000'],
            'eerste_reactie' => ['nullable', 'string', 'max:3000'],
        ]));

        return back()->with('melding', 'Tekst opgeslagen.');
    }

    public function status(Request $request, Post $post)
    {
        $status = $request->validate(['status' => ['required', 'in:'.implode(',', Post::STATUSSEN)]])['status'];
        $oud = $post->status;

        // Volgende post met de oude status, zodat je door kunt met beoordelen
        $volgende = Post::where('status', $oud)->where('id', '!=', $post->id)
            ->orderByDesc('created_at')->orderByDesc('id')->value('id');

        $post->update([
            'status' => $status,
            'gepost_op' => $status === 'gepost' ? now() : $post->gepost_op,
            'gepland_op' => $status === 'gepost' ? $post->gepland_op : null,
            'automatisch' => false,
        ]);

        $melding = match ($status) {
            'goedgekeurd' => 'Goedgekeurd. Hij staat bij Klaar om te posten.',
            'afgewezen' => 'Weggezet bij Niet gepost.',
            'gepost' => 'Gemarkeerd als gepost.',
            default => 'Terug naar concepten.',
        };

        if ($request->boolean('door') && $volgende) {
            return redirect('/posts/'.$volgende)->with('melding', $melding);
        }

        return redirect('/posts?status='.($request->boolean('door') ? $oud : $status))->with('melding', $melding);
    }

    // Ingepland op LinkedIn: tijd in Nederlandse tijd, opgeslagen in UTC
    public function plan(Request $request, Post $post)
    {
        $data = $request->validate(['gepland_op' => ['required', 'date']]);
        $moment = \Illuminate\Support\Carbon::parse($data['gepland_op'], 'Europe/Amsterdam')->utc();
        $automatisch = $request->boolean('automatisch') && \App\Support\LinkedIn::klaar();
        $post->update(['status' => 'gepland', 'gepland_op' => $moment, 'automatisch' => $automatisch, 'fout' => null]);

        $wanneer = $moment->copy()->timezone('Europe/Amsterdam')->translatedFormat('l j F \o\m H:i');

        return redirect('/posts/'.$post->id)->with('melding', $automatisch
            ? 'Ingepland op '.$wanneer.'. Het dashboard zet hem dan op LinkedIn.'
            : 'Gepland op '.$wanneer.'. Daarna staat hij vanzelf bij Gepost.');
    }

    public function bijlage(Bijlage $bijlage)
    {
        abort_unless(Storage::disk('local')->exists($bijlage->pad), 404);

        return Storage::disk('local')->response($bijlage->pad);
    }

    public function media(Media $media)
    {
        abort_unless(Storage::disk('local')->exists($media->pad), 404);

        return Storage::disk('local')->response($media->pad);
    }

    public function download(Media $media)
    {
        abort_unless(Storage::disk('local')->exists($media->pad), 404);

        return Storage::disk('local')->download($media->pad, 'post-'.$media->post_id.'-'.($media->volgorde + 1).'.'.pathinfo($media->pad, PATHINFO_EXTENSION));
    }
}
