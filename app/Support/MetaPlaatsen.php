<?php

namespace App\Support;

use App\Models\MetaPost;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Plaatst posts uit de wachtrij op Instagram en Facebook (Graph API).
 *
 * - afbeelding: één foto
 * - carrousel: meerdere foto's (Instagram-carrousel, op Facebook één bericht met meerdere foto's)
 * - reel: één video (Instagram-reel, op Facebook een video)
 *
 * Instagram haalt de bestanden zelf op via de openbare link (/m/<sleutel>.<ext>); afbeeldingen
 * moeten JPEG zijn. Is één van beide kanalen al gelukt, dan wordt bij opnieuw proberen alleen het
 * andere kanaal gedaan.
 */
class MetaPlaatsen
{
    /** Alles wat aan de beurt is (gepland moment voorbij). Geeft het aantal geplaatste posts. */
    public static function verwerk(): int
    {
        if (! Meta::ingesteld()) {
            return 0;
        }
        $klaar = 0;
        $posts = MetaPost::whereIn('status', ['wachtrij', 'bezig'])
            ->whereNotNull('gepland_op')->where('gepland_op', '<=', now())
            ->orderBy('gepland_op')->limit(3)->get();
        foreach ($posts as $post) {
            $klaar += self::plaats($post) ? 1 : 0;
        }

        return $klaar;
    }

    public static function plaats(MetaPost $post): bool
    {
        $post->update(['status' => 'bezig', 'fout' => null]);
        $fouten = [];
        $wacht = false;

        if ($post->instagram && ! $post->ig_url) {
            try {
                $wacht = ! self::instagram($post);
            } catch (\Throwable $e) {
                $fouten[] = 'Instagram: '.$e->getMessage();
            }
        }
        if ($post->facebook && ! $post->fb_url) {
            try {
                self::facebook($post);
            } catch (\Throwable $e) {
                $fouten[] = 'Facebook: '.$e->getMessage();
            }
        }

        if ($fouten) {
            Log::warning('Meta plaatsen mislukt', ['post' => $post->id, 'fouten' => $fouten]);
            $post->update(['status' => 'mislukt', 'fout' => implode("\n", $fouten)]);

            return false;
        }
        if ($wacht) {
            return false; // reel wordt nog verwerkt door Instagram; volgende ronde verder
        }
        $post->update(['status' => 'geplaatst', 'geplaatst_op' => now()]);

        return true;
    }

    // ── Instagram ──────────────────────────────────────────────────────────────

    /** @return bool true als geplaatst, false als een reel nog verwerkt wordt */
    private static function instagram(MetaPost $post): bool
    {
        $ig = Meta::instagram()['id'] ?? throw new RuntimeException('geen Instagram-account gekoppeld aan de pagina');
        $media = $post->media;
        if ($media->isEmpty()) {
            throw new RuntimeException('geen beeld');
        }

        // Een reel die vorige keer nog verwerkt werd
        if (str_starts_with((string) $post->ig_id, 'container:')) {
            $container = substr($post->ig_id, 10);
        } elseif ($post->soort === 'reel') {
            $container = self::stuur("{$ig}/media", [
                'media_type' => 'REELS', 'video_url' => $media->first()->openbareUrl(),
                'caption' => $post->tekst, 'share_to_feed' => 'true',
                'thumb_offset' => '2500', // omslag: na 2,5 s staat de openingszin er helemaal
            ])['id'];
        } elseif ($media->count() > 1) {
            $kinderen = $media->take(10)->map(fn ($m) => self::stuur("{$ig}/media", [
                'image_url' => $m->openbareUrl(), 'is_carousel_item' => 'true',
            ])['id']);
            $container = self::stuur("{$ig}/media", [
                'media_type' => 'CAROUSEL', 'children' => $kinderen->implode(','), 'caption' => $post->tekst,
            ])['id'];
        } else {
            $container = self::stuur("{$ig}/media", ['image_url' => $media->first()->openbareUrl(), 'caption' => $post->tekst])['id'];
        }

        // Wachten tot Instagram de container klaar heeft (video kan even duren)
        for ($i = 0; $i < 20; $i++) {
            $status = Meta::lees($container, ['fields' => 'status_code'])['status_code'] ?? 'FINISHED';
            if ($status === 'FINISHED') {
                break;
            }
            if ($status === 'ERROR' || $status === 'EXPIRED') {
                $post->update(['ig_id' => null]);
                throw new RuntimeException("Instagram kon het bestand niet verwerken ({$status})");
            }
            if ($i === 19) {
                $post->update(['ig_id' => 'container:'.$container]);

                return false;
            }
            sleep(5);
        }

        $id = self::stuur("{$ig}/media_publish", ['creation_id' => $container])['id'];
        $link = Meta::lees($id, ['fields' => 'permalink'])['permalink'] ?? null;
        $post->update(['ig_id' => $id, 'ig_url' => $link ?? 'https://www.instagram.com/']);

        return true;
    }

    // ── Facebook ───────────────────────────────────────────────────────────────

    private static function facebook(MetaPost $post): void
    {
        $pagina = Meta::paginaId();
        $token = Meta::paginaToken() ?? throw new RuntimeException('geen paginatoken');
        $media = $post->media;

        if ($post->soort === 'reel') {
            $id = self::stuur("{$pagina}/videos", ['file_url' => $media->first()->openbareUrl(), 'description' => $post->tekst], $token)['id'];
            $post->update(['fb_id' => $id, 'fb_url' => "https://www.facebook.com/{$id}"]);

            return;
        }
        if ($media->count() > 1) {
            $fotos = $media->take(10)->map(fn ($m) => self::stuur("{$pagina}/photos", [
                'url' => $m->openbareUrl(), 'published' => 'false',
            ], $token)['id']);
            $velden = ['message' => $post->tekst];
            foreach ($fotos->values() as $i => $foto) {
                $velden["attached_media[{$i}]"] = json_encode(['media_fbid' => $foto]);
            }
            $id = self::stuur("{$pagina}/feed", $velden, $token)['id'];
        } else {
            $antwoord = self::stuur("{$pagina}/photos", ['url' => $media->first()->openbareUrl(), 'message' => $post->tekst], $token);
            $id = $antwoord['post_id'] ?? $antwoord['id'];
        }
        $post->update(['fb_id' => $id, 'fb_url' => "https://www.facebook.com/{$id}"]);
    }

    // ── hulp ───────────────────────────────────────────────────────────────────

    private static function stuur(string $pad, array $velden, ?string $token = null): array
    {
        try {
            $antwoord = Http::asForm()->timeout(60)->post(
                'https://graph.facebook.com/'.config('marketing.meta.versie').'/'.$pad,
                $velden + ['access_token' => $token ?? Meta::token()]
            );
        } catch (ConnectionException) {
            throw new RuntimeException('geen verbinding met Meta');
        }
        $json = $antwoord->json() ?? [];
        if (! $antwoord->successful() || isset($json['error'])) {
            throw new RuntimeException($json['error']['error_user_msg'] ?? $json['error']['message'] ?? ('code '.$antwoord->status()));
        }

        return $json;
    }
}
