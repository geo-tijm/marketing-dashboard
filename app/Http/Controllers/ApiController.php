<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Post;
use App\Models\WerkItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/**
 * Voor Claude op je pc. Claude stuurt werk en conceptposts, en haalt de
 * regels op die je zelf via "Snel toevoegen" hebt ingevoerd.
 */
class ApiController extends Controller
{
    // Na het bijwerken van de code: database bijwerken, voor hosting zonder terminal.
    // Aanroepen met de API-sleutel: POST /api/migreer.
    public function migreer()
    {
        if (config('database.default') === 'sqlite') {
            $bestand = config('database.connections.sqlite.database');
            if ($bestand && $bestand !== ':memory:' && ! file_exists($bestand)) {
                touch($bestand);
            }
        }

        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('optimize:clear');

        return response()->json(['ok' => true, 'uitvoer' => trim(Artisan::output())]);
    }

    public function werk(Request $request)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'max:200'],
            'items.*.datum' => ['required', 'date'],
            'items.*.project' => ['nullable', 'string', 'max:120'],
            'items.*.titel' => ['required', 'string', 'max:255'],
            'items.*.samenvatting' => ['nullable', 'string', 'max:5000'],
            'items.*.bron' => ['required', 'in:claude,git,handmatig'],
            'items.*.bron_ref' => ['nullable', 'string', 'max:255'],
        ]);

        $ids = [];
        foreach ($data['items'] as $item) {
            $werk = empty($item['bron_ref'])
                ? WerkItem::create($item)
                : WerkItem::updateOrCreate(['bron_ref' => $item['bron_ref']], $item);
            $ids[] = $werk->id;
        }

        return response()->json(['ids' => $ids]);
    }

    public function post(Request $request)
    {
        $data = $request->validate([
            'ref' => ['nullable', 'string', 'max:255'],
            'werk_item_id' => ['nullable', 'exists:werk_items,id'],
            'kanaal' => ['nullable', 'in:linkedin,instagram,facebook'],
            'haak' => ['nullable', 'string', 'max:255'],
            'tekst' => ['required', 'string', 'max:5000'],
            'eerste_reactie' => ['nullable', 'string', 'max:3000'],
            'notitie' => ['nullable', 'string', 'max:2000'],
            'idee_id' => ['nullable', 'exists:ideeen,id'],
        ]);
        $ideeId = $data['idee_id'] ?? null;
        unset($data['idee_id']);

        // Bestaat de post al (de taak draaide twee keer), dan blijft hij zoals
        // hij is: je kunt de tekst al hebben aangepast.
        if (! empty($data['ref']) && $bestaand = Post::where('ref', $data['ref'])->first()) {
            return response()->json(['id' => $bestaand->id, 'nieuw' => false]);
        }

        $post = Post::create($data + ['status' => 'concept']);
        if ($ideeId) {
            \App\Models\Idee::whereKey($ideeId)->update(['status' => 'uitgewerkt', 'post_id' => $post->id]);
        }

        return response()->json(['id' => $post->id, 'nieuw' => true]);
    }

    public function media(Request $request, Post $post)
    {
        $request->validate([
            'bestand' => ['required', 'file', 'mimes:png,jpg,jpeg,webp,mp4,pdf', 'max:102400'],
            'volgorde' => ['nullable', 'integer', 'min:0'],
        ]);

        $bestand = $request->file('bestand');
        $pad = $bestand->store('media/'.$post->id, 'local');
        $soort = match (strtolower($bestand->getClientOriginalExtension())) {
            'mp4' => 'video',
            'pdf' => 'document',
            default => 'afbeelding',
        };

        $media = Media::create([
            'post_id' => $post->id,
            'pad' => $pad,
            'soort' => $soort,
            'volgorde' => (int) $request->input('volgorde', $post->media()->count()),
        ]);

        return response()->json(['id' => $media->id]);
    }

    // Tekst, haak of status van een bestaande post aanpassen (na overleg met jou)
    public function bijwerken(Request $request, Post $post)
    {
        $data = $request->validate([
            'haak' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tekst' => ['sometimes', 'string', 'max:5000'],
            'eerste_reactie' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'notitie' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'in:'.implode(',', Post::STATUSSEN)],
            'gepland_op' => ['sometimes', 'nullable', 'date'],
        ]);
        if (! empty($data['gepland_op'])) {
            // Zonder tijdzone in de waarde rekenen we in Nederlandse tijd
            $data['gepland_op'] = \Illuminate\Support\Carbon::parse($data['gepland_op'], 'Europe/Amsterdam')->utc();
        }
        $post->update($data);

        return response()->json(['id' => $post->id, 'status' => $post->status]);
    }

    /**
     * Op LinkedIn zetten vanuit Claude. Zonder "moment": meteen. Met "moment" (ISO 8601, of
     * jjjj-mm-dd uu:mm in Nederlandse tijd): ingepland, de geplande taak plaatst hem dan.
     */
    public function linkedin(Request $request, Post $post)
    {
        $data = $request->validate(['moment' => ['nullable', 'date']]);
        if (! \App\Support\LinkedIn::klaar()) {
            return response()->json(['fout' => 'LinkedIn is niet gekoppeld of de koppeling is verlopen. Koppel bij Instellingen.'], 409);
        }
        if ($post->status === 'gepost') {
            return response()->json(['fout' => 'Deze post is al gepost.', 'url' => $post->extern_url], 409);
        }

        if (! empty($data['moment'])) {
            $moment = \Illuminate\Support\Carbon::parse($data['moment'], 'Europe/Amsterdam')->utc();
            if ($moment->isPast()) {
                return response()->json(['fout' => 'Dat moment is al voorbij.'], 422);
            }
            $post->update(['status' => 'gepland', 'gepland_op' => $moment, 'automatisch' => true, 'fout' => null]);

            return response()->json(['status' => 'gepland', 'gepland_op' => $moment->toIso8601String()]);
        }

        $gelukt = \App\Support\LinkedInPlaatsen::plaats($post);
        $post->refresh();

        return response()->json(
            ['status' => $post->status, 'url' => $post->extern_url, 'fout' => $post->fout],
            $gelukt ? 200 : 502,
        );
    }

    public function mediaWissen(Post $post)
    {
        foreach ($post->media as $m) {
            Storage::disk('local')->delete($m->pad);
            $m->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function handmatig()
    {
        return response()->json([
            'items' => WerkItem::with('bijlagen:id,werk_item_id,soort')->where('bron', 'handmatig')->where('verwerkt', false)
                ->orderBy('datum')->get(['id', 'datum', 'titel', 'samenvatting']),
        ]);
    }

    public function verwerkt(WerkItem $item)
    {
        $item->update(['verwerkt' => true]);

        return response()->json(['ok' => true]);
    }

    // Recente posts, zodat Claude niet twee keer over hetzelfde schrijft.
    public function recentePosts()
    {
        Post::verwerkGepland();

        return response()->json([
            'posts' => Post::where('created_at', '>=', now()->subDays(60))
                ->orderByDesc('created_at')->get(['id', 'haak', 'tekst', 'eerste_reactie', 'notitie', 'status', 'gepland_op', 'gepost_op', 'created_at']),
        ]);
    }
}
