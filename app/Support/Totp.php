<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Tweestapsverificatie met een authenticator-app (TOTP, RFC 6238).
 *
 * De app en het dashboard delen een geheime sleutel. Elke 30 seconden rekenen
 * ze allebei uit die sleutel en de klok dezelfde zes cijfers uit.
 */
class Totp
{
    private const ALFABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public const UITGEVER = 'Marketingdashboard';

    /** 160 willekeurige bits, als 32 tekens die je in een app kunt typen. */
    public static function nieuwGeheim(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(20)) as $teken) {
            $bits .= str_pad(decbin(ord($teken)), 8, '0', STR_PAD_LEFT);
        }
        $uit = '';
        foreach (str_split($bits, 5) as $groep) {
            $uit .= self::ALFABET[bindec(str_pad($groep, 5, '0'))];
        }

        return $uit;
    }

    public static function code(string $geheim, int $stap): string
    {
        $teller = pack('N2', $stap >> 32, $stap & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $teller, self::decodeer($geheim), true);
        $begin = ord($hash[19]) & 0x0F;
        $getal = ((ord($hash[$begin]) & 0x7F) << 24)
            | (ord($hash[$begin + 1]) << 16)
            | (ord($hash[$begin + 2]) << 8)
            | ord($hash[$begin + 3]);

        return str_pad((string) ($getal % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Geeft de tijdstap terug waar de code bij hoort, of null als hij niet klopt.
     *
     * Een code geldt 30 seconden, met een halve minuut speling naar voren en
     * naar achteren voor een telefoonklok die niet precies gelijk loopt. Een
     * stap die al gebruikt is telt niet meer, zodat een code die iemand
     * meeleest daarna niets meer waard is.
     */
    public static function controleer(string $geheim, string $invoer, int $laatsteStap = 0, ?int $nu = null): ?int
    {
        $invoer = (string) preg_replace('/\D/', '', $invoer);
        if (strlen($invoer) !== 6) {
            return null;
        }
        $huidig = intdiv($nu ?? time(), 30);
        foreach ([0, -1, 1] as $afwijking) {
            $stap = $huidig + $afwijking;
            if ($stap > $laatsteStap && hash_equals(self::code($geheim, $stap), $invoer)) {
                return $stap;
            }
        }

        return null;
    }

    /** Link die een authenticator-app op je telefoon direct opent. */
    public static function link(string $geheim, string $account): string
    {
        return 'otpauth://totp/'.rawurlencode(self::UITGEVER).':'.rawurlencode($account).'?'
            .http_build_query([
                'secret' => $geheim,
                'issuer' => self::UITGEVER,
                'algorithm' => 'SHA1',
                'digits' => 6,
                'period' => 30,
            ], '', '&', PHP_QUERY_RFC3986);
    }

    /** De sleutel in groepjes van vier, zodat je hem zonder fouten overtypt. */
    public static function leesbaar(string $geheim): string
    {
        return trim(chunk_split($geheim, 4, ' '));
    }

    private static function decodeer(string $tekst): string
    {
        $tekst = strtoupper((string) preg_replace('/[\s=-]/', '', $tekst));
        $bits = '';
        foreach (str_split($tekst) as $teken) {
            $waarde = strpos(self::ALFABET, $teken);
            if ($waarde === false) {
                throw new InvalidArgumentException('Geen geldige base32-sleutel.');
            }
            $bits .= str_pad(decbin($waarde), 5, '0', STR_PAD_LEFT);
        }
        $uit = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $uit .= chr((int) bindec($byte));
            }
        }

        return $uit;
    }
}
