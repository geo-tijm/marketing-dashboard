<?php

namespace App\Support;

use App\Models\MetaPost;
use App\Models\Resultaat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Haalt de cijfers van geplaatste posts op bij Meta (Instagram en Facebook).
 *
 * Instagram: met het recht instagram_manage_insights komen weergaven, bereik, likes, opmerkingen,
 * gedeeld en bewaard mee. Zonder dat recht alleen likes en opmerkingen (die mag instagram_basic).
 * Facebook: likes (alle reacties), opmerkingen en gedeeld, met de sleutel van de pagina.
 *
 * Loopt mee met de geplande taak, maar hoogstens eens per zes uur, en alleen voor posts van de
 * laatste 60 dagen: daarna veranderen de cijfers nauwelijks nog.
 */
class Resultaten
{
    public const DAGEN = 60;

    /** Vanuit de geplande taak: alleen als de laatste ronde zes uur of langer geleden is. */
    public static function misschien(): int
    {
        if (! Meta::ingesteld() || ! Cache::add('resultaten-ronde', now()->toIso8601String(), now()->addHours(6))) {
            return 0;
        }

        return self::verwerk();
    }

    public static function verwerk(): int
    {
        if (! Meta::ingesteld()) {
            return 0;
        }
        $bijgewerkt = 0;
        $posts = MetaPost::where('status', 'geplaatst')
            ->where('geplaatst_op', '>=', now()->subDays(self::DAGEN))
            ->orderByDesc('geplaatst_op')->limit(100)->get();

        foreach ($posts as $post) {
            try {
                if ($post->ig_id && ($cijfers = self::instagram($post->ig_id))) {
                    self::bewaar('instagram', $post, $cijfers);
                    $bijgewerkt++;
                }
                if ($post->fb_id && ($cijfers = self::facebook($post->fb_id))) {
                    self::bewaar('facebook', $post, $cijfers);
                    $bijgewerkt++;
                }
            } catch (\Throwable $e) {
                Log::warning('Resultaten ophalen mislukt', ['meta_post' => $post->id, 'fout' => $e->getMessage()]);
            }
        }
        Cache::forever('resultaten-laatst', now()->toIso8601String());

        return $bijgewerkt;
    }

    private static function instagram(string $id): ?array
    {
        $inzicht = Meta::lees("{$id}/insights", ['metric' => 'views,reach,likes,comments,shares,saved']);
        if (! isset($inzicht['error'])) {
            $w = collect($inzicht['data'] ?? [])->mapWithKeys(fn ($m) => [$m['name'] => $m['values'][0]['value'] ?? null]);

            return [
                'weergaven' => $w['views'] ?? null,
                'bereik' => $w['reach'] ?? null,
                'likes' => $w['likes'] ?? null,
                'opmerkingen' => $w['comments'] ?? null,
                'gedeeld' => $w['shares'] ?? null,
                'bewaard' => $w['saved'] ?? null,
            ];
        }

        // Zonder instagram_manage_insights: wat elk account over zijn eigen media mag lezen
        $media = Meta::lees($id, ['fields' => 'like_count,comments_count']);
        if (isset($media['error'])) {
            return null;
        }

        return ['likes' => $media['like_count'] ?? null, 'opmerkingen' => $media['comments_count'] ?? null];
    }

    private static function facebook(string $id): ?array
    {
        $token = Meta::paginaToken();
        if (! $token) {
            return null;
        }
        $post = Meta::lees($id, ['fields' => 'shares,reactions.summary(total_count).limit(0),comments.summary(total_count).limit(0)'], $token);
        if (isset($post['error'])) {
            // Een video (reel) heeft geen shares en geen reactions, wel likes en comments
            $video = Meta::lees($id, ['fields' => 'likes.summary(true).limit(0),comments.summary(true).limit(0)'], $token);
            if (isset($video['error'])) {
                return null;
            }

            return [
                'likes' => $video['likes']['summary']['total_count'] ?? null,
                'opmerkingen' => $video['comments']['summary']['total_count'] ?? null,
            ];
        }

        return [
            'likes' => $post['reactions']['summary']['total_count'] ?? null,
            'opmerkingen' => $post['comments']['summary']['total_count'] ?? null,
            'gedeeld' => $post['shares']['count'] ?? (array_key_exists('shares', $post) ? 0 : null),
        ];
    }

    private static function bewaar(string $kanaal, MetaPost $post, array $cijfers): void
    {
        Resultaat::updateOrCreate(
            ['kanaal' => $kanaal, 'meta_post_id' => $post->id],
            array_map(fn ($v) => $v === null ? null : (int) $v, $cijfers) + ['bron' => 'api', 'gemeten_op' => now()],
        );
    }
}
