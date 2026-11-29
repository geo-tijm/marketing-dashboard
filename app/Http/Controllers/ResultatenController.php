<?php

namespace App\Http\Controllers;

use App\Models\MetaPost;
use App\Models\Post;
use App\Models\Resultaat;
use App\Support\Resultaten;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ResultatenController extends Controller
{
    public const PERIODES = ['30' => '30 dagen', '90' => '3 maanden', 'alles' => 'Alles'];

    public function index(Request $request)
    {
        $periode = array_key_exists((string) $request->query('periode'), self::PERIODES) ? (string) $request->query('periode') : '30';
        $rijen = self::rijen($periode);

        $kanalen = collect(['linkedin' => 'LinkedIn', 'instagram' => 'Instagram', 'facebook' => 'Facebook'])
            ->map(function ($naam, $kanaal) use ($rijen) {
                $eigen = $rijen->where('kanaal', $kanaal);
                $gemeten = $eigen->whereNotNull('resultaat');

                return [
                    'naam' => $naam,
                    'posts' => $eigen->count(),
                    'gemeten' => $gemeten->count(),
                    'weergaven' => $gemeten->sum(fn ($r) => (int) $r['resultaat']->weergaven),
                    'heeftWeergaven' => $gemeten->contains(fn ($r) => $r['resultaat']->weergaven !== null),
                    'interacties' => $gemeten->sum(fn ($r) => $r['resultaat']->interacties()),
                ];
            });

        return view('resultaten', [
            'periode' => $periode,
            'rijen' => $rijen,
            'kanalen' => $kanalen,
            'best' => $rijen->whereNotNull('resultaat')->sortByDesc(fn ($r) => $r['resultaat']->interacties())->take(5)->values(),
            'teMeten' => $rijen->where('kanaal', 'linkedin')->whereNull('resultaat')->count(),
            'laatst' => ($c = Cache::get('resultaten-laatst')) ? Carbon::parse($c)->timezone('Europe/Amsterdam') : null,
        ]);
    }

    /** Alle geplaatste posts in de periode, één rij per post per kanaal, met de laatste cijfers. */
    public static function rijen(string $periode): Collection
    {
        $vanaf = $periode === 'alles' ? null : now()->subDays((int) $periode);
        $cijfers = Resultaat::all();

        $linkedin = Post::where('status', 'gepost')->when($vanaf, fn ($q) => $q->where('gepost_op', '>=', $vanaf))->get()
            ->map(fn (Post $p) => [
                'kanaal' => 'linkedin', 'titel' => $p->haak ?: \Illuminate\Support\Str::limit($p->tekst, 80),
                'op' => $p->gepost_op, 'link' => '/posts/'.$p->id, 'extern' => $p->extern_url,
                'resultaat' => $cijfers->where('kanaal', 'linkedin')->firstWhere('post_id', $p->id),
            ]);

        $meta = MetaPost::where('status', 'geplaatst')->when($vanaf, fn ($q) => $q->where('geplaatst_op', '>=', $vanaf))->get()
            ->flatMap(fn (MetaPost $p) => collect(['instagram' => $p->ig_url, 'facebook' => $p->fb_url])
                ->filter()
                ->map(fn ($url, $kanaal) => [
                    'kanaal' => $kanaal, 'titel' => $p->onderwerp, 'op' => $p->geplaatst_op,
                    'link' => '/meta/'.$p->id, 'extern' => $url,
                    'resultaat' => $cijfers->where('kanaal', $kanaal)->firstWhere('meta_post_id', $p->id),
                ])->values());

        return $linkedin->concat($meta)->sortByDesc('op')->values();
    }

    /** Cijfers van een LinkedIn-post met de hand, uit de statistieken op LinkedIn zelf. */
    public function linkedin(Request $request, Post $post)
    {
        self::bewaarLinkedIn($post, $request->validate(self::regels()));

        return redirect('/posts/'.$post->id)->with('melding', 'Cijfers bewaard. Je ziet ze bij Resultaten.');
    }

    public function nu()
    {
        $aantal = Resultaten::verwerk();

        return redirect('/resultaten')->with('melding', $aantal ? "Cijfers van {$aantal} posts bijgewerkt." : 'Geen nieuwe cijfers van Instagram of Facebook.');
    }

    public static function regels(): array
    {
        return collect(['weergaven', 'likes', 'opmerkingen', 'gedeeld'])
            ->mapWithKeys(fn ($v) => [$v => ['nullable', 'integer', 'min:0', 'max:100000000']])->all();
    }

    public static function bewaarLinkedIn(Post $post, array $cijfers): Resultaat
    {
        abort_unless($post->status === 'gepost', 409, 'Deze post is nog niet gepost.');

        return Resultaat::updateOrCreate(
            ['kanaal' => 'linkedin', 'post_id' => $post->id],
            $cijfers + ['bron' => 'handmatig', 'gemeten_op' => now()],
        );
    }
}
