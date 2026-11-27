<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Instellingen die per gebruiker verschillen: de naam van het dashboard, het logo,
 * de hoofdkleur en wat Claude moet weten om in jouw stijl te schrijven.
 */
class Instellingen
{
    public const VELDEN = [
        'merknaam' => null,          // naam bovenin het menu en in de titel
        'kleur' => '#1d63d8',        // hoofdkleur van knoppen en het menu
        'logo' => null,              // pad op de lokale schijf
        'over' => '',                // wie je bent en wat je doet
        'doelgroep' => '',           // voor wie je schrijft
        'schrijfregels' => '',       // toon, wat wel en wat niet
        'voorbeeld' => '',           // een post die goed bij je past
        'ingesteld' => null,         // moment waarop de instellingen voor het eerst zijn bewaard
    ];

    private const CACHE = 'instellingen';

    public static function alle(): array
    {
        $opgeslagen = Cache::rememberForever(self::CACHE, function () {
            if (! Schema::hasTable('instellingen')) {
                return [];
            }

            return DB::table('instellingen')->pluck('waarde', 'sleutel')->all();
        });

        $uit = array_merge(self::VELDEN, array_intersect_key($opgeslagen, self::VELDEN));
        $uit['merknaam'] = $uit['merknaam'] ?: config('app.name');

        return $uit;
    }

    public static function get(string $sleutel, mixed $standaard = null): mixed
    {
        return self::alle()[$sleutel] ?? $standaard;
    }

    public static function zet(array $waarden): void
    {
        $nu = now();
        foreach (array_intersect_key($waarden, self::VELDEN) as $sleutel => $waarde) {
            DB::table('instellingen')->updateOrInsert(
                ['sleutel' => $sleutel],
                ['waarde' => $waarde, 'updated_at' => $nu, 'created_at' => $nu],
            );
        }
        Cache::forget(self::CACHE);
    }

    public static function ingesteld(): bool
    {
        return (bool) self::get('ingesteld');
    }

    /**
     * De hoofdkleur zoals het dashboard hem gebruikt. De kleur dient ook als tekstkleur
     * (links, het actieve menu) en draagt witte tekst op knoppen. Is hij te licht
     * om dat leesbaar te houden, dan wordt hij donkerder gemaakt.
     */
    public static function leesbareKleur(?string $hex = null): string
    {
        $hex = $hex ?? (string) self::get('kleur');
        if (! preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            return self::VELDEN['kleur'];
        }
        $rgb = array_map('hexdec', str_split(substr($hex, 1), 2));
        $lin = fn ($c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        $lum = fn ($k) => 0.2126 * $lin($k[0]) + 0.7152 * $lin($k[1]) + 0.0722 * $lin($k[2]);

        // Contrast met wit minstens 4.5 : 1, dus een luminantie van hoogstens 0.183
        while ($lum($rgb) > 0.183) {
            $rgb = array_map(fn ($c) => (int) floor($c * 0.92), $rgb);
        }

        return vsprintf('#%02x%02x%02x', $rgb);
    }
}
