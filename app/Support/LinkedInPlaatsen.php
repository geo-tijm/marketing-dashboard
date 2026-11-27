<?php

namespace App\Support;

use App\Models\Post;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Posts die het dashboard zelf op LinkedIn zet: meteen (knop "Nu plaatsen" of via Claude),
 * of op het geplande moment via de geplande taak op de server.
 */
class LinkedInPlaatsen
{
    /** Alles wat ingepland is en aan de beurt is. Geeft het aantal geplaatste posts. */
    public static function verwerk(): int
    {
        if (! LinkedIn::klaar()) {
            return 0;
        }
        $klaar = 0;
        $posts = Post::where('status', 'gepland')->where('automatisch', true)
            ->where('gepland_op', '<=', now())->orderBy('gepland_op')->limit(3)->get();
        foreach ($posts as $post) {
            $klaar += self::plaats($post) ? 1 : 0;
        }

        return $klaar;
    }

    /**
     * Plaatst één post. Een slot per post voorkomt dat de geplande taak en de knop hem
     * tegelijk plaatsen. Mislukt het, dan gaat de post terug naar "Klaar om te posten" met de fout erbij.
     */
    public static function plaats(Post $post): bool
    {
        $slot = Cache::lock('linkedin-post-'.$post->id, 600);
        if (! $slot->get()) {
            return false;
        }
        try {
            $post->refresh();
            if ($post->linkedin_urn) {
                return true; // al geplaatst
            }

            try {
                $urn = LinkedIn::plaats($post);
            } catch (\Throwable $e) {
                Log::warning('LinkedIn plaatsen mislukt', ['post' => $post->id, 'fout' => $e->getMessage()]);
                $post->update(['status' => 'goedgekeurd', 'automatisch' => false, 'fout' => $e->getMessage()]);

                return false;
            }

            $post->update([
                'status' => 'gepost',
                'gepost_op' => now(),
                'linkedin_urn' => $urn,
                'extern_url' => LinkedIn::link($urn),
                'automatisch' => false,
                'fout' => null,
            ]);

            if (trim((string) $post->eerste_reactie) !== '') {
                try {
                    LinkedIn::reageer($urn, $post->eerste_reactie);
                } catch (\Throwable $e) {
                    $post->update(['fout' => 'De post staat erop, maar de eerste reactie niet: '.$e->getMessage()]);
                }
            }

            return true;
        } finally {
            $slot->release();
        }
    }
}
