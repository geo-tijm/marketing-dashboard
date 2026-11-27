<?php

namespace App\Http\Controllers;

use App\Models\MetaMedia;
use App\Models\MetaPost;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** API voor Claude: de wachtrij voor Instagram en Facebook vullen. */
class MetaApiController extends Controller
{
    public function index()
    {
        return response()->json(['posts' => MetaPost::where('created_at', '>=', now()->subDays(90))
            ->orderBy('gepland_op')
            ->get(['id', 'ref', 'onderwerp', 'soort', 'status', 'gepland_op', 'geplaatst_op', 'instagram', 'facebook'])]);
    }

    public function opslaan(Request $request)
    {
        $data = $request->validate([
            'ref' => ['nullable', 'string', 'max:255'],
            'onderwerp' => ['required', 'string', 'max:255'],
            'tekst' => ['required', 'string', 'max:2200'],
            'soort' => ['required', Rule::in(['afbeelding', 'carrousel', 'reel'])],
            'gepland_op' => ['required', 'date'],
            'instagram' => ['nullable', 'boolean'],
            'facebook' => ['nullable', 'boolean'],
        ]);
        if (! empty($data['ref']) && $bestaand = MetaPost::where('ref', $data['ref'])->first()) {
            return response()->json(['id' => $bestaand->id, 'nieuw' => false]);
        }
        $post = MetaPost::create([
            ...$data,
            'gepland_op' => Carbon::parse($data['gepland_op'], 'Europe/Amsterdam')->utc(),
            'instagram' => $request->boolean('instagram', true),
            'facebook' => $request->boolean('facebook', true),
            'status' => 'wachtrij',
        ]);

        return response()->json(['id' => $post->id, 'nieuw' => true]);
    }

    public function media(Request $request, MetaPost $post)
    {
        $request->validate(['bestand' => ['required', 'file', 'mimes:jpg,jpeg,png,mp4', 'max:204800']]);
        $bestand = $request->file('bestand');
        $ext = strtolower($bestand->getClientOriginalExtension());
        $soort = $ext === 'mp4' ? 'video' : 'afbeelding';
        $map = 'meta/'.$post->id;

        if ($ext === 'png') {
            // Instagram accepteert alleen JPEG
            $beeld = imagecreatefrompng($bestand->getRealPath());
            $wit = imagecreatetruecolor(imagesx($beeld), imagesy($beeld));
            imagefill($wit, 0, 0, imagecolorallocate($wit, 255, 255, 255));
            imagecopy($wit, $beeld, 0, 0, 0, 0, imagesx($beeld), imagesy($beeld));
            $pad = $map.'/'.Str::random(20).'.jpg';
            ob_start();
            imagejpeg($wit, null, 92);
            Storage::disk('local')->put($pad, ob_get_clean());
        } else {
            $pad = $bestand->storeAs($map, Str::random(20).'.'.($ext === 'jpeg' ? 'jpg' : $ext), 'local');
        }

        $media = MetaMedia::create([
            'meta_post_id' => $post->id,
            'pad' => $pad,
            'soort' => $soort,
            'sleutel' => Str::random(32),
            'volgorde' => $post->media()->count(),
        ]);

        return response()->json(['id' => $media->id, 'url' => $media->openbareUrl()]);
    }

    /** Alle beelden van een post weghalen (om ze te vervangen). Niet bij een geplaatste post. */
    public function mediaWissen(MetaPost $post)
    {
        abort_if($post->status === 'geplaatst', 403);
        foreach ($post->media as $m) {
            Storage::disk('local')->delete($m->pad);
            $m->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function bijwerken(Request $request, MetaPost $post)
    {
        $data = $request->validate([
            'tekst' => ['sometimes', 'string', 'max:2200'],
            'gepland_op' => ['sometimes', 'date'],
            'status' => ['sometimes', Rule::in(['wachtrij', 'overgeslagen'])],
        ]);
        if (isset($data['gepland_op'])) {
            $data['gepland_op'] = Carbon::parse($data['gepland_op'], 'Europe/Amsterdam')->utc();
        }
        $post->update($data);

        return response()->json(['id' => $post->id, 'status' => $post->status]);
    }

    /** Nu plaatsen, zonder op de geplande taak te wachten. */
    public function nu(MetaPost $post)
    {
        if (! in_array($post->status, ['wachtrij', 'mislukt', 'bezig'], true)) {
            return response()->json(['fout' => 'Deze post staat niet (meer) in de wachtrij.', 'status' => $post->status], 409);
        }
        if (! \App\Support\Meta::ingesteld()) {
            return response()->json(['fout' => 'Instagram en Facebook zijn niet gekoppeld. Koppel bij Instellingen.'], 409);
        }
        \App\Support\MetaPlaatsen::plaats($post);
        $post->refresh();

        return response()->json(
            ['id' => $post->id, 'status' => $post->status, 'instagram' => $post->ig_url, 'facebook' => $post->fb_url, 'fout' => $post->fout],
            in_array($post->status, ['geplaatst', 'bezig'], true) ? 200 : 502,
        );
    }
}
