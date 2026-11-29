<?php

namespace App\Support;

use App\Models\Koppeling;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Koppeling met Meta: je Facebookpagina en het Instagram-account dat eraan
 * gekoppeld is, via een systeemgebruiker in je bedrijfsportfolio.
 */
class Meta
{
    /** De koppeling die je bij Instellingen hebt gemaakt. */
    public static function koppeling(): ?Koppeling
    {
        return Koppeling::where('dienst', 'meta')->first();
    }

    /** Sleutel van de systeemgebruiker: uit Instellingen, of anders uit .env (META_TOKEN). */
    public static function token(): ?string
    {
        return self::koppeling()?->token ?: config('marketing.meta.token');
    }

    /** Id van de Facebookpagina: uit Instellingen, of anders uit .env (META_PAGE_ID). */
    public static function paginaId(): ?string
    {
        $k = self::koppeling();

        return $k ? $k->urn : config('marketing.meta.page_id');
    }

    public static function ingesteld(): bool
    {
        return self::token() && self::paginaId();
    }

    /** Na koppelen of ontkoppelen: bewaarde pagina-sleutel en Instagram-account vergeten. */
    public static function vergeet(): void
    {
        Cache::forget('meta-instagram');
        Cache::forget('meta-pagina-token');
    }

    /**
     * Pagina's waar deze sleutel bij kan, met het Instagram-account erbij.
     * Geeft ['paginas' => [...]] of ['fout' => '...'].
     */
    public static function paginas(string $token): array
    {
        $antwoord = self::lees('me/accounts', ['fields' => 'id,name,instagram_business_account{id,username}', 'limit' => 100], $token);
        if (isset($antwoord['error'])) {
            return ['fout' => $antwoord['error']['message'] ?? 'Meta accepteert deze sleutel niet.'];
        }

        return ['paginas' => collect($antwoord['data'] ?? [])->map(fn ($p) => [
            'id' => (string) $p['id'],
            'naam' => $p['name'] ?? $p['id'],
            'instagram' => $p['instagram_business_account']['username'] ?? null,
        ])->values()->all()];
    }

    /** Eén pagina opzoeken met zijn id (als hij niet in de lijst staat). */
    public static function pagina(string $token, string $id): array
    {
        $p = self::lees($id, ['fields' => 'id,name,instagram_business_account{id,username}'], $token);
        if (isset($p['error'])) {
            return ['fout' => $p['error']['message'] ?? 'Deze pagina is niet gevonden.'];
        }

        return ['id' => (string) $p['id'], 'naam' => $p['name'] ?? $p['id'], 'instagram' => $p['instagram_business_account']['username'] ?? null];
    }

    private static function basis(): string
    {
        return 'https://graph.facebook.com/'.config('marketing.meta.versie');
    }

    /** GET op de Graph API met de sleutel van de systeemgebruiker. */
    public static function lees(string $pad, array $velden = [], ?string $token = null): array
    {
        try {
            $antwoord = Http::timeout(20)->get(self::basis().'/'.ltrim($pad, '/'), $velden + [
                'access_token' => $token ?? self::token(),
            ]);
        } catch (ConnectionException) {
            // Geen foutmelding met de URL: daar staat de sleutel in
            return ['error' => ['message' => 'Geen verbinding met Meta']];
        }

        return $antwoord->json() ?? ['error' => ['message' => 'Geen antwoord ('.$antwoord->status().')']];
    }

    /** De sleutel van de pagina zelf (nodig om op Facebook te posten). Een uur bewaard. */
    public static function paginaToken(): ?string
    {
        return Cache::remember('meta-pagina-token', now()->addHour(), function () {
            return self::lees(self::paginaId(), ['fields' => 'access_token'])['access_token'] ?? null;
        });
    }

    /** Het Instagram-account dat aan de pagina gekoppeld is: ['id' => ..., 'username' => ...]. */
    public static function instagram(): ?array
    {
        return Cache::remember('meta-instagram', now()->addDay(), function () {
            return self::lees(self::paginaId(), ['fields' => 'instagram_business_account{id,username}'])['instagram_business_account'] ?? null;
        });
    }

    /** Controle zonder iets te plaatsen: wie zijn we, welke pagina, welk Instagram, welke rechten. */
    public static function status(): array
    {
        if (! self::ingesteld()) {
            return ['ok' => false, 'fout' => 'Meta is nog niet gekoppeld (Instellingen, of META_TOKEN en META_PAGE_ID in .env)'];
        }
        self::vergeet();

        $ik = self::lees('me', ['fields' => 'id,name']);
        $pagina = self::lees(self::paginaId(), ['fields' => 'id,name,instagram_business_account{id,username}']);
        $rechten = collect(self::lees('me/permissions')['data'] ?? [])
            ->where('status', 'granted')->pluck('permission')->values()->all();
        $nodig = ['pages_show_list', 'pages_read_engagement', 'pages_manage_posts', 'instagram_basic', 'instagram_content_publish'];

        return [
            'ok' => ! isset($ik['error']) && ! isset($pagina['error']) && isset($pagina['instagram_business_account']) && ! array_diff($nodig, $rechten),
            'gebruiker' => $ik['name'] ?? ($ik['error']['message'] ?? null),
            'pagina' => $pagina['name'] ?? ($pagina['error']['message'] ?? null),
            'instagram' => $pagina['instagram_business_account']['username'] ?? null,
            'paginatoken' => (bool) self::paginaToken(),
            'rechten' => $rechten,
            'ontbreekt' => array_values(array_diff($nodig, $rechten)),
        ];
    }
}
